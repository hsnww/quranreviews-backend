<?php

namespace Tests\Feature;

use App\Enums\AzkarCategory;
use App\Filament\Resources\ZikrResource\Pages\ManageAzkar;
use App\Models\User;
use App\Models\Zikr;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AzkarTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): void
    {
        $this->actingAs(User::factory()->create(['email' => 'hsnwww@gmail.com']));
    }

    public function test_public_api_returns_book_azkar_in_order(): void
    {
        $data = $this->getJson('/api/azkar')->assertOk()->json('data');

        $byCategory = collect($data)->groupBy('category');
        $this->assertSame(
            ['morning' => 23, 'evening' => 21, 'prayer' => 9, 'sleep' => 15],
            $byCategory->map->count()->only(['morning', 'evening', 'prayer', 'sleep'])->all(),
        );
        $this->assertStringContainsString('الْحَيُّ الْقَيُّومُ', $byCategory['morning'][0]['text']);
        $this->assertStringStartsWith('أَمْسَيْنَا', $byCategory['evening'][2]['text']);
        $this->assertSame(['fajr', 'maghrib'], $byCategory['prayer'][7]['prayers']);
        $this->assertNull($byCategory['prayer'][0]['prayers']);
        $this->assertArrayNotHasKey('is_active', $data[0]);
    }

    public function test_admin_edits_disables_and_deletes(): void
    {
        $this->admin();
        [$edited, $disabled, $deleted] = Zikr::where('category', 'morning')->orderBy('sort_order')->take(3)->get();

        Livewire::test(ManageAzkar::class)
            ->assertCanSeeTableRecords([$edited, $disabled, $deleted])
            ->callTableAction('edit', $edited, ['text' => 'نص مصحّح', 'count' => 5])
            ->assertHasNoTableActionErrors()
            ->call('updateTableColumnState', 'is_active', (string) $disabled->id, false)
            ->callTableAction('delete', $deleted);

        $data = collect($this->getJson('/api/azkar')->json('data'))->keyBy('id');
        $this->assertSame('نص مصحّح', $data[$edited->id]['text']);
        $this->assertSame(5, $data[$edited->id]['count']);
        $this->assertFalse($data->has($disabled->id));
        $this->assertFalse($data->has($deleted->id));
        $this->assertModelExists($disabled);
    }

    public function test_admin_adds_zikr_at_end_of_its_category(): void
    {
        $this->admin();

        Livewire::test(ManageAzkar::class)
            ->set('activeTab', 'prayer')
            ->callAction('create', [
                'category' => 'prayer',
                'text' => 'ذكر جديد',
                'count' => 3,
                'prayers' => ['isha', 'fajr'],
                'is_active' => true,
            ])
            ->assertHasNoActionErrors();

        $last = collect($this->getJson('/api/azkar')->json('data'))->where('category', 'prayer')->last();
        $this->assertSame('ذكر جديد', $last['text']);
        $this->assertSame(['fajr', 'isha'], $last['prayers']);
    }

    public function test_reordering_changes_api_order(): void
    {
        $this->admin();
        $ids = Zikr::where('category', 'sleep')->orderBy('sort_order')->pluck('id')->reverse()->values();

        Livewire::test(ManageAzkar::class)
            ->set('activeTab', 'sleep')
            ->call('reorderTable', $ids->map(fn ($id) => (string) $id)->all());

        $this->assertSame(
            $ids->all(),
            collect($this->getJson('/api/azkar')->json('data'))->where('category', 'sleep')->pluck('id')->all(),
        );
    }

    public function test_prayers_are_dropped_when_they_do_not_apply(): void
    {
        $all = ['fajr', 'dhuhr', 'asr', 'maghrib', 'isha'];
        $everyPrayer = Zikr::create(['category' => AzkarCategory::Prayer, 'text' => 'أ', 'prayers' => $all]);
        $morning = Zikr::create(['category' => AzkarCategory::Morning, 'text' => 'ب', 'prayers' => ['fajr']]);

        $this->assertNull($everyPrayer->fresh()->prayers);
        $this->assertNull($morning->fresh()->prayers);
    }

    public function test_non_admin_cannot_open_resource(): void
    {
        $this->actingAs(User::factory()->create());
        $this->get('/admin/azkar')->assertForbidden();
    }
}
