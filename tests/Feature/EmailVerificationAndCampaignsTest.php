<?php

namespace Tests\Feature;

use App\Mail\CampaignMail;
use App\Mail\VerifyEmailMail;
use App\Models\EmailCampaign;
use App\Models\EmailCampaignRecipient;
use App\Models\User;
use App\Services\CampaignSender;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class EmailVerificationAndCampaignsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.frontend_url' => 'https://quranrevision.app']);
    }

    private static int $seq = 0;

    /** عضو ببريد قابل للإرسال (عناوين المصنع على example.* تُستبعد عمدًا). */
    private function member(array $attrs = []): User
    {
        return User::factory()->create(array_merge(['email' => 'member' . (++self::$seq) . '@gmail.com'], $attrs));
    }

    private function unverified(array $attrs = []): User
    {
        return $this->member(array_merge(['email_verified_at' => null], $attrs));
    }

    public function test_register_sends_verification_and_link_verifies_email(): void
    {
        Mail::fake();

        $this->postJson('/api/register', [
            'name' => 'قارئ',
            'email' => 'reader@gmail.com',
            'password' => 'secret-123',
            'password_confirmation' => 'secret-123',
        ])->assertCreated();

        $user = User::where('email', 'reader@gmail.com')->firstOrFail();
        $this->assertNull($user->email_verified_at);

        $url = null;
        Mail::assertSent(VerifyEmailMail::class, function (VerifyEmailMail $mail) use (&$url) {
            $url = $mail->content()->with['verifyUrl'];

            return $mail->hasTo('reader@gmail.com');
        });

        $this->get($url)->assertRedirect('https://quranrevision.app/email-status?status=verified');
        $this->assertNotNull($user->fresh()->email_verified_at);

        Sanctum::actingAs($user->fresh());
        $this->getJson('/api/user')->assertJsonPath('email_verified', true);
    }

    public function test_tampered_expired_and_stale_links_do_not_verify(): void
    {
        $user = $this->unverified();
        $url = $user->emailVerificationUrl();

        $this->get($url . 'x')->assertRedirect('https://quranrevision.app/email-status?status=expired');

        $this->travel(User::VERIFY_LINK_DAYS + 1)->days();
        $this->get($url)->assertRedirect('https://quranrevision.app/email-status?status=expired');
        $this->travelBack();

        // تغيير البريد يُبطل الروابط القديمة.
        $user->update(['email' => 'new@gmail.com']);
        $this->get($url)->assertRedirect('https://quranrevision.app/email-status?status=invalid');

        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_resend_requires_auth_and_skips_verified_users(): void
    {
        Mail::fake();
        $this->postJson('/api/email/verification-notification')->assertUnauthorized();

        $user = $this->unverified();
        Sanctum::actingAs($user);
        $this->postJson('/api/email/verification-notification')->assertOk();
        Mail::assertSent(VerifyEmailMail::class, 1);

        $user->forceFill(['email_verified_at' => now()])->save();
        $this->postJson('/api/email/verification-notification')
            ->assertOk()->assertJsonPath('message', 'بريدك مؤكَّد بالفعل');
        Mail::assertSent(VerifyEmailMail::class, 1);
    }

    public function test_changing_email_resets_verification_and_sends_new_link(): void
    {
        Mail::fake();
        $user = User::factory()->create(['email' => 'old@gmail.com', 'email_verified_at' => now()]);
        Sanctum::actingAs($user);

        $this->putJson('/api/user', ['email' => 'new@gmail.com'])->assertOk();

        $this->assertNull($user->fresh()->email_verified_at);
        Mail::assertSent(VerifyEmailMail::class, fn ($m) => $m->hasTo('new@gmail.com'));
    }

    public function test_unsubscribe_link_works_by_get_and_one_click_post(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();

        $this->get($a->unsubscribeUrl())->assertRedirect('https://quranrevision.app/email-status?status=unsubscribed');
        $this->assertNotNull($a->fresh()->updates_unsubscribed_at);

        $this->post($b->unsubscribeUrl())->assertOk();
        $this->assertNotNull($b->fresh()->updates_unsubscribed_at);

        $this->post(URL::signedRoute('email.unsubscribe', ['id' => $b->id]) . 'x')->assertForbidden();
    }

    public function test_audience_excludes_test_unsubscribed_and_malformed_addresses(): void
    {
        $verified = User::factory()->create(['email' => 'v@gmail.com']);
        $unverified = $this->unverified(['email' => 'u@gmail.com']);
        User::factory()->create(['email' => 'demo@example.com']);
        User::factory()->create(['email' => 'broken@gmail']);
        User::factory()->create(['email' => 'off@gmail.com', 'updates_unsubscribed_at' => now()]);

        $sender = app(CampaignSender::class);
        $this->assertEqualsCanonicalizing([$verified->id], $sender->audienceQuery('verified')->pluck('id')->all());
        $this->assertEqualsCanonicalizing([$verified->id, $unverified->id], $sender->audienceQuery('all')->pluck('id')->all());
    }

    public function test_batches_respect_daily_limit_and_resume_next_day(): void
    {
        Mail::fake();
        Carbon::setTestNow('2026-12-25 10:00:00'); // 13:00 بتوقيت الرياض
        foreach (range(1, 5) as $i) {
            $this->unverified();
        }

        $campaign = EmailCampaign::create([
            'subject' => 'تحدي براءتان', 'body' => 'نص **التحديث**', 'audience' => 'all', 'include_verify_button' => true,
        ]);
        $sender = app(CampaignSender::class);
        $sender->setDailyLimit(3);

        $this->assertSame(5, $sender->start($campaign));
        $this->assertSame('sending', $campaign->fresh()->status);

        $this->assertSame(2, $sender->sendBatch(2));
        $this->assertSame(1, $sender->sendBatch(2)); // بلغ الحد اليومي (3)
        $this->assertSame(0, $sender->sendBatch(2));
        Mail::assertSent(CampaignMail::class, 3);

        // بعد منتصف الليل بتوقيت الرياض (21:00 UTC) يتجدد الحد.
        Carbon::setTestNow('2026-12-25 21:05:00');
        $this->assertSame(2, $sender->sendBatch(10));
        $this->assertSame('completed', $campaign->fresh()->status);
        $this->assertSame(5, $campaign->recipients()->where('status', 'sent')->count());

        Carbon::setTestNow();
    }

    public function test_campaign_mail_shows_verify_button_only_to_unverified_and_has_unsubscribe(): void
    {
        $campaign = EmailCampaign::create([
            'subject' => 'تحديث', 'body' => "سطر\n\n<script>x</script>", 'audience' => 'all', 'include_verify_button' => true,
        ]);

        $unverified = $this->unverified();
        $html = (new CampaignMail($campaign, $unverified))->render();
        $this->assertStringContainsString('تأكيد البريد', $html);
        $this->assertStringContainsString('email/unsubscribe', $html);
        $this->assertStringNotContainsString('<script>', $html);

        $verified = User::factory()->create();
        $this->assertStringNotContainsString('تأكيد البريد', (new CampaignMail($campaign, $verified))->render());

        $headers = (new CampaignMail($campaign, $verified))->headers()->text;
        $this->assertSame('List-Unsubscribe=One-Click', $headers['List-Unsubscribe-Post']);
    }

    public function test_recipient_who_unsubscribes_while_queued_is_skipped(): void
    {
        Mail::fake();
        $user = $this->member();
        $campaign = EmailCampaign::create(['subject' => 's', 'body' => 'b', 'audience' => 'verified']);
        $sender = app(CampaignSender::class);
        $sender->start($campaign);

        $user->forceFill(['updates_unsubscribed_at' => now()])->save();
        $this->assertSame(0, $sender->sendBatch());

        Mail::assertNothingSent();
        $this->assertSame('skipped', EmailCampaignRecipient::first()->status);
        $this->assertSame('completed', $campaign->fresh()->status);
    }

    public function test_password_reset_marks_email_verified(): void
    {
        Mail::fake();
        $user = $this->unverified(['email' => 'r@gmail.com']);
        $this->postJson('/api/forgot-password', ['email' => $user->email])->assertOk();

        $token = null;
        Mail::assertSent(\App\Mail\ResetPasswordMail::class, function ($m) use (&$token) {
            $token = $m->token;

            return true;
        });

        $this->postJson('/api/reset-password', [
            'email' => $user->email, 'token' => $token,
            'password' => 'new-pass-123', 'password_confirmation' => 'new-pass-123',
        ])->assertOk();

        $this->assertNotNull($user->fresh()->email_verified_at);
    }
}
