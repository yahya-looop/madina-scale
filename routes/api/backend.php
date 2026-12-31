<?php

use App\Http\Controllers\MessagingController;
use App\Http\Controllers\PaymentGatewayConfigController;
use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\ApiProviderController;
use App\Http\Controllers\AttributeController;
use App\Http\Controllers\AttributeValueController;
use App\Http\Controllers\B2BController;
use App\Http\Controllers\BrandController;
use App\Http\Controllers\BusinessAnalyticsController;
use App\Http\Controllers\CmsContentController;
use App\Http\Controllers\CmsPageController;
use App\Http\Controllers\CmsSiteSettingsController;
use App\Http\Controllers\ControlledAccountingController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\CustomerAudienceController;
use App\Http\Controllers\CustomerLocationSuggestionController;
use App\Http\Controllers\FeatureFlagController;
use App\Http\Controllers\FinanceController;
use App\Http\Controllers\FinancialStatementController;
use App\Http\Controllers\BankReconciliationController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\InventoryReservationController;
use App\Http\Controllers\InventoryTransferController;
use App\Http\Controllers\LeadController;
use App\Http\Controllers\LocationAssignmentController;
use App\Http\Controllers\LocationController;
use App\Http\Controllers\MarketingController;
use App\Http\Controllers\MenuRegistryController;
use App\Http\Controllers\ModuleController;
use App\Http\Controllers\OrderOperationsController;
use App\Http\Controllers\FraudManagementController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\StorefrontGatewayRefundController;
use App\Http\Controllers\SslCommerzSettlementController;
use App\Http\Controllers\PermissionController;
use App\Http\Controllers\PricingPromotionController;
use App\Http\Controllers\ProcurementController;
use App\Http\Controllers\ProductCategoryController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProductMediaController;
use App\Http\Controllers\ProductVariantController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\SalesOrderController;
use App\Http\Controllers\SalesTaxController;
use App\Http\Controllers\SalesCrmWorkspaceController;
use App\Http\Controllers\SalesReturnController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SeoManagementController;
use App\Http\Controllers\ShippingDeliveryController;
use App\Http\Controllers\CourierProviderController;
use App\Http\Controllers\CourierCodSettlementController;
use App\Http\Controllers\UnitController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\UserGuideController;
use App\Http\Controllers\WarrantyServiceController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])->group(function () {

    // Unified topbar workspace: search, non-message alerts and calendar tasks.
    Route::get('/workspace/search', [\App\Http\Controllers\GlobalWorkspaceController::class, 'search']);
    Route::get('/workspace/notifications', [\App\Http\Controllers\GlobalWorkspaceController::class, 'notifications']);
    Route::post('/workspace/notifications/{notification}/read', [\App\Http\Controllers\GlobalWorkspaceController::class, 'markNotificationRead']);
    Route::get('/workspace/calendar', [\App\Http\Controllers\GlobalWorkspaceController::class, 'calendarIndex']);
    Route::get('/workspace/calendar/users', [\App\Http\Controllers\GlobalWorkspaceController::class, 'calendarUsers']);
    Route::get('/workspace/calendar/customers', [\App\Http\Controllers\GlobalWorkspaceController::class, 'calendarCustomers']);
    Route::post('/workspace/calendar', [\App\Http\Controllers\GlobalWorkspaceController::class, 'calendarStore']);
    Route::patch('/workspace/calendar/{event}', [\App\Http\Controllers\GlobalWorkspaceController::class, 'calendarUpdate']);
    Route::delete('/workspace/calendar/{event}', [\App\Http\Controllers\GlobalWorkspaceController::class, 'calendarDelete']);


    Route::prefix('messaging')->group(function (): void {
        Route::get('/conversations', [MessagingController::class, 'staffIndex']);
        Route::get('/users', [MessagingController::class, 'staffUsers']);
        Route::post('/internal', [MessagingController::class, 'staffCreateInternal']);
        Route::get('/conversations/{conversation}/messages', [MessagingController::class, 'staffMessages']);
        Route::post('/conversations/{conversation}/messages', [MessagingController::class, 'staffSend']);
        Route::post('/conversations/{conversation}/assign-to-me', [MessagingController::class, 'assignToMe']);
        Route::patch('/conversations/{conversation}/status', [MessagingController::class, 'updateConversationStatus']);
        Route::post('/conversations/{conversation}/read', [MessagingController::class, 'staffRead']);
        Route::post('/conversations/{conversation}/typing', [MessagingController::class, 'staffTyping']);
        Route::get('/conversations/{conversation}/status', [MessagingController::class, 'staffStatus']);
    });


    /*
    |--------------------------------------------------------------------------
    | Sales CRM — Lead management and activity history
    |--------------------------------------------------------------------------
    */
    Route::get('/leads/assignment-options', [LeadController::class, 'assignmentOptions'])->middleware('permission:system.crm.leads.view');
    Route::get('/leads', [LeadController::class, 'index'])->middleware('permission:system.crm.leads.view');
    Route::post('/leads', [LeadController::class, 'store'])->middleware('permission:system.crm.leads.create');
    Route::post('/leads/{lead}/convert-with-order', [LeadController::class, 'convertWithOrder'])
        ->middleware(['permission:system.customers.create', 'permission:system.orders.create']);
    Route::get('/leads/{lead}', [LeadController::class, 'show'])->middleware('permission:system.crm.leads.view');
    Route::put('/leads/{lead}', [LeadController::class, 'update'])->middleware('permission:system.crm.leads.update');
    Route::post('/leads/{lead}/assignment', [LeadController::class, 'assign'])->middleware('permission:system.crm.leads.update');
    Route::delete('/leads/{lead}', [LeadController::class, 'destroy'])->middleware('permission:system.crm.leads.delete');
    Route::post('/leads/{lead}/activities', [LeadController::class, 'storeActivity'])->middleware('permission:system.crm.activities.create');

    /*
    |--------------------------------------------------------------------------
    | Sales CRM — customer feedback, order outcomes and support
    |--------------------------------------------------------------------------
    */
    Route::get('/crm/feedback/orders', [SalesCrmWorkspaceController::class, 'deliveredOrders'])
        ->middleware('permission:system.crm.feedback.view');
    Route::get('/crm/feedback/orders/{order}', [SalesCrmWorkspaceController::class, 'feedbackHistory'])
        ->middleware('permission:system.crm.feedback.view');
    Route::post('/crm/feedback/orders/{order}', [SalesCrmWorkspaceController::class, 'storeFeedback'])
        ->middleware('permission:system.crm.feedback.create');

    Route::get('/crm/returns-cancellations', [SalesCrmWorkspaceController::class, 'returnsAndCancellations'])
        ->middleware('permission:system.crm.returns.view');

    Route::get('/crm/support', [SalesCrmWorkspaceController::class, 'supportIndex'])
        ->middleware('permission:system.crm.support.view');
    Route::post('/crm/support', [SalesCrmWorkspaceController::class, 'storeSupport'])
        ->middleware('permission:system.crm.support.create');
    Route::get('/crm/support/{ticket}', [SalesCrmWorkspaceController::class, 'supportDetail'])
        ->middleware('permission:system.crm.support.view');
    Route::patch('/crm/support/{ticket}', [SalesCrmWorkspaceController::class, 'updateSupport'])
        ->middleware('permission:system.crm.support.update');

    /*
    |--------------------------------------------------------------------------
    | Pricing & Promotions / Flash Sales
    |--------------------------------------------------------------------------
    */
    Route::get('/pricing/options', [PricingPromotionController::class, 'options'])->middleware('permission:system.pricing.view');
    Route::post('/pricing/quote', [PricingPromotionController::class, 'quotePromotion'])->middleware('permission:system.pricing.view');
    Route::get('/pricing/promotions', [PricingPromotionController::class, 'promotions'])->middleware('permission:system.pricing.view');
    Route::post('/pricing/promotions', [PricingPromotionController::class, 'storePromotion'])->middleware('permission:system.pricing.create');
    Route::put('/pricing/promotions/{promotion}', [PricingPromotionController::class, 'updatePromotion'])->middleware('permission:system.pricing.update');
    Route::delete('/pricing/promotions/{promotion}', [PricingPromotionController::class, 'deletePromotion'])->middleware('permission:system.pricing.delete');
    Route::get('/pricing/flash-sales', [PricingPromotionController::class, 'flashSales'])->middleware('permission:system.pricing.view');
    Route::post('/pricing/flash-sales', [PricingPromotionController::class, 'storeFlashSale'])->middleware('permission:system.pricing.create');
    Route::put('/pricing/flash-sales/{flashSale}', [PricingPromotionController::class, 'updateFlashSale'])->middleware('permission:system.pricing.update');
    Route::delete('/pricing/flash-sales/{flashSale}', [PricingPromotionController::class, 'deleteFlashSale'])->middleware('permission:system.pricing.delete');

    /*
    |--------------------------------------------------------------------------
    | B2B & Wholesale — business accounts and quotations
    |--------------------------------------------------------------------------
    */
    Route::get('/b2b/options', [B2BController::class, 'options'])->middleware('permission:system.b2b.view');
    Route::get('/b2b/accounts', [B2BController::class, 'index'])->middleware('permission:system.b2b.view');
    Route::post('/b2b/accounts', [B2BController::class, 'store'])->middleware('permission:system.b2b.create');
    Route::get('/b2b/accounts/{account}', [B2BController::class, 'show'])->middleware('permission:system.b2b.view');
    Route::put('/b2b/accounts/{account}', [B2BController::class, 'update'])->middleware('permission:system.b2b.update');
    Route::delete('/b2b/accounts/{account}', [B2BController::class, 'destroy'])->middleware('permission:system.b2b.delete');
    Route::get('/b2b/rfqs', [B2BController::class, 'rfqs'])->middleware('permission:system.b2b.view');
    Route::patch('/b2b/rfqs/{rfq}', [B2BController::class, 'updateRfq'])->middleware('permission:system.b2b.update');
    Route::get('/b2b/quotes', [B2BController::class, 'quotes'])->middleware('permission:system.b2b.view');
    Route::post('/b2b/quotes', [B2BController::class, 'storeQuote'])->middleware('permission:system.b2b.create');
    Route::get('/b2b/quotes/{quote}', [B2BController::class, 'showQuote'])->middleware('permission:system.b2b.view');
    Route::post('/b2b/quotes/{quote}/revisions', [B2BController::class, 'reviseQuote'])->middleware('permission:system.b2b.update');
    Route::patch('/b2b/quotes/{quote}/status', [B2BController::class, 'updateQuoteStatus'])->middleware('permission:system.b2b.update');
    Route::post('/b2b/quotes/{quote}/convert-to-order', [B2BController::class, 'convertQuoteToOrder'])->middleware(['permission:system.b2b.update', 'permission:system.orders.create']);

    /*
    |--------------------------------------------------------------------------
    | Customers
    |--------------------------------------------------------------------------
    */
    Route::get('/customers/options', [CustomerController::class, 'options'])->middleware('permission:system.orders.create');
    Route::get('/customer-location-suggestions', [CustomerLocationSuggestionController::class, 'index'])->middleware('permission:system.customers.view');
    Route::post('/customer-location-suggestions', [CustomerLocationSuggestionController::class, 'store'])->middleware('permission:system.customers.create');
    Route::get('/customers', [CustomerController::class, 'index'])->middleware('permission:system.customers.view');
    Route::get('/customers/{customer}', [CustomerController::class, 'show'])->middleware('permission:system.customers.view');
    Route::post('/customers', [CustomerController::class, 'store'])->middleware('permission:system.customers.create');
    Route::put('/customers/{customer}', [CustomerController::class, 'update'])->middleware('permission:system.customers.update');
    Route::delete('/customers/{customer}', [CustomerController::class, 'destroy'])->middleware('permission:system.customers.delete');
    Route::get('/customer-groups', [CustomerAudienceController::class, 'groups'])->middleware('permission:system.customers.view');
    Route::post('/customer-groups', [CustomerAudienceController::class, 'storeGroup'])->middleware('permission:system.customers.create');
    Route::put('/customer-groups/{group}', [CustomerAudienceController::class, 'updateGroup'])->middleware('permission:system.customers.update');
    Route::delete('/customer-groups/{group}', [CustomerAudienceController::class, 'deleteGroup'])->middleware('permission:system.customers.delete');
    Route::get('/customer-groups/{group}/members', [CustomerAudienceController::class, 'groupMembers'])->middleware('permission:system.customers.view');
    Route::put('/customer-groups/{group}/members', [CustomerAudienceController::class, 'syncMembers'])->middleware('permission:system.customers.update');
    Route::get('/customer-segments', [CustomerAudienceController::class, 'segments'])->middleware('permission:system.customers.view');
    Route::post('/customer-segments', [CustomerAudienceController::class, 'storeSegment'])->middleware('permission:system.customers.create');
    Route::put('/customer-segments/{segment}', [CustomerAudienceController::class, 'updateSegment'])->middleware('permission:system.customers.update');
    Route::delete('/customer-segments/{segment}', [CustomerAudienceController::class, 'deleteSegment'])->middleware('permission:system.customers.delete');
    Route::get('/customer-segments/{segment}/preview', [CustomerAudienceController::class, 'segmentPreview'])->middleware('permission:system.customers.view');

    /*
    |--------------------------------------------------------------------------
    | Orders — API-first foundation for web and future mobile clients
    |--------------------------------------------------------------------------
    */
    Route::get('/orders/options', [SalesOrderController::class, 'options'])
        ->middleware('permission:system.orders.create');
    Route::get('/orders/{order}/edit-options', [SalesOrderController::class, 'editOptions'])
        ->middleware('permission:system.orders.update');
    Route::get('/orders', [SalesOrderController::class, 'index'])
        ->middleware('permission:system.orders.view');
    Route::post('/orders', [SalesOrderController::class, 'store'])
        ->middleware('permission:system.orders.create');
    Route::put('/orders/{order}', [SalesOrderController::class, 'update'])
        ->middleware('permission:system.orders.update');
    Route::get('/orders/{order}', [SalesOrderController::class, 'show'])
        ->middleware('permission:system.orders.view');
    Route::post('/orders/{order}/adjustments', [SalesOrderController::class, 'adjust'])
        ->middleware('permission:system.orders.update');
    Route::post('/orders/{order}/adjustments/{adjustment}/settlements', [SalesOrderController::class, 'settleAdjustment'])
        ->middleware('permission:system.orders.update');
    Route::post('/orders/{order}/confirm', [SalesOrderController::class, 'confirm'])
        ->middleware('permission:system.orders.confirm');
    Route::post('/orders/{order}/process', [SalesOrderController::class, 'process'])
        ->middleware('permission:system.orders.fulfill');
    Route::post('/orders/{order}/cancel', [SalesOrderController::class, 'cancel'])
        ->middleware('permission:system.orders.cancel');
    Route::post('/orders/{order}/fulfill', [SalesOrderController::class, 'fulfill'])
        ->middleware('permission:system.orders.fulfill');
    Route::post('/orders/{order}/delivery-status', [SalesOrderController::class, 'transitionDeliveryStatus'])
        ->middleware('permission:system.orders.shipment.manage');

    Route::get('/fraud-management/overview', [FraudManagementController::class, 'overview'])->middleware('permission:system.orders.risk.manage');
    Route::post('/fraud-management/ip-restrictions', [FraudManagementController::class, 'blockIp'])->middleware('permission:system.orders.risk.manage');
    Route::post('/fraud-management/ip-restrictions/{restriction}/release', [FraudManagementController::class, 'releaseIp'])->middleware('permission:system.orders.risk.manage');
    Route::put('/fraud-management/automation-settings', [FraudManagementController::class, 'updateAutomationSettings'])->middleware('permission:system.orders.risk.manage');

    Route::post('/orders/{order}/risk-assessment', [OrderOperationsController::class, 'assessRisk'])
        ->middleware('permission:system.orders.risk.manage');
    Route::get('/orders/{order}/customer-courier-history', [OrderOperationsController::class, 'customerCourierHistory'])
        ->middleware('permission:system.orders.view');
    Route::post('/orders/{order}/customer-courier-history/refresh', [OrderOperationsController::class, 'refreshCustomerCourierHistory'])
        ->middleware('permission:system.orders.risk.manage');
    Route::post('/orders/risk-assessments/{assessment}/review', [OrderOperationsController::class, 'reviewRisk'])
        ->middleware('permission:system.orders.risk.manage');
    Route::post('/orders/{order}/phone-verification/request', [OrderOperationsController::class, 'requestPhoneVerification'])
        ->middleware('permission:system.orders.communication.manage');
    Route::post('/orders/{order}/phone-verification/verify', [OrderOperationsController::class, 'verifyPhone'])
        ->middleware('permission:system.orders.communication.manage');
    Route::post('/orders/{order}/sms', [OrderOperationsController::class, 'sendSms'])
        ->middleware('permission:system.orders.communication.manage');
    Route::get('/orders/{order}/shipments', [OrderOperationsController::class, 'shipments'])
        ->middleware('permission:system.orders.view');
    Route::post('/orders/{order}/shipments', [OrderOperationsController::class, 'bookShipment'])
        ->middleware('permission:system.orders.shipment.manage');
    Route::post('/orders/{order}/shipments/{shipment}/retry', [OrderOperationsController::class, 'retryShipment'])
        ->middleware('permission:system.orders.shipment.manage');
    Route::post('/orders/{order}/shipments/manual', [OrderOperationsController::class, 'manualBookShipment'])
        ->middleware('permission:system.orders.shipment.manage');
    Route::post('/orders/{order}/shipments/{shipment}/return-request', [OrderOperationsController::class, 'requestShipmentReturn'])
        ->middleware('permission:system.orders.shipment.manage');

    /*
    |--------------------------------------------------------------------------
    | Procurement & Suppliers — purchase-to-pay operations
    |--------------------------------------------------------------------------
    */
    Route::get('/procurement/overview', [ProcurementController::class, 'overview'])->middleware('permission:system.procurement.view');
    Route::get('/procurement/suppliers/export', [ProcurementController::class, 'exportSuppliers'])->middleware('permission:system.procurement.view');
    Route::get('/procurement/suppliers/{supplier}', [ProcurementController::class, 'showSupplier'])->middleware('permission:system.procurement.view');
    Route::post('/procurement/suppliers', [ProcurementController::class, 'storeSupplier'])->middleware('permission:system.procurement.suppliers.manage');
    Route::put('/procurement/suppliers/{supplier}', [ProcurementController::class, 'updateSupplier'])->middleware('permission:system.procurement.suppliers.manage');
    Route::post('/procurement/suppliers/{supplier}/contacts', [ProcurementController::class, 'storeSupplierContact'])->middleware('permission:system.procurement.suppliers.manage');
    Route::put('/procurement/suppliers/{supplier}/contacts/{contact}', [ProcurementController::class, 'updateSupplierContact'])->middleware('permission:system.procurement.suppliers.manage');
    Route::delete('/procurement/suppliers/{supplier}/contacts/{contact}', [ProcurementController::class, 'deleteSupplierContact'])->middleware('permission:system.procurement.suppliers.manage');
    Route::post('/procurement/suppliers/{supplier}/documents', [ProcurementController::class, 'storeSupplierDocument'])->middleware('permission:system.procurement.suppliers.manage');
    Route::get('/procurement/suppliers/{supplier}/documents/{document}/download', [ProcurementController::class, 'downloadSupplierDocument'])->middleware('permission:system.procurement.view');
    Route::delete('/procurement/suppliers/{supplier}/documents/{document}', [ProcurementController::class, 'deleteSupplierDocument'])->middleware('permission:system.procurement.suppliers.manage');
    Route::post('/procurement/requisitions', [ProcurementController::class, 'storeRequisition'])->middleware('permission:system.procurement.requisitions.create');
    Route::post('/procurement/requisitions/{requisition}/submit', [ProcurementController::class, 'submitRequisition'])->middleware('permission:system.procurement.requisitions.create');
    Route::post('/procurement/requisitions/{requisition}/reject', [ProcurementController::class, 'rejectRequisition'])->middleware('permission:system.procurement.requisitions.approve');
    Route::post('/procurement/requisitions/{requisition}/cancel', [ProcurementController::class, 'cancelRequisition'])->middleware('permission:system.procurement.requisitions.create');
    Route::post('/procurement/requisitions/{requisition}/approve', [ProcurementController::class, 'approveRequisition'])->middleware('permission:system.procurement.requisitions.approve');
    Route::post('/procurement/orders', [ProcurementController::class, 'storePurchaseOrder'])->middleware('permission:system.procurement.orders.create');
    Route::post('/procurement/orders/{purchaseOrder}/submit', [ProcurementController::class, 'submitPurchaseOrder'])->middleware('permission:system.procurement.orders.create');
    Route::post('/procurement/orders/{purchaseOrder}/reject', [ProcurementController::class, 'rejectPurchaseOrder'])->middleware('permission:system.procurement.orders.approve');
    Route::post('/procurement/orders/{purchaseOrder}/cancel', [ProcurementController::class, 'cancelPurchaseOrder'])->middleware('permission:system.procurement.orders.create');
    Route::post('/procurement/orders/{purchaseOrder}/approve', [ProcurementController::class, 'approvePurchaseOrder'])->middleware('permission:system.procurement.orders.approve');
    Route::post('/procurement/orders/{purchaseOrder}/revisions', [ProcurementController::class, 'requestPurchaseOrderRevision'])->middleware('permission:system.procurement.orders.create');
    Route::post('/procurement/order-revisions/{revision}/approve', [ProcurementController::class, 'approvePurchaseOrderRevision'])->middleware('permission:system.procurement.orders.approve');
    Route::post('/procurement/order-revisions/{revision}/reject', [ProcurementController::class, 'rejectPurchaseOrderRevision'])->middleware('permission:system.procurement.orders.approve');
    Route::post('/procurement/orders/{purchaseOrder}/receive', [ProcurementController::class, 'receiveGoods'])->middleware('permission:system.procurement.receiving.manage');
    Route::post('/procurement/orders/{purchaseOrder}/invoices', [ProcurementController::class, 'storeInvoice'])->middleware('permission:system.procurement.invoices.manage');
    Route::post('/procurement/invoices/{invoice}/post', [ProcurementController::class, 'postInvoice'])->middleware('permission:system.procurement.invoices.manage');
    Route::post('/procurement/invoices/{invoice}/payments', [ProcurementController::class, 'payInvoice'])->middleware('permission:system.procurement.payments.manage');
    Route::post('/procurement/invoices/{invoice}/returns', [ProcurementController::class, 'returnToSupplier'])->middleware('permission:system.procurement.returns.manage');

    /*
    |--------------------------------------------------------------------------
    | Accounts & Finance — double-entry ledger
    |--------------------------------------------------------------------------
    */
    Route::get('/reports/data', [ReportController::class, 'data'])->middleware('permission:system.reports.view');
    Route::get('/reports/export', [ReportController::class, 'export'])->middleware('permission:system.reports.export');

    /*
    |--------------------------------------------------------------------------
    | Warranty & Service — after-sales operations
    |--------------------------------------------------------------------------
    */
    Route::get('/warranty-service', [WarrantyServiceController::class, 'index'])->middleware('permission:system.warranty.view');
    Route::get('/warranty-service/options', [WarrantyServiceController::class, 'options'])->middleware('permission:system.warranty.view');
    Route::post('/warranty-service/warranties', [WarrantyServiceController::class, 'registerWarranty'])->middleware('permission:system.warranty.create');
    Route::post('/warranty-service/tickets', [WarrantyServiceController::class, 'createTicket'])->middleware('permission:system.warranty.create');
    Route::put('/warranty-service/tickets/{ticket}', [WarrantyServiceController::class, 'updateTicket']);
    Route::post('/warranty-service/tickets/{ticket}/parts', [WarrantyServiceController::class, 'addPart'])->middleware('permission:system.warranty.process');

    Route::get('/payments/gateway-config/sslcommerz', [PaymentGatewayConfigController::class, 'show'])->middleware('permission:system.payments.view');
    Route::put('/payments/gateway-config/sslcommerz', [PaymentGatewayConfigController::class, 'update'])->middleware('permission:system.payments.update');
    Route::get('/payments', [PaymentController::class, 'index'])->middleware('permission:system.payments.view');
    Route::get('/payments/options', [PaymentController::class, 'options'])->middleware('permission:system.payments.view');
    Route::get('/payments/storefront-bank-transfers', [PaymentController::class, 'storefrontBankTransfers'])->middleware('permission:system.payments.view');
    Route::get('/payments/storefront-gateway', [PaymentController::class, 'storefrontGatewayPayments'])->middleware('permission:system.payments.view');
    Route::get('/payments/sslcommerz-settlements/options', [SslCommerzSettlementController::class, 'options'])->middleware('permission:system.payments.view');
    Route::get('/payments/sslcommerz-settlements', [SslCommerzSettlementController::class, 'index'])->middleware('permission:system.payments.view');
    Route::post('/payments/sslcommerz-settlements', [SslCommerzSettlementController::class, 'store'])->middleware('permission:system.payments.update');
    Route::post('/payments/sslcommerz-settlements/{settlement}/reconcile', [SslCommerzSettlementController::class, 'reconcile'])->middleware('permission:system.payments.update');
    Route::post('/payments/sslcommerz-settlements/{settlement}/void', [SslCommerzSettlementController::class, 'void'])->middleware('permission:system.payments.update');
    Route::post('/payments/storefront-bank-transfers/{order}/approve', [PaymentController::class, 'approveStorefrontBankTransfer'])->middleware('permission:system.payments.update');
    Route::post('/payments/storefront-bank-transfers/{order}/receive', [PaymentController::class, 'receiveStorefrontBankTransfer'])->middleware('permission:system.payments.create');
    Route::post('/payments/receipts', [PaymentController::class, 'storeReceipt'])->middleware('permission:system.payments.create');
    Route::get('/payments/{payment}/allocations', [PaymentController::class, 'allocations'])->middleware('permission:system.payments.view');
    Route::post('/payments/{payment}/allocations', [PaymentController::class, 'allocate'])->middleware('permission:system.payments.update');
    Route::post('/payments/storefront-gateway/{attempt}/approve-risk', [StorefrontGatewayRefundController::class, 'approveRiskReview'])
        ->middleware('permission:system.payments.update');
    Route::post('/payments/storefront-gateway/{attempt}/refunds', [StorefrontGatewayRefundController::class, 'store'])
        ->middleware('permission:system.payments.update');
    Route::post('/payments/storefront-gateway/refunds/{refund}/refresh', [StorefrontGatewayRefundController::class, 'refresh'])
        ->middleware('permission:system.payments.update');
    Route::post('/payments/storefront-gateway/refunds/{refund}/resolve', [StorefrontGatewayRefundController::class, 'resolve'])
        ->middleware('permission:system.payments.update');

    Route::get('/sales-tax/overview', [SalesTaxController::class, 'overview'])->middleware('permission:system.sales_tax.view');
    Route::get('/sales-tax/rates', [SalesTaxController::class, 'rates'])->middleware('permission:system.sales_tax.view');
    Route::post('/sales-tax/rates', [SalesTaxController::class, 'storeRate'])->middleware('permission:system.sales.tax.manage');
    Route::put('/sales-tax/rates/{salesTaxRate}', [SalesTaxController::class, 'updateRate'])->middleware('permission:system.sales.tax.manage');
    Route::post('/sales-tax/rates/{salesTaxRate}/archive', [SalesTaxController::class, 'archiveRate'])->middleware('permission:system.sales.tax.manage');
    Route::delete('/sales-tax/rates/{salesTaxRate}', [SalesTaxController::class, 'destroyRate'])->middleware('permission:system.sales.tax.manage');
    Route::post('/sales-tax/calculate', [SalesTaxController::class, 'calculate'])->middleware('permission:system.sales_tax.calculate');
    Route::get('/sales-tax/reports', [SalesTaxController::class, 'reports'])->middleware('permission:system.sales_tax.reports.view');

    Route::get('/finance/overview', [FinanceController::class, 'overview'])->middleware('permission:system.finance.view');
    Route::get('/finance/statements', [FinancialStatementController::class, 'index'])->middleware('permission:system.finance.view');
    Route::get('/finance/periods', [FinancialStatementController::class, 'periods'])->middleware('permission:system.finance.periods.view');
    Route::post('/finance/periods', [FinancialStatementController::class, 'createPeriod'])->middleware('permission:system.finance.periods.manage');
    Route::post('/finance/periods/{period}/close', [FinancialStatementController::class, 'close'])->middleware('permission:system.finance.periods.close');
    Route::post('/finance/periods/{period}/reopen', [FinancialStatementController::class, 'reopen'])->middleware('permission:system.finance.periods.reopen');
    Route::get('/finance/periods/{period}/year-end-closings', [FinancialStatementController::class, 'yearEndClosings'])->middleware('permission:system.finance.year_end.view');
    Route::post('/finance/periods/{period}/year-end-close', [FinancialStatementController::class, 'yearEndClose'])->middleware('permission:system.finance.year_end.close');
    Route::get('/finance/bank-reconciliations', [BankReconciliationController::class, 'index'])->middleware('permission:system.finance.bank_reconciliation.view');
    Route::post('/finance/bank-reconciliations', [BankReconciliationController::class, 'store'])->middleware('permission:system.finance.bank_reconciliation.manage');
    Route::post('/finance/bank-reconciliations/{reconciliation}/lines', [BankReconciliationController::class, 'addLine'])->middleware('permission:system.finance.bank_reconciliation.manage');
    Route::get('/finance/bank-reconciliations/{reconciliation}/lines/{line}/candidates', [BankReconciliationController::class, 'candidates'])->middleware('permission:system.finance.bank_reconciliation.view');
    Route::post('/finance/bank-reconciliations/{reconciliation}/lines/{line}/match', [BankReconciliationController::class, 'match'])->middleware('permission:system.finance.bank_reconciliation.manage');
    Route::post('/finance/bank-reconciliations/{reconciliation}/complete', [BankReconciliationController::class, 'complete'])->middleware('permission:system.finance.bank_reconciliation.complete');
    Route::get('/finance/accounts', [FinanceController::class, 'accounts'])->middleware('permission:system.finance.view');
    Route::get('/finance/customer-options', [FinanceController::class, 'customerOptions'])->middleware('permission:system.finance.transactions.create');
    Route::post('/finance/accounts', [FinanceController::class, 'storeAccount'])->middleware('permission:system.finance.accounts.manage');
    Route::put('/finance/accounts/{account}', [FinanceController::class, 'updateAccount'])->middleware('permission:system.finance.accounts.manage');
    Route::get('/finance/journals', [FinanceController::class, 'journals'])->middleware('permission:system.finance.journals.view');
    Route::post('/finance/journals', [FinanceController::class, 'storeJournal'])->middleware('permission:system.finance.journals.create');
    Route::post('/finance/journals/{journal}/post', [FinanceController::class, 'postJournal'])->middleware('permission:system.finance.journals.post');
    Route::get('/finance/transactions', [FinanceController::class, 'transactions'])->middleware('permission:system.finance.transactions.view');
    Route::post('/finance/transactions', [FinanceController::class, 'storeTransaction'])->middleware('permission:system.finance.transactions.create');

    Route::get('/finance/opening-balances', [ControlledAccountingController::class, 'openingBalances'])->middleware('permission:system.finance.opening_balances.view');
    Route::post('/finance/opening-balances', [ControlledAccountingController::class, 'storeOpeningBalance'])->middleware('permission:system.finance.opening_balances.create');
    Route::get('/finance/company-adjustments', [ControlledAccountingController::class, 'companyAdjustments'])->middleware('permission:system.finance.company_adjustments.view');
    Route::post('/finance/company-adjustments', [ControlledAccountingController::class, 'storeCompanyAdjustment'])->middleware('permission:system.finance.company_adjustments.create');
    Route::post('/finance/controlled-accounting/{entry}/approve', [ControlledAccountingController::class, 'approve']);
    Route::post('/finance/controlled-accounting/{entry}/post', [ControlledAccountingController::class, 'post']);
    Route::post('/finance/controlled-accounting/{entry}/reject', [ControlledAccountingController::class, 'reject']);

    Route::get('/shipping/courier-providers', [CourierProviderController::class, 'index'])->middleware('permission:system.shipping.view');
    Route::post('/shipping/courier-providers', [CourierProviderController::class, 'store'])->middleware('permission:system.shipping.update');
    Route::put('/shipping/courier-providers/{provider}', [CourierProviderController::class, 'update'])->middleware('permission:system.shipping.update');
    Route::post('/shipping/courier-providers/{provider}/test-connection', [CourierProviderController::class, 'testConnection'])->middleware('permission:system.shipping.update');
    Route::put('/shipping/courier-providers/{provider}/locations/{location}', [CourierProviderController::class, 'updateLocationSettings'])->middleware('permission:system.shipping.update');
    Route::delete('/shipping/courier-providers/{provider}/locations/{location}', [CourierProviderController::class, 'resetLocationSettings'])->middleware('permission:system.shipping.update');
    Route::delete('/shipping/courier-providers/{provider}', [CourierProviderController::class, 'destroy'])->middleware('permission:system.shipping.update');
    Route::get('/shipping/overview', [ShippingDeliveryController::class, 'index'])->middleware('permission:system.shipping.view');
    Route::get('/shipping/shipments/{shipment}/events', [ShippingDeliveryController::class, 'events'])->middleware('permission:system.shipping.view');
    Route::patch('/shipping/shipments/{shipment}/status', [ShippingDeliveryController::class, 'updateStatus'])->middleware('permission:system.shipping.delivery.manage');
    Route::post('/shipping/shipments/{shipment}/sync-tracking', [ShippingDeliveryController::class, 'syncTracking'])->middleware('permission:system.shipping.delivery.manage');
    Route::get('/shipping/cod-settlements', [CourierCodSettlementController::class, 'index'])->middleware('permission:system.shipping.view');
    Route::get('/shipping/cod-settlements/{settlement}', [CourierCodSettlementController::class, 'show'])->middleware('permission:system.shipping.view');
    Route::post('/shipping/cod-settlements/import', [CourierCodSettlementController::class, 'import'])->middleware('permission:system.shipping.delivery.manage');
    Route::post('/shipping/cod-settlements/{settlement}/lines/{line}/match', [CourierCodSettlementController::class, 'matchLine'])->middleware('permission:system.shipping.delivery.manage');
    Route::post('/shipping/cod-settlements/{settlement}/reconcile', [CourierCodSettlementController::class, 'reconcile'])->middleware(['permission:system.shipping.delivery.manage', 'permission:system.finance.journals.post']);

    Route::get('/sales-returns', [SalesReturnController::class, 'index'])->middleware('permission:system.sales_returns.view');
    Route::get('/sales-returns/options', [SalesReturnController::class, 'options'])->middleware('permission:system.sales_returns.create');
    Route::post('/sales-returns', [SalesReturnController::class, 'store'])->middleware('permission:system.sales_returns.create');

    /*
    |--------------------------------------------------------------------------
    | Users
    |--------------------------------------------------------------------------
    */

    Route::get('/users', [UserController::class, 'index'])
        ->middleware('permission:system.users.view');

    Route::get('/users/options/locations', [UserController::class, 'locationOptions'])
        ->middleware('permission:system.locations.manage');

    Route::get('/users/{user}', [UserController::class, 'show'])
        ->middleware('permission:system.users.view');

    Route::post('/users', [UserController::class, 'store'])
        ->middleware('permission:system.users.create');

    Route::put('/users/{user}', [UserController::class, 'update'])
        ->middleware('permission:system.users.update');

    Route::delete('/users/{user}', [UserController::class, 'destroy']);

    /*
    |--------------------------------------------------------------------------
    | Roles
    |--------------------------------------------------------------------------
    */

    Route::get('/roles', [RoleController::class, 'index'])
        ->middleware('permission:system.roles.view');

    Route::get('/roles/{role}', [RoleController::class, 'show'])
        ->middleware('permission:system.roles.view');

    Route::post('/roles', [RoleController::class, 'store'])
        ->middleware('permission:system.roles.create');

    Route::put('/roles/{role}', [RoleController::class, 'update'])
        ->middleware('permission:system.roles.update');

    Route::delete('/roles/{role}', [RoleController::class, 'destroy'])
        ->middleware('permission:system.roles.delete');

    Route::put('/roles/{role}/permissions', [RoleController::class, 'syncPermissions'])
        ->middleware('permission:system.roles.manage_permissions');

    /*
    |--------------------------------------------------------------------------
    | Permissions
    |--------------------------------------------------------------------------
    */

    Route::get('/permissions', [PermissionController::class, 'index'])
        ->middleware('permission:system.permissions.view');

    Route::get('/permissions/{permission}', [PermissionController::class, 'show'])
        ->middleware('permission:system.permissions.view');

    Route::post('/permissions', [PermissionController::class, 'store'])
        ->middleware('permission:system.permissions.create');

    Route::put('/permissions/{permission}', [PermissionController::class, 'update'])
        ->middleware('permission:system.permissions.update');

    /*
    |--------------------------------------------------------------------------
    | Activity Logs
    |--------------------------------------------------------------------------
    */

    Route::get('/activity-logs', [ActivityLogController::class, 'index'])
        ->middleware('permission:system.activity_logs.view');

    Route::get('/activity-logs/export', [ActivityLogController::class, 'export'])
        ->middleware('permission:system.activity_logs.view');

    Route::get('/activity-logs/{activityLog}/verify', [ActivityLogController::class, 'verify'])
        ->middleware('permission:system.activity_logs.view');

    Route::get('/activity-logs/{activityLog}', [ActivityLogController::class, 'show'])
        ->middleware('permission:system.activity_logs.view');

    /*
    |--------------------------------------------------------------------------
    | Settings
    |--------------------------------------------------------------------------
    */

    Route::get('/settings', [SettingsController::class, 'index'])
        ->middleware('permission:system.settings.view');

    Route::get('/settings/system', [SettingsController::class, 'system'])
        ->middleware('permission:system.settings.view');

    Route::get('/settings/{group}', [SettingsController::class, 'group'])
        ->middleware('permission:system.settings.view');

    Route::put('/settings', [SettingsController::class, 'update'])
        ->middleware('permission:system.settings.update');

    /* Marketing */
    Route::get('/marketing/campaigns', [MarketingController::class, 'campaigns'])->middleware('permission:system.marketing.view');
    Route::post('/marketing/campaigns', [MarketingController::class, 'storeCampaign'])->middleware('permission:system.marketing.create');
    Route::put('/marketing/campaigns/{campaign}', [MarketingController::class, 'updateCampaign'])->middleware('permission:system.marketing.update');
    Route::delete('/marketing/campaigns/{campaign}', [MarketingController::class, 'deleteCampaign'])->middleware('permission:system.marketing.delete');
    Route::get('/marketing/coupons', [MarketingController::class, 'coupons'])->middleware('permission:system.marketing.view');
    Route::post('/marketing/coupons', [MarketingController::class, 'storeCoupon'])->middleware('permission:system.marketing.create');
    Route::put('/marketing/coupons/{coupon}', [MarketingController::class, 'updateCoupon'])->middleware('permission:system.marketing.update');
    Route::delete('/marketing/coupons/{coupon}', [MarketingController::class, 'deleteCoupon'])->middleware('permission:system.marketing.delete');
    Route::get('/marketing/analytics', [MarketingController::class, 'analytics'])->middleware('permission:system.marketing.view');
    Route::get('/marketing/measurement-health', [MarketingController::class, 'measurementHealth'])->middleware('permission:system.marketing.view'); 
    Route::post('/marketing/campaigns/{campaign}/events', [MarketingController::class, 'track'])
        ->middleware(['permission:system.marketing.view', 'throttle:120,1']);
    Route::get('/analytics/overview', [BusinessAnalyticsController::class, 'data'])->middleware('permission:system.analytics.view');

    /* CMS */
    Route::get('/cms/site-settings/overview', [CmsSiteSettingsController::class, 'overview'])->middleware('permission:system.content.view');
    Route::get('/cms/site-settings', [CmsSiteSettingsController::class, 'show'])->middleware('permission:system.content.view');
    Route::put('/cms/site-settings', [CmsSiteSettingsController::class, 'update'])->middleware('permission:system.content.update');
    Route::get('/cms/website-inventory', [\App\Http\Controllers\CmsWebsiteInventoryController::class, 'index'])->middleware('permission:system.content.view');
    Route::get('/seo/overview', [SeoManagementController::class, 'overview'])->middleware('permission:system.seo.view');

    Route::get('/cms/pages/slug-suggestion', [CmsPageController::class, 'suggestSlug'])->middleware('permission:system.content.view');
    Route::get('/cms/pages', [CmsPageController::class, 'index'])->middleware('permission:system.content.view');
    Route::get('/cms/pages/{cmsPage}', [CmsPageController::class, 'show'])->middleware('permission:system.content.view');
    Route::post('/cms/pages', [CmsPageController::class, 'store'])->middleware('permission:system.content.create');
    Route::put('/cms/pages/{cmsPage}', [CmsPageController::class, 'update'])->middleware('permission:system.content.update');
    Route::delete('/cms/pages/{cmsPage}', [CmsPageController::class, 'destroy'])->middleware('permission:system.content.delete');
    Route::post('/cms/media', [CmsPageController::class, 'upload'])->middleware(['permission:system.content.create', 'throttle:20,1']);
    Route::get('/cms/media', [CmsContentController::class, 'media'])->middleware('permission:system.content.view');
    Route::post('/cms/media-library', [CmsContentController::class, 'upload'])->middleware(['permission:system.content.create', 'throttle:20,1']);
    Route::patch('/cms/media/{cmsMedium}', [CmsContentController::class, 'updateMedia'])->middleware('permission:system.content.update');
    Route::delete('/cms/media/{cmsMedium}', [CmsContentController::class, 'deleteMedia'])->middleware(['permission:system.content.delete', 'throttle:30,1']);
    Route::get('/cms/banners', [CmsContentController::class, 'banners'])->middleware('permission:system.content.view');
    Route::post('/cms/banners', [CmsContentController::class, 'storeBanner'])->middleware('permission:system.content.create');
    Route::put('/cms/banners/{cmsBanner}', [CmsContentController::class, 'updateBanner'])->middleware('permission:system.content.update');
    Route::delete('/cms/banners/{cmsBanner}', [CmsContentController::class, 'deleteBanner'])->middleware('permission:system.content.delete');
    Route::get('/cms/sections', [CmsContentController::class, 'sections'])->middleware('permission:system.content.view');
    Route::post('/cms/sections', [CmsContentController::class, 'storeSection'])->middleware('permission:system.content.create');
    Route::put('/cms/sections/{cmsContentSection}', [CmsContentController::class, 'updateSection'])->middleware('permission:system.content.update');
    Route::delete('/cms/sections/{cmsContentSection}', [CmsContentController::class, 'deleteSection'])->middleware('permission:system.content.delete');
    Route::get('/cms/pages/{cmsPage}/revisions', [CmsContentController::class, 'revisions'])->middleware('permission:system.content.view');
    Route::post('/cms/pages/{cmsPage}/revisions/{revision}/restore', [CmsContentController::class, 'restore'])->middleware('permission:system.content.update');

    /*
    |--------------------------------------------------------------------------
    | API Providers
    |--------------------------------------------------------------------------
    */
    Route::get('/api-providers', [ApiProviderController::class, 'index'])->middleware('permission:system.api_providers.view');
    Route::post('/api-providers', [ApiProviderController::class, 'store'])->middleware('permission:system.api_providers.manage');
    Route::put('/api-providers/{apiProvider}', [ApiProviderController::class, 'update'])->middleware('permission:system.api_providers.manage');
    Route::delete('/api-providers/{apiProvider}', [ApiProviderController::class, 'destroy'])->middleware('permission:system.api_providers.manage');

    /*
    |--------------------------------------------------------------------------
    | Modules
    |--------------------------------------------------------------------------
    */

    Route::get('/modules', [ModuleController::class, 'index'])
        ->middleware('permission:system.modules.view');

    Route::get('/modules/{module}', [ModuleController::class, 'show'])
        ->middleware('permission:system.modules.view');

    Route::post('/modules', [ModuleController::class, 'store'])
        ->middleware('permission:system.modules.create');

    Route::put('/modules/{module}', [ModuleController::class, 'update'])
        ->middleware('permission:system.modules.update');

    Route::patch('/modules/{module}/state', [ModuleController::class, 'updateState'])
        ->middleware('permission:system.system.manage');

    Route::get('/feature-flags', [FeatureFlagController::class, 'index'])->middleware('permission:system.system.manage');
    Route::post('/feature-flags', [FeatureFlagController::class, 'store'])->middleware('permission:system.system.manage');
    Route::put('/feature-flags/{featureFlag}', [FeatureFlagController::class, 'update'])->middleware('permission:system.system.manage');
    Route::delete('/feature-flags/{featureFlag}', [FeatureFlagController::class, 'destroy'])->middleware('permission:system.system.manage');

    Route::get('/menu-registry', [MenuRegistryController::class, 'index'])->middleware('permission:system.system.manage');
    Route::post('/menu-registry', [MenuRegistryController::class, 'store'])->middleware('permission:system.system.manage');
    Route::put('/menu-registry/{menuItem}', [MenuRegistryController::class, 'update'])->middleware('permission:system.system.manage');
    Route::delete('/menu-registry/{menuItem}', [MenuRegistryController::class, 'destroy'])->middleware('permission:system.system.manage');
    /*
    |--------------------------------------------------------------------------
    | Locations
    |--------------------------------------------------------------------------
    */

    Route::get('/locations', [LocationController::class, 'index'])
        ->middleware('permission:system.locations.view');

    Route::get('/locations/{location}', [LocationController::class, 'show'])
        ->middleware('permission:system.locations.view');

    Route::post('/locations', [LocationController::class, 'store'])
        ->middleware('permission:system.locations.create');

    Route::put('/locations/{location}', [LocationController::class, 'update'])
        ->middleware('permission:system.locations.update');

    Route::patch('/locations/{location}/activate', [LocationController::class, 'activate'])
        ->middleware('permission:system.locations.manage');

    Route::patch('/locations/{location}/deactivate', [LocationController::class, 'deactivate'])
        ->middleware('permission:system.locations.manage');
    Route::get('/locations/{location}/users', [LocationAssignmentController::class, 'index'])
        ->middleware('permission:system.locations.manage');
    Route::put('/locations/{location}/users', [LocationAssignmentController::class, 'sync'])
        ->middleware('permission:system.locations.manage');

    /*
    |--------------------------------------------------------------------------
    | Product Categories
    |--------------------------------------------------------------------------
    */
    Route::get('/product-categories', [ProductCategoryController::class, 'index'])
        ->middleware('permission:system.products.categories.view');

    Route::get('/product-categories/{productCategory}', [ProductCategoryController::class, 'show'])
        ->middleware('permission:system.products.categories.view');

    Route::post('/product-categories', [ProductCategoryController::class, 'store'])
        ->middleware('permission:system.products.categories.create');

    Route::put('/product-categories/{productCategory}', [ProductCategoryController::class, 'update'])
        ->middleware('permission:system.products.categories.update');

    Route::delete('/product-categories/{productCategory}', [ProductCategoryController::class, 'destroy'])
        ->middleware('permission:system.products.categories.delete');

    /*
    |--------------------------------------------------------------------------
    | Brand Routes
    |--------------------------------------------------------------------------
    */
    Route::get('/brands', [BrandController::class, 'index'])
        ->middleware('permission:system.products.brands.view');

    Route::get('/brands/{brand}', [BrandController::class, 'show'])
        ->middleware('permission:system.products.brands.view');

    Route::post('/brands', [BrandController::class, 'store'])
        ->middleware('permission:system.products.brands.create');

    Route::put('/brands/{brand}', [BrandController::class, 'update'])
        ->middleware('permission:system.products.brands.update');

    Route::delete('/brands/{brand}', [BrandController::class, 'destroy'])
        ->middleware('permission:system.products.brands.delete');

    /*
    |--------------------------------------------------------------------------
    | Unit Routes
    |--------------------------------------------------------------------------
    */
    Route::get('/units', [UnitController::class, 'index'])
        ->middleware('permission:system.products.units.view');

    Route::get('/units/{unit}', [UnitController::class, 'show'])
        ->middleware('permission:system.products.units.view');

    Route::post('/units', [UnitController::class, 'store'])
        ->middleware('permission:system.products.units.create');

    Route::put('/units/{unit}', [UnitController::class, 'update'])
        ->middleware('permission:system.products.units.update');

    Route::delete('/units/{unit}', [UnitController::class, 'destroy'])
        ->middleware('permission:system.products.units.delete');

    /*
    |--------------------------------------------------------------------------
    | Attribute Routes
    |--------------------------------------------------------------------------
    */

    Route::get('/attributes', [AttributeController::class, 'index'])
        ->middleware('permission:system.products.attributes.view');

    Route::get('/attributes/{attribute}', [AttributeController::class, 'show'])
        ->middleware('permission:system.products.attributes.view');

    Route::post('/attributes', [AttributeController::class, 'store'])
        ->middleware('permission:system.products.attributes.create');

    Route::put('/attributes/{attribute}', [AttributeController::class, 'update'])
        ->middleware('permission:system.products.attributes.update');

    Route::delete('/attributes/{attribute}', [AttributeController::class, 'destroy'])
        ->middleware('permission:system.products.attributes.delete');

    /*
    |--------------------------------------------------------------------------
    | Attribute Routes
    |--------------------------------------------------------------------------
    */
    Route::get('/attribute-values', [AttributeValueController::class, 'index'])
        ->middleware('permission:system.products.attributes.values.view');

    Route::get('/attribute-values/{attributeValue}', [AttributeValueController::class, 'show'])
        ->middleware('permission:system.products.attributes.values.view');

    Route::post('/attribute-values', [AttributeValueController::class, 'store'])
        ->middleware('permission:system.products.attributes.values.create');

    Route::put('/attribute-values/{attributeValue}', [AttributeValueController::class, 'update'])
        ->middleware('permission:system.products.attributes.values.update');

    Route::delete('/attribute-values/{attributeValue}', [AttributeValueController::class, 'destroy'])
        ->middleware('permission:system.products.attributes.values.delete');

    /*
    |--------------------------------------------------------------------------
    | Product Routes
    |--------------------------------------------------------------------------
    */
    Route::get('/products', [ProductController::class, 'index'])
        ->middleware('permission:system.products.view');

    Route::get('/products/{product}', [ProductController::class, 'show'])
        ->middleware('permission:system.products.view');

    Route::post('/products', [ProductController::class, 'store'])
        ->middleware(['permission:system.products.create', 'throttle:20,1']);

    Route::put('/products/{product}', [ProductController::class, 'update'])
        ->middleware(['permission:system.products.update', 'throttle:20,1']);

    Route::delete('/products/{product}', [ProductController::class, 'destroy'])
        ->middleware('permission:system.products.delete');

    Route::patch('/products/{product}/media/reorder', [ProductMediaController::class, 'reorder'])
        ->middleware('permission:system.products.update');
    Route::patch('/products/{product}/media/{media}', [ProductMediaController::class, 'update'])
        ->middleware('permission:system.products.update')
        ->scopeBindings();
    Route::post('/products/{product}/media/{media}/primary', [ProductMediaController::class, 'setPrimary'])
        ->middleware('permission:system.products.update')
        ->scopeBindings();
    Route::delete('/products/{product}/media/{media}', [ProductMediaController::class, 'destroy'])
        ->middleware(['permission:system.products.delete', 'throttle:30,1'])
        ->scopeBindings();

    /*
    |--------------------------------------------------------------------------
    | Product Variant Routes
    |--------------------------------------------------------------------------
    |
    | These routes follow the existing authentication and permission pattern.
    |
    */

    Route::get('/products/{product}/variants', [ProductVariantController::class, 'index'])
        ->middleware('permission:system.products.view');

    Route::post('/products/{product}/variants', [ProductVariantController::class, 'store'])
        ->middleware('permission:system.products.create');

    Route::get('/products/{product}/variants/{variant}', [ProductVariantController::class, 'show'])
        ->middleware('permission:system.products.view');

    Route::put('/products/{product}/variants/{variant}', [ProductVariantController::class, 'update'])
        ->middleware('permission:system.products.update');

    Route::delete('/products/{product}/variants/{variant}', [ProductVariantController::class, 'destroy'])
        ->middleware('permission:system.products.delete');

    /*
    |--------------------------------------------------------------------------
    | Inventory
    |--------------------------------------------------------------------------
    */

    // Threshold of inventory stock
    Route::patch(
        '/inventory/stocks/{stock}/threshold',
        [InventoryController::class, 'updateThreshold']
    )->middleware('permission:system.inventory.update');

    Route::get('/inventory/locations', [InventoryController::class, 'locations'])
        ->middleware('permission:system.inventory.view');

    Route::get('/inventory/stocks', [InventoryController::class, 'stocks'])
        ->middleware('permission:system.inventory.view');

    Route::get('/inventory/movements', [InventoryController::class, 'movements'])
        ->middleware('permission:system.inventory.view');

    Route::post('/inventory/receive', [InventoryController::class, 'receive'])
        ->middleware('permission:system.inventory.receive');

    Route::post('/inventory/issue', [InventoryController::class, 'issue'])
        ->middleware('permission:system.inventory.issue');

    Route::post('/inventory/adjust', [InventoryController::class, 'adjust'])
        ->middleware('permission:system.inventory.adjust');

    Route::post('/inventory/transfer', [InventoryController::class, 'transfer'])
        ->middleware('permission:system.inventory.transfer');

    // Dispatches move stock into transit; destination acceptance creates the incoming ledger entry.
    Route::get('/inventory/transfers', [InventoryTransferController::class, 'index'])
        ->middleware('permission:system.inventory.view');
    Route::get('/inventory/transfers/counts', [InventoryTransferController::class, 'counts'])
        ->middleware('permission:system.inventory.view');
    Route::post('/inventory/transfers', [InventoryTransferController::class, 'store'])
        ->middleware('permission:system.inventory.transfer');
    Route::post('/inventory/transfers/{transfer}/accept', [InventoryTransferController::class, 'accept'])
        ->middleware('permission:system.inventory.transfer');
    Route::post('/inventory/transfers/{transfer}/reject', [InventoryTransferController::class, 'reject'])
        ->middleware('permission:system.inventory.transfer');
    Route::post('/inventory/transfers/{transfer}/resolve-discrepancy', [InventoryTransferController::class, 'resolveDiscrepancy'])
        ->middleware('permission:system.inventory.transfer');

    Route::post('/inventory/restock', [InventoryController::class, 'restock'])
        ->middleware('permission:system.inventory.transfer');

    Route::get('/inventory/low-stock', [InventoryController::class, 'lowStock'])
        ->middleware('permission:system.inventory.view');

    /*
    |--------------------------------------------------------------------------
    | Inventory Reservations
    |--------------------------------------------------------------------------
    */
    Route::get('/inventory/reservation-purposes', [InventoryReservationController::class, 'purposes'])
        ->middleware('permission:system.inventory.view');
    Route::post('/inventory/reservation-purposes', [InventoryReservationController::class, 'storePurpose'])
        ->middleware('permission:system.inventory.reservations.manage');
    Route::get('/inventory/reservation-purposes/manage', [InventoryReservationController::class, 'managePurposes'])
        ->middleware('permission:system.inventory.reservations.manage');
    Route::put('/inventory/reservation-purposes/{purpose}', [InventoryReservationController::class, 'updatePurpose'])
        ->middleware('permission:system.inventory.reservations.manage');
    Route::delete('/inventory/reservation-purposes/{purpose}', [InventoryReservationController::class, 'destroyPurpose'])
        ->middleware('permission:system.inventory.reservations.manage');

    Route::get('/inventory/reservations', [InventoryReservationController::class, 'index'])
        ->middleware('permission:system.inventory.view');

    Route::post('/inventory/reservations', [InventoryReservationController::class, 'store'])
        ->middleware('permission:system.inventory.reservations.manage');

    Route::post('/inventory/reservations/{reservation}/release', [InventoryReservationController::class, 'release'])
        ->middleware('permission:system.inventory.reservations.manage');

    Route::post('/inventory/reservations/{reservation}/cancel', [InventoryReservationController::class, 'cancel'])
        ->middleware('permission:system.inventory.reservations.manage');

    Route::post('/inventory/reservations/{reservation}/fulfill', [InventoryReservationController::class, 'fulfill'])
        ->middleware('permission:system.inventory.reservations.manage');


    // Role-based User Guide. All endpoints re-check role visibility in the controller.
    Route::get('/user-guide/search', [UserGuideController::class, 'search']);
    Route::get('/user-guide/manage', [UserGuideController::class, 'list']);
    Route::post('/user-guide/manage', [UserGuideController::class, 'store']);
    Route::put('/user-guide/manage/{article}', [UserGuideController::class, 'update']);
    Route::delete('/user-guide/manage/{article}', [UserGuideController::class, 'destroy']);

});
