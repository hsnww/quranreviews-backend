<?php

namespace Tests\Feature;

use App\Models\PrayerLog;
use App\Models\RecitationPlan;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class MobileAccountApiTest extends TestCase
{
    use RefreshDatabase;

    private function memberWithData(string $email): User
    {
        $user = User::factory()->create(['email' => $email, 'password' => Hash::make('right-password')]);
        Student::create(['user_id' => $user->id]);
        PrayerLog::forceCreate([
            'user_id' => $user->id, 'date' => '2026-12-27', 'prayer' => 'fajr', 'status' => 'caught',
        ]);
        RecitationPlan::forceCreate([
            'user_id' => $user->id, 'title' => 'خطة', 'period_type' => 'weekly', 'start_date' => '2026-12-27', 'end_date' => '2026-12-28',
        ]);
        DB::table('password_reset_tokens')->insert(['email' => $email, 'token' => 'x', 'created_at' => now()]);
        DB::table('sessions')->insert([
            'id' => 'session-'.$user->id, 'user_id' => $user->id, 'payload' => '', 'last_activity' => time(),
        ]);

        return $user;
    }

    /** الحارس يحفظ المستخدم بين الطلبات داخل الاختبار، فننساه ليُفحص التوكن من جديد. */
    private function withFreshToken(string $token): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }

    public function test_delete_removes_only_this_users_data_and_tokens(): void
    {
        $user = $this->memberWithData('leaving@example.com');
        $other = $this->memberWithData('staying@example.com');
        $token = $user->createToken('auth_token')->plainTextToken;
        $secondDevice = $user->createToken('auth_token')->plainTextToken;
        $otherToken = $other->createToken('auth_token')->plainTextToken;

        $this->withFreshToken($token)->deleteJson('/api/user', ['password' => 'right-password'])->assertOk();

        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        foreach (['students', 'prayer_logs', 'recitation_plans', 'sessions'] as $table) {
            $this->assertDatabaseMissing($table, ['user_id' => $user->id]);
            $this->assertDatabaseHas($table, ['user_id' => $other->id]);
        }
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);
        $this->assertDatabaseHas('password_reset_tokens', ['email' => $other->email]);
        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $user->id]);

        $this->withFreshToken($secondDevice)->getJson('/api/user')->assertUnauthorized();
        $this->withFreshToken($otherToken)->getJson('/api/user')->assertOk();
    }

    public function test_delete_requires_the_correct_password(): void
    {
        $user = $this->memberWithData('reader@example.com');
        $token = $user->createToken('auth_token')->plainTextToken;

        foreach ([[], ['password' => 'wrong'], ['password' => ['right-password']]] as $body) {
            $this->withFreshToken($token)->deleteJson('/api/user', $body)
                ->assertStatus(422)->assertJsonValidationErrors('password');
        }

        $this->assertDatabaseHas('users', ['id' => $user->id]);
        $this->withFreshToken($token)->getJson('/api/user')->assertOk();
    }

    public function test_delete_limits_password_guessing(): void
    {
        $token = $this->memberWithData('reader@example.com')->createToken('auth_token')->plainTextToken;

        for ($i = 0; $i < 5; $i++) {
            $this->withFreshToken($token)->deleteJson('/api/user', ['password' => 'wrong'])->assertStatus(422);
        }
        $this->withFreshToken($token)->deleteJson('/api/user', ['password' => 'right-password'])->assertStatus(429);
    }

    public function test_admin_account_cannot_be_deleted(): void
    {
        $admin = $this->memberWithData('hsnwww@gmail.com');
        $token = $admin->createToken('auth_token')->plainTextToken;

        $this->withFreshToken($token)->deleteJson('/api/user', ['password' => 'right-password'])->assertForbidden();
        $this->assertDatabaseHas('users', ['id' => $admin->id]);
    }

    public function test_refresh_extends_the_session_and_keeps_the_old_token_until_it_expires(): void
    {
        config(['sanctum.expiration' => 43200]);
        $this->freezeSecond();
        $old = User::factory()->create()->createToken('auth_token')->plainTextToken;

        $this->travel(29)->days();
        $response = $this->withFreshToken($old)->postJson('/api/token/refresh')->assertOk()
            ->assertJsonPath('expires_at', now()->addDays(30)->toIso8601String());
        $new = $response->json('token');

        $this->assertNotSame($old, $new);
        $this->withFreshToken($old)->getJson('/api/user')->assertOk();

        $this->travel(2)->days();
        $this->withFreshToken($old)->getJson('/api/user')->assertUnauthorized();
        $this->withFreshToken($old)->postJson('/api/token/refresh')->assertUnauthorized();
        $this->withFreshToken($new)->getJson('/api/user')->assertOk();
    }

    public function test_both_endpoints_require_login(): void
    {
        $this->deleteJson('/api/user', ['password' => 'x'])->assertUnauthorized();
        $this->postJson('/api/token/refresh')->assertUnauthorized();
    }

    public function test_password_reset_revokes_existing_tokens(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('auth_token')->plainTextToken;
        DB::table('password_reset_tokens')->insert([
            'email' => $user->email, 'token' => Hash::make('reset'), 'created_at' => now(),
        ]);

        $this->postJson('/api/reset-password', [
            'email' => $user->email, 'token' => 'reset',
            'password' => 'new-password-123', 'password_confirmation' => 'new-password-123',
        ])->assertOk();

        $this->withFreshToken($token)->getJson('/api/user')->assertUnauthorized();
    }
}
