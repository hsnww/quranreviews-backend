<?php

namespace Tests\Feature;

use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** فحص سريع: صفحات القائمة والإنشاء لكل موارد لوحة الإدارة تُعرض دون أخطاء. */
class FilamentAdminPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_resource_pages_render(): void
    {
        $admin = User::factory()->create(['email' => 'hsnwww@gmail.com']);
        $this->actingAs($admin);

        $this->get('/admin')->assertOk();

        $resources = Filament::getPanel('admin')->getResources();
        $this->assertNotEmpty($resources);

        foreach ($resources as $resource) {
            foreach (['index', 'create'] as $page) {
                if (! $resource::hasPage($page)) {
                    continue;
                }
                $this->get($resource::getUrl($page))
                    ->assertOk();
            }
        }
    }

    public function test_non_admin_cannot_open_panel(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/admin')->assertForbidden();
    }
}
