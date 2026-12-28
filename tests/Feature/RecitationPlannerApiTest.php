<?php

namespace Tests\Feature;

use App\Models\QuranVerse;
use App\Models\RecitationHistory;
use App\Models\RecitationPlan;
use App\Models\RecitationSession;
use App\Models\Surah;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RecitationPlannerApiTest extends TestCase
{
    use RefreshDatabase;

    private function seedSurah(int $surah, int $ayahCount): void
    {
        Surah::query()->firstOrCreate(['id' => $surah], ['name' => "سورة {$surah}"]);
        for ($a = 1; $a <= $ayahCount; $a++) {
            QuranVerse::query()->firstOrCreate([
                'sora' => $surah,
                'ayah' => $a,
            ], [
                'text' => "نص {$surah}:{$a}",
                'page' => 1,
                'hizb' => 1,
                'qrtr' => 1,
                'jozo' => 1,
            ]);
        }
    }

    public function test_create_plan_successfully(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $response = $this->postJson('/api/recitation/plans', [
            'title' => 'خطة الإمام',
            'period_type' => 'weekly',
            'start_date' => '2026-05-10',
            'end_date' => '2026-05-16',
            'status' => 'active',
        ]);

        $response->assertCreated();
        $response->assertJsonPath('period_type', 'weekly');
        $this->assertDatabaseHas('recitation_plans', [
            'user_id' => $user->id,
            'title' => 'خطة الإمام',
            'status' => 'active',
        ]);
    }

    public function test_reject_invalid_segment_for_non_consecutive_surahs_or_bad_order(): void
    {
        $this->seedSurah(1, 7);
        $this->seedSurah(2, 10);
        $this->seedSurah(4, 5);

        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $plan = RecitationPlan::create([
            'user_id' => $user->id,
            'period_type' => 'weekly',
            'start_date' => '2026-05-10',
            'end_date' => '2026-05-16',
            'status' => 'active',
        ]);

        $session = RecitationSession::create([
            'plan_id' => $plan->id,
            'user_id' => $user->id,
            'date' => '2026-05-11',
            'day_of_week' => 1,
            'prayer_name' => 'fajr',
            'execution_status' => 'scheduled',
        ]);

        $badSurah = $this->postJson("/api/recitation/sessions/{$session->id}/segments", [
            'rakaa_number' => 1,
            'start_surah' => 1,
            'start_ayah' => 3,
            'end_surah' => 4,
            'end_ayah' => 2,
        ]);
        $badSurah->assertStatus(422);

        $badOrder = $this->postJson("/api/recitation/sessions/{$session->id}/segments", [
            'rakaa_number' => 1,
            'start_surah' => 2,
            'start_ayah' => 8,
            'end_surah' => 2,
            'end_ayah' => 3,
        ]);
        $badOrder->assertStatus(422);
    }

    public function test_add_valid_segment_successfully(): void
    {
        $this->seedSurah(2, 20);

        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $plan = RecitationPlan::create([
            'user_id' => $user->id,
            'period_type' => 'weekly',
            'start_date' => '2026-05-10',
            'end_date' => '2026-05-16',
            'status' => 'active',
        ]);

        $session = RecitationSession::create([
            'plan_id' => $plan->id,
            'user_id' => $user->id,
            'date' => '2026-05-11',
            'day_of_week' => 1,
            'prayer_name' => 'isha',
            'execution_status' => 'scheduled',
        ]);

        $response = $this->postJson("/api/recitation/sessions/{$session->id}/segments", [
            'rakaa_number' => 2,
            'start_surah' => 2,
            'start_ayah' => 5,
            'end_surah' => 2,
            'end_ayah' => 9,
            'order_index' => 0,
        ]);

        $response->assertCreated();
        $response->assertJsonPath('rakaa_number', 2);
        $this->assertDatabaseHas('recitation_segments', [
            'session_id' => $session->id,
            'start_surah' => 2,
            'end_ayah' => 9,
        ]);
    }

    public function test_complete_session_creates_history_records(): void
    {
        $this->seedSurah(1, 7);
        $this->seedSurah(2, 10);

        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $plan = RecitationPlan::create([
            'user_id' => $user->id,
            'period_type' => 'weekly',
            'start_date' => '2026-05-10',
            'end_date' => '2026-05-16',
            'status' => 'active',
        ]);

        $session = RecitationSession::create([
            'plan_id' => $plan->id,
            'user_id' => $user->id,
            'date' => '2026-05-11',
            'day_of_week' => 1,
            'prayer_name' => 'maghrib',
            'execution_status' => 'scheduled',
        ]);

        $session->segments()->create([
            'rakaa_number' => 1,
            'start_surah' => 1,
            'start_ayah' => 5,
            'end_surah' => 2,
            'end_ayah' => 3,
            'order_index' => 0,
        ]);

        $response = $this->postJson("/api/recitation/sessions/{$session->id}/complete");
        $response->assertOk();
        $response->assertJsonPath('history_records_created', 1);

        $this->assertDatabaseHas('recitation_history', [
            'user_id' => $user->id,
            'session_id' => $session->id,
            'prayer_name' => 'maghrib',
            'start_surah' => 1,
            'end_surah' => 2,
        ]);
    }

    public function test_complete_session_is_idempotent_and_can_be_undone(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $plan = RecitationPlan::create([
            'user_id' => $user->id,
            'period_type' => 'weekly',
            'start_date' => '2026-05-10',
            'end_date' => '2026-05-16',
            'status' => 'active',
        ]);
        [$session, $other] = array_map(function (string $prayer) use ($plan, $user) {
            $session = RecitationSession::create([
                'plan_id' => $plan->id,
                'user_id' => $user->id,
                'date' => '2026-05-11',
                'day_of_week' => 1,
                'prayer_name' => $prayer,
                'execution_status' => 'scheduled',
            ]);
            $session->segments()->create([
                'rakaa_number' => 1,
                'start_surah' => 1,
                'start_ayah' => 1,
                'end_surah' => 1,
                'end_ayah' => 7,
                'order_index' => 0,
            ]);

            return $session;
        }, ['fajr', 'isha']);
        $url = "/api/recitation/sessions/{$session->id}/complete";

        $this->postJson("/api/recitation/sessions/{$other->id}/complete")->assertOk();
        $this->postJson($url)->assertOk();
        // إعادة الإرسال بعد تعديل المقطع: سجل واحد بآخر نسخة.
        $session->segments()->update(['end_ayah' => 5]);
        $this->postJson($url)->assertOk()->assertJsonPath('session.execution_status', 'completed');
        $this->assertDatabaseCount('recitation_history', 2);
        $this->assertDatabaseHas('recitation_history', ['session_id' => $session->id, 'end_ayah' => 5]);

        Sanctum::actingAs(User::factory()->create());
        $this->deleteJson($url)->assertForbidden();

        Sanctum::actingAs($user);
        $this->deleteJson($url)->assertOk()->assertJsonPath('session.execution_status', 'scheduled');
        $this->deleteJson($url)->assertOk();
        $this->assertDatabaseMissing('recitation_history', ['session_id' => $session->id]);
        $this->assertDatabaseHas('recitation_history', ['session_id' => $other->id]);

        // أُفرغت الجلسة بعد أرشفتها: يبقى ما أُرشف.
        $other->segments()->delete();
        $this->postJson("/api/recitation/sessions/{$other->id}/complete")->assertOk();
        $this->assertDatabaseHas('recitation_history', ['session_id' => $other->id]);
    }

    public function test_ayah_status_returns_future_and_past_metrics(): void
    {
        Carbon::setTestNow('2026-05-20 10:00:00');

        $this->seedSurah(2, 20);

        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $plan = RecitationPlan::create([
            'user_id' => $user->id,
            'period_type' => 'weekly',
            'start_date' => '2026-05-10',
            'end_date' => '2026-05-31',
            'status' => 'active',
        ]);

        $pastSession = RecitationSession::create([
            'plan_id' => $plan->id,
            'user_id' => $user->id,
            'date' => '2026-05-15',
            'day_of_week' => 5,
            'prayer_name' => 'fajr',
            'execution_status' => 'scheduled',
        ]);
        $pastSession->segments()->create([
            'rakaa_number' => 1,
            'start_surah' => 2,
            'start_ayah' => 4,
            'end_surah' => 2,
            'end_ayah' => 8,
            'order_index' => 0,
        ]);

        $this->postJson("/api/recitation/sessions/{$pastSession->id}/complete")->assertOk();

        $futureSession = RecitationSession::create([
            'plan_id' => $plan->id,
            'user_id' => $user->id,
            'date' => '2026-05-25',
            'day_of_week' => 1,
            'prayer_name' => 'isha',
            'execution_status' => 'scheduled',
        ]);
        $futureSession->segments()->create([
            'rakaa_number' => 2,
            'start_surah' => 2,
            'start_ayah' => 6,
            'end_surah' => 2,
            'end_ayah' => 12,
            'order_index' => 0,
        ]);

        $status = $this->getJson('/api/recitation/ayah-status?surah=2&ayah=7');
        $status->assertOk();
        $status->assertJsonPath('future_scheduled', true);
        $status->assertJsonPath('next_scheduled_date', '2026-05-25');
        $status->assertJsonPath('last_recited_at', '2026-05-15');
        $status->assertJsonPath('last_recited_prayer', 'fajr');
        $status->assertJsonPath('days_since_last_recitation', 5);
        $status->assertJsonPath('times_scheduled', 2);
        $status->assertJsonPath('times_recited', 1);
        $status->assertJsonCount(2, 'scheduled_sessions');
        $status->assertJsonPath('scheduled_sessions.1.date', '2026-05-25');
        $status->assertJsonPath('scheduled_sessions.1.prayer_name', 'isha');
    }

    public function test_surah_summary_aggregates_scheduling_and_recitation_per_surah(): void
    {
        Carbon::setTestNow('2026-06-15 10:00:00');

        $this->seedSurah(66, 12);
        $this->seedSurah(67, 30);
        $this->seedSurah(68, 52);

        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $plan = RecitationPlan::create([
            'user_id' => $user->id,
            'period_type' => 'monthly',
            'start_date' => '2026-06-01',
            'end_date' => '2026-06-30',
            'status' => 'active',
        ]);

        // جلسة فجر تُكمَل (تذهب للأرشيف) وتغطّي السور 66..67.
        $recitedSession = RecitationSession::create([
            'plan_id' => $plan->id,
            'user_id' => $user->id,
            'date' => '2026-06-09',
            'day_of_week' => 2,
            'prayer_name' => 'fajr',
            'execution_status' => 'scheduled',
        ]);
        $recitedSession->segments()->create([
            'rakaa_number' => 1,
            'start_surah' => 66,
            'start_ayah' => 1,
            'end_surah' => 67,
            'end_ayah' => 10,
            'order_index' => 0,
        ]);
        $this->postJson("/api/recitation/sessions/{$recitedSession->id}/complete")->assertOk();

        // جلسة مغرب مجدولة فقط (مستقبلية) تغطّي السور 67..68.
        $scheduledSession = RecitationSession::create([
            'plan_id' => $plan->id,
            'user_id' => $user->id,
            'date' => '2026-06-20',
            'day_of_week' => 6,
            'prayer_name' => 'maghrib',
            'execution_status' => 'scheduled',
        ]);
        $scheduledSession->segments()->create([
            'rakaa_number' => 1,
            'start_surah' => 67,
            'start_ayah' => 1,
            'end_surah' => 68,
            'end_ayah' => 5,
            'order_index' => 0,
        ]);

        $response = $this->getJson('/api/recitation/surah-summary');
        $response->assertOk();
        $response->assertJsonCount(3, 'data');

        // السورة 66: قُرئت يوم 06-09 (فجر) وجُدوِلت بنفس اليوم فقط.
        $response->assertJsonPath('data.0.surah', 66);
        $response->assertJsonPath('data.0.last_recited_at', '2026-06-09');
        $response->assertJsonPath('data.0.days_since_last_recitation', 6);
        $response->assertJsonPath('data.0.last_scheduled_date', '2026-06-09');
        $response->assertJsonPath('data.0.times_recited', 1);
        $response->assertJsonPath('data.0.times_scheduled', 1);

        // السورة 67: مشتركة بين الجلستين.
        $response->assertJsonPath('data.1.surah', 67);
        $response->assertJsonPath('data.1.last_recited_at', '2026-06-09');
        $response->assertJsonPath('data.1.last_scheduled_date', '2026-06-20');
        $response->assertJsonPath('data.1.times_recited', 1);
        $response->assertJsonPath('data.1.times_scheduled', 2);

        // السورة 68: مجدولة فقط ولم تُقرأ بعد.
        $response->assertJsonPath('data.2.surah', 68);
        $response->assertJsonPath('data.2.last_recited_at', null);
        $response->assertJsonPath('data.2.days_since_last_recitation', null);
        $response->assertJsonPath('data.2.last_scheduled_date', '2026-06-20');
        $response->assertJsonPath('data.2.times_recited', 0);
        $response->assertJsonPath('data.2.times_scheduled', 1);
    }

    public function test_surah_summary_filters_by_prayer(): void
    {
        Carbon::setTestNow('2026-06-15 10:00:00');

        $this->seedSurah(67, 30);

        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $plan = RecitationPlan::create([
            'user_id' => $user->id,
            'period_type' => 'monthly',
            'start_date' => '2026-06-01',
            'end_date' => '2026-06-30',
            'status' => 'active',
        ]);

        $fajrSession = RecitationSession::create([
            'plan_id' => $plan->id,
            'user_id' => $user->id,
            'date' => '2026-06-10',
            'day_of_week' => 3,
            'prayer_name' => 'fajr',
            'execution_status' => 'scheduled',
        ]);
        $fajrSession->segments()->create([
            'rakaa_number' => 1,
            'start_surah' => 67,
            'start_ayah' => 1,
            'end_surah' => 67,
            'end_ayah' => 30,
            'order_index' => 0,
        ]);

        $ishaSession = RecitationSession::create([
            'plan_id' => $plan->id,
            'user_id' => $user->id,
            'date' => '2026-06-12',
            'day_of_week' => 5,
            'prayer_name' => 'isha',
            'execution_status' => 'scheduled',
        ]);
        $ishaSession->segments()->create([
            'rakaa_number' => 1,
            'start_surah' => 67,
            'start_ayah' => 1,
            'end_surah' => 67,
            'end_ayah' => 30,
            'order_index' => 0,
        ]);

        // بدون فلتر: السورة 67 مجدولة في يومين مختلفين.
        $this->getJson('/api/recitation/surah-summary')
            ->assertOk()
            ->assertJsonPath('data.0.times_scheduled', 2)
            ->assertJsonPath('data.0.last_scheduled_date', '2026-06-12');

        // بفلتر الفجر: يُحتسب يوم الفجر فقط.
        $this->getJson('/api/recitation/surah-summary?prayer=fajr')
            ->assertOk()
            ->assertJsonPath('data.0.times_scheduled', 1)
            ->assertJsonPath('data.0.last_scheduled_date', '2026-06-10');
    }

    public function test_delete_plan_removes_sessions_segments_and_linked_history(): void
    {
        $this->seedSurah(2, 15);

        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $plan = RecitationPlan::create([
            'user_id' => $user->id,
            'period_type' => 'weekly',
            'start_date' => '2026-05-10',
            'end_date' => '2026-05-16',
            'status' => 'active',
        ]);

        $session = RecitationSession::create([
            'plan_id' => $plan->id,
            'user_id' => $user->id,
            'date' => '2026-05-11',
            'day_of_week' => 1,
            'prayer_name' => 'fajr',
            'execution_status' => 'scheduled',
        ]);

        $session->segments()->create([
            'rakaa_number' => 1,
            'start_surah' => 2,
            'start_ayah' => 4,
            'end_surah' => 2,
            'end_ayah' => 8,
            'order_index' => 0,
        ]);

        $this->postJson("/api/recitation/sessions/{$session->id}/complete")->assertOk();

        $this->assertDatabaseHas('recitation_history', [
            'user_id' => $user->id,
            'session_id' => $session->id,
        ]);

        $this->deleteJson("/api/recitation/plans/{$plan->id}")
            ->assertOk()
            ->assertJsonPath('message', 'تم حذف الخطة وجميع الجلسات والمقاطع والأرشيف المرتبط بها بنجاح');

        $this->assertDatabaseMissing('recitation_plans', ['id' => $plan->id]);
        $this->assertDatabaseMissing('recitation_sessions', ['id' => $session->id]);
        $this->assertDatabaseMissing('recitation_segments', ['session_id' => $session->id]);
        $this->assertDatabaseMissing('recitation_history', ['session_id' => $session->id]);
    }

    public function test_bookmark_prayer_tags_are_saved_updated_and_validated(): void
    {
        $this->seedSurah(78, 40);
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $range = ['start_surah' => 78, 'start_ayah' => 1, 'end_surah' => 78, 'end_ayah' => 16];

        // بلا وسوم: يُحفظ بمصفوفة فارغة
        $this->postJson('/api/recitation/bookmarks', $range)
            ->assertCreated()
            ->assertJsonPath('prayer_tags', []);

        // الوسوم تُرتَّب بترتيب الصلوات ويُزال تكرارها
        $id = $this->postJson('/api/recitation/bookmarks', [
            ...$range,
            'prayer_tags' => ['isha', 'fajr', 'isha'],
        ])->assertCreated()->assertJsonPath('prayer_tags', ['fajr', 'isha'])->json('id');

        $this->postJson('/api/recitation/bookmarks', [...$range, 'prayer_tags' => ['dhuhr']])
            ->assertStatus(422);

        $this->patchJson("/api/recitation/bookmarks/{$id}", ['prayer_tags' => ['maghrib']])
            ->assertOk()
            ->assertJsonPath('prayer_tags', ['maghrib']);

        $this->patchJson("/api/recitation/bookmarks/{$id}", ['prayer_tags' => []])
            ->assertOk()
            ->assertJsonPath('prayer_tags', []);

        $this->patchJson("/api/recitation/bookmarks/{$id}", ['prayer_tags' => ['asr']])
            ->assertStatus(422);

        $this->getJson('/api/recitation/bookmarks')->assertOk()->assertJsonCount(2, 'data');

        // مستخدم آخر لا يستطيع تعديل وسوم مقطع غيره
        Sanctum::actingAs(User::factory()->create());
        $this->patchJson("/api/recitation/bookmarks/{$id}", ['prayer_tags' => ['fajr']])
            ->assertForbidden();
    }

    public function test_bookmarks_and_ayah_recency_report_days_since_last_recitation(): void
    {
        Carbon::setTestNow('2026-06-15 10:00:00');
        $this->seedSurah(78, 40);
        $this->seedSurah(79, 46);
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $history = fn (string $date, int $ss, int $sa, int $es, int $ea) => RecitationHistory::query()->create([
            'user_id' => $user->id,
            'date' => $date,
            'prayer_name' => 'fajr',
            'rakaa_number' => 1,
            'start_surah' => $ss,
            'start_ayah' => $sa,
            'end_surah' => $es,
            'end_ayah' => $ea,
            'is_from_plan' => true,
        ]);

        $history('2026-06-01', 78, 1, 78, 10);
        $history('2026-06-12', 78, 5, 78, 8);
        $history('2026-06-14', 78, 38, 79, 5);

        $early = $this->postJson('/api/recitation/bookmarks', [
            'start_surah' => 78, 'start_ayah' => 1, 'end_surah' => 78, 'end_ayah' => 16,
        ])->assertCreated()
            ->assertJsonPath('days_since_last_recitation', 3)
            ->assertJsonPath('start_ayah_text', 'نص 78:1')
            ->json('id');

        $this->postJson('/api/recitation/bookmarks', [
            'start_surah' => 78, 'start_ayah' => 17, 'end_surah' => 78, 'end_ayah' => 30,
        ])->assertCreated()->assertJsonPath('days_since_last_recitation', null);

        $this->postJson('/api/recitation/bookmarks', [
            'start_surah' => 79, 'start_ayah' => 1, 'end_surah' => 79, 'end_ayah' => 3,
        ])->assertCreated()->assertJsonPath('last_recited_at', '2026-06-14');

        $this->patchJson("/api/recitation/bookmarks/{$early}", ['prayer_tags' => ['fajr']])
            ->assertOk()
            ->assertJsonPath('days_since_last_recitation', 3);

        $list = collect($this->getJson('/api/recitation/bookmarks')->assertOk()->json('data'))
            ->keyBy('start_ayah');
        $this->assertSame(3, $list[1]['days_since_last_recitation']);
        $this->assertNull($list[17]['days_since_last_recitation']);
        $this->assertSame('نص 78:17', $list[17]['start_ayah_text']);

        $ranges = $this->getJson('/api/recitation/ayah-recency?surah=78')->assertOk()->json('data');
        $this->assertEqualsCanonicalizing([
            ['from_ayah' => 38, 'to_ayah' => null, 'last_recited_at' => '2026-06-14', 'days_since_last_recitation' => 1],
            ['from_ayah' => 5, 'to_ayah' => 8, 'last_recited_at' => '2026-06-12', 'days_since_last_recitation' => 3],
            ['from_ayah' => 1, 'to_ayah' => 10, 'last_recited_at' => '2026-06-01', 'days_since_last_recitation' => 14],
        ], $ranges);

        $this->getJson('/api/recitation/ayah-recency?surah=79')
            ->assertOk()
            ->assertJsonPath('data.0.from_ayah', 1)
            ->assertJsonPath('data.0.to_ayah', 5);

        $this->getJson('/api/recitation/ayah-recency')->assertStatus(422);
    }
}
