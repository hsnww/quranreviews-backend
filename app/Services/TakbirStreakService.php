<?php

namespace App\Services;

use App\Models\PrayerLog;
use Carbon\CarbonImmutable;

/**
 * تحدّي «التكبيرة الأولى» (براءتان): 200 صلاة متتالية في جماعة مع إدراك التكبيرة الأولى.
 *
 * قواعد العدّ:
 * - تُرتَّب الصلوات زمنيًا (اليوم ثم ترتيب الصلاة فيه)، ويبدأ العدّ من أول صلاة سجّلها المستخدم.
 * - «أدركها» تزيد السلسلة، و«فاتته» تقطعها فيبدأ العدّ من الصلاة التالية.
 * - الصلاة غير المسجَّلة داخل نافذة التعديل (اليوم وثلاثة أيام قبله) معلّقة: لا تُحسب ولا تقطع،
 *   فإذا خرجت من النافذة دون تسجيل عُدّت فائتة وقطعت السلسلة.
 * - كل 200 صلاة متصلة براءة، والسلسلة تستمر بعدها.
 */
class TakbirStreakService
{
    public const TARGET = 200;

    public const EDIT_WINDOW_DAYS = 3;

    /**
     * @return array<string, mixed>
     */
    public function summary(int $userId, string $today, int $historyDays = 45): array
    {
        $todayDate = CarbonImmutable::parse($today)->startOfDay();
        $editableFrom = $todayDate->subDays(self::EDIT_WINDOW_DAYS);

        $statuses = [];
        $firstDate = null;
        $firstPrayerIndex = 0;

        $logs = PrayerLog::query()
            ->where('user_id', $userId)
            ->whereDate('date', '<=', $todayDate->toDateString())
            ->orderBy('date')
            ->get(['date', 'prayer', 'status']);

        foreach ($logs as $log) {
            $date = $log->date->toDateString();
            $index = array_search($log->prayer, PrayerLog::PRAYERS, true);
            if ($index === false) {
                continue;
            }
            $statuses[$date][$index] = $log->status;

            if ($firstDate === null || $date < $firstDate || ($date === $firstDate && $index < $firstPrayerIndex)) {
                $firstDate = $date;
                $firstPrayerIndex = $index;
            }
        }

        $attempts = [];
        $pending = [];
        $run = 0;
        $runStart = null;
        $lastCaught = null;

        $endRun = function (array $brokenAt, string $reason) use (&$run, &$runStart, &$lastCaught, &$attempts): void {
            if ($run > 0) {
                $attempts[] = $this->attempt($runStart, $lastCaught, $run, $brokenAt, $reason);
            }
            $run = 0;
            $runStart = null;
        };

        if ($firstDate !== null) {
            for ($day = CarbonImmutable::parse($firstDate); $day->lte($todayDate); $day = $day->addDay()) {
                $date = $day->toDateString();
                foreach (PrayerLog::PRAYERS as $index => $prayer) {
                    if ($date === $firstDate && $index < $firstPrayerIndex) {
                        continue;
                    }
                    $slot = ['date' => $date, 'prayer' => $prayer];
                    $status = $statuses[$date][$index] ?? null;

                    if ($status === 'caught') {
                        if ($run === 0) {
                            $runStart = $slot;
                        }
                        $run++;
                        $lastCaught = $slot;
                    } elseif ($status === 'missed') {
                        $endRun($slot, 'missed');
                    } elseif ($day->lt($editableFrom)) {
                        $endRun($slot, 'unrecorded');
                    } elseif ($day->lt($todayDate)) {
                        // نسيها في يوم سابق ولا يزال يستطيع تسجيلها.
                        $pending[] = $slot;
                    }
                }
            }
        }

        $current = $run > 0 ? $this->attempt($runStart, $lastCaught, $run, null, null) : null;
        $allAttempts = $current ? [...$attempts, $current] : $attempts;

        return [
            'today' => $todayDate->toDateString(),
            'editable_from' => $editableFrom->toDateString(),
            'target' => self::TARGET,
            'current' => [
                'streak' => $run,
                'round' => $run > 0 ? intdiv($run - 1, self::TARGET) + 1 : 1,
                'round_progress' => $run > 0 && $run % self::TARGET === 0 ? self::TARGET : $run % self::TARGET,
                'started_at' => $runStart,
            ],
            'completed_baraat' => array_sum(array_column($allAttempts, 'baraat')),
            'best_streak' => $allAttempts === [] ? 0 : max(array_column($allAttempts, 'prayers')),
            'pending' => $pending,
            'stats_30d' => $this->stats30d($statuses, $todayDate),
            'attempts' => array_reverse($allAttempts),
            'logs' => $this->recentLogs($statuses, $todayDate, $historyDays),
        ];
    }

    /**
     * @param  array{date:string,prayer:string}|null  $start
     * @param  array{date:string,prayer:string}|null  $end
     * @param  array{date:string,prayer:string}|null  $brokenAt
     * @return array<string, mixed>
     */
    private function attempt(?array $start, ?array $end, int $prayers, ?array $brokenAt, ?string $reason): array
    {
        return [
            'started_at' => $start,
            'ended_at' => $end,
            'prayers' => $prayers,
            'baraat' => intdiv($prayers, self::TARGET),
            'ongoing' => $brokenAt === null,
            'broken_at' => $brokenAt,
            'broken_reason' => $reason,
        ];
    }

    /**
     * @param  array<string, array<int, string>>  $statuses
     * @return array<string, mixed>
     */
    private function stats30d(array $statuses, CarbonImmutable $today): array
    {
        $from = $today->subDays(29)->toDateString();
        $to = $today->toDateString();
        $caught = 0;
        $missed = 0;
        $missesByPrayer = array_fill_keys(PrayerLog::PRAYERS, 0);

        foreach ($statuses as $date => $byPrayer) {
            if ($date < $from || $date > $to) {
                continue;
            }
            foreach ($byPrayer as $index => $status) {
                if ($status === 'caught') {
                    $caught++;
                } else {
                    $missed++;
                    $missesByPrayer[PrayerLog::PRAYERS[$index]]++;
                }
            }
        }

        $recorded = $caught + $missed;

        return [
            'caught' => $caught,
            'missed' => $missed,
            'rate' => $recorded === 0 ? null : (int) round($caught * 100 / $recorded),
            'misses_by_prayer' => $missesByPrayer,
        ];
    }

    /**
     * @param  array<string, array<int, string>>  $statuses
     * @return array<int, array{date:string, prayers: array<string, string|null>}>
     */
    private function recentLogs(array $statuses, CarbonImmutable $today, int $days): array
    {
        $rows = [];
        for ($i = 0; $i < $days; $i++) {
            $date = $today->subDays($i)->toDateString();
            $prayers = [];
            foreach (PrayerLog::PRAYERS as $index => $prayer) {
                $prayers[$prayer] = $statuses[$date][$index] ?? null;
            }
            $rows[] = ['date' => $date, 'prayers' => $prayers];
        }

        return $rows;
    }
}
