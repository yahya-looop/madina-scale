<?php

namespace App\Http\Controllers;

use App\Models\CmsPage;
use Illuminate\Http\JsonResponse;

/**
 * Read-only catalogue of the real Nuxt storefront routes and editable CMS pages.
 * Static commerce routes are deliberately identified as code/ERP-managed rather
 * than being presented as editable CMS records.
 */
class CmsWebsiteInventoryController extends Controller
{
    public function index(): JsonResponse
    {
        $staticPages = [
            ['key' => 'home', 'title' => 'Homepage', 'path' => '/', 'group' => 'core', 'type' => 'homepage', 'source' => 'hybrid', 'manager' => 'Homepage Builder', 'manage_url' => '/backend/website/homepage', 'description' => 'Hero content, live catalogue, categories, promotions and homepage sections.'],
            ['key' => 'products', 'title' => 'Product Catalogue', 'path' => '/products', 'group' => 'commerce', 'type' => 'catalogue', 'source' => 'erp', 'manager' => 'Product Management', 'manage_url' => '/backend/products', 'description' => 'Products and categories are supplied by the ERP catalogue.'],
            ['key' => 'product-detail', 'title' => 'Product Details', 'path' => '/products/{slug}', 'group' => 'commerce', 'type' => 'dynamic', 'source' => 'erp', 'manager' => 'Product Management', 'manage_url' => '/backend/products', 'description' => 'Dynamic product detail template backed by product records.'],
            ['key' => 'special-offers', 'title' => 'Special Offers', 'path' => '/pages/special-offers', 'group' => 'marketing', 'type' => 'campaign', 'source' => 'hybrid', 'manager' => 'Pricing & Promotions', 'manage_url' => '/backend/pricing', 'description' => 'Promotional content and offers managed by pricing modules.'],
            ['key' => 'flash-sales', 'title' => 'Flash Sales', 'path' => '/flash-sales', 'group' => 'marketing', 'type' => 'campaign', 'source' => 'erp', 'manager' => 'Flash Sales', 'manage_url' => '/backend/pricing-promotions/flash-sales', 'description' => 'Live flash sale campaigns and product items.'],
            ['key' => 'warranty', 'title' => 'Warranty', 'path' => '/pages/warranty', 'group' => 'support', 'type' => 'information', 'source' => 'static', 'manager' => 'Storefront page source', 'manage_url' => null, 'description' => 'Existing storefront information page; currently code-managed.'],
            ['key' => 'contact', 'title' => 'Contact', 'path' => '/pages/contact', 'group' => 'support', 'type' => 'contact', 'source' => 'static', 'manager' => 'Storefront page source', 'manage_url' => null, 'description' => 'Contact page route and support form experience.'],
            ['key' => 'contact-root', 'title' => 'Contact (legacy route)', 'path' => '/contact', 'group' => 'support', 'type' => 'contact', 'source' => 'static', 'manager' => 'Storefront page source', 'manage_url' => null, 'description' => 'Separate existing contact route retained for compatibility.'],
            ['key' => 'corporate-rfq', 'title' => 'Corporate RFQ', 'path' => '/corporate-rfq', 'group' => 'business', 'type' => 'form', 'source' => 'workflow', 'manager' => 'B2B & Wholesale', 'manage_url' => '/backend/b2b', 'description' => 'Corporate quotation request workflow.'],
            ['key' => 'track-order', 'title' => 'Track Order', 'path' => '/track-order', 'group' => 'support', 'type' => 'utility', 'source' => 'workflow', 'manager' => 'Order Management', 'manage_url' => '/backend/orders', 'description' => 'Customer order tracking workflow.'],
            ['key' => 'cart', 'title' => 'Shopping Cart', 'path' => '/cart', 'group' => 'commerce', 'type' => 'utility', 'source' => 'storefront', 'manager' => 'Storefront workflow', 'manage_url' => null, 'description' => 'Session-backed cart experience.'],
            ['key' => 'checkout', 'title' => 'Checkout', 'path' => '/checkout', 'group' => 'commerce', 'type' => 'utility', 'source' => 'storefront', 'manager' => 'Storefront workflow', 'manage_url' => null, 'description' => 'Customer checkout and order placement.'],
            ['key' => 'order-success', 'title' => 'Order Confirmation', 'path' => '/order-success', 'group' => 'commerce', 'type' => 'utility', 'source' => 'storefront', 'manager' => 'Storefront workflow', 'manage_url' => null, 'description' => 'Order confirmation screen after successful checkout.'],
            ['key' => 'login', 'title' => 'Customer Login', 'path' => '/login', 'group' => 'account', 'type' => 'account', 'source' => 'storefront', 'manager' => 'Customer authentication', 'manage_url' => null, 'description' => 'Customer sign-in experience.'],
            ['key' => 'register', 'title' => 'Customer Registration', 'path' => '/register', 'group' => 'account', 'type' => 'account', 'source' => 'storefront', 'manager' => 'Customer authentication', 'manage_url' => null, 'description' => 'Customer registration experience.'],
            ['key' => 'account', 'title' => 'Customer Account', 'path' => '/account', 'group' => 'account', 'type' => 'account', 'source' => 'storefront', 'manager' => 'Customer account', 'manage_url' => null, 'description' => 'Authenticated customer account area.'],
            ['key' => 'about', 'title' => 'About MADINA', 'path' => '/pages/about', 'group' => 'company', 'type' => 'information', 'source' => 'static', 'manager' => 'Storefront page source', 'manage_url' => null, 'description' => 'Existing company information page; currently code-managed.'],
            ['key' => 'our-history', 'title' => 'Our History', 'path' => '/pages/our-history', 'group' => 'company', 'type' => 'information', 'source' => 'static', 'manager' => 'Storefront page source', 'manage_url' => null, 'description' => 'Existing company history page; currently code-managed.'],
            ['key' => 'career', 'title' => 'Career', 'path' => '/pages/career', 'group' => 'company', 'type' => 'cms-capable', 'source' => 'cms-route', 'manager' => 'Content Pages', 'manage_url' => '/backend/content/pages', 'description' => 'CMS route exists; an actual CMS record is listed separately below when present.'],
            ['key' => 'faqs', 'title' => 'FAQs', 'path' => '/pages/faqs', 'group' => 'support', 'type' => 'information', 'source' => 'static', 'manager' => 'Storefront page source', 'manage_url' => null, 'description' => 'Existing FAQ page; currently code-managed.'],
            ['key' => 'privacy-policy', 'title' => 'Privacy Policy', 'path' => '/pages/privacy-policy', 'group' => 'legal', 'type' => 'policy', 'source' => 'static', 'manager' => 'Storefront page source', 'manage_url' => null, 'description' => 'Existing policy page; currently code-managed.'],
            ['key' => 'terms', 'title' => 'Terms & Conditions', 'path' => '/pages/terms-and-conditions', 'group' => 'legal', 'type' => 'policy', 'source' => 'static', 'manager' => 'Storefront page source', 'manage_url' => null, 'description' => 'Existing terms page; currently code-managed.'],
            ['key' => 'returns', 'title' => 'Return & Refund Policy', 'path' => '/pages/return-refund-policy', 'group' => 'legal', 'type' => 'policy', 'source' => 'static', 'manager' => 'Storefront page source', 'manage_url' => null, 'description' => 'Existing return and refund policy; currently code-managed.'],
            ['key' => 'shipping-policy', 'title' => 'Shipping & Delivery Policy', 'path' => '/pages/shipping-delivery-policy', 'group' => 'legal', 'type' => 'policy', 'source' => 'static', 'manager' => 'Storefront page source', 'manage_url' => null, 'description' => 'Existing shipping policy; currently code-managed.'],
            ['key' => 'wholesale', 'title' => 'Wholesale Purchase', 'path' => '/pages/wholesale-purchase', 'group' => 'business', 'type' => 'information', 'source' => 'static', 'manager' => 'Storefront page source', 'manage_url' => null, 'description' => 'Existing wholesale information page; currently code-managed.'],
            ['key' => 'dealer', 'title' => 'Dealer Partnership', 'path' => '/pages/dealer-partnership', 'group' => 'business', 'type' => 'information', 'source' => 'static', 'manager' => 'Storefront page source', 'manage_url' => null, 'description' => 'Existing dealer partnership page; currently code-managed.'],
            ['key' => 'dynamic-cms', 'title' => 'Custom CMS Pages', 'path' => '/{slug}', 'group' => 'content', 'type' => 'dynamic', 'source' => 'cms', 'manager' => 'Content Pages', 'manage_url' => '/backend/content/pages', 'description' => 'Published CMS pages can render through the dynamic CMS route.'],
        ];

        $cmsPages = CmsPage::query()->latest('updated_at')->get([
            'id', 'title', 'slug', 'status', 'published_at', 'updated_at', 'meta_title',
        ])->map(fn (CmsPage $page): array => [
            'key' => 'cms-'.$page->id,
            'id' => $page->id,
            'title' => $page->title,
            'path' => in_array(strtolower($page->slug), ['products', 'cart', 'checkout', 'account', 'shop', 'pages', 'order-success', 'flash-sales', 'login', 'logout', 'register', 'customer', 'dashboard', 'content', 'seo', 'marketing', 'analytics', 'reports', 'product-categories', 'brands', 'units', 'attributes', 'sales-crm', 'b2b', 'pricing', 'customers', 'orders', 'sales-returns', 'shipping-delivery', 'warranty-service', 'payments', 'procurement', 'finance', 'inventory', 'locations', 'developer', 'settings', 'users'], true) ? '/pages/'.$page->slug : '/'.$page->slug,
            'group' => 'content',
            'type' => 'cms-page',
            'source' => 'cms',
            'status' => $page->status,
            'published_at' => $page->published_at?->toISOString(),
            'updated_at' => $page->updated_at?->toISOString(),
            'seo_ready' => filled($page->meta_title),
            'manager' => 'Content Pages',
            'manage_url' => '/backend/content/pages',
            'preview_url' => in_array(strtolower($page->slug), ['products', 'cart', 'checkout', 'account', 'shop', 'pages', 'order-success', 'flash-sales', 'login', 'logout', 'register', 'customer', 'dashboard', 'content', 'seo', 'marketing', 'analytics', 'reports', 'product-categories', 'brands', 'units', 'attributes', 'sales-crm', 'b2b', 'pricing', 'customers', 'orders', 'sales-returns', 'shipping-delivery', 'warranty-service', 'payments', 'procurement', 'finance', 'inventory', 'locations', 'developer', 'settings', 'users'], true) ? '/pages/'.$page->slug : '/'.$page->slug,
            'description' => 'Editable CMS record with page content, SEO fields and revision history.',
        ])->values();

        return response()->json([
            'data' => [
                'static_pages' => $staticPages,
                'cms_pages' => $cmsPages,
                'summary' => [
                    'storefront_routes' => count($staticPages),
                    'cms_pages' => $cmsPages->count(),
                    'cms_published' => $cmsPages->where('status', 'published')->count(),
                    'cms_drafts' => $cmsPages->where('status', 'draft')->count(),
                    'code_managed' => collect($staticPages)->where('source', 'static')->count(),
                ],
            ],
        ])->header('Cache-Control', 'no-store');
    }
}
