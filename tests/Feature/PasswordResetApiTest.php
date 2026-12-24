<?php

namespace Tests\Feature;

use App\Mail\ResetPasswordMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PasswordResetApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_forgot_password_sends_link_and_reset_password_changes_it(): void
    {
        Mail::fake();
        config(['app.frontend_url' => 'https://quranrevision.app/']);

        $user = User::factory()->create([
            'email' => 'reader+1@example.com',
            'password' => Hash::make('old-password'),
        ]);

        $this->postJson('/api/forgot-password', ['email' => $user->email])
            ->assertOk();

        $sent = null;
        Mail::assertSent(ResetPasswordMail::class, function (ResetPasswordMail $mail) use ($user, &$sent) {
            $sent = $mail;

            return $mail->hasTo($user->email);
        });

        $resetUrl = $sent->content()->with['resetUrl'];
        $this->assertStringStartsWith('https://quranrevision.app/reset-password?', $resetUrl);
        parse_str(parse_url($resetUrl, PHP_URL_QUERY), $query);
        $this->assertSame($user->email, $query['email']);
        $this->assertSame($sent->token, $query['token']);

        $this->postJson('/api/reset-password', [
            'email' => $user->email,
            'token' => 'wrong-token',
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ])->assertStatus(400);

        $this->postJson('/api/reset-password', [
            'email' => $user->email,
            'token' => $query['token'],
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ])->assertOk();

        $this->assertTrue(Hash::check('new-password-123', $user->fresh()->password));
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);
    }
}
