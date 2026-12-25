<?php

namespace App\Services;

use App\Mail\CampaignMail;
use App\Models\EmailCampaign;
use App\Models\EmailCampaignRecipient;
use App\Models\Setting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * طابور رسائل التحديثات: يجهّز المستلمين عند بدء الحملة، ثم يرسل دفعات صغيرة
 * من المهمة المجدولة دون تجاوز الحد اليومي، ليبقى من حصة Brevo ما يكفي
 * للرسائل الوظيفية (التأكيد والاستعادة) وللمشاريع الأخرى على الحساب نفسه.
 */
class CampaignSender
{
    public const DEFAULT_DAILY_LIMIT = 100;
    public const MAX_DAILY_LIMIT = 300;
    public const BATCH_SIZE = 25;
    /** حصة Brevo تتجدد بتوقيت الحساب (الرياض). */
    public const TIMEZONE = 'Asia/Riyadh';

    public function dailyLimit(): int
    {
        return (int) Setting::get('campaign_daily_limit', self::DEFAULT_DAILY_LIMIT);
    }

    public function setDailyLimit(int $limit): void
    {
        Setting::set('campaign_daily_limit', max(0, min(self::MAX_DAILY_LIMIT, $limit)));
    }

    public function sentToday(?CarbonImmutable $now = null): int
    {
        $start = ($now ?? CarbonImmutable::now())->setTimezone(self::TIMEZONE)->startOfDay()->utc();

        return EmailCampaignRecipient::query()
            ->where('status', 'sent')
            ->where('sent_at', '>=', $start)
            ->count();
    }

    public function remainingToday(?CarbonImmutable $now = null): int
    {
        return max(0, $this->dailyLimit() - $this->sentToday($now));
    }

    public function pendingCount(): int
    {
        return EmailCampaignRecipient::query()
            ->where('status', 'pending')
            ->whereHas('campaign', fn ($q) => $q->where('status', 'sending'))
            ->count();
    }

    /** المستلمون المحتملون لجمهور معيّن (يُعرض عددهم قبل البدء). */
    public function audienceQuery(string $audience)
    {
        $query = User::query()->mailable();
        if ($audience === 'verified') {
            $query->whereNotNull('email_verified_at');
        }

        return $query;
    }

    /** يبدأ الحملة: ينشئ صفًا لكل مستلم في الطابور. */
    public function start(EmailCampaign $campaign): int
    {
        if (! $campaign->isDraft()) {
            return $campaign->total_recipients;
        }

        return DB::transaction(function () use ($campaign) {
            $now = now();
            $count = 0;
            $this->audienceQuery($campaign->audience)
                ->select(['id', 'email'])
                ->orderBy('id')
                ->chunk(500, function ($users) use ($campaign, $now, &$count) {
                    EmailCampaignRecipient::insert($users->map(fn ($u) => [
                        'email_campaign_id' => $campaign->id,
                        'user_id' => $u->id,
                        'email' => $u->email,
                        'status' => 'pending',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ])->all());
                    $count += $users->count();
                });

            $campaign->update([
                'status' => $count > 0 ? 'sending' : 'completed',
                'total_recipients' => $count,
                'queued_at' => $now,
                'completed_at' => $count > 0 ? null : $now,
            ]);

            return $count;
        });
    }

    /** يرسل دفعة واحدة في حدود المتبقي من الحد اليومي. يرجع عدد الرسائل المرسلة. */
    public function sendBatch(int $batchSize = self::BATCH_SIZE): int
    {
        $allowed = min($batchSize, $this->remainingToday());
        if ($allowed <= 0) {
            return 0;
        }

        $recipients = EmailCampaignRecipient::query()
            ->with(['campaign', 'user'])
            ->where('status', 'pending')
            ->whereHas('campaign', fn ($q) => $q->where('status', 'sending'))
            ->orderBy('email_campaign_id')
            ->orderBy('id')
            ->limit($allowed)
            ->get();

        $sent = 0;
        foreach ($recipients as $recipient) {
            $user = $recipient->user;

            // قد يتغيّر حال المستخدم بعد دخوله الطابور (ألغى اشتراكه أو غيّر بريده).
            if (! $user || $user->updates_unsubscribed_at !== null || $user->email !== $recipient->email
                || ($recipient->campaign->audience === 'verified' && $user->email_verified_at === null)) {
                $recipient->update(['status' => 'skipped', 'error' => 'تغيّر حال العضو بعد دخوله الطابور']);
                continue;
            }

            try {
                Mail::to($recipient->email)->send(new CampaignMail($recipient->campaign, $user));
                $recipient->update(['status' => 'sent', 'sent_at' => now(), 'error' => null]);
                $sent++;
            } catch (Throwable $e) {
                Log::warning('campaign mail failed', ['recipient' => $recipient->id, 'error' => $e->getMessage()]);
                $recipient->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 500)]);
            }
        }

        $this->completeFinishedCampaigns();

        return $sent;
    }

    public function completeFinishedCampaigns(): void
    {
        EmailCampaign::query()
            ->where('status', 'sending')
            ->whereDoesntHave('recipients', fn ($q) => $q->where('status', 'pending'))
            ->update(['status' => 'completed', 'completed_at' => now()]);
    }

    /** إعادة الرسائل الفاشلة إلى الطابور. */
    public function retryFailed(EmailCampaign $campaign): int
    {
        $count = $campaign->recipients()->where('status', 'failed')->update(['status' => 'pending', 'error' => null]);
        if ($count > 0 && $campaign->status === 'completed') {
            $campaign->update(['status' => 'sending', 'completed_at' => null]);
        }

        return $count;
    }
}
