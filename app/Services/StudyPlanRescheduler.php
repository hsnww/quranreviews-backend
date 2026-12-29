<?php

namespace App\Services;

use App\Models\StudyPlan;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * نقل يوم درس إلى تاريخ جديد، وكل ما بعده يتبعه. ما قبله لا يتغير.
 *
 * التوزيع كما تبنيه الواجهتان (weekly-calendar.ts وplan_calendar.dart): الدروس من الأحد
 * إلى الخميس، ثم نصف دروس الأسبوع الجمعة ونصفها السبت، ودرس الأسبوع الوحيد في اليومين.
 */
class StudyPlanRescheduler
{
    /** @param string $current تاريخ اليوم كما يراه المستخدم، فلا يُنقل غيره إن تغيّر الجدول من جهاز آخر */
    public function moveDay(StudyPlan $plan, int $dayNumber, string $current, string $to): void
    {
        DB::transaction(function () use ($plan, $dayNumber, $current, $to) {
            StudyPlan::query()->whereKey($plan->id)->lockForUpdate()->first();

            $rows = $plan->days()->orderBy('day_number')->orderBy('id')->get();
            $days = $rows->groupBy('day_number');
            $moved = $days->get($dayNumber)?->first();

            if ($moved?->date?->format('Y-m-d') !== $current) {
                $this->fail('تغيّر الجدول منذ فتحته. حدّث الصفحة ثم حاول.');
            }
            if ($moved->is_weekly_review) {
                $this->fail('مراجعة الأسبوع تتبع دروسه. غيّر تاريخ الدرس نفسه.');
            }

            $to = CarbonImmutable::parse($to);
            $previous = $rows->where('day_number', '<', $dayNumber)->max('date');
            if ($previous && $to->lte($previous)) {
                $this->fail('اختر تاريخًا بعد اليوم السابق في الجدول.');
            }

            $kept = $days->filter(fn ($_, $number) => $number < $dayNumber);
            $rest = $days->filter(fn ($_, $number) => $number >= $dayNumber);

            // خطط لا تتبع التقويم الأسبوعي تُزاح أيامها كما هي.
            $new = $rows->contains('is_weekly_review', true)
                ? $this->layout($kept, $rest, $to)
                : $this->shift($rest, (int) CarbonImmutable::parse($current)->diffInDays($to));

            $plan->days()->where('day_number', '>=', $dayNumber)->delete();
            $now = now();
            $base = [
                'student_id' => $plan->student_id,
                'study_plan_id' => $plan->id,
                'type' => $plan->type,
                'created_at' => $now,
                'updated_at' => $now,
            ];
            foreach (array_chunk($new, 500) as $chunk) {
                DB::table('review_plans')->insert(array_map(fn ($row) => $row + $base, $chunk));
            }

            if ($kept->isEmpty()) {
                $plan->update(['start_date' => $to->format('Y-m-d')]);
            }
        });
    }

    /** @return list<array<string, mixed>> */
    private function layout(Collection $kept, Collection $rest, CarbonImmutable $to): array
    {
        if ($this->isWeekend($to)) {
            $this->fail('الجمعة والسبت لمراجعة الأسبوع. اختر يومًا من الأحد إلى الخميس.');
        }

        $lessons = $rest->reject(fn ($day) => $day->first()->is_weekly_review)->values();
        $number = (int) $kept->keys()->max();
        $last = $kept->last()?->first()->date;
        // نبدأ مما بعد الباقي لا من التاريخ الجديد: قد تقع بينهما جمعة أسبوع مضت بعض دروسه.
        $date = $last ? CarbonImmutable::parse($last)->addDay() : $to;

        // دروس الأسبوع الجاري التي لم تتغير تدخل في مراجعته.
        $sunday = $date->startOfWeek(CarbonInterface::SUNDAY);
        $week = $kept
            ->reject(fn ($day) => $day->first()->is_weekly_review || $day->first()->date->lt($sunday))
            ->values()
            ->all();

        $result = [];
        $next = 0;
        for (; $next < $lessons->count() || $week !== []; $date = $date->addDay()) {
            if ($this->isWeekend($date)) {
                if ($week !== []) {
                    $half = (int) ceil(count($week) / 2);
                    $review = match (true) {
                        count($week) === 1 => $week,
                        $date->isFriday() => array_slice($week, 0, $half),
                        default => array_slice($week, $half),
                    };
                    $number++;
                    foreach ($this->mergedRanges($review) as [$from, $end]) {
                        $result[] = $this->row($number, $date, $from, $end, weekly: true);
                    }
                }
                if ($date->isSaturday()) {
                    $week = [];
                }
            } elseif ($next < $lessons->count() && $date->gte($to)) {
                $lesson = $lessons[$next++];
                $week[] = $lesson;
                $number++;
                foreach ($lesson as $row) {
                    $result[] = $this->row($number, $date, $row->from_verse_id, $row->to_verse_id, $row->is_revision);
                }
            }
        }

        return $result;
    }

    /** @return list<array<string, mixed>> */
    private function shift(Collection $rest, int $days): array
    {
        return $rest->flatten(1)
            ->map(fn ($row) => $this->row(
                $row->day_number,
                $row->date ? CarbonImmutable::parse($row->date)->addDays($days) : null,
                $row->from_verse_id,
                $row->to_verse_id,
                $row->is_revision,
            ))
            ->values()
            ->all();
    }

    /** نطاقات الدروس بترتيب المصحف بعد ضم المتجاور، بلا «مراجعة السابق». */
    private function mergedRanges(array $lessons): array
    {
        $merged = [];
        $ranges = collect($lessons)->flatten(1)->where('is_revision', false)->sortBy('from_verse_id');
        foreach ($ranges as $range) {
            $last = array_key_last($merged);
            if ($last !== null && $range->from_verse_id <= $merged[$last][1] + 1) {
                $merged[$last][1] = max($merged[$last][1], $range->to_verse_id);
            } else {
                $merged[] = [$range->from_verse_id, $range->to_verse_id];
            }
        }

        return $merged;
    }

    /** @return array<string, mixed> */
    private function row(
        int $number,
        ?CarbonImmutable $date,
        int $from,
        int $to,
        bool $revision = false,
        bool $weekly = false,
    ): array {
        return [
            'day_number' => $number,
            'date' => $date?->format('Y-m-d'),
            'from_verse_id' => $from,
            'to_verse_id' => $to,
            'is_revision' => $revision,
            'is_weekly_review' => $weekly,
        ];
    }

    private function isWeekend(CarbonImmutable $date): bool
    {
        return $date->isFriday() || $date->isSaturday();
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['date' => $message]);
    }
}
