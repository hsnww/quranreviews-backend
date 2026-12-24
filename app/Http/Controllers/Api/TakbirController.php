<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PrayerLog;
use App\Services\TakbirStreakService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** تحدّي «التكبيرة الأولى»: تسجيل إدراك التكبيرة الأولى لكل صلاة وملخّص السلسلة. */
class TakbirController extends Controller
{
    public function __construct(private TakbirStreakService $streakService) {}

    public function index(Request $request)
    {
        $validated = $request->validate([
            'today' => ['required', 'date_format:Y-m-d'],
            'days' => ['nullable', 'integer', 'between:1,400'],
        ]);
        $today = $this->clientToday($validated['today']);

        return response()->json(
            $this->streakService->summary((int) $request->user()->id, $today, (int) ($validated['days'] ?? 45))
        );
    }

    /** يسجّل حالة صلاة (caught / missed) أو يمسحها (status = null) ضمن نافذة التعديل. */
    public function upsert(Request $request)
    {
        $validated = $request->validate([
            'today' => ['required', 'date_format:Y-m-d'],
            'date' => ['required', 'date_format:Y-m-d'],
            'prayer' => ['required', Rule::in(PrayerLog::PRAYERS)],
            'status' => ['present', 'nullable', Rule::in(PrayerLog::STATUSES)],
            'days' => ['nullable', 'integer', 'between:1,400'],
        ]);
        $today = $this->clientToday($validated['today']);

        $editableFrom = CarbonImmutable::parse($today)->subDays(TakbirStreakService::EDIT_WINDOW_DAYS)->toDateString();
        if ($validated['date'] > $today || $validated['date'] < $editableFrom) {
            throw ValidationException::withMessages([
                'date' => 'يمكن التسجيل لليوم وللأيام الثلاثة السابقة فقط.',
            ]);
        }

        $userId = (int) $request->user()->id;
        $key = ['user_id' => $userId, 'date' => $validated['date'], 'prayer' => $validated['prayer']];

        if ($validated['status'] === null) {
            PrayerLog::query()->where($key)->delete();
        } else {
            PrayerLog::query()->updateOrCreate($key, ['status' => $validated['status']]);
        }

        return response()->json(
            $this->streakService->summary($userId, $today, (int) ($validated['days'] ?? 45))
        );
    }

    /**
     * «اليوم» بتوقيت جهاز المستخدم؛ يُقبل إن كان على بُعد يوم واحد على الأكثر من تاريخ الخادم
     * (فروق المناطق الزمنية لا تتجاوز ذلك)، حتى لا يُستعمل لتجاوز نافذة التعديل.
     */
    private function clientToday(string $today): string
    {
        $diff = abs(CarbonImmutable::parse($today)->diffInDays(now()->startOfDay(), false));
        if ($diff > 1) {
            throw ValidationException::withMessages([
                'today' => 'تاريخ الجهاز لا يطابق التاريخ الحالي؛ تحقّق من ضبط التاريخ في جهازك.',
            ]);
        }

        return $today;
    }
}
