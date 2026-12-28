<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\QuranVerse;
use App\Models\Student;
use App\Models\StudentMemorization;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Models\Surah;
use Illuminate\Support\Facades\DB;

class StudentMemorizationController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();

        $memorized = StudentMemorization::with(['fromVerse.surah', 'toVerse.surah'])
            ->where('student_id', $user->student->id)
            ->get();

        return response()->json(['data' => $memorized]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'from_verse_id' => 'required|exists:quran_verses,id',
            'to_verse_id' => 'required|exists:quran_verses,id',
            'type' => 'required|in:permanent,temporary,test',
            'note' => 'nullable|string',
        ]);

        $validated['student_id'] = $request->user()->student->id;
        $validated['verified'] = false;

        StudentMemorization::create($validated);

        return response()->json(['message' => 'تمت إضافة المحفوظ بنجاح']);
    }

    public function fetchForReview(Request $request)
    {
        $student = $request->user()->student;

        $memorization = $student->memorizedParts()  // نفترض أن العلاقة اسمها memorizedParts
        ->with(['fromVerse.surah', 'toVerse.surah'])
            ->get()
            ->map(function ($item) {
                return [
                    'id' => $item->id,
                    'from_verse_id' => $item->from_verse_id,
                    'to_verse_id' => $item->to_verse_id,
                    'from_verse' => [
                        'text' => $item->fromVerse->text,
                        'sora' => $item->fromVerse->sora,
                        'ayah' => $item->fromVerse->ayah,
                    ],
                    'to_verse' => [
                        'text' => $item->toVerse->text,
                        'sora' => $item->toVerse->sora,
                        'ayah' => $item->toVerse->ayah,
                    ],
                    'type' => $item->type,
                    'verified' => $item->verified,
                ];
            });

        return response()->json($memorization);
    }

    public function reviewChunks(Request $request)
    {
        $student = $request->user()->student;
        $group = $request->get('group', 'surah');

        // الآيات التي حفظها الطالب
        $memorizedVerseIds = StudentMemorization::where('student_id', $student->id)
            ->select('from_verse_id', 'to_verse_id')
            ->get()
            ->flatMap(function ($mem) {
                return range($mem->from_verse_id, $mem->to_verse_id);
            })->unique()->toArray();

        $verses = QuranVerse::whereIn('id', $memorizedVerseIds)
            ->with('surah')
            ->orderBy('id')
            ->get();

        if ($verses->isEmpty()) {
            return response()->json([]);
        }

        // اختيار نوع التقسيم
        $chunks = match ($group) {
            'surah' => $verses->groupBy('sora'),
            'jozo' => $verses->groupBy('jozo'),
            'hizb' => $verses->groupBy('hizb'),
            'qrtr' => $verses->groupBy(fn($v) => $v->jozo . '-' . $v->hizb . '-' . $v->qrtr),
            default => $verses->groupBy('sora'),
        };

        $result = [];

        foreach ($chunks as $key => $grouped) {
            $first = $grouped->first();
            $last = $grouped->last();

            $result[] = [
                'from_verse_id' => $first->id,
                'to_verse_id' => $last->id,
                'sora' => $first->surah->name ?? '',
                'sora_number' => $first->sora,
                'ayah' => $first->ayah,
                'text' => $first->text,
                'jozo' => $first->jozo,
                'hizb' => $first->hizb,
                'qrtr' => $first->qrtr,
                'page' => $first->page,
            ];
        }

        return response()->json($result);
    }

    public function memorizedJozosCount(Request $request)
    {
        $student = $request->user()->student;
        $jozoSet = collect();

        foreach ($student->memorizedParts as $part) {
            $fromId = min($part->from_verse_id, $part->to_verse_id);
            $toId = max($part->from_verse_id, $part->to_verse_id);

            $verses = QuranVerse::whereBetween('id', [$fromId, $toId])
                ->select('jozo')
                ->get();

            foreach ($verses as $verse) {
                $jozoSet->push($verse->jozo);
            }
        }

        $uniqueJozos = $jozoSet->unique()->sort()->values();

        return response()->json([
            'count' => $uniqueJozos->count(),
            'jozos' => $uniqueJozos, // لو تحب ترجع قائمة الأجزاء أيضًا
        ]);
    }

    public function getMemorizationChunks(Request $request)
    {
        $student = $request->user()->student;
        $validated = $request->validate([
            'jozo' => 'nullable|integer|between:1,30',
        ]);
        $jozo = $validated['jozo'] ?? null;

        $ranges = $this->mergedMemorizedRanges($student);
        $surahNames = Surah::pluck('name', 'id');

        $chunks = $this->quranChunks()
            ->when($jozo !== null, fn ($q) => $q->where('jozo', $jozo))
            ->orderBy('jozo')
            ->orderBy('hizb')
            ->orderBy('qrtr')
            ->orderBy('from_id')
            ->get()
            ->map(fn ($chunk) => [
                'qrtr' => (int) $chunk->qrtr,
                'jozo' => (int) $chunk->jozo,
                'hizb' => (int) $chunk->hizb,
                'sora' => (int) $chunk->sora,
                'sora_name' => $surahNames[$chunk->sora] ?? '',
                'memorized' => collect($ranges)->contains(
                    fn ($range) => $range[0] <= $chunk->from_id && $chunk->to_id <= $range[1]
                ),
            ]);

        return response()->json($chunks);
    }

    /** أرباع المصحف مقسومة على السور، وآيات كل منها متصلة من from_id إلى to_id. */
    private function quranChunks(): \Illuminate\Database\Query\Builder
    {
        return QuranVerse::query()
            ->selectRaw('qrtr, jozo, hizb, sora, MIN(id) as from_id, MAX(id) as to_id')
            ->groupBy('qrtr', 'jozo', 'hizb', 'sora')
            ->toBase();
    }

    /**
     * المحفوظ بعد ضم المتداخل والمتجاور: مقاطع قليلة تكفي مقارنة حدود الربع بها
     * بدل مقارنة كل آية بكل مقطع.
     *
     * @return list<array{int, int}>
     */
    private function mergedMemorizedRanges(Student $student): array
    {
        $ranges = $student->memorizedParts()
            ->toBase()
            ->get(['from_verse_id', 'to_verse_id'])
            ->map(fn ($part) => [
                (int) min($part->from_verse_id, $part->to_verse_id),
                (int) max($part->from_verse_id, $part->to_verse_id),
            ])
            ->sortBy(fn ($range) => $range[0]);

        $merged = [];
        foreach ($ranges as [$from, $to]) {
            $last = array_key_last($merged);
            if ($last !== null && $from <= $merged[$last][1] + 1) {
                $merged[$last][1] = max($merged[$last][1], $to);
            } else {
                $merged[] = [$from, $to];
            }
        }

        return $merged;
    }

    public function updateStudentMemorization(Request $request)
    {
        $student = $request->user()->student;

        $validated = $request->validate([
            'qrtrs' => 'required|array',
            'qrtrs.*' => 'string|regex:/^\\d+-\\d+-\\d+-\\d+$/',
        ]);

        $selected = array_flip($validated['qrtrs']);
        $now = now();

        $rows = $this->quranChunks()
            ->orderBy('from_id')
            ->get()
            ->filter(fn ($c) => isset($selected["{$c->qrtr}-{$c->jozo}-{$c->hizb}-{$c->sora}"]))
            ->map(fn ($c) => [
                'student_id' => $student->id,
                'from_verse_id' => $c->from_id,
                'to_verse_id' => $c->to_id,
                'note' => null,
                'type' => 'initial',
                'verified' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ])
            ->values()
            ->all();

        // الاستبدال كله أو لا شيء: انقطاعٌ في المنتصف لا يُضيع المحفوظ القديم.
        DB::transaction(function () use ($student, $rows) {
            StudentMemorization::where('student_id', $student->id)->delete();
            StudentMemorization::insert($rows);
        });

        return response()->json([
            'message' => 'تم حفظ المحفوظات بنجاح.',
        ]);
    }

    // داخل StudentMemorizationController
    public function listJozos(Request $request)
    {
        $student = $request->user()->student;

        $chunks = $student->memorizedParts;

        $jozos = $chunks->map(function ($part) {
            return QuranVerse::whereBetween('id', [
                min($part->from_verse_id, $part->to_verse_id),
                max($part->from_verse_id, $part->to_verse_id),
            ])->pluck('jozo');
        })->flatten()->unique()->sort()->values();

        return response()->json([
            'jozos' => $jozos
        ]);
    }
    public function getHizbsInJozo(Request $request, int $jozo)
    {
        $hizbs = QuranVerse::where('jozo', $jozo)
            ->select('hizb')
            ->distinct()
            ->orderBy('hizb')
            ->pluck('hizb');

        return response()->json([
            'jozo' => $jozo,
            'hizbs' => $hizbs,
        ]);
    }
    public function getQrtrsInHizb(Request $request, int $hizb)
    {
        $student = $request->user()->student;

        // جلب المقاطع المحفوظة
        $memorizedRanges = $student->memorizedParts->map(function ($part) {
            $from = min($part->from_verse_id, $part->to_verse_id);
            $to = max($part->from_verse_id, $part->to_verse_id);
            return [$from, $to];
        });

        $qrtrs = QuranVerse::where('hizb', $hizb)
            ->select('qrtr', 'jozo', 'hizb', 'sora')
            ->distinct()
            ->orderBy('qrtr')
            ->get();

        $surahNames = Surah::pluck('name', 'id');

        $chunks = $qrtrs->map(function ($chunk) use ($memorizedRanges, $surahNames) {
            $verseIds = QuranVerse::where('qrtr', $chunk->qrtr)->pluck('id');

            $isMemorized = $verseIds->every(function ($verseId) use ($memorizedRanges) {
                foreach ($memorizedRanges as [$from, $to]) {
                    if ($verseId >= $from && $verseId <= $to) {
                        return true;
                    }
                }
                return false;
            });

            return [
                'qrtr' => $chunk->qrtr,
                'jozo' => $chunk->jozo,
                'hizb' => $chunk->hizb,
                'sora' => $chunk->sora,
                'sora_name' => $surahNames[$chunk->sora] ?? '',
                'memorized' => $isMemorized,
            ];
        });

        return response()->json($chunks);
    }


}
