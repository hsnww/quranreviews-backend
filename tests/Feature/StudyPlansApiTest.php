<?php

namespace Tests\Feature;

use App\Models\QuranVerse;
use App\Models\Student;
use App\Models\StudyPlan;
use App\Models\Surah;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StudyPlansApiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Surah::query()->firstOrCreate(['id' => 1], ['name' => 'الفاتحة']);
        for ($a = 1; $a <= 7; $a++) {
            QuranVerse::query()->create([
                'sora' => 1, 'ayah' => $a, 'text' => "نص {$a}",
                'page' => 1, 'hizb' => 1, 'qrtr' => 1, 'jozo' => 1,
            ]);
        }

        $this->user = User::factory()->create();
        Student::create(['user_id' => $this->user->id]);
        Sanctum::actingAs($this->user);
    }

    private function payload(string $type, string $startDate, ?string $title = null): array
    {
        $first = QuranVerse::query()->orderBy('id')->first()->id;

        return array_filter([
            'title' => $title,
            'start_date' => $startDate,
            'plan' => [
                ['day_number' => 1, 'date' => $startDate, 'type' => $type, 'from_verse_id' => $first, 'to_verse_id' => $first + 2],
                ['day_number' => 2, 'date' => date('Y-m-d', strtotime($startDate . ' +1 day')), 'type' => $type, 'from_verse_id' => $first + 3, 'to_verse_id' => $first + 6],
            ],
        ], fn ($v) => $v !== null);
    }

    public function test_saving_a_plan_keeps_previous_plans_of_same_type(): void
    {
        $this->postJson('/api/review-plans', $this->payload('new', '2026-11-22', 'البقرة'))
            ->assertCreated()
            ->assertJsonPath('plan.start_date', '2026-11-22')
            ->assertJsonPath('plan.title', 'البقرة')
            ->assertJsonPath('plan.days_count', 2);

        $this->postJson('/api/review-plans', $this->payload('new', '2026-12-06'))->assertCreated();
        $this->postJson('/api/review-plans', $this->payload('review', '2026-11-29'))->assertCreated();

        $this->getJson('/api/review-plans?type=new')
            ->assertOk()
            ->assertJsonCount(2, 'plans')
            ->assertJsonPath('plans.0.start_date', '2026-12-06')
            ->assertJsonPath('plans.0.end_date', '2026-12-07')
            ->assertJsonPath('plans.1.display_title', 'البقرة');

        $this->getJson('/api/review-plans')->assertJsonCount(3, 'plans');
        $this->assertDatabaseCount('review_plans', 6);
    }

    public function test_view_returns_requested_plan_or_latest_of_type(): void
    {
        $firstId = $this->postJson('/api/review-plans', $this->payload('new', '2026-11-22'))->json('plan.id');
        $this->postJson('/api/review-plans', $this->payload('new', '2026-12-06'));

        $this->getJson("/api/review-plans/view?plan_id={$firstId}")
            ->assertOk()
            ->assertJsonPath('plan.id', $firstId)
            ->assertJsonPath('days.0.date', '2026-11-22')
            ->assertJsonCount(2, 'days');

        $this->getJson('/api/review-plans/view?type=new')
            ->assertJsonPath('days.0.date', '2026-12-06');
    }

    public function test_delete_removes_only_that_plan(): void
    {
        $firstId = $this->postJson('/api/review-plans', $this->payload('new', '2026-11-22'))->json('plan.id');
        $secondId = $this->postJson('/api/review-plans', $this->payload('new', '2026-12-06'))->json('plan.id');

        $this->deleteJson("/api/review-plans/{$firstId}")->assertOk();

        $this->getJson('/api/review-plans?type=new')
            ->assertJsonCount(1, 'plans')
            ->assertJsonPath('plans.0.id', $secondId);
        $this->assertDatabaseCount('review_plans', 2);
    }

    public function test_cannot_view_or_delete_another_students_plan(): void
    {
        $planId = $this->postJson('/api/review-plans', $this->payload('new', '2026-11-22'))->json('plan.id');

        $other = User::factory()->create();
        Student::create(['user_id' => $other->id]);
        Sanctum::actingAs($other);

        $this->getJson("/api/review-plans/view?plan_id={$planId}")->assertNotFound();
        $this->deleteJson("/api/review-plans/{$planId}")->assertNotFound();
        $this->patchJson("/api/review-plans/{$planId}", ['title' => 'x'])->assertNotFound();
        $this->assertDatabaseCount('study_plans', 1);
    }

    public function test_rename_plan(): void
    {
        $planId = $this->postJson('/api/review-plans', $this->payload('review', '2026-11-22'))->json('plan.id');

        $this->patchJson("/api/review-plans/{$planId}", ['title' => 'مراجعة جزء عم'])
            ->assertOk()
            ->assertJsonPath('plan.display_title', 'مراجعة جزء عم');
    }

    /**
     * خطة حفظ كما تبنيها الواجهات: [اليوم, التاريخ, من, إلى, مراجعة السابق, مراجعة الأسبوع]
     * خمسة دروس (الأحد 22/11 – الخميس) ثم الجمعة والسبت، ثم درسان ومراجعتهما.
     */
    private const WEEKLY = [
        [1, '2026-11-22', 1, 1, false, false],
        [2, '2026-11-23', 2, 2, false, false],
        [2, '2026-11-23', 1, 1, true, false],
        [3, '2026-11-24', 3, 3, false, false],
        [4, '2026-11-25', 4, 4, false, false],
        [5, '2026-11-26', 5, 5, false, false],
        [6, '2026-11-27', 1, 3, false, true],
        [7, '2026-11-28', 4, 5, false, true],
        [8, '2026-11-29', 6, 6, false, false],
        [9, '2026-11-30', 7, 7, false, false],
        [10, '2026-12-04', 6, 6, false, true],
        [11, '2026-12-05', 7, 7, false, true],
    ];

    private function weeklyPlan(): int
    {
        return $this->postJson('/api/review-plans', [
            'start_date' => '2026-11-22',
            'plan' => array_map(fn ($d) => [
                'day_number' => $d[0], 'date' => $d[1], 'type' => 'new',
                'from_verse_id' => $d[2], 'to_verse_id' => $d[3],
                'is_revision' => $d[4], 'is_weekly_review' => $d[5],
            ], self::WEEKLY),
        ])->assertCreated()->json('plan.id');
    }

    private function move(int $plan, int $day, string $from, string $to)
    {
        return $this->patchJson("/api/review-plans/{$plan}/days/{$day}", ['current_date' => $from, 'date' => $to]);
    }

    private function daysOf(int $plan): array
    {
        return StudyPlan::find($plan)->days()->orderBy('day_number')->orderBy('id')->get()
            ->map(fn ($d) => [
                $d->day_number, $d->date->format('Y-m-d'), $d->from_verse_id, $d->to_verse_id,
                $d->is_revision, $d->is_weekly_review,
            ])->all();
    }

    public function test_moving_first_day_relays_whole_plan_and_can_be_undone(): void
    {
        $this->travelTo('2026-11-22');
        $id = $this->weeklyPlan();

        $this->move($id, 1, '2026-11-22', '2026-11-23')
            ->assertOk()
            ->assertJsonPath('plan.start_date', '2026-11-23')
            ->assertJsonPath('plan.end_date', '2026-12-05');

        $this->assertSame([
            [1, '2026-11-23', 1, 1, false, false],
            [2, '2026-11-24', 2, 2, false, false],
            [2, '2026-11-24', 1, 1, true, false],
            [3, '2026-11-25', 3, 3, false, false],
            [4, '2026-11-26', 4, 4, false, false],
            [5, '2026-11-27', 1, 2, false, true],
            [6, '2026-11-28', 3, 4, false, true],
            [7, '2026-11-29', 5, 5, false, false],
            [8, '2026-11-30', 6, 6, false, false],
            [9, '2026-12-01', 7, 7, false, false],
            [10, '2026-12-04', 5, 6, false, true],
            [11, '2026-12-05', 7, 7, false, true],
        ], $this->daysOf($id));

        $this->move($id, 1, '2026-11-23', '2026-11-22')->assertOk();
        $this->assertSame(self::WEEKLY, $this->daysOf($id));
    }

    public function test_skipping_a_missed_day_keeps_earlier_days(): void
    {
        $this->travelTo('2026-11-25');
        $id = $this->weeklyPlan();

        $this->move($id, 4, '2026-11-25', '2026-11-26')
            ->assertOk()
            ->assertJsonPath('plan.start_date', '2026-11-22');

        $days = $this->daysOf($id);
        $this->assertSame(array_slice(self::WEEKLY, 0, 4), array_slice($days, 0, 4));
        $this->assertSame([
            [4, '2026-11-26', 4, 4, false, false],
            [5, '2026-11-27', 1, 2, false, true],
            [6, '2026-11-28', 3, 4, false, true],
            [7, '2026-11-29', 5, 5, false, false],
        ], array_slice($days, 4, 4));
    }

    public function test_moving_past_the_weekend_keeps_that_weeks_review(): void
    {
        $this->travelTo('2026-11-26');
        $id = $this->weeklyPlan();

        $this->move($id, 5, '2026-11-26', '2026-11-29')->assertOk();

        $this->assertSame([
            [5, '2026-11-27', 1, 2, false, true],
            [6, '2026-11-28', 3, 4, false, true],
            [7, '2026-11-29', 5, 5, false, false],
            [8, '2026-11-30', 6, 6, false, false],
        ], array_slice($this->daysOf($id), 5, 4));
    }

    public function test_plan_without_weekly_reviews_is_shifted(): void
    {
        $this->travelTo('2026-11-22');
        $id = $this->postJson('/api/review-plans', $this->payload('review', '2026-11-26'))->json('plan.id');

        $this->move($id, 1, '2026-11-26', '2026-11-28')
            ->assertOk()
            ->assertJsonPath('plan.end_date', '2026-11-29');
    }

    public function test_invalid_moves_change_nothing(): void
    {
        $this->travelTo('2026-11-25');
        $id = $this->weeklyPlan();

        $this->move($id, 4, '2026-11-25', '2026-11-24')->assertUnprocessable(); // قبل اليوم الثالث أو معه
        $this->move($id, 4, '2026-11-25', '2026-11-27')->assertUnprocessable(); // جمعة
        $this->move($id, 4, '2026-11-24', '2026-11-26')->assertUnprocessable(); // نسخة قديمة
        $this->move($id, 6, '2026-11-27', '2026-11-29')->assertUnprocessable(); // مراجعة الأسبوع
        $this->move($id, 99, '2026-11-27', '2026-11-29')->assertUnprocessable();

        $other = User::factory()->create();
        Student::create(['user_id' => $other->id]);
        Sanctum::actingAs($other);
        $this->move($id, 4, '2026-11-25', '2026-11-26')->assertNotFound();

        $this->assertSame(self::WEEKLY, $this->daysOf($id));
    }

    public function test_excel_and_pdf_exports_produce_real_files(): void
    {
        $planId = $this->postJson('/api/review-plans', $this->payload('new', '2026-11-22', 'الفاتحة'))
            ->assertCreated()
            ->json('plan.id');
        $token = $this->user->createToken('test')->plainTextToken;

        $excel = $this->get("/api/review-plans/export/excel?token={$token}&plan_id={$planId}");
        $excel->assertOk();
        $path = $excel->baseResponse->getFile()->getPathname();

        $rows = \PhpOffice\PhpSpreadsheet\IOFactory::load($path)->getActiveSheet()->toArray();
        $this->assertSame('اليوم', $rows[0][0]);
        $this->assertCount(3, $rows);
        $this->assertSame('الفاتحة', $rows[1][2]);

        $pdf = $this->get("/api/review-plans/export/pdf?token={$token}&plan_id={$planId}");
        $pdf->assertOk();
        $this->assertStringStartsWith('%PDF', (string) $pdf->getContent());
    }
}
