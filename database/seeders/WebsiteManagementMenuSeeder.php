<?php

namespace Database\Seeders;

use App\Models\MenuItem;
use App\Models\Module;
use Illuminate\Database\Seeder;

/**
 * Synchronizes the Website Management system menu without changing other
 * sidebar groups or user-defined menu configuration.
 */
class WebsiteManagementMenuSeeder extends Seeder
{
    public function run(): void
    {
        $moduleId = Module::query()->where('slug', 'content')->value('id');

        $parent = MenuItem::query()->firstOrNew(['key' => 'content']);
        $parent->forceFill([
            'key' => 'content',
            'label' => 'Website Management',
            'route' => null,
            'icon' => 'layout-grid',
            'permission' => 'system.content.view',
            'module_id' => $moduleId,
            'parent_id' => null,
            'sort_order' => 150,
            'is_visible' => true,
            'developer_only' => false,
            'is_system' => true,
        ])->save();

        $children = [
            ['label' => 'Website Overview', 'route' => '/backend/website', 'icon' => 'home-2', 'permission' => 'system.content.view'],
            ['label' => 'Homepage Builder', 'route' => '/backend/website/homepage', 'icon' => 'box-model', 'permission' => 'system.content.view'],
            ['label' => 'All Website Pages', 'route' => '/backend/website/pages', 'icon' => 'file-text', 'permission' => 'system.content.view'],
            ['label' => 'Website Settings', 'route' => '/backend/website/settings', 'icon' => 'settings-2', 'permission' => 'system.content.view'],
            ['label' => 'Design System', 'route' => '/backend/website/design-system', 'icon' => 'adjustments-horizontal', 'permission' => 'system.content.view'],
            ['label' => 'Content Pages', 'route' => '/backend/content/pages', 'icon' => 'file-pencil', 'permission' => 'system.content.view'],
            ['label' => 'Media Library', 'route' => '/backend/content/media', 'icon' => 'photo-plus', 'permission' => 'system.content.view'],
            ['label' => 'Banner Management', 'route' => '/backend/content/banners', 'icon' => 'photo-off', 'permission' => 'system.content.view'],
            ['label' => 'Reusable Sections', 'route' => '/backend/content/sections', 'icon' => 'stack-2', 'permission' => 'system.content.view'],
            ['label' => 'SEO Management', 'route' => '/backend/seo', 'icon' => 'scan-eye', 'permission' => 'system.seo.view'],
        ];

        $keepKeys = [];

        foreach ($children as $index => $definition) {
            $slug = strtolower(str_replace([' ', '&'], ['-', 'and'], $definition['label']));
            $key = 'content.content.'.$slug;
            $keepKeys[] = $key;

            MenuItem::query()->updateOrCreate(
                ['key' => $key],
                [
                    ...$definition,
                    'key' => $key,
                    'module_id' => $moduleId,
                    'parent_id' => $parent->id,
                    'sort_order' => ($index + 1) * 10,
                    'is_visible' => true,
                    'developer_only' => false,
                    'is_system' => true,
                ],
            );
        }

        // Remove legacy duplicate SEO entries created by MenuRegistrySeeder.
        // The WebsiteManagementMenuSeeder is the single source of truth for this child.
        $parent->children()
            ->where('route', '/backend/seo')
            ->where('key', '!=', 'content.content.seo-management')
            ->delete();

        // Remove obsolete children from this system group only.
        $parent->children()->whereNotIn('key', $keepKeys)->delete();
    }
}
