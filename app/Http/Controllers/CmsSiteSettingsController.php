<?php

namespace App\Http\Controllers;

use App\Models\CmsBanner;
use App\Models\CmsContentSection;
use App\Models\CmsMedia;
use App\Models\CmsPage;
use App\Models\CmsSiteSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CmsSiteSettingsController extends Controller
{
    public static function defaults(): array
    {
        return [
            'general' => [
                'site_name' => 'MADINA Scale',
                'tagline' => 'Weighing solutions for every business',
                'logo_url' => '/brand-mark.png',
                'favicon_url' => '/favicon.ico',
                'support_phone' => '',
                'support_email' => '',
            ],
            'announcement' => [
                'enabled' => false,
                'text' => '',
                'link_label' => '',
                'link_url' => '',
            ],
            'header' => [
                'navigation' => [
                    ['label' => 'Home', 'url' => '/', 'enabled' => true],
                    ['label' => 'Products', 'url' => '/products', 'enabled' => true],
                    ['label' => 'Special Offers', 'url' => '/pages/special-offers', 'enabled' => true],
                    ['label' => 'Flash Sales', 'url' => '/flash-sales', 'enabled' => true],
                    ['label' => 'Warranty', 'url' => '/pages/warranty', 'enabled' => true],
                    ['label' => 'Contact', 'url' => '/pages/contact', 'enabled' => true],
                ],
            ],
            'homepage' => [
                'hero_image_url' => '',
                'hero_title' => 'Digital Weighing Scales for Every Business',
                'hero_description' => 'Explore weighing solutions for shops, businesses and professional use from the MADINA catalogue.',
                'primary_cta_label' => 'Shop Now',
                'primary_cta_url' => '/products',
                'secondary_cta_label' => 'Explore catalogue',
                'secondary_cta_url' => '/products',
                'show_trust_highlights' => true,
            ],
            'footer' => [
                'description' => 'Your catalogue for weighing solutions and related equipment.',
                'copyright_text' => 'Weighing solutions for business and everyday use.',
                'groups' => [
                    ['title' => 'Shop', 'links' => [['label' => 'All Products', 'url' => '/products'], ['label' => 'Special Offers', 'url' => '/pages/special-offers'], ['label' => 'Flash Sales', 'url' => '/flash-sales'], ['label' => 'Shopping Cart', 'url' => '/cart']]],
                    ['title' => 'Customer Support', 'links' => [['label' => 'Track Order', 'url' => '/track-order'], ['label' => 'Warranty & After-Sales', 'url' => '/pages/warranty'], ['label' => 'Contact Us', 'url' => '/pages/contact'], ['label' => 'FAQs', 'url' => '/pages/faqs']]],
                    ['title' => 'Company', 'links' => [['label' => 'About MADINA', 'url' => '/pages/about'], ['label' => 'Our History', 'url' => '/pages/our-history'], ['label' => 'Career', 'url' => '/pages/career']]],
                    ['title' => 'Policies', 'links' => [['label' => 'Terms & Conditions', 'url' => '/pages/terms-and-conditions'], ['label' => 'Privacy Policy', 'url' => '/pages/privacy-policy'], ['label' => 'Return & Refund Policy', 'url' => '/pages/return-refund-policy']]],
                ],
            ],
        ];
    }

    private function currentSettings(): array
    {
        $record = CmsSiteSetting::query()->firstOrCreate(
            ['key' => 'global'],
            ['settings' => self::defaults()]
        );

        return array_replace_recursive(self::defaults(), $record->settings ?? []);
    }

    public function overview(): JsonResponse
    {
        return response()->json([
            'data' => [
                'pages' => [
                    'total' => CmsPage::query()->count(),
                    'published' => CmsPage::query()->where('status', 'published')->count(),
                    'draft' => CmsPage::query()->where('status', 'draft')->count(),
                    'scheduled' => CmsPage::query()->where('status', 'scheduled')->count(),
                ],
                'banners' => [
                    'total' => CmsBanner::query()->count(),
                    'active' => CmsBanner::query()->where('status', 'active')->count(),
                ],
                'media' => CmsMedia::query()->count(),
                'sections' => CmsContentSection::query()->count(),
                'updated_at' => CmsSiteSetting::query()->where('key', 'global')->value('updated_at'),
            ],
        ])->header('Cache-Control', 'no-store');
    }

    public function show(): JsonResponse
    {
        return response()->json(['data' => $this->currentSettings()])
            ->header('Cache-Control', 'no-store');
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'settings' => ['required', 'array'],
            'settings.general' => ['sometimes', 'array'],
            'settings.general.site_name' => ['sometimes', 'string', 'max:120'],
            'settings.general.tagline' => ['sometimes', 'nullable', 'string', 'max:240'],
            'settings.general.logo_url' => ['sometimes', 'nullable', 'string', 'max:2048'],
            'settings.general.favicon_url' => ['sometimes', 'nullable', 'string', 'max:2048'],
            'settings.general.support_phone' => ['sometimes', 'nullable', 'string', 'max:40'],
            'settings.general.support_email' => ['sometimes', 'nullable', 'email', 'max:180'],
            'settings.announcement' => ['sometimes', 'array'],
            'settings.announcement.enabled' => ['sometimes', 'boolean'],
            'settings.announcement.text' => ['sometimes', 'nullable', 'string', 'max:240'],
            'settings.announcement.link_label' => ['sometimes', 'nullable', 'string', 'max:80'],
            'settings.announcement.link_url' => ['sometimes', 'nullable', 'string', 'max:2048'],
            'settings.header' => ['sometimes', 'array'],
            'settings.header.navigation' => ['sometimes', 'array', 'max:15'],
            'settings.header.navigation.*.label' => ['required', 'string', 'max:80'],
            'settings.header.navigation.*.url' => ['required', 'string', 'max:2048'],
            'settings.header.navigation.*.enabled' => ['required', 'boolean'],
            'settings.homepage' => ['sometimes', 'array'],
            'settings.homepage.hero_image_url' => ['sometimes', 'nullable', 'string', 'max:2048'],
            'settings.homepage.hero_title' => ['sometimes', 'string', 'max:180'],
            'settings.homepage.hero_description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'settings.homepage.primary_cta_label' => ['sometimes', 'nullable', 'string', 'max:60'],
            'settings.homepage.primary_cta_url' => ['sometimes', 'nullable', 'string', 'max:2048'],
            'settings.homepage.secondary_cta_label' => ['sometimes', 'nullable', 'string', 'max:60'],
            'settings.homepage.secondary_cta_url' => ['sometimes', 'nullable', 'string', 'max:2048'],
            'settings.homepage.show_trust_highlights' => ['sometimes', 'boolean'],
            'settings.footer' => ['sometimes', 'array'],
            'settings.footer.description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'settings.footer.copyright_text' => ['sometimes', 'nullable', 'string', 'max:240'],
            'settings.footer.groups' => ['sometimes', 'array', 'max:6'],
            'settings.footer.groups.*.title' => ['required', 'string', 'max:80'],
            'settings.footer.groups.*.links' => ['required', 'array', 'max:12'],
            'settings.footer.groups.*.links.*.label' => ['required', 'string', 'max:80'],
            'settings.footer.groups.*.links.*.url' => ['required', 'string', 'max:2048'],
        ]);

        $existing = $this->currentSettings();
        $next = $existing;
        foreach ($validated['settings'] as $section => $values) {
            $next[$section] = array_merge($next[$section] ?? [], $values);
        }
        $record = CmsSiteSetting::query()->where('key', 'global')->firstOrFail();
        $record->update(['settings' => $next, 'updated_by' => $request->user()->id]);

        return response()->json(['data' => $next, 'message' => 'Website settings saved.']);
    }

    public function publicSettings(): JsonResponse
    {
        $settings = $this->currentSettings();

        return response()->json(['data' => [
            'general' => $settings['general'],
            'announcement' => $settings['announcement'],
            'header' => $settings['header'],
            'homepage' => $settings['homepage'],
            'footer' => $settings['footer'],
        ]])->header('Cache-Control', 'public, max-age=60, stale-while-revalidate=120');
    }
}
