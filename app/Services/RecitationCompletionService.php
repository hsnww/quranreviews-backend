<?php

namespace App\Services;

use App\Models\RecitationHistory;
use App\Models\RecitationSession;
use Illuminate\Support\Facades\DB;

class RecitationCompletionService
{
    public const STATUS_SCHEDULED = 'scheduled';
    public const STATUS_COMPLETED = 'completed';

    /**
     * يؤرشف مقاطع الجلسة. إعادة الطلب آمنة: سجلات الجلسة تُستبدل ولا تتكرر،
     * فإن عُدّلت المقاطع بعد الأرشفة أخذ الأرشيف آخر نسخة.
     */
    public function completeSession(RecitationSession $session): RecitationSession
    {
        return DB::transaction(function () use ($session): RecitationSession {
            // القفل يمنع طلبين متزامنين من تكرار السجلات.
            $session = RecitationSession::query()->lockForUpdate()->findOrFail($session->id);
            $session->load('segments');

            // جلسة نُقلت مقاطعها بعد أرشفتها: لا نمحو ما أُرشف منها.
            if ($session->segments->isNotEmpty()) {
                RecitationHistory::query()->where('session_id', $session->id)->delete();
            }

            if ($session->execution_status !== self::STATUS_COMPLETED) {
                $session->update([
                    'execution_status' => self::STATUS_COMPLETED,
                ]);
            }

            foreach ($session->segments as $segment) {
                RecitationHistory::query()->create([
                    'user_id' => $session->user_id,
                    'session_id' => $session->id,
                    'date' => $session->date,
                    'prayer_name' => $session->prayer_name,
                    'rakaa_number' => $segment->rakaa_number,
                    'start_surah' => $segment->start_surah,
                    'start_ayah' => $segment->start_ayah,
                    'end_surah' => $segment->end_surah,
                    'end_ayah' => $segment->end_ayah,
                    'is_from_plan' => true,
                ]);
            }

            return $session->fresh(['segments']);
        });
    }

    /** يتراجع عن الأرشفة: يحذف سجلات الجلسة ويعيدها مجدولة. */
    public function reopenSession(RecitationSession $session): RecitationSession
    {
        return DB::transaction(function () use ($session): RecitationSession {
            $session = RecitationSession::query()->lockForUpdate()->findOrFail($session->id);
            RecitationHistory::query()->where('session_id', $session->id)->delete();
            $session->update(['execution_status' => self::STATUS_SCHEDULED]);

            return $session->fresh(['segments']);
        });
    }
}
