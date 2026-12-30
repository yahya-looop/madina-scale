<?php

namespace App\Console\Commands;

use App\Models\Role;
use App\Models\UserGuideArticle;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class SyncSystemUserGuides extends Command
{
    protected $signature = 'user-guides:sync {--dry-run : Preview without writing changes}';
    protected $description = 'Create and synchronize role-aware User Guide lessons for the current Madina Scale navigation.';

    /** @var array<int, array{0:string,1:string,2:string,3:string}> */
    private array $pages = [
            ['Dashboard', 'Workspace', '/backend/dashboard', 'system.dashboard'],
            ['Inbox', 'Workspace', '/backend/messaging', 'system.messaging'],
            ['Sales Orders', 'Sales', '/backend/orders', 'system.orders'],
            ['Sales Returns', 'Sales', '/backend/sales-returns', 'system.sales'],
            ['Products', 'Product Management', '/backend/products', 'system.products'],
            ['Categories', 'Product Management', '/backend/product-categories', 'system.products.categories'],
            ['Brands', 'Product Management', '/backend/brands', 'system.products.brands'],
            ['Units', 'Product Management', '/backend/units', 'system.products.units'],
            ['Attributes', 'Product Management', '/backend/attributes', 'system.products.attributes'],
            ['Stock Overview', 'Inventory', '/backend/inventory', 'system.inventory'],
            ['Low Stock', 'Inventory', '/backend/inventory/low-stock', 'system.inventory'],
            ['Stock Movements', 'Inventory', '/backend/inventory/movements', 'system.inventory'],
            ['Stock Operations', 'Inventory', '/backend/inventory/operations', 'system.inventory'],
            ['Reservations', 'Inventory', '/backend/inventory/reservations', 'system.inventory.reservations'],
            ['Customer List', 'Customers', '/backend/customers', 'system.customers'],
            ['Customer Groups', 'Customers', '/backend/customer-groups', 'system.customers'],
            ['Customer Segments', 'Customers', '/backend/customer-segments', 'system.customers'],
            ['Lead Management', 'Sales CRM', '/backend/sales-crm/leads', 'system.leads'],
            ['Order Journey Monitor', 'Sales CRM', '/backend/sales-crm/order-journey', 'system.orders'],
            ['Delivered Orders & Feedback', 'Sales CRM', '/backend/sales-crm/feedback', 'system.feedback'],
            ['Returns & Cancellations', 'Sales CRM', '/backend/sales-crm/returns-cancellations', 'system.sales'],
            ['Customer Support', 'Sales CRM', '/backend/sales-crm/support', 'system.support'],
            ['B2B & Wholesale', 'B2B & Wholesale', '/backend/b2b', 'system.b2b'],
            ['Pricing & Promotions', 'Pricing & Promotions', '/backend/pricing', 'system.pricing'],
            ['Finance Overview', 'Accounts & Finance', '/backend/finance', 'system.finance'],
            ['Transactions', 'Accounts & Finance', '/backend/finance/transactions', 'system.finance'],
            ['Chart of Accounts', 'Accounts & Finance', '/backend/finance/accounts', 'system.finance'],
            ['Journal Entries', 'Accounts & Finance', '/backend/finance/journals', 'system.finance'],
            ['Controlled Accounting', 'Accounts & Finance', '/backend/finance/controlled-accounting', 'system.finance'],
            ['Financial Statements & Periods', 'Accounts & Finance', '/backend/finance/statements', 'system.finance'],
            ['Sales Tax Overview', 'Sales Tax Rates', '/backend/sales-tax', 'system.sales_tax'],
            ['Tax Rates', 'Sales Tax Rates', '/backend/sales-tax/rates', 'system.sales_tax'],
            ['Tax Calculator', 'Sales Tax Rates', '/backend/sales-tax/calculator', 'system.sales_tax'],
            ['Tax Reports', 'Sales Tax Rates', '/backend/sales-tax/reports', 'system.sales_tax'],
            ['Procurement Overview', 'Procurement & Suppliers', '/backend/procurement', 'system.procurement'],
            ['Delivery Dashboard', 'Shipping & Delivery', '/backend/shipping-delivery', 'system.shipping'],
            ['Delivery Partners', 'Shipping & Delivery', '/backend/shipping-delivery/courier-providers', 'system.shipping'],
            ['Payments', 'Payments', '/backend/payments', 'system.payments'],
            ['Warranty & Service', 'Warranty & Service', '/backend/warranty-service', 'system.warranty'],
            ['Website Overview', 'Website Management', '/backend/website', 'system.website'],
            ['Homepage Builder', 'Website Management', '/backend/website/homepage', 'system.website'],
            ['All Website Pages', 'Website Management', '/backend/website/pages', 'system.website'],
            ['Website Settings', 'Website Management', '/backend/website/settings', 'system.website'],
            ['Design System', 'Website Management', '/backend/website/design-system', 'system.website'],
            ['Content Pages', 'Content & SEO', '/backend/content/pages', 'system.content'],
            ['Media Library', 'Content & SEO', '/backend/content/media', 'system.content'],
            ['Banner Management', 'Content & SEO', '/backend/content/banners', 'system.content'],
            ['Reusable Sections', 'Content & SEO', '/backend/content/sections', 'system.content'],
            ['SEO Management', 'Content & SEO', '/backend/seo', 'system.seo'],
            ['Marketing Overview', 'Marketing', '/backend/marketing', 'system.marketing'],
            ['Campaigns', 'Marketing', '/backend/marketing/campaigns', 'system.marketing'],
            ['Coupons & Offers', 'Marketing', '/backend/marketing/coupons', 'system.marketing'],
            ['Analytics Overview', 'Analytics & Reports', '/backend/analytics', 'system.analytics'],
            ['Sales Analytics', 'Analytics & Reports', '/backend/analytics/sales', 'system.analytics'],
            ['Website Analytics', 'Analytics & Reports', '/backend/analytics/website', 'system.analytics'],
            ['Marketing Analytics', 'Analytics & Reports', '/backend/analytics/marketing', 'system.analytics'],
            ['Reports', 'Analytics & Reports', '/backend/reports', 'system.reports'],
            ['Users', 'Team & Users', '/backend/users', 'system.users'],
            ['Role & Permissions', 'Settings', '/backend/settings/roles-permissions', 'system.roles'],
            ['System Settings', 'Settings', '/backend/settings/system', 'system.settings'],
            ['Locations', 'Settings', '/backend/locations', 'system.locations'],
            ['Activity Logs', 'Settings', '/backend/settings/activity-logs', 'system.activity_logs'],
            ['API & Providers', 'Developer', '/backend/developer/api-providers', 'system.api_providers'],
            ['Module Management', 'Developer', '/backend/developer/modules', 'system.modules'],
            ['User Guide Management', 'Developer', '/backend/developer/user-guide', 'system.user_guide']
    ];

    public function handle(): int
    {
        $roles = Role::query()->where('is_active', true)->with('permissions:id,slug')->get();
        if ($roles->isEmpty()) {
            $this->warn('No active roles found. No lessons were changed.');
            return self::SUCCESS;
        }

        $definitions = [[
            'title' => 'Getting Started with Madina Scale',
            'chapter' => 'Start Here',
            'path' => '/backend/dashboard',
            'permission' => '*',
            'excerpt' => 'Understand the ERP workspace, navigation, role access, safe daily habits and how to use the learning center.',
            'kind' => 'getting-started',
        ]];

        foreach ($this->pages as [$title, $chapter, $path, $permission]) {
            $definitions[] = [
                'title' => $title . ' — Complete User Guide',
                'chapter' => $chapter,
                'path' => $path,
                'permission' => $permission,
                'excerpt' => 'Purpose, navigation, workflow, common actions, form controls, validation and troubleshooting for ' . $title . '.',
                'kind' => 'module',
            ];
        }

        $created = 0; $updated = 0; $skipped = 0;
        foreach ($definitions as $definition) {
            $roleIds = $roles->filter(function (Role $role) use ($definition): bool {
                if ($role->slug === 'developer') return true;
                if ($definition['permission'] === '*') return true;
                $permissionSlugs = $role->permissions->pluck('slug');
                $prefix = $definition['permission'];
                if ($permissionSlugs->contains(fn (string $slug): bool => $slug === $prefix || str_starts_with($slug, $prefix . '.'))) return true;
                return $this->roleSlugMatches($role->slug, $prefix);
            })->pluck('id')->all();

            if ($roleIds === []) {
                $skipped++;
                continue;
            }

            $slug = 'system-guide-' . Str::slug($definition['kind'] === 'getting-started' ? 'getting-started' : $definition['path']);
            $payload = [
                'title' => $definition['title'],
                'slug' => $slug,
                'excerpt' => $definition['excerpt'],
                'chapter' => $definition['chapter'],
                'menu_label' => $definition['kind'] === 'getting-started' ? 'Dashboard' : $this->menuLabel($definition['path']),
                'menu_path' => $definition['path'],
                'blocks' => $this->blocks($definition),
                'search_text' => $this->searchText($definition),
                'sort_order' => $definition['kind'] === 'getting-started' ? 0 : 10,
                'estimated_read_minutes' => $definition['kind'] === 'getting-started' ? 8 : 6,
                'status' => 'published',
                'published_at' => now(),
            ];

            if ($this->option('dry-run')) {
                $this->line('Would sync: ' . $definition['title'] . ' → ' . count($roleIds) . ' role(s)');
                continue;
            }

            $article = UserGuideArticle::query()->firstOrNew(['slug' => $slug]);
            $wasExisting = $article->exists;
            // System lessons are deliberately refreshed by this command so navigation and permission mapping stay current.
            $article->fill($payload);
            if (! $wasExisting) $article->created_by = null;
            $article->updated_by = null;
            $article->save();
            $article->roles()->sync($roleIds);
            $wasExisting ? $updated++ : $created++;
        }

        $this->info(($this->option('dry-run') ? 'Preview complete. ' : 'User Guide sync complete. ') . count($definitions) . ' lesson definitions; created ' . $created . ', updated ' . $updated . ', no matching roles ' . $skipped . '.');
        $this->line('All lessons are published and assigned using active role permissions; Developer receives all lessons.');
        return self::SUCCESS;
    }

    private function roleSlugMatches(string $roleSlug, string $permissionPrefix): bool
    {
        $aliases = [
            'system.dashboard' => ['admin', 'manager', 'developer'],
            'system.orders' => ['sales', 'sales-manager', 'order-manager', 'admin'],
            'system.products' => ['product', 'catalog', 'admin'],
            'system.inventory' => ['inventory', 'warehouse', 'stock'],
            'system.customers' => ['customer', 'crm', 'support'],
            'system.leads' => ['sales', 'crm', 'marketing'],
            'system.feedback' => ['sales', 'support', 'crm'],
            'system.support' => ['support', 'customer-service'],
            'system.b2b' => ['b2b', 'wholesale', 'sales'],
            'system.pricing' => ['pricing', 'marketing', 'admin'],
            'system.finance' => ['finance', 'account', 'accounts'],
            'system.sales_tax' => ['tax', 'finance', 'account'],
            'system.procurement' => ['procurement', 'purchase', 'buyer'],
            'system.shipping' => ['shipping', 'delivery', 'logistics'],
            'system.payments' => ['payment', 'finance', 'account'],
            'system.warranty' => ['warranty', 'service', 'support'],
            'system.website' => ['website', 'web', 'developer'],
            'system.content' => ['content', 'editor', 'social-media', 'social_media', 'socialmedia', 'marketing'],
            'system.seo' => ['seo', 'marketing'],
            'system.marketing' => ['marketing', 'social-media', 'social_media', 'socialmedia'],
            'system.analytics' => ['analyst', 'manager', 'marketing', 'finance'],
            'system.reports' => ['analyst', 'manager', 'finance'],
            'system.users' => ['hr', 'admin', 'manager'],
            'system.roles' => ['admin'],
            'system.settings' => ['admin'],
            'system.locations' => ['warehouse', 'logistics', 'admin'],
            'system.activity_logs' => ['admin', 'auditor'],
            'system.api_providers' => ['developer'],
            'system.modules' => ['developer'],
            'system.user_guide' => ['developer'],
        ];
        foreach ($aliases[$permissionPrefix] ?? [] as $alias) {
            if (str_contains($roleSlug, $alias)) return true;
        }
        return false;
    }

    private function menuLabel(string $path): string
    {
        foreach ($this->pages as [$title, , $pagePath]) if ($pagePath === $path) return $title;
        return 'Dashboard';
    }

    private function blocks(array $d): array
    {
        $name = $d['kind'] === 'getting-started' ? 'Madina Scale workspace' : $this->menuLabel($d['path']);
        $blocks = [
            ['type' => 'paragraph', 'text' => 'এই lesson-টি ' . $name . ' page-এর কাজ, নিরাপদ ব্যবহার এবং দৈনন্দিন workflow বুঝতে সাহায্য করবে। আপনার account-এ কোন action দেখা যাবে তা active role ও permission-এর ওপর নির্ভর করে।'],
            ['type' => 'heading', 'text' => 'এই page কেন ব্যবহার করবেন'],
            ['type' => 'list', 'items' => [
                'এই page-এর মূল কাজ ও সংশ্লিষ্ট business process বোঝা।',
                'একই record-এর তথ্য দেখা, খোঁজা, filter করা এবং প্রয়োজনমতো details খোলা।',
                'নিজের permission থাকলে নতুন record তৈরি, update, approve, publish বা process করা।',
                'কাজের ফলাফল যাচাই করে পরবর্তী team বা workflow-তে handoff করা।',
            ]],
            ['type' => 'heading', 'text' => 'Page-এর সাধারণ অংশগুলো চিনে নিন'],
            ['type' => 'list', 'items' => [
                'Page header: page title, context এবং permission থাকলে primary action button (যেমন Create / Add / New)।',
                'Summary cards: মোট record, pending, active, completed বা alert count—যদি ওই page-এ থাকে।',
                'Search field: নাম, code, reference বা keyword দিয়ে record খুঁজতে ব্যবহার করুন।',
                'Filter / dropdown: status, date range, category, location, role বা assigned user অনুযায়ী list সংকুচিত করে।',
                'Data table: record-এর মূল column, status badge এবং row-level action দেখায়। Column page অনুযায়ী আলাদা হতে পারে।',
                'Pagination / sort: একাধিক page-এর record দেখা এবং column অনুযায়ী সাজানোর জন্য।',
            ]],
            ['type' => 'heading', 'text' => 'Button, checkbox ও form field কীভাবে ব্যবহার করবেন'],
            ['type' => 'list', 'items' => [
                'Create / Add: নতুন record বা transaction শুরু করে। Save করার আগে required field ও validation message পরীক্ষা করুন।',
                'View / Details: record-এর পূর্ণ তথ্য দেখায়; এটি সাধারণত data পরিবর্তন করে না।',
                'Edit / Update: বিদ্যমান record পরিবর্তন করে। Save-এর আগে reference, amount, quantity, status ও linked record পুনরায় যাচাই করুন।',
                'Delete / Remove: record মুছে দিতে পারে; confirmation dialog ভালোভাবে পড়ে নিশ্চিত না হলে cancel করুন। কিছু financial বা operational record delete না করে reverse/void করতে হয়।',
                'Checkbox: list থেকে এক বা একাধিক row select করে bulk action চালাতে ব্যবহৃত হয়; checkbox tick করা নিজে থেকে record update করে না, পরের bulk action-ই পরিবর্তন করে।',
                'Dropdown / Select: নির্দিষ্ট option বেছে নেয়। option না বুঝলে অনুমান না করে field label বা helper text পড়ুন।',
                'Date / Date range: transaction date, due date বা reporting period নির্ধারণ করে; timezone ও inclusive range খেয়াল করুন।',
                'Status toggle: active/inactive বা enable/disable অবস্থা বদলাতে পারে। পরিবর্তনের আগে প্রভাবিত workflow বুঝে নিন।',
                'Required field: সাধারণত * চিহ্ন বা validation message দিয়ে বোঝায়। Save না হলে লাল validation message ধরে সংশোধন করুন।',
            ]],
            ['type' => 'heading', 'text' => 'Recommended workflow'],
            ['type' => 'step', 'text' => 'প্রথমে list বা overview খুলে প্রয়োজনীয় date, status, location এবং search filter সেট করুন।'],
            ['type' => 'step', 'text' => 'সঠিক record নির্বাচন করে View / Details খুলুন। Reference, customer/supplier, quantity, amount এবং current status মিলিয়ে নিন।'],
            ['type' => 'step', 'text' => 'নতুন কাজ হলে Create / Add ব্যবহার করুন; বিদ্যমান কাজ হলে Edit / Update ব্যবহার করুন। Required field পূরণ করুন এবং অপ্রাসঙ্গিক checkbox select করবেন না।'],
            ['type' => 'step', 'text' => 'Save / Submit / Approve / Publish করার আগে confirmation ও summary যাচাই করুন। irreversible action হলে দ্বিতীয়বার যাচাই করুন।'],
            ['type' => 'step', 'text' => 'Save-এর পর success message, updated status, record number এবং সংশ্লিষ্ট downstream page-এ ফলাফল পরীক্ষা করুন।'],
            ['type' => 'heading', 'text' => 'Status ও data safety'],
            ['type' => 'callout', 'text' => 'Draft মানে কাজ এখনো final নয়; Pending মানে পরবর্তী review/approval অপেক্ষমাণ; Approved/Confirmed মানে নির্দিষ্ট অনুমোদন সম্পন্ন; Completed/Delivered মানে workflow শেষ; Cancelled/Rejected মানে স্বাভাবিক processing বন্ধ। Exact status meaning page/module অনুযায়ী আলাদা হতে পারে।'],
            ['type' => 'heading', 'text' => 'Common troubleshooting'],
            ['type' => 'list', 'items' => [
                'Create বা Edit button না দেখালে আপনার role-এ সংশ্লিষ্ট create/update permission নেই হতে পারে।',
                'Record না পেলে search clear করুন, date range বাড়ান এবং status/location filter পরীক্ষা করুন।',
                'Save ব্যর্থ হলে required field, unique code, valid date, numeric range এবং validation message দেখুন।',
                'Approve / Publish action না থাকলে approval permission বা prerequisite step অসম্পূর্ণ থাকতে পারে।',
                'Data mismatch হলে duplicate entry তৈরি না করে reference number দিয়ে সংশ্লিষ্ট source record যাচাই করুন।',
                'অপ্রত্যাশিত error হলে সময়, page URL, record reference এবং error message সংরক্ষণ করে Developer/Admin-কে জানান।',
            ]],
            ['type' => 'heading', 'text' => 'Related page'],
            ['type' => 'paragraph', 'text' => 'এই guide থেকে সংশ্লিষ্ট page খুলুন: ' . $d['path']],
        ];
        if ($d['kind'] === 'getting-started') {
            array_splice($blocks, 1, 0, [
                ['type' => 'heading', 'text' => 'Navigation ও role access'],
                ['type' => 'list', 'items' => [
                    'বাম পাশের sidebar থেকে অনুমোদিত module ও submenu খুলুন। menu না দেখালে সেটি আপনার role-এর জন্য enabled নাও থাকতে পারে।',
                    'উপরের global search দ্রুত record বা section খুঁজতে সাহায্য করে; result-এর permission আলাদা করে যাচাই হয়।',
                    'User Guide menu-তে আপনার active role-এ assigned published lesson-গুলো দেখায়। একাধিক role থাকলে যেকোনো assigned role-এর lesson দেখা যায়।',
                    'Developer-এর User Guide Management থেকে lesson তৈরি, edit, role assign এবং publish করা হয়।',
                    'কোনো user অন্য role-এর lesson URL বা search দিয়ে access করতে পারে না; backend role filter-ই access নির্ধারণ করে।',
                ]],
            ]);
        }
        return $blocks;
    }

    private function searchText(array $d): string
    {
        return Str::limit(implode(' ', [
            $d['title'], $d['chapter'], $d['path'], $d['permission'], $d['excerpt'],
            'create add view details edit update delete search filter checkbox dropdown select status approve reject publish export import save submit cancel troubleshooting validation workflow',
        ]), 60000, '');
    }
}
