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
                'show_flash_sales' => true,
                'show_featured_products' => true,
                'flash_sales_title' => 'Flash Sale',
                'featured_products_title' => 'Our Featured Products',
                'featured_products_description' => 'Top selling products from Madina Scale',
                'featured_products_limit' => 5,
                'trust_highlights' => [
                    ['title' => 'Free Delivery', 'subtitle' => 'On Advance Payment', 'icon' => 'truck'],
                    ['title' => 'Secure Payment', 'subtitle' => 'SSL Encrypted', 'icon' => 'credit-card'],
                    ['title' => '7 Days Return', 'subtitle' => 'Easy Return Policy', 'icon' => 'refresh-ccw'],
                    ['title' => '24/7 Support', 'subtitle' => 'Always Here', 'icon' => 'headset'],
                ],
                'commitment_title' => 'Our Commitment',
                'commitment_description' => 'Quality products, reliable service and customer satisfaction.',
                'commitment_link_label' => 'Learn More',
                'commitment_link_url' => '/pages/about',
                'why_title' => 'Why Choose Madina Scale?',
                'why_points' => ['Premium Quality Products', 'Competitive Pricing', 'Professional Support'],
                'support_title' => 'Need Help?',
                'support_description' => 'Our support team is ready to assist you 24/7.',
                'support_cta_label' => 'Contact Us',
                'support_cta_url' => '/pages/contact',
            ],
            'design' => [
                'typography' => [
                    'body_font' => 'Inter',
                    'heading_font' => 'Inter',
                    'base_size' => 16,
                    'heading_scale' => 1.0,
                    'line_height' => 1.6,
                    'body_weight' => 400,
                    'heading_weight' => 800,
                    'letter_spacing' => 0,
                ],
                'colors' => [
                    'primary' => '#087a32',
                    'primary_hover' => '#056329',
                    'text' => '#101828',
                    'muted' => '#667085',
                    'background' => '#ffffff',
                    'surface' => '#f8faf9',
                    'border' => '#e4e7ec',
                ],
                'layout' => [
                    'container_width' => 1440,
                    'page_gutter' => 32,
                    'section_spacing' => 44,
                    'grid_gap' => 18,
                ],
                'shape' => [
                    'card_radius' => 16,
                    'button_radius' => 999,
                    'control_radius' => 10,
                ],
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
                    'archived' => CmsPage::query()->where('status', 'archived')->count(),
                ],
                'banners' => [
                    'total' => CmsBanner::query()->count(),
                    'active' => CmsBanner::query()->where('status', 'active')->count(),
                    'scheduled' => CmsBanner::query()->where('status', 'scheduled')->count(),
                    'draft' => CmsBanner::query()->where('status', 'draft')->count(),
                ],
                'media' => CmsMedia::query()->count(),
                'sections' => [
                    'total' => CmsContentSection::query()->count(),
                    'active' => CmsContentSection::query()->where('is_active', true)->count(),
                ],
                'recent_pages' => CmsPage::query()
                    ->latest('updated_at')
                    ->limit(5)
                    ->get(['id', 'title', 'slug', 'status', 'updated_at'])
                    ->map(fn (CmsPage $page): array => [
                        'id' => $page->id,
                        'title' => $page->title,
                        'slug' => $page->slug,
                        'status' => $page->status,
                        'updated_at' => $page->updated_at?->toISOString(),
                    ]),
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
            'settings.homepage.show_flash_sales' => ['sometimes', 'boolean'],
            'settings.homepage.show_featured_products' => ['sometimes', 'boolean'],
            'settings.homepage.flash_sales_title' => ['sometimes', 'string', 'max:100'],
            'settings.homepage.featured_products_title' => ['sometimes', 'string', 'max:120'],
            'settings.homepage.featured_products_description' => ['sometimes', 'nullable', 'string', 'max:240'],
            'settings.homepage.featured_products_limit' => ['sometimes', 'integer', 'min:3', 'max:12'],
            'settings.homepage.trust_highlights' => ['sometimes', 'array', 'max:4'],
            'settings.homepage.trust_highlights.*.title' => ['required', 'string', 'max:80'],
            'settings.homepage.trust_highlights.*.subtitle' => ['nullable', 'string', 'max:120'],
            'settings.homepage.trust_highlights.*.icon' => ['nullable', Rule::in(['truck', 'credit-card', 'refresh-ccw', 'headset', 'shield-check', 'check', 'history', 'handshake', 'scale', 'target', 'layers', 'package-search'])],
            'settings.homepage.commitment_title' => ['sometimes', 'string', 'max:100'],
            'settings.homepage.commitment_description' => ['sometimes', 'nullable', 'string', 'max:240'],
            'settings.homepage.commitment_link_label' => ['sometimes', 'nullable', 'string', 'max:60'],
            'settings.homepage.commitment_link_url' => ['sometimes', 'nullable', 'string', 'max:2048'],
            'settings.homepage.why_title' => ['sometimes', 'string', 'max:100'],
            'settings.homepage.why_points' => ['sometimes', 'array', 'max:6'],
            'settings.homepage.why_points.*' => ['required', 'string', 'max:120'],
            'settings.homepage.support_title' => ['sometimes', 'string', 'max:100'],
            'settings.homepage.support_description' => ['sometimes', 'nullable', 'string', 'max:240'],
            'settings.homepage.support_cta_label' => ['sometimes', 'nullable', 'string', 'max:60'],
            'settings.homepage.support_cta_url' => ['sometimes', 'nullable', 'string', 'max:2048'],
            'settings.design' => ['sometimes', 'array'],
            'settings.design.typography' => ['sometimes', 'array'],
            'settings.design.typography.body_font' => ['sometimes', 'string', 'in:Inter,Roboto,Arial,system-ui,Georgia,Poppins,Open Sans,Hind Siliguri'],
            'settings.design.typography.heading_font' => ['sometimes', 'string', 'in:Inter,Roboto,Arial,system-ui,Georgia,Poppins,Open Sans,Hind Siliguri'],
            'settings.design.typography.base_size' => ['sometimes', 'integer', 'min:13', 'max:20'],
            'settings.design.typography.heading_scale' => ['sometimes', 'numeric', 'min:0.85', 'max:1.25'],
            'settings.design.typography.line_height' => ['sometimes', 'numeric', 'min:1.3', 'max:2'],
            'settings.design.typography.body_weight' => ['sometimes', 'integer', 'in:300,400,500,600'],
            'settings.design.typography.heading_weight' => ['sometimes', 'integer', 'in:600,700,800,900'],
            'settings.design.typography.letter_spacing' => ['sometimes', 'numeric', 'min:-0.5', 'max:1'],
            'settings.design.colors' => ['sometimes', 'array'],
            'settings.design.colors.primary' => ['sometimes', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'settings.design.colors.primary_hover' => ['sometimes', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'settings.design.colors.text' => ['sometimes', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'settings.design.colors.muted' => ['sometimes', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'settings.design.colors.background' => ['sometimes', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'settings.design.colors.surface' => ['sometimes', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'settings.design.colors.border' => ['sometimes', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'settings.design.layout' => ['sometimes', 'array'],
            'settings.design.layout.container_width' => ['sometimes', 'integer', 'min:1080', 'max:1920'],
            'settings.design.layout.page_gutter' => ['sometimes', 'integer', 'min:12', 'max:64'],
            'settings.design.layout.section_spacing' => ['sometimes', 'integer', 'min:20', 'max:100'],
            'settings.design.layout.grid_gap' => ['sometimes', 'integer', 'min:8', 'max:40'],
            'settings.design.shape' => ['sometimes', 'array'],
            'settings.design.shape.card_radius' => ['sometimes', 'integer', 'min:0', 'max:32'],
            'settings.design.shape.button_radius' => ['sometimes', 'integer', 'min:0', 'max:999'],
            'settings.design.shape.control_radius' => ['sometimes', 'integer', 'min:0', 'max:24'],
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
            $next[$section] = $section === 'design'
                ? array_replace_recursive($next[$section] ?? [], $values)
                : array_merge($next[$section] ?? [], $values);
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
            'design' => $settings['design'],
        ]])->header('Cache-Control', 'no-store, max-age=0');
    }
}
