<?php

namespace App\Services;

use App\Models\RecitationHistory;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * «منذ آخر قراءة» على مستوى المقطع المحفوظ وعلى مستوى الآية، من الأرشيف (recitation_histories).
 *
 * تُقارن المواضع كأزواج (سورة، آية): السجل يتقاطع مع نطاق إذا بدأ قبل نهايته وانتهى بعد بدايته.
 */
class RecitationRecencyService
{
    /**
     * يُرجع لكل نطاق آخر تاريخ قُرئت فيه أي آية منه (أو null).
     *
     * @param  iterable<int|string, object{start_surah:int,start_ayah:int,end_surah:int,end_ayah:int}>  $ranges
     * @return array<int|string, string|null>  بنفس مفاتيح المدخل
     */
    public function lastRecitedForRanges(int $userId, iterable $ranges): array
    {
        $ranges = collect($ranges);
        if ($ranges->isEmpty()) {
            return [];
        }

        $minSurah = (int) $ranges->min('start_surah');
        $maxSurah = (int) $ranges->max('end_surah');

        $history = $this->historyOverlappingSurahs($userId, $minSurah, $maxSurah);

        $result = [];
        foreach ($ranges as $key => $range) {
            $start = [(int) $range->start_surah, (int) $range->start_ayah];
            $end = [(int) $range->end_surah, (int) $range->end_ayah];

            $last = null;
            foreach ($history as $row) {
                // الأرشيف مرتّب تنازليًا بالتاريخ: أول تقاطع هو الأحدث.
                if ($this->cmp($row['start'], $end) <= 0 && $this->cmp($row['end'], $start) >= 0) {
                    $last = $row['date'];
                    break;
                }
            }
            $result[$key] = $last;
        }

        return $result;
    }

    /**
     * نطاقات الآيات المقروءة داخل سورة واحدة مع تاريخ آخر قراءة لكل نطاق.
     * to_ayah = null يعني «حتى آخر السورة» (سجل يمتد إلى سورة تالية).
     *
     * @return array<int, array{from_ayah:int,to_ayah:int|null,last_recited_at:string}>
     */
    public function surahAyahRanges(int $userId, int $surah): array
    {
        $byRange = [];

        foreach ($this->historyOverlappingSurahs($userId, $surah, $surah) as $row) {
            $from = $row['start'][0] < $surah ? 1 : $row['start'][1];
            $to = $row['end'][0] > $surah ? null : $row['end'][1];
            $key = $from.'-'.($to ?? 'end');

            // مرتّب تنازليًا: أول ظهور للنطاق هو الأحدث.
            $byRange[$key] ??= [
                'from_ayah' => $from,
                'to_ayah' => $to,
                'last_recited_at' => $row['date'],
            ];
        }

        return array_values($byRange);
    }

    public static function daysSince(?string $date): ?int
    {
        return $date === null
            ? null
            : (int) Carbon::parse($date)->diffInDays(now()->startOfDay());
    }

    /**
     * @return Collection<int, array{date:string,start:array{int,int},end:array{int,int}}>
     */
    private function historyOverlappingSurahs(int $userId, int $fromSurah, int $toSurah): Collection
    {
        return RecitationHistory::query()
            ->where('user_id', $userId)
            ->where('start_surah', '<=', $toSurah)
            ->where('end_surah', '>=', $fromSurah)
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->get(['date', 'start_surah', 'start_ayah', 'end_surah', 'end_ayah'])
            ->map(fn (RecitationHistory $h) => [
                'date' => $h->date instanceof Carbon ? $h->date->toDateString() : (string) $h->date,
                'start' => [(int) $h->start_surah, (int) $h->start_ayah],
                'end' => [(int) $h->end_surah, (int) $h->end_ayah],
            ]);
    }

    /** @param array{int,int} $a @param array{int,int} $b */
    private function cmp(array $a, array $b): int
    {
        return [$a[0], $a[1]] <=> [$b[0], $b[1]];
    }
}
