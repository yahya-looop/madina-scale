<?php

namespace Database\Seeders;

use App\Models\MenuItem;
use App\Models\Module;
use Illuminate\Database\Seeder;

class MenuRegistrySeeder extends Seeder
{
    public function run(): void
    {
        $modules = Module::query()->pluck('id', 'slug');

        /** @var array<int, array{label:string,icon:string,module:string,route?:string,permission?:string,developer_only?:bool,children?:array<int,array{label:string,route:string,icon:string,permission?:string,module:string,developer_only?:bool}>}> $definitions */
        $definitions = [
            ['label' => 'Dashboard', 'icon' => 'layout-dashboard', 'permission' => 'system.dashboard.view', 'module' => 'dashboard', 'route' => '/backend/dashboard'],
            ['label' => 'Sales', 'icon' => 'shopping-cart', 'module' => 'sales', 'children' => [
                ['label' => 'Sales Orders', 'route' => '/backend/orders', 'icon' => 'receipt-2', 'permission' => 'system.orders.view', 'module' => 'orders'],
                ['label' => 'Fraud Management', 'route' => '/backend/fraud-management', 'icon' => 'shield-alert', 'permission' => 'system.orders.risk.manage', 'module' => 'orders'],
                ['label' => 'Sales Returns', 'route' => '/backend/sales-returns', 'icon' => 'truck-return', 'permission' => 'system.sales_returns.view', 'module' => 'finance'],
            ]],
            ['label' => 'Product Management', 'icon' => 'box-seam', 'module' => 'products', 'children' => [
                ['label' => 'Products', 'route' => '/backend/products', 'icon' => 'cube-plus', 'permission' => 'system.products.view', 'module' => 'products'],
                ['label' => 'Categories', 'route' => '/backend/product-categories', 'icon' => 'list-search', 'permission' => 'system.products.categories.view', 'module' => 'products'],
                ['label' => 'Brands', 'route' => '/backend/brands', 'icon' => 'tag-off', 'permission' => 'system.products.brands.view', 'module' => 'products'],
                ['label' => 'Units', 'route' => '/backend/units', 'icon' => 'ruler-2', 'permission' => 'system.products.units.view', 'module' => 'products'],
                ['label' => 'Attributes', 'route' => '/backend/attributes', 'icon' => 'clipboard-text', 'permission' => 'system.products.attributes.view', 'module' => 'products'],
            ]],
            ['label' => 'Inventory', 'icon' => 'building-warehouse', 'module' => 'inventory', 'children' => [
                ['label' => 'Stock Overview', 'route' => '/backend/inventory', 'icon' => 'box-multiple', 'permission' => 'system.inventory.view', 'module' => 'inventory'],
                ['label' => 'Low Stock', 'route' => '/backend/inventory/low-stock', 'icon' => 'alert-triangle', 'permission' => 'system.inventory.view', 'module' => 'inventory'],
                ['label' => 'Stock Movements', 'route' => '/backend/inventory/movements', 'icon' => 'arrows-left-right', 'permission' => 'system.inventory.view', 'module' => 'inventory'],
                ['label' => 'Stock Operations', 'route' => '/backend/inventory/operations', 'icon' => 'adjustments-alt', 'permission' => 'system.inventory.view', 'module' => 'inventory'],
                ['label' => 'Reservations', 'route' => '/backend/inventory/reservations', 'icon' => 'calendar-check', 'permission' => 'system.inventory.view', 'module' => 'inventory'],
            ]],
            ['label' => 'Customers', 'icon' => 'user-square-rounded', 'module' => 'customers', 'children' => [
                ['label' => 'Customer List', 'route' => '/backend/customers', 'icon' => 'user-check', 'permission' => 'system.customers.view', 'module' => 'customers'],
            ]],
            ['label' => 'Sales CRM', 'icon' => 'list-check', 'module' => 'crm', 'children' => [
                ['label' => 'Lead Management', 'route' => '/backend/sales-crm/leads', 'icon' => 'user-plus', 'permission' => 'system.crm.leads.view', 'module' => 'crm'],
                ['label' => 'Order Journey Monitor', 'route' => '/backend/sales-crm/order-journey', 'icon' => 'route', 'permission' => 'system.orders.view', 'module' => 'orders'],
                ['label' => 'Delivered Orders & Feedback', 'route' => '/backend/sales-crm/feedback', 'icon' => 'message-square-heart', 'permission' => 'system.crm.feedback.view', 'module' => 'crm'],
                ['label' => 'Returns & Cancellations', 'route' => '/backend/sales-crm/returns-cancellations', 'icon' => 'package-x', 'permission' => 'system.crm.returns.view', 'module' => 'crm'],
                ['label' => 'Customer Support', 'route' => '/backend/sales-crm/support', 'icon' => 'headset', 'permission' => 'system.crm.support.view', 'module' => 'crm'],
            ]],
            ['label' => 'B2B & Wholesale', 'route' => '/backend/b2b', 'icon' => 'building-factory', 'permission' => 'system.b2b.view', 'module' => 'b2b'],
            ['label' => 'Pricing & Promotions', 'route' => '/backend/pricing', 'icon' => 'tags-off', 'permission' => 'system.pricing.view', 'module' => 'pricing'],
            ['label' => 'Accounts & Finance', 'icon' => 'building-bank', 'module' => 'finance', 'children' => [
                ['label' => 'Finance Overview', 'route' => '/backend/finance', 'icon' => 'chart-bar', 'permission' => 'system.finance.view', 'module' => 'finance'],
                ['label' => 'Transactions', 'route' => '/backend/finance/transactions', 'icon' => 'arrows-left-right', 'permission' => 'system.finance.transactions.view', 'module' => 'finance'],
                ['label' => 'Chart of Accounts', 'route' => '/backend/finance/accounts', 'icon' => 'list-details', 'permission' => 'system.finance.view', 'module' => 'finance'],
                ['label' => 'Journal Entries', 'route' => '/backend/finance/journals', 'icon' => 'file-text', 'permission' => 'system.finance.journals.view', 'module' => 'finance'],
                ['label' => 'Controlled Accounting', 'route' => '/backend/finance/controlled-accounting', 'icon' => 'shield-check', 'permission' => 'system.finance.view', 'module' => 'finance'],
                ['label' => 'Financial Statements & Periods', 'route' => '/backend/finance/statements', 'icon' => 'file-chart', 'permission' => 'system.finance.view', 'module' => 'finance'],
            ]],
            ['label' => 'Sales Tax Rates', 'route' => '/backend/sales-tax', 'icon' => 'receipt-tax', 'permission' => 'system.sales_tax.view', 'module' => 'sales-tax', 'children' => [
                ['label' => 'Tax Overview', 'route' => '/backend/sales-tax', 'icon' => 'chart-bar', 'permission' => 'system.sales_tax.view', 'module' => 'sales-tax'],
                ['label' => 'Tax Rates', 'route' => '/backend/sales-tax/rates', 'icon' => 'chart-dots', 'permission' => 'system.sales_tax.view', 'module' => 'sales-tax'],
                ['label' => 'Tax Calculator', 'route' => '/backend/sales-tax/calculator', 'icon' => 'chart-infographic', 'permission' => 'system.sales_tax.calculate', 'module' => 'sales-tax'],
                ['label' => 'Tax Reports', 'route' => '/backend/sales-tax/reports', 'icon' => 'file-chart', 'permission' => 'system.sales_tax.reports.view', 'module' => 'sales-tax'],
            ]],
            ['label' => 'Procurement & Suppliers', 'icon' => 'shopping-bag', 'module' => 'procurement', 'children' => [
                ['label' => 'Procurement Overview', 'route' => '/backend/procurement', 'icon' => 'inbox-off', 'permission' => 'system.procurement.view', 'module' => 'procurement'],
            ]],
            ['label' => 'Shipping & Delivery', 'icon' => 'truck-delivery', 'module' => 'shipping', 'children' => [
                ['label' => 'Delivery Dashboard', 'route' => '/backend/shipping-delivery', 'icon' => 'route-square', 'permission' => 'system.shipping.view', 'module' => 'shipping'],
                ['label' => 'Delivery Partners', 'route' => '/backend/shipping-delivery/courier-providers', 'icon' => 'truck-loading', 'permission' => 'system.shipping.view', 'module' => 'shipping'],
            ]],
            ['label' => 'Payments', 'route' => '/backend/payments', 'icon' => 'credit-card', 'permission' => 'system.payments.view', 'module' => 'payments'],
            ['label' => 'Warranty & Service', 'route' => '/backend/warranty-service', 'icon' => 'checkup-list', 'permission' => 'system.warranty.view', 'module' => 'warranty'],
            ['label' => 'Website Management', 'icon' => 'layout-grid', 'module' => 'content', 'children' => [
                ['label' => 'Design System', 'route' => '/backend/website/design-system', 'icon' => 'adjustments-horizontal', 'permission' => 'system.content.view', 'module' => 'content'],
                ['label' => 'Content Pages', 'route' => '/backend/content/pages', 'icon' => 'file-pencil', 'permission' => 'system.content.view', 'module' => 'content'],
                ['label' => 'Media Library', 'route' => '/backend/content/media', 'icon' => 'photo-plus', 'permission' => 'system.content.view', 'module' => 'content'],
                ['label' => 'Banner Management', 'route' => '/backend/content/banners', 'icon' => 'photo-off', 'permission' => 'system.content.view', 'module' => 'content'],
                ['label' => 'Reusable Sections', 'route' => '/backend/content/sections', 'icon' => 'stack-2', 'permission' => 'system.content.view', 'module' => 'content'],
            ]],
            ['label' => 'Marketing', 'icon' => 'bell-ringing', 'module' => 'marketing', 'children' => [
                ['label' => 'Marketing Overview', 'route' => '/backend/marketing', 'icon' => 'chart-dots', 'permission' => 'system.marketing.view', 'module' => 'marketing'],
                ['label' => 'Campaigns', 'route' => '/backend/marketing/campaigns', 'icon' => 'direction-sign', 'permission' => 'system.marketing.view', 'module' => 'marketing'],
                ['label' => 'Coupons & Offers', 'route' => '/backend/marketing/coupons', 'icon' => 'receipt-tax', 'permission' => 'system.marketing.view', 'module' => 'marketing'],
            ]],
            ['label' => 'Analytics', 'icon' => 'chart-bar', 'module' => 'analytics', 'children' => [
                ['label' => 'Analytics Overview', 'route' => '/backend/analytics', 'icon' => 'chart-pie', 'permission' => 'system.analytics.view', 'module' => 'analytics'],
                ['label' => 'Sales Analytics', 'route' => '/backend/analytics/sales', 'icon' => 'chart-line', 'permission' => 'system.analytics.view', 'module' => 'analytics'],
                ['label' => 'Website Analytics', 'route' => '/backend/analytics/website', 'icon' => 'chart-arrows-vertical', 'permission' => 'system.analytics.view', 'module' => 'analytics'],
                ['label' => 'Marketing Analytics', 'route' => '/backend/analytics/marketing', 'icon' => 'activity-heartbeat', 'permission' => 'system.analytics.view', 'module' => 'analytics'],
                ['label' => 'Reports', 'route' => '/backend/reports', 'icon' => 'file-chart', 'permission' => 'system.reports.view', 'module' => 'analytics'],
            ]],
            ['label' => 'Team & Users', 'icon' => 'user-cog', 'module' => 'teams', 'children' => [
                ['label' => 'Users', 'route' => '/backend/users', 'icon' => 'user-x', 'permission' => 'system.users.view', 'module' => 'teams'],
            ]],
            ['label' => 'Settings', 'icon' => 'settings-cog', 'module' => 'settings', 'children' => [
                ['label' => 'Role & Permissions', 'route' => '/backend/settings/roles-permissions', 'icon' => 'shield-check', 'permission' => 'system.roles.view', 'module' => 'settings'],
                ['label' => 'System', 'route' => '/backend/settings/system', 'icon' => 'server-cog', 'permission' => 'system.settings.view', 'module' => 'settings'],
                ['label' => 'Locations', 'route' => '/backend/locations', 'icon' => 'map-pins', 'permission' => 'system.locations.view', 'module' => 'settings'],
                ['label' => 'Activity Logs', 'route' => '/backend/settings/activity-logs', 'icon' => 'file-time', 'permission' => 'system.activity_logs.view', 'module' => 'settings'],
            ]],
            ['label' => 'Inbox', 'icon' => 'message-circle', 'module' => 'messaging', 'route' => '/backend/messaging', 'permission' => 'system.messaging.view'],
            ['label' => 'Developer', 'icon' => 'file-code', 'module' => 'system', 'developer_only' => true, 'children' => [
                ['label' => 'Developer Console', 'route' => '/backend/developer/console', 'icon' => 'device-desktop', 'permission' => 'system.system.view', 'module' => 'system'],
                ['label' => 'API & Providers', 'route' => '/backend/developer/api-providers', 'icon' => 'git-branch', 'permission' => 'system.api_providers.view', 'module' => 'api-providers'],
                ['label' => 'Module Management', 'route' => '/backend/developer/modules', 'icon' => 'layout-list', 'permission' => 'system.modules.view', 'module' => 'modules'],
                ['label' => 'Feature Flags', 'route' => '/backend/developer/feature-flags', 'icon' => 'list-numbers', 'permission' => 'system.system.manage', 'module' => 'system'],
                ['label' => 'Menu Registry', 'route' => '/backend/developer/menu-registry', 'icon' => 'list-tree', 'permission' => 'system.system.manage', 'module' => 'system'],
            ]],
        ];

        foreach ($definitions as $index => $definition) {
            $parentKey = str_replace('-', '.', $definition['module']);
            $parent = MenuItem::query()->firstOrNew(['key' => $parentKey]);
            if (! $parent->exists && $definition['label'] === 'Sales Tax Rates') {
                // Reuse the existing system menu entry if an earlier database-only
                // registration used a different key, rather than creating a duplicate.
                $parent = MenuItem::query()
                    ->where('label', 'Sales Tax Rates')
                    ->whereNull('parent_id')
                    ->where('is_system', true)
                    ->first() ?? $parent;
            }
            if (! $parent->exists) {
                $parent->fill([
                    'label' => $definition['label'],
                    'icon' => $definition['icon'],
                    'permission' => $definition['permission'] ?? null,
                    'sort_order' => ($index + 1) * 10,
                    'is_visible' => true,
                ]);
            }
            if ($definition['label'] === 'Sales Tax Rates') {
                $parent->permission = 'system.sales_tax.view';
            }
            $parent->forceFill([
                'key' => $parentKey,
                'label' => $parentKey === 'messaging' ? 'Inbox' : $parent->label,
                'icon' => $definition['icon'],
                'parent_id' => null,
                'module_id' => $modules[$definition['module']] ?? null,
                'route' => $definition['route'] ?? null,
                'sort_order' => $parentKey === 'messaging' ? 15 : $parent->sort_order,
                'developer_only' => $definition['developer_only'] ?? false,
                'is_system' => true,
            ])->save();

            if ($parentKey === 'procurement') {
                $overviewKey = 'procurement.procurement.procurement-overview';
                MenuItem::query()
                    ->where('parent_id', $parent->id)
                    ->where('is_system', true)
                    ->where('key', '!=', $overviewKey)
                    ->delete();
            }

            foreach ($definition['children'] ?? [] as $childIndex => $child) {
                $childKey = $parentKey.'.'.str_replace('-', '.', $child['module']).'.'.strtolower(str_replace([' ', '&'], ['-', 'and'], $child['label']));
                $item = MenuItem::query()->firstOrNew(['key' => $childKey]);
                if (! $item->exists) {
                    $item->fill([
                        'label' => $child['label'],
                        'icon' => $child['icon'],
                        'permission' => $child['permission'] ?? null,
                        'sort_order' => ($childIndex + 1) * 10,
                        'is_visible' => true,
                    ]);
                }
                $item->forceFill([
                    'key' => $childKey,
                    'icon' => $child['icon'],
                    'parent_id' => $parent->id,
                    'module_id' => $modules[$child['module']] ?? null,
                    'route' => $child['route'],
                    'developer_only' => $child['developer_only'] ?? false,
                    'is_system' => true,
                ])->save();
            }
        }
    }
}
