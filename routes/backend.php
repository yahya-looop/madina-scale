<?php

use App\Http\Controllers\MessagingController;
use App\Http\Controllers\FraudManagementController;
use App\Http\Controllers\Access\RolesPermissionsController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\BusinessAnalyticsController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\MarketingController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ShippingDeliveryController;
use App\Http\Controllers\CourierProviderController;
use App\Http\Controllers\CourierCodSettlementController;
use App\Http\Controllers\UserPageController;
use App\Http\Controllers\UserGuideController;
use App\Http\Controllers\WarrantyServiceController;
use App\Services\AuthorizationService;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::prefix('backend')->middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');

    Route::post('/login', [LoginController::class, 'store'])
        ->middleware('throttle:5,1')
        ->name('login.store');
    Route::post('/login/two-factor', [LoginController::class, 'verifyTwoFactor'])
        ->middleware('throttle:5,1')
        ->name('login.two-factor');
});

/*
|--------------------------------------------------------------------------
| Authenticated Routes
|--------------------------------------------------------------------------
|
| All authenticated application pages live inside this group.
|
*/

Route::prefix('backend')->middleware('auth')->group(function () {
    // Role-based User Guide pages. Article visibility is enforced in the controller.
    Route::get('/user-guide', [UserGuideController::class, 'index'])
        ->name('user-guide.index');

    // Only active Developer accounts can access the authoring workspace.
    Route::get('/developer/user-guide', [UserGuideController::class, 'manage'])
        ->name('developer.user-guide');
    // Account Center: dedicated destinations share one authenticated profile controller.
    Route::get('/account-center', [\App\Http\Controllers\ProfileController::class, 'edit'])->defaults('section', 'profile')->name('account-center.profile');
    Route::get('/account-center/security', [\App\Http\Controllers\ProfileController::class, 'edit'])->defaults('section', 'security')->name('account-center.security');
    Route::get('/account-center/preferences', [\App\Http\Controllers\ProfileController::class, 'edit'])->defaults('section', 'preferences')->name('account-center.preferences');
    Route::get('/account-center/activity', [\App\Http\Controllers\ProfileController::class, 'edit'])->defaults('section', 'activity')->name('account-center.activity');
    Route::get('/profile', fn () => redirect()->route('account-center.profile'))->name('profile.edit');
    Route::patch('/profile', [\App\Http\Controllers\ProfileController::class, 'update'])->name('profile.update');
    Route::patch('/profile/password', [\App\Http\Controllers\ProfileController::class, 'updatePassword'])->name('profile.password');
    Route::post('/account-center/security/two-factor/setup', [\App\Http\Controllers\ProfileController::class, 'beginTwoFactor'])->middleware('throttle:5,1')->name('account-center.two-factor.setup');
    Route::post('/account-center/security/two-factor/confirm', [\App\Http\Controllers\ProfileController::class, 'confirmTwoFactor'])->middleware('throttle:5,1')->name('account-center.two-factor.confirm');
    Route::post('/account-center/security/two-factor/disable', [\App\Http\Controllers\ProfileController::class, 'disableTwoFactor'])->middleware('throttle:5,1')->name('account-center.two-factor.disable');
    Route::post('/account-center/security/two-factor/recovery-codes', [\App\Http\Controllers\ProfileController::class, 'regenerateRecoveryCodes'])->middleware('throttle:5,1')->name('account-center.two-factor.recovery-codes');
    Route::patch('/account-center/preferences', [\App\Http\Controllers\ProfileController::class, 'updatePreferences'])->name('account-center.preferences.update');

    // Unified topbar workspace endpoints retained from the latest project.
    Route::get('/workspace/search', [\App\Http\Controllers\GlobalWorkspaceController::class, 'search']);
    Route::get('/workspace/notifications', [\App\Http\Controllers\GlobalWorkspaceController::class, 'notifications']);
    Route::post('/workspace/notifications/{notification}/read', [\App\Http\Controllers\GlobalWorkspaceController::class, 'markNotificationRead']);
    Route::get('/workspace/calendar', [\App\Http\Controllers\GlobalWorkspaceController::class, 'calendarIndex']);
    Route::get('/workspace/calendar/users', [\App\Http\Controllers\GlobalWorkspaceController::class, 'calendarUsers']);
    Route::get('/workspace/calendar/customers', [\App\Http\Controllers\GlobalWorkspaceController::class, 'calendarCustomers']);
    Route::post('/workspace/calendar', [\App\Http\Controllers\GlobalWorkspaceController::class, 'calendarStore']);
    Route::patch('/workspace/calendar/{event}', [\App\Http\Controllers\GlobalWorkspaceController::class, 'calendarUpdate']);
    Route::delete('/workspace/calendar/{event}', [\App\Http\Controllers\GlobalWorkspaceController::class, 'calendarDelete']);

    /*
    |--------------------------------------------------------------------------
    | Authentication
    |--------------------------------------------------------------------------
    */

    Route::post('/logout', [LoginController::class, 'destroy'])
        ->name('logout');

    Route::get('/messaging', [MessagingController::class, 'page'])
        ->middleware('permission:system.messaging.view')
        ->name('messaging.index');

    /*
    |--------------------------------------------------------------------------
    | Dashboard
    |--------------------------------------------------------------------------
    |
    | Main authenticated application dashboard.
    |
    */

    Route::get('/dashboard', DashboardController::class)
        ->name('dashboard');

    Route::get('/website', function () {
        abort_unless(request()->user()?->can('system.content.view'), 403);
        return Inertia::render('Content/WebsiteOverview');
    })->name('website.overview');

    Route::get('/website/homepage', function () {
        abort_unless(request()->user()?->can('system.content.view'), 403);
        return Inertia::render('Content/HomepageBuilder');
    })->name('website.homepage');

    Route::get('/website/settings', function () {
        abort_unless(request()->user()?->can('system.content.view'), 403);
        return Inertia::render('Content/WebsiteSettings');
    })->name('website.settings');

    Route::get('/website/design-system', function () {
        abort_unless(request()->user()?->can('system.content.view'), 403);
        return Inertia::render('Content/DesignSystem');
    })->name('website.design-system');

    Route::get('/website/pages', function () {
        abort_unless(request()->user()?->can('system.content.view'), 403);
        return Inertia::render('Content/WebsitePages');
    })->name('website.pages');

    Route::get('/content/pages', function () {
        abort_unless(request()->user()?->can('system.content.view'), 403);

        return Inertia::render('Content/Pages');
    })->name('content.pages');

    Route::get('/content/media', function () {
        abort_unless(request()->user()?->can('system.content.view'), 403);

        return Inertia::render('Content/Media');
    })->name('content.media');
    Route::get('/content/banners', function () {
        abort_unless(request()->user()?->can('system.content.view'), 403);

        return Inertia::render('Content/Banners');
    })->name('content.banners');
    Route::get('/content/sections', function () {
        abort_unless(request()->user()?->can('system.content.view'), 403);

        return Inertia::render('Content/Sections');
    })->name('content.sections');

    Route::get('/seo', function () {
        abort_unless(request()->user()?->can('system.seo.view'), 403);

        return Inertia::render('Content/Seo');
    })->name('seo.index');
    Route::get('/marketing', [MarketingController::class, 'page'])->middleware('permission:system.marketing.view')->name('marketing.index');
    Route::get('/marketing/{view}', [MarketingController::class, 'page'])->whereIn('view', ['campaigns', 'coupons'])->middleware('permission:system.marketing.view')->name('marketing.view');
    Route::get('/analytics', [BusinessAnalyticsController::class, 'page'])->middleware('permission:system.analytics.view')->name('analytics.index');
    Route::get('/analytics/{view}', [BusinessAnalyticsController::class, 'page'])->whereIn('view', ['sales', 'website', 'marketing'])->middleware('permission:system.analytics.view')->name('analytics.view');

    Route::get('/reports', [ReportController::class, 'page'])
        ->middleware('permission:system.reports.view')
        ->name('reports.index');

    /*
    |--------------------------------------------------------------------------
    | Product Master Data Pages
    |--------------------------------------------------------------------------
    |
    | Product categories, brands, and units are rendered through Inertia.
    | Their data is managed through protected API endpoints.
    |
    */

    Route::get('/product-categories', function () {
        $user = request()->user();

        abort_unless($user !== null, 401);

        abort_unless(
            $user->can('system.products.categories.view'),
            403,
        );

        return Inertia::render('ProductCategories/Index', [
            'userName' => $user->name,
            'userEmail' => $user->email,
        ]);
    })->name('product-categories.index');

    Route::get('/brands', function () {
        $user = request()->user();

        abort_unless($user !== null, 401);

        abort_unless(
            $user->can('system.products.brands.view'),
            403,
        );

        return Inertia::render('Brands/Index', [
            'userName' => $user->name,
            'userEmail' => $user->email,
        ]);
    })->name('brands.index');

    Route::get('/units', function () {
        $user = request()->user();

        abort_unless($user !== null, 401);

        abort_unless(
            $user->can('system.products.units.view'),
            403,
        );

        return Inertia::render('Units/Index', [
            'userName' => $user->name,
            'userEmail' => $user->email,
        ]);
    })->name('units.index');

    /*
    |--------------------------------------------------------------------------
    | Product Attributes Pages
    |--------------------------------------------------------------------------
    */

    Route::get('/attributes', function () {
        $user = request()->user();

        abort_unless($user !== null, 401);

        abort_unless(
            $user->can('system.products.attributes.view'),
            403,
        );

        return Inertia::render('Attributes/Index', [
            'userName' => $user->name,
            'userEmail' => $user->email,
        ]);
    })->name('attributes.index');

    Route::get('/attributes/{attribute}/values', function (int $attribute) {
        $user = request()->user();

        abort_unless($user !== null, 401);

        abort_unless(
            $user->can('system.products.attributes.values.view'),
            403,
        );

        return Inertia::render('Attributes/Values', [
            'userName' => $user->name,
            'userEmail' => $user->email,
            'attributeId' => $attribute,
        ]);
    })->whereNumber('attribute')->name('attributes.values.index');

    /*
    |--------------------------------------------------------------------------
    | Product Management Pages
    |--------------------------------------------------------------------------
    |
    | Product pages are rendered through Inertia.
    | Product data is handled independently through the API endpoints.
    |
    */

    Route::get('/products', function () {
        $user = request()->user();

        abort_unless($user !== null, 401);

        abort_unless(
            $user->can('system.products.view'),
            403,
        );

        return Inertia::render('Products/Index', [
            'userName' => $user->name,
            'userEmail' => $user->email,
        ]);
    })->name('products.index');

    Route::get('/products/create', function () {
        $user = request()->user();

        abort_unless($user !== null, 401);

        abort_unless(
            $user->can('system.products.create'),
            403,
        );

        return Inertia::render('Products/Create', [
            'userName' => $user->name,
            'userEmail' => $user->email,
        ]);
    })->name('products.create');

    Route::get('/products/{product}/edit', function (int $product) {
        $user = request()->user();

        abort_unless($user !== null, 401);

        abort_unless(
            $user->can('system.products.update'),
            403,
        );

        return Inertia::render('Products/Edit', [
            'userName' => $user->name,
            'userEmail' => $user->email,
            'productId' => $product,
        ]);
    })->whereNumber('product')->name('products.edit');

    Route::get('/products/{product}', function (int $product) {
        $user = request()->user();

        abort_unless($user !== null, 401);

        abort_unless(
            $user->can('system.products.view'),
            403,
        );

        return Inertia::render('Products/Show', [
            'userName' => $user->name,
            'userEmail' => $user->email,
            'productId' => $product,
        ]);
    })->whereNumber('product')->name('products.show');

    /*
    |--------------------------------------------------------------------------
    | Sales CRM — Lead Management
    |--------------------------------------------------------------------------
    */

    Route::get('/sales-crm/order-journey', function () {
        $user = request()->user();
        abort_unless($user !== null, 401);
        abort_unless($user->can('system.orders.view'), 403);

        return Inertia::render('SalesCRM/OrderJourney/Index', [
            'userName' => $user->name,
            'userEmail' => $user->email,
        ]);
    })->name('sales-crm.order-journey.index');

    Route::get('/sales-crm/leads', function () {
        $user = request()->user();
        abort_unless($user !== null, 401);
        abort_unless($user->can('system.crm.leads.view'), 403);

        return Inertia::render('SalesCRM/Leads/Index', [
            'userName' => $user->name,
            'userEmail' => $user->email,
        ]);
    })->name('sales-crm.leads.index');

    Route::get('/sales-crm/feedback', function () {
        $user = request()->user();
        abort_unless($user !== null, 401);
        abort_unless($user->can('system.crm.feedback.view'), 403);

        return Inertia::render('SalesCRM/Workspace/Index', [
            'mode' => 'feedback',
            'userName' => $user->name,
            'userEmail' => $user->email,
            'canCreate' => $user->can('system.crm.feedback.create'),
            'canUpdate' => false,
        ]);
    })->name('sales-crm.feedback.index');

    Route::get('/sales-crm/returns-cancellations', function () {
        $user = request()->user();
        abort_unless($user !== null, 401);
        abort_unless($user->can('system.crm.returns.view'), 403);

        return Inertia::render('SalesCRM/Workspace/Index', [
            'mode' => 'returns',
            'userName' => $user->name,
            'userEmail' => $user->email,
            'canCreate' => false,
            'canUpdate' => false,
        ]);
    })->name('sales-crm.returns.index');

    Route::get('/sales-crm/support', function () {
        $user = request()->user();
        abort_unless($user !== null, 401);
        abort_unless($user->can('system.crm.support.view'), 403);

        return Inertia::render('SalesCRM/Workspace/Index', [
            'mode' => 'support',
            'userName' => $user->name,
            'userEmail' => $user->email,
            'canCreate' => $user->can('system.crm.support.create'),
            'canUpdate' => $user->can('system.crm.support.update'),
            'canCreateService' => $user->can('system.warranty.create'),
        ]);
    })->name('sales-crm.support.index');

    /*
    |--------------------------------------------------------------------------
    | B2B & Wholesale Management
    |--------------------------------------------------------------------------
    */
    Route::get('/b2b', function () {
        $user = request()->user();
        abort_unless($user !== null, 401);
        abort_unless($user->can('system.b2b.view'), 403);

        return Inertia::render('B2B/Index', [
            'userName' => $user->name,
            'userEmail' => $user->email,
        ]);
    })->name('b2b.index');

    /*
    |--------------------------------------------------------------------------
    | Pricing & Promotions
    |--------------------------------------------------------------------------
    */
    Route::get('/pricing', function () {
        $user = request()->user();
        abort_unless($user !== null, 401);
        abort_unless($user->can('system.pricing.view'), 403);

        return Inertia::render('Pricing/Index', [
            'userName' => $user->name,
            'userEmail' => $user->email,
        ]);
    })->name('pricing.index');

    Route::get('/flash-sales', function () {
        $user = request()->user();
        abort_unless($user !== null, 401);
        abort_unless($user->can('system.pricing.view'), 403);

        return Inertia::render('Pricing/Index', [
            'userName' => $user->name,
            'userEmail' => $user->email,
            'initialTab' => 'flash',
        ]);
    })->name('flash-sales.index');

    /*
    |--------------------------------------------------------------------------
    | Customer Management
    |--------------------------------------------------------------------------
    */
    Route::get('/customers', function () {
        $user = request()->user();
        abort_unless($user !== null, 401);
        abort_unless($user->can('system.customers.view'), 403);

        return Inertia::render('Customers/Index', [
            'userName' => $user->name,
            'userEmail' => $user->email,
        ]);
    })->name('customers.index');

    Route::get('/customer-groups', function () { abort_unless(request()->user()?->can('system.customers.view'), 403); return Inertia::render('Customers/Groups'); })->name('customers.groups');
    Route::get('/customer-segments', function () { abort_unless(request()->user()?->can('system.customers.view'), 403); return Inertia::render('Customers/Segments'); })->name('customers.segments');

    /*
    |--------------------------------------------------------------------------
    | Orders Management
    |--------------------------------------------------------------------------
    */
    Route::get('/orders', function () {
        $user = request()->user();
        abort_unless($user !== null, 401);
        abort_unless($user->can('system.orders.view'), 403);

        return Inertia::render('Orders/Index', [
            'userName' => $user->name,
            'userEmail' => $user->email,
        ]);
    })->name('orders.index');

    /*
    |--------------------------------------------------------------------------
    | Fraud Management
    |--------------------------------------------------------------------------
    | The page is part of Order Management and uses the existing risk permission.
    */
    Route::get('/fraud-management', [FraudManagementController::class, 'page'])
        ->middleware('permission:system.orders.risk.manage')
        ->name('fraud-management.index');

    /*
    |--------------------------------------------------------------------------
    | Accounts & Finance
    |--------------------------------------------------------------------------
    */
    Route::get('/sales-returns', function () {
        $user = request()->user();
        abort_unless($user !== null && $user->can('system.sales_returns.view'), 403);

        return Inertia::render('SalesReturns/Index', ['userName' => $user->name, 'userEmail' => $user->email]);
    })->name('sales-returns.index');

    Route::get('/shipping-delivery', [ShippingDeliveryController::class, 'page'])->name('shipping-delivery.index');
    Route::get('/shipping-delivery/courier-providers', [CourierProviderController::class, 'page'])->name('shipping-delivery.providers');
    Route::get('/shipping-delivery/cod-settlements', [CourierCodSettlementController::class, 'page'])->name('shipping-delivery.cod-settlements');

    Route::get('/warranty-service', [WarrantyServiceController::class, 'page'])
        ->name('warranty-service.index');

    Route::get('/payments', function () {
        $user = request()->user();
        abort_unless($user !== null, 401);
        abort_unless($user->can('system.payments.view'), 403);

        return Inertia::render('Payments/Index', [
            'userName' => $user->name,
            'userEmail' => $user->email,
        ]);
    })->name('payments.index');

    Route::get('/procurement', function () {
        $user = request()->user();
        abort_unless($user !== null, 401);
        abort_unless($user->can('system.procurement.view'), 403);

        return Inertia::render('Procurement/Index', [
            'userName' => $user->name,
            'userEmail' => $user->email,
        ]);
    })->name('procurement.index');

    Route::get('/procurement/suppliers', function () {
        $user = request()->user();
        abort_unless($user !== null, 401);
        abort_unless($user->can('system.procurement.view'), 403);

        return Inertia::render('Procurement/Index', [
            'userName' => $user->name,
            'userEmail' => $user->email,
            'initialTab' => 'suppliers',
            'initialAction' => request()->query('action') === 'create-supplier' ? 'create-supplier' : null,
        ]);
    })->name('procurement.suppliers');

    Route::get('/procurement/requisitions', function () {
        $user = request()->user();
        abort_unless($user !== null, 401);
        abort_unless($user->can('system.procurement.view'), 403);

        return Inertia::render('Procurement/Index', [
            'userName' => $user->name,
            'userEmail' => $user->email,
            'initialTab' => 'requisitions',
            'initialAction' => request()->query('action') === 'create-requisition' ? 'create-requisition' : null,
        ]);
    })->name('procurement.requisitions');

    Route::get('/procurement/purchase-orders', function () {
        $user = request()->user();
        abort_unless($user !== null, 401);
        abort_unless($user->can('system.procurement.view'), 403);

        return Inertia::render('Procurement/Index', [
            'userName' => $user->name,
            'userEmail' => $user->email,
            'initialTab' => 'orders',
            'initialAction' => request()->query('action') === 'create-order' ? 'create-order' : null,
        ]);
    })->name('procurement.purchase-orders');

    Route::get('/procurement/goods-receipts', function () {
        $user = request()->user();
        abort_unless($user !== null, 401);
        abort_unless($user->can('system.procurement.view'), 403);
        return Inertia::render('Procurement/Index', ['userName' => $user->name, 'userEmail' => $user->email, 'initialTab' => 'receipts']);
    })->name('procurement.goods-receipts');

    Route::get('/procurement/supplier-invoices', function () {
        $user = request()->user();
        abort_unless($user !== null, 401);
        abort_unless($user->can('system.procurement.view'), 403);
        return Inertia::render('Procurement/Index', ['userName' => $user->name, 'userEmail' => $user->email, 'initialTab' => 'invoices']);
    })->name('procurement.supplier-invoices');

    Route::get('/procurement/payments', function () {
        $user = request()->user();
        abort_unless($user !== null, 401);
        abort_unless($user->can('system.procurement.view'), 403);
        return Inertia::render('Procurement/Index', ['userName' => $user->name, 'userEmail' => $user->email, 'initialTab' => 'payments']);
    })->name('procurement.payments');

    Route::get('/procurement/returns', function () {
        $user = request()->user();
        abort_unless($user !== null, 401);
        abort_unless($user->can('system.procurement.view'), 403);
        return Inertia::render('Procurement/Index', ['userName' => $user->name, 'userEmail' => $user->email, 'initialTab' => 'returns']);
    })->name('procurement.returns');

    Route::get('/procurement/grni-reconciliation', function () {
        $user = request()->user();
        abort_unless($user !== null, 401);
        abort_unless($user->can('system.procurement.view'), 403);
        return Inertia::render('Procurement/Index', ['userName' => $user->name, 'userEmail' => $user->email, 'initialTab' => 'grni']);
    })->name('procurement.grni-reconciliation');

    /*
    |--------------------------------------------------------------------------
    | Sales Tax Rates Pages
    |--------------------------------------------------------------------------
    |
    | Page routes render the SalesTax workspace. Data mutations and reads
    | remain on the existing /api/v1/backend/sales-tax API endpoints.
    |
    */

    Route::get('/sales-tax', function () {
        $user = request()->user();
        abort_unless($user !== null, 401);
        abort_unless($user->can('system.sales_tax.view'), 403);

        return Inertia::render('SalesTax/Index', [
            'userName' => $user->name,
            'userEmail' => $user->email,
            'initialTab' => 'overview',
        ]);
    })->name('sales-tax.index');

    Route::get('/sales-tax/rates', function () {
        $user = request()->user();
        abort_unless($user !== null, 401);
        abort_unless($user->can('system.sales_tax.view'), 403);

        return Inertia::render('SalesTax/Index', [
            'userName' => $user->name,
            'userEmail' => $user->email,
            'initialTab' => 'rates',
        ]);
    })->name('sales-tax.rates');

    Route::get('/sales-tax/calculator', function () {
        $user = request()->user();
        abort_unless($user !== null, 401);
        abort_unless($user->can('system.sales_tax.calculate'), 403);

        return Inertia::render('SalesTax/Index', [
            'userName' => $user->name,
            'userEmail' => $user->email,
            'initialTab' => 'calculator',
        ]);
    })->name('sales-tax.calculator');

    Route::get('/sales-tax/reports', function () {
        $user = request()->user();
        abort_unless($user !== null, 401);
        abort_unless($user->can('system.sales_tax.reports.view'), 403);

        return Inertia::render('SalesTax/Index', [
            'userName' => $user->name,
            'userEmail' => $user->email,
            'initialTab' => 'reports',
        ]);
    })->name('sales-tax.reports');

    Route::get('/finance', function () {
        $user = request()->user();
        abort_unless($user !== null, 401);
        abort_unless($user->can('system.finance.view'), 403);

        return Inertia::render('Finance/Index', [
            'userName' => $user->name,
            'userEmail' => $user->email,
            'initialTab' => 'overview',
        ]);
    })->name('finance.index');

    Route::get('/finance/transactions', function () {
        $user = request()->user();
        abort_unless($user !== null, 401);
        abort_unless($user->can('system.finance.transactions.view'), 403);

        return Inertia::render('Finance/Index', [
            'userName' => $user->name,
            'userEmail' => $user->email,
            'initialTab' => 'transactions',
        ]);
    })->name('finance.transactions');

    Route::get('/finance/accounts', function () {
        $user = request()->user();
        abort_unless($user !== null, 401);
        abort_unless($user->can('system.finance.view'), 403);

        return Inertia::render('Finance/Index', [
            'userName' => $user->name,
            'userEmail' => $user->email,
            'initialTab' => 'accounts',
        ]);
    })->name('finance.accounts');

    Route::get('/finance/journals', function () {
        $user = request()->user();
        abort_unless($user !== null, 401);
        abort_unless($user->can('system.finance.journals.view'), 403);

        return Inertia::render('Finance/Index', [
            'userName' => $user->name,
            'userEmail' => $user->email,
            'initialTab' => 'journals',
        ]);
    })->name('finance.journals');

    Route::get('/finance/controlled-accounting', function () {
        $user = request()->user();
        abort_unless($user !== null, 401);
        abort_unless(
            $user->can('system.finance.opening_balances.view') ||
            $user->can('system.finance.company_adjustments.view'),
            403,
        );

        return Inertia::render('Finance/Index', [
            'userName' => $user->name,
            'userEmail' => $user->email,
            'initialTab' => 'controlled',
        ]);
    })->name('finance.controlled-accounting');

    Route::get('/finance/statements', function () {
        $user = request()->user();
        abort_unless($user !== null, 401);
        abort_unless($user->can('system.finance.view'), 403);
        return Inertia::render('Finance/Statements', ['userName' => $user->name, 'userEmail' => $user->email]);
    })->name('finance.statements');

    /*
    |--------------------------------------------------------------------------
    | Inventory Pages
    |--------------------------------------------------------------------------
    */

    Route::get('/inventory', function () {
        $user = request()->user();

        abort_unless($user !== null, 401);

        abort_unless(
            $user->can('system.inventory.view'),
            403,
        );

        return Inertia::render('Inventory/Index', [
            'userName' => $user->name,
            'userEmail' => $user->email,
        ]);
    })->name('inventory.index');

    Route::get('/inventory/reservations', function () {
        $user = request()->user();
        abort_unless($user !== null, 401);
        abort_unless($user->can('system.inventory.view'), 403);

        return Inertia::render('Inventory/Reservations', [
            'userName' => $user->name,
            'userEmail' => $user->email,
            'canManageReservations' => $user->can('system.inventory.reservations.manage'),
        ]);
    })->name('inventory.reservations');

    Route::get('/inventory/low-stock', function () {
        $user = request()->user();

        abort_unless($user !== null, 401);

        abort_unless(
            $user->can('system.inventory.view'),
            403,
        );

        return Inertia::render('Inventory/LowStock', [
            'userName' => $user->name,
            'userEmail' => $user->email,
        ]);
    })->name('inventory.low-stock');

    Route::get('/inventory/movements', function () {
        $user = request()->user();

        abort_unless($user !== null, 401);

        abort_unless(
            $user->can('system.inventory.view'),
            403,
        );

        return Inertia::render('Inventory/Movements', [
            'userName' => $user->name,
            'userEmail' => $user->email,
        ]);
    })->name('inventory.movements');

    Route::get('/inventory/operations', function () {
        $user = request()->user();

        abort_unless($user !== null, 401);
        abort_unless(
            $user->can('system.inventory.view'),
            403,
        );

        return Inertia::render('Inventory/Operations', [
            'userName' => $user->name,
            'userEmail' => $user->email,
        ]);
    })->name('inventory.operations');

    /*
    |--------------------------------------------------------------------------
    | Business Locations
    |--------------------------------------------------------------------------
    |
    | Business location pages are rendered through Inertia.
    | Location data itself is handled through protected API endpoints.
    |
    | Page authorization is intentionally aligned with the corresponding
    | location permission so users cannot open a page they cannot use.
    |
    */

    Route::get('/locations', function () {
        $user = request()->user();

        abort_unless($user !== null, 401);

        abort_unless(
            $user->can('system.locations.view'),
            403,
        );

        return Inertia::render('Locations/Index', [
            'userName' => $user->name,
            'userEmail' => $user->email,
        ]);
    })->name('locations.index');

    Route::get('/locations/{location}/edit', function () {
        $user = request()->user();

        abort_unless($user !== null, 401);

        abort_unless(
            $user->can('system.locations.update'),
            403,
        );

        return Inertia::render('Locations/Edit', [
            'userName' => $user->name,
            'userEmail' => $user->email,
        ]);
    })->name('locations.edit');

    Route::get('/locations/{location}', function () {
        $user = request()->user();

        abort_unless($user !== null, 401);

        abort_unless(
            $user->can('system.locations.view'),
            403,
        );

        return Inertia::render('Locations/Show', [
            'userName' => $user->name,
            'userEmail' => $user->email,
        ]);
    })->name('locations.show');

    /*
    |--------------------------------------------------------------------------
    | Developer
    |--------------------------------------------------------------------------
    |
    | Developer-level platform management pages.
    |
    | Authorization is enforced server-side through the module
    | management permission. Developer users receive unrestricted
    | access through the application's AuthorizationService.
    |
    */

    Route::get('/developer/api-providers', function () {
        $user = request()->user();
        abort_unless($user !== null, 401);
        abort_unless($user->can('system.api_providers.view'), 403);

        return Inertia::render('Developer/ApiProviders', [
            'userName' => $user->name,
            'userEmail' => $user->email,
        ]);
    })->name('developer.api-providers');

    Route::get('/developer/console', function () {
        $user = request()->user();
        abort_unless($user !== null, 401);
        abort_unless(app(AuthorizationService::class)->isDeveloper($user), 403);

        return Inertia::render('Developer/Console', [
            'userName' => $user->name,
            'userEmail' => $user->email,
        ]);
    })->name('developer.console');

    Route::get('/developer/feature-flags', function () {
        $user = request()->user();
        abort_unless($user !== null, 401);
        abort_unless(app(AuthorizationService::class)->isDeveloper($user), 403);

        return Inertia::render('Developer/FeatureFlags', [
            'userName' => $user->name,
            'userEmail' => $user->email,
        ]);
    })->name('developer.feature-flags');

    Route::get('/developer/menu-registry', function () {
        $user = request()->user();
        abort_unless($user !== null, 401);
        abort_unless(app(AuthorizationService::class)->isDeveloper($user), 403);

        return Inertia::render('Developer/MenuRegistry', [
            'userName' => $user->name,
            'userEmail' => $user->email,
        ]);
    })->name('developer.menu-registry');

    Route::get('/developer/modules', function () {
        $user = request()->user();

        abort_unless($user !== null, 401);

        abort_unless(
            $user->can('system.modules.view'),
            403,
        );

        return Inertia::render('Developer/Modules', [
            'userName' => $user->name,
            'userEmail' => $user->email,
        ]);
    })->name('developer.modules');

    /*
    |--------------------------------------------------------------------------
    | Settings
    |--------------------------------------------------------------------------
    |
    | Settings pages are rendered through Inertia.
    | Settings data is handled independently through API endpoints.
    |
    */

    /*
    |--------------------------------------------------------------------------
    | Role & Permissions
    |--------------------------------------------------------------------------
    |
    | Dedicated access-control management page.
    |
    */

    Route::get('/settings/roles-permissions', RolesPermissionsController::class)
        ->name('roles-permissions');

    /*
    |--------------------------------------------------------------------------
    | Activity Logs
    |--------------------------------------------------------------------------
    |
    | Activity log management page.
    |
    | Authorization is checked before the Inertia page is rendered.
    |
    */

    Route::get('/settings/activity-logs', function () {
        $user = request()->user();

        abort_unless($user !== null, 401);

        abort_unless(
            $user->can('system.activity_logs.view'),
            403,
        );

        return Inertia::render('ActivityLogs/Index', [
            'userName' => $user->name,
            'userEmail' => $user->email,
        ]);
    })->name('activity-logs');

    /*
    |--------------------------------------------------------------------------
    | System Settings
    |--------------------------------------------------------------------------
    |
    | Dedicated system settings page.
    |
    | The page itself is rendered through Inertia.
    | Settings data is loaded by:
    |
    |     GET /api/v1/backend/settings/system
    |
    */

    Route::get('/settings/system', function () {
        $user = request()->user();

        abort_unless($user !== null, 401);

        abort_unless(
            $user->can('system.settings.view'),
            403,
        );

        return Inertia::render('Settings/System', [
            'userName' => $user->name,
            'userEmail' => $user->email,
        ]);
    })->name('settings.system');

    /*
    |--------------------------------------------------------------------------
    | User Management
    |--------------------------------------------------------------------------
    |
    | User management pages rendered through Inertia.
    |
    */

    Route::get('/users', [UserPageController::class, 'index'])
        ->name('users.index');

    Route::get('/users/create', [UserPageController::class, 'create'])
        ->name('users.create');

    Route::get('/users/{user}/edit', [UserPageController::class, 'edit'])
        ->name('users.edit');

    Route::get('/users/{user}', [UserPageController::class, 'show'])
        ->name('users.show');

});
