<?php

namespace Tests\Feature;

use App\Models\QuranVerse;
use App\Models\Student;
use App\Models\StudentMemorization;
use App\Models\Surah;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StudentMemorizationChunksFilterTest extends TestCase
{
    use RefreshDatabase;

    public function test_chunks_endpoint_filters_by_jozo_when_provided(): void
    {
        $user = User::factory()->create();
        $student = Student::create(['user_id' => $user->id]);
        Sanctum::actingAs($user);

        Surah::create(['id' => 1, 'name' => 'الفاتحة']);

        $jozo8Verse1 = QuranVerse::create([
            'sora' => 1,
            'ayah' => 1,
            'text' => 'v1',
            'page' => 1,
            'hizb' => 16,
            'qrtr' => 31,
            'jozo' => 8,
        ]);
        $jozo8Verse2 = QuranVerse::create([
            'sora' => 1,
            'ayah' => 2,
            'text' => 'v2',
            'page' => 1,
            'hizb' => 16,
            'qrtr' => 31,
            'jozo' => 8,
        ]);

        $jozo9Verse1 = QuranVerse::create([
            'sora' => 1,
            'ayah' => 3,
            'text' => 'v3',
            'page' => 1,
            'hizb' => 18,
            'qrtr' => 35,
            'jozo' => 9,
        ]);

        StudentMemorization::create([
            'student_id' => $student->id,
            'from_verse_id' => $jozo8Verse1->id,
            'to_verse_id' => $jozo8Verse2->id,
            'type' => 'initial',
            'verified' => false,
        ]);

        StudentMemorization::create([
            'student_id' => $student->id,
            'from_verse_id' => $jozo9Verse1->id,
            'to_verse_id' => $jozo9Verse1->id,
            'type' => 'initial',
            'verified' => false,
        ]);

        $response = $this->getJson('/api/student-memorization/chunks?jozo=8');

        $response->assertOk();
        $response->assertJsonCount(1);
        $response->assertJsonPath('0.jozo', 8);
    }

    public function test_update_replaces_only_own_memorization_and_refreshes_chunks(): void
    {
        $user = User::factory()->create();
        $student = Student::create(['user_id' => $user->id]);
        $other = Student::create(['user_id' => User::factory()->create()->id]);
        Sanctum::actingAs($user);
        Surah::create(['id' => 1, 'name' => 'الفاتحة']);

        $verses = [];
        foreach ([[1, 1], [1, 1], [2, 1], [2, 1], [3, 1]] as $i => [$qrtr, $sora]) {
            $verses[] = QuranVerse::create([
                'sora' => $sora, 'ayah' => $i + 1, 'text' => "v$i",
                'page' => 1, 'hizb' => 1, 'qrtr' => $qrtr, 'jozo' => 1,
            ]);
        }
        foreach ([$student, $other] as $s) {
            StudentMemorization::create([
                'student_id' => $s->id,
                'from_verse_id' => $verses[4]->id,
                'to_verse_id' => $verses[4]->id,
            ]);
        }
        $this->getJson('/api/student-memorization/chunks')
            ->assertJsonPath('0.memorized', false)
            ->assertJsonPath('2.memorized', true);

        // المكرر والمفتاح الذي لا يقابل آيات لا يضيفان صفوفًا.
        $this->postJson('/api/student-memorization/update', [
            'qrtrs' => ['1-1-1-1', '2-1-1-1', '2-1-1-1', '9-9-9-9'],
        ])->assertOk();

        $this->assertSame(
            [[$verses[0]->id, $verses[1]->id], [$verses[2]->id, $verses[3]->id]],
            StudentMemorization::where('student_id', $student->id)->orderBy('from_verse_id')->get()
                ->map(fn ($m) => [$m->from_verse_id, $m->to_verse_id])->all()
        );
        $this->assertSame(1, StudentMemorization::where('student_id', $other->id)->count());
        $this->getJson('/api/student-memorization/chunks')
            ->assertJsonPath('0.memorized', true)
            ->assertJsonPath('2.memorized', false);
    }

    public function test_chunk_is_memorized_only_when_ranges_cover_all_of_it(): void
    {
        $user = User::factory()->create();
        $student = Student::create(['user_id' => $user->id]);
        Sanctum::actingAs($user);

        $ids = [];
        foreach ([1, 1, 1, 1, 2, 2, 3, 3] as $i => $qrtr) {
            $ids[] = QuranVerse::create([
                'sora' => 1, 'ayah' => $i + 1, 'text' => "v$i",
                'page' => 1, 'hizb' => 1, 'qrtr' => $qrtr, 'jozo' => 1,
            ])->id;
        }
        // الربع 1 من مقطعين متجاورين (أحدهما معكوس)، والثاني داخل مقطع أوسع، والثالث ناقص.
        foreach ([[1, 0], [2, 6], [3, 3]] as [$from, $to]) {
            StudentMemorization::create([
                'student_id' => $student->id,
                'from_verse_id' => $ids[$from],
                'to_verse_id' => $ids[$to],
            ]);
        }

        $chunks = $this->getJson('/api/student-memorization/chunks')->assertOk()->json();
        $this->assertSame([true, true, false], array_column($chunks, 'memorized'));
    }

    public function test_update_requires_a_selection_and_keeps_existing(): void
    {
        $user = User::factory()->create();
        $student = Student::create(['user_id' => $user->id]);
        Sanctum::actingAs($user);
        $verse = QuranVerse::create([
            'sora' => 1, 'ayah' => 1, 'text' => 'v', 'page' => 1, 'hizb' => 1, 'qrtr' => 1, 'jozo' => 1,
        ]);
        StudentMemorization::create([
            'student_id' => $student->id,
            'from_verse_id' => $verse->id,
            'to_verse_id' => $verse->id,
        ]);

        $this->postJson('/api/student-memorization/update', ['qrtrs' => []])->assertStatus(422);
        $this->assertSame(1, $student->memorizedParts()->count());
    }
}
