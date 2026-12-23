<?php

namespace Tests\Feature;

use App\Models\CmsPage;
use App\Models\Module;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class SeoManagementDashboardTest extends TestCase
{
    use RefreshDatabase;

    private function seoUser(): User
    {
        $user = User::factory()->create();
        $module = Module::firstOrCreate(['slug' => 'seo'], [
            'name' => 'SEO', 'description' => 'SEO management.', 'sort_order' => 140,
            'is_system' => true, 'is_active' => true,
        ]);
        $permission = Permission::firstOrCreate(['slug' => 'system.seo.view'], [
            'module_id' => $module->id, 'name' => 'View SEO', 'description' => 'View SEO dashboard.',
        ]);
        $role = Role::create([
            'name' => 'SEO Test Role', 'slug' => 'seo-test-'.Str::lower(Str::random(10)),
            'description' => null, 'is_system' => false, 'is_active' => true,
        ]);
        $role->permissions()->attach($permission->id);
        $user->roles()->attach($role->id);

        return $user;
    }

    public function test_seo_dashboard_returns_live_metadata_audit_counts_and_pages(): void
    {
        CmsPage::create([
            'title' => 'Complete page', 'slug' => 'complete-page', 'status' => 'published',
            'published_at' => now()->subDay(), 'meta_title' => 'Complete title',
            'meta_description' => 'Complete description.', 'robots_index' => true, 'robots_follow' => true,
        ]);
        CmsPage::create([
            'title' => 'Incomplete page', 'slug' => 'incomplete-page', 'status' => 'published',
            'published_at' => now()->subDay(), 'meta_title' => null,
            'meta_description' => null, 'robots_index' => false, 'robots_follow' => false,
        ]);
        CmsPage::create([
            'title' => 'Draft page', 'slug' => 'draft-page', 'status' => 'draft',
            'robots_index' => true, 'robots_follow' => true,
        ]);

        $this->actingAs($this->seoUser())
            ->getJson('/api/v1/backend/seo/overview')
            ->assertOk()
            ->assertJsonPath('stats.total_pages', 3)
            ->assertJsonPath('stats.published_pages', 2)
            ->assertJsonPath('stats.indexable_pages', 1)
            ->assertJsonPath('stats.noindex_pages', 1)
            ->assertJsonPath('stats.missing_titles', 1)
            ->assertJsonPath('stats.missing_descriptions', 1)
            ->assertJsonCount(3, 'pages.data');
    }

    public function test_seo_dashboard_requires_the_seo_view_permission(): void
    {
        $this->actingAs(User::factory()->create())
            ->getJson('/api/v1/backend/seo/overview')
            ->assertForbidden();
    }
}
