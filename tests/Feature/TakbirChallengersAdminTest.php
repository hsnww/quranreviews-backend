<?php

namespace Tests\Feature;

use App\Filament\Resources\TakbirChallengerResource;
use App\Filament\Resources\TakbirChallengerResource\Pages\ListTakbirChallengers;
use App\Models\PrayerLog;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class TakbirChallengersAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-06-15 10:00:00');
    }

    private function actingAsAdmin(): void
    {
        $admin = new class extends User
        {
            protected $table = 'users';

            public function isAdmin(): bool
            {
                return true;
            }
        };
        $this->actingAs($admin->newQuery()->findOrFail(User::factory()->create()->id));
    }

    private function challenger(string $lastStatus = 'caught'): User
    {
        $user = User::factory()->create();
        foreach (['fajr' => 'caught', 'dhuhr' => 'missed', 'asr' => 'caught', 'maghrib' => 'caught', 'isha' => $lastStatus] as $prayer => $status) {
            PrayerLog::create(['user_id' => $user->id, 'date' => '2026-06-14', 'prayer' => $prayer, 'status' => $status]);
        }

        return $user;
    }

    public function test_list_shows_only_participants_with_their_own_streak(): void
    {
        $this->actingAsAdmin();
        $running = $this->challenger();
        $broken = $this->challenger('missed');
        $outsider = User::factory()->create();

        Livewire::test(ListTakbirChallengers::class)
            ->assertCanSeeTableRecords([$running, $broken])
            ->assertCanNotSeeTableRecords([$outsider])
            ->assertTableColumnStateSet('streak', 3, $running)
            ->assertTableColumnStateSet('streak', 0, $broken)
            ->assertTableColumnStateSet('best_streak', 2, $broken)
            ->sortTable('prayer_logs_min_date')
            ->sortTable('caught_count')
            ->filterTable('active')
            ->assertCanSeeTableRecords([$running, $broken])
            ->filterTable('app_first_seen_at', true)
            ->assertCanNotSeeTableRecords([$running, $broken]);
    }

    public function test_view_shows_path(): void
    {
        $this->actingAsAdmin();

        $this->get(TakbirChallengerResource::getUrl('view', ['record' => $this->challenger()]))
            ->assertOk()
            ->assertSee('مستمرة')
            ->assertSee('انقطعت: فاتته الظهر 2026-06-14')
            ->assertSee('✕ فاتته');

        $this->get(TakbirChallengerResource::getUrl('view', ['record' => User::factory()->create()]))
            ->assertNotFound();
    }

    public function test_non_admin_is_forbidden(): void
    {
        $this->actingAs($this->challenger());
        $this->get('/admin/takbir-challengers')->assertForbidden();
    }

    public function test_first_app_use_is_recorded_once_and_only_for_the_app(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('auth_token')->plainTextToken;
        $call = function (string $agent) use ($token): void {
            $this->app['auth']->forgetGuards();
            $this->withToken($token)->withHeader('User-Agent', $agent)
                ->getJson('/api/takbir?today=2026-06-15')->assertOk();
        };

        $call('Mozilla/5.0');
        $this->assertNull($user->fresh()->app_first_seen_at);

        $call('Dart/3.9 (dart:io)');
        $this->assertSame('2026-06-15 10:00:00', $user->fresh()->app_first_seen_at->toDateTimeString());

        Carbon::setTestNow('2026-06-15 12:00:00');
        $call('Dart/3.9 (dart:io)');
        $this->assertSame('2026-06-15 10:00:00', $user->fresh()->app_first_seen_at->toDateTimeString());
    }
}
