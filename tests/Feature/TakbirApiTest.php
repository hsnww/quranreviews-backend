<?php

namespace Tests\Feature;

use App\Models\PrayerLog;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TakbirApiTest extends TestCase
{
    use RefreshDatabase;

    private const TODAY = '2026-06-15';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(self::TODAY.' 10:00:00');
        $this->user = User::factory()->create();
        Sanctum::actingAs($this->user);
    }

    /** يسجّل أيامًا كاملة مباشرة في قاعدة البيانات (لما يتجاوز نافذة التعديل). */
    private function seedDays(string $from, int $days, string $status = 'caught'): void
    {
        $start = CarbonImmutable::parse($from);
        for ($i = 0; $i < $days; $i++) {
            foreach (PrayerLog::PRAYERS as $prayer) {
                $this->log($start->addDays($i)->toDateString(), $prayer, $status);
            }
        }
    }

    private function log(string $date, string $prayer, string $status): void
    {
        PrayerLog::query()->updateOrCreate(
            ['user_id' => $this->user->id, 'date' => $date, 'prayer' => $prayer],
            ['status' => $status]
        );
    }

    private function summary(): \Illuminate\Testing\TestResponse
    {
        return $this->getJson('/api/takbir?today='.self::TODAY)->assertOk();
    }

    public function test_empty_summary(): void
    {
        $this->summary()
            ->assertJsonPath('current.streak', 0)
            ->assertJsonPath('target', 200)
            ->assertJsonPath('completed_baraat', 0)
            ->assertJsonPath('editable_from', '2026-06-12')
            ->assertJsonCount(0, 'attempts')
            ->assertJsonCount(45, 'logs');
    }

    public function test_missed_prayer_resets_streak_from_next_prayer(): void
    {
        $this->seedDays('2026-06-10', 2); // 10 صلوات
        $this->log('2026-06-12', 'fajr', 'caught');
        $this->log('2026-06-12', 'dhuhr', 'missed');
        foreach (['asr', 'maghrib', 'isha'] as $p) {
            $this->log('2026-06-12', $p, 'caught');
        }
        $this->seedDays('2026-06-13', 2);
        $this->log(self::TODAY, 'fajr', 'caught');

        $res = $this->summary();
        // العدّ يبدأ من عصر 12 يونيو: 3 + 10 + 1
        $res->assertJsonPath('current.streak', 14)
            ->assertJsonPath('current.started_at', ['date' => '2026-06-12', 'prayer' => 'asr'])
            ->assertJsonPath('best_streak', 14)
            ->assertJsonCount(2, 'attempts')
            ->assertJsonPath('attempts.0.ongoing', true)
            ->assertJsonPath('attempts.1.prayers', 11)
            ->assertJsonPath('attempts.1.broken_at', ['date' => '2026-06-12', 'prayer' => 'dhuhr'])
            ->assertJsonPath('attempts.1.broken_reason', 'missed')
            ->assertJsonPath('pending', []);
    }

    public function test_unrecorded_prayer_is_pending_inside_window_and_breaks_after_it(): void
    {
        $this->seedDays('2026-06-01', 10); // 1..10 يونيو
        // 11 يونيو لم يُسجَّل (خارج النافذة) => انقطاع
        $this->seedDays('2026-06-12', 2); // 12 و13
        // ظهر 14 يونيو لم يُسجَّل (داخل النافذة) => معلّقة لا تقطع
        foreach (['fajr', 'asr', 'maghrib', 'isha'] as $p) {
            $this->log('2026-06-14', $p, 'caught');
        }
        $this->log(self::TODAY, 'fajr', 'caught');

        $this->summary()
            ->assertJsonPath('current.streak', 15)
            ->assertJsonPath('current.started_at', ['date' => '2026-06-12', 'prayer' => 'fajr'])
            ->assertJsonPath('pending', [['date' => '2026-06-14', 'prayer' => 'dhuhr']])
            ->assertJsonPath('attempts.1.prayers', 50)
            ->assertJsonPath('attempts.1.broken_at', ['date' => '2026-06-11', 'prayer' => 'fajr'])
            ->assertJsonPath('attempts.1.broken_reason', 'unrecorded');
    }

    public function test_counting_starts_from_first_recorded_prayer(): void
    {
        // بدأ يوم 5 يونيو من صلاة العصر؛ الفجر والظهر قبلها لا تقطع رغم خروجها من النافذة.
        foreach (['asr', 'maghrib', 'isha'] as $p) {
            $this->log('2026-06-05', $p, 'caught');
        }
        $this->seedDays('2026-06-06', 10);

        $this->summary()
            ->assertJsonPath('current.streak', 53)
            ->assertJsonPath('current.started_at', ['date' => '2026-06-05', 'prayer' => 'asr'])
            ->assertJsonCount(1, 'attempts');
    }

    public function test_two_hundred_prayers_complete_a_baraa_and_streak_continues(): void
    {
        $this->seedDays('2026-05-06', 40); // 6 مايو .. 14 يونيو = 200 صلاة

        $this->summary()
            ->assertJsonPath('current.streak', 200)
            ->assertJsonPath('current.round', 1)
            ->assertJsonPath('current.round_progress', 200)
            ->assertJsonPath('completed_baraat', 1);

        $this->log(self::TODAY, 'fajr', 'caught');

        $this->summary()
            ->assertJsonPath('current.streak', 201)
            ->assertJsonPath('current.round', 2)
            ->assertJsonPath('current.round_progress', 1)
            ->assertJsonPath('completed_baraat', 1);
    }

    public function test_upsert_records_clears_and_returns_summary(): void
    {
        $this->putJson('/api/takbir/logs', [
            'today' => self::TODAY, 'date' => self::TODAY, 'prayer' => 'fajr', 'status' => 'caught',
        ])->assertOk()
            ->assertJsonPath('current.streak', 1)
            ->assertJsonPath('logs.0.date', self::TODAY)
            ->assertJsonPath('logs.0.prayers.fajr', 'caught');

        $this->putJson('/api/takbir/logs', [
            'today' => self::TODAY, 'date' => self::TODAY, 'prayer' => 'fajr', 'status' => 'missed',
        ])->assertOk()->assertJsonPath('current.streak', 0);

        $this->putJson('/api/takbir/logs', [
            'today' => self::TODAY, 'date' => self::TODAY, 'prayer' => 'fajr', 'status' => null,
        ])->assertOk()->assertJsonPath('logs.0.prayers.fajr', null);

        $this->assertDatabaseCount('prayer_logs', 0);
    }

    public function test_upsert_enforces_edit_window_and_valid_input(): void
    {
        $put = fn (array $data) => $this->putJson('/api/takbir/logs', $data + [
            'today' => self::TODAY, 'date' => self::TODAY, 'prayer' => 'fajr', 'status' => 'caught',
        ]);

        $put(['date' => '2026-06-12'])->assertOk(); // آخر يوم في النافذة
        $put(['date' => '2026-06-11'])->assertStatus(422)->assertJsonValidationErrors('date');
        $put(['date' => '2026-06-16'])->assertStatus(422)->assertJsonValidationErrors('date');
        $put(['prayer' => 'witr'])->assertStatus(422)->assertJsonValidationErrors('prayer');
        $put(['status' => 'excused'])->assertStatus(422)->assertJsonValidationErrors('status');
        // «اليوم» المرسل بعيد عن تاريخ الخادم => مرفوض (لا يُستعمل لتجاوز النافذة)
        $put(['today' => '2026-06-20', 'date' => '2026-06-20'])->assertStatus(422)->assertJsonValidationErrors('today');
        // فرق يوم واحد (منطقة زمنية متقدمة) مقبول
        $put(['today' => '2026-06-16', 'date' => '2026-06-16'])->assertOk();
    }

    public function test_stats_and_user_isolation(): void
    {
        $this->seedDays('2026-06-13', 3);
        $this->log(self::TODAY, 'fajr', 'missed');
        $this->log('2026-06-14', 'fajr', 'missed');

        $this->summary()
            ->assertJsonPath('stats_30d.caught', 13)
            ->assertJsonPath('stats_30d.missed', 2)
            ->assertJsonPath('stats_30d.rate', 87)
            ->assertJsonPath('stats_30d.misses_by_prayer.fajr', 2);

        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/takbir?today='.self::TODAY)
            ->assertOk()
            ->assertJsonPath('current.streak', 0)
            ->assertJsonPath('stats_30d.rate', null);
    }

    public function test_requires_authentication(): void
    {
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/takbir?today='.self::TODAY)->assertUnauthorized();
    }
}
