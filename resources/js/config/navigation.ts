export type NavigationItem = {
    label: string;
    href?: string;
    icon: string;
    badge?: string;
    expandable?: boolean;
    permission?: string;
    developerOnly?: boolean;
    children?: NavigationItem[];
};

export const primaryNavigation: NavigationItem[] = [
    {
        label: 'Account Center',
        icon: 'user-cog',
        expandable: true,
        children: [
            { label: 'Profile overview', href: '/backend/account-center', icon: 'user-round' },
            { label: 'Security', href: '/backend/account-center/security', icon: 'shield-check' },
            { label: 'Preferences', href: '/backend/account-center/preferences', icon: 'adjustments-horizontal' },
            { label: 'Account activity', href: '/backend/account-center/activity', icon: 'activity' },
        ],
    },
    {
        label: 'User Guide',
        href: '/backend/user-guide',
        icon: 'clipboard-list',
    },

    {
        label: 'Dashboard',
        href: '/backend/dashboard',
        icon: 'layout-dashboard',
        permission: 'system.dashboard.view',
    },

    {
        label: 'Inbox',
        href: '/backend/messaging',
        icon: 'message-circle',
        permission: 'system.messaging.view',
    },

    {
        label: 'Sales',
        icon: 'shopping-cart',
        expandable: true,
        permission: 'system.sales.view',
        children: [
            {
                label: 'Sales Orders',
                href: '/backend/orders',
                icon: 'receipt-2',
                permission: 'system.orders.view',
            },
            {
                label: 'Sales Returns',
                href: '/backend/sales-returns',
                icon: 'truck-return',
                permission: 'system.sales_returns.view',
            },
        ],
    },

    {
        label: 'Product Management',
        icon: 'box-seam',
        expandable: true,
        permission: 'system.products.view',

        children: [
            {
                label: 'Products',
                href: '/backend/products',
                icon: 'cube-plus',
                permission: 'system.products.view',
            },

            {
                label: 'Categories',
                href: '/backend/product-categories',
                icon: 'list-search',
                permission: 'system.products.categories.view',
            },

            {
                label: 'Brands',
                href: '/backend/brands',
                icon: 'tag-off',
                permission: 'system.products.brands.view',
            },

            {
                label: 'Units',
                href: '/backend/units',
                icon: 'ruler-2',
                permission: 'system.products.units.view',
            },

            {
                label: 'Attributes',
                href: '/backend/attributes',
                icon: 'clipboard-text',
                permission: 'system.products.attributes.view',
            },
        ],
    },

    {
        label: 'Inventory',
        icon: 'building-warehouse',
        expandable: true,
        permission: 'system.inventory.view',

        children: [
            {
                label: 'Stock Overview',
                href: '/backend/inventory',
                icon: 'box-multiple',
                permission: 'system.inventory.view',
            },
            {
                label: 'Low Stock',
                href: '/backend/inventory/low-stock',
                icon: 'alert-triangle',
                permission: 'system.inventory.view',
            },
            {
                label: 'Stock Movements',
                href: '/backend/inventory/movements',
                icon: 'arrows-left-right',
                permission: 'system.inventory.view',
            },
            {
                label: 'Stock Operations',
                href: '/backend/inventory/operations',
                icon: 'adjustments-alt',
                permission: 'system.inventory.view',
            },
            {
                label: 'Reservations',
                href: '/backend/inventory/reservations',
                icon: 'calendar-check',
                permission: 'system.inventory.view',
            },
        ],
    },

    {
        label: 'Customers',
        icon: 'user-square-rounded',
        expandable: true,
        permission: 'system.customers.view',
        children: [
            {
                label: 'Customer List',
                href: '/backend/customers',
                icon: 'user-check',
                permission: 'system.customers.view',
            },
            {
                label: 'Customer Groups',
                href: '/backend/customer-groups',
                icon: 'list-details',
                permission: 'system.customers.view',
            },
            {
                label: 'Customer Segments',
                href: '/backend/customer-segments',
                icon: 'filter-x',
                permission: 'system.customers.view',
            },
        ],
    },

    {
        label: 'Sales CRM',
        icon: 'list-check',
        expandable: true,
        children: [
            {
                label: 'Lead Management',
                href: '/backend/sales-crm/leads',
                icon: 'user-plus',
                permission: 'system.crm.leads.view',
            },
            {
                label: 'Order Journey Monitor',
                href: '/backend/sales-crm/order-journey',
                icon: 'route',
                permission: 'system.orders.view',
            },
            {
                label: 'Delivered Orders & Feedback',
                href: '/backend/sales-crm/feedback',
                icon: 'message-square-heart',
                permission: 'system.crm.feedback.view',
            },
            {
                label: 'Returns & Cancellations',
                href: '/backend/sales-crm/returns-cancellations',
                icon: 'package-x',
                permission: 'system.crm.returns.view',
            },
            {
                label: 'Customer Support',
                href: '/backend/sales-crm/support',
                icon: 'headset',
                permission: 'system.crm.support.view',
            },
        ],
    },

    {
        label: 'B2B & Wholesale',
        icon: 'building-factory',
        href: '/backend/b2b',
        permission: 'system.b2b.view',
    },

    {
        label: 'Pricing & Promotions',
        href: '/backend/pricing',
        icon: 'tags-off',
        permission: 'system.pricing.view',
    },

    {
        label: 'Accounts & Finance',
        icon: 'building-bank',
        expandable: true,
        permission: 'system.finance.view',
        children: [
            {
                label: 'Finance Overview',
                href: '/backend/finance',
                icon: 'chart-bar',
                permission: 'system.finance.view',
            },
            {
                label: 'Transactions',
                href: '/backend/finance/transactions',
                icon: 'arrows-left-right',
                permission: 'system.finance.transactions.view',
            },
            {
                label: 'Chart of Accounts',
                href: '/backend/finance/accounts',
                icon: 'list-details',
                permission: 'system.finance.view',
            },
            {
                label: 'Journal Entries',
                href: '/backend/finance/journals',
                icon: 'file-text',
                permission: 'system.finance.journals.view',
            },
            {
                label: 'Controlled Accounting',
                href: '/backend/finance/controlled-accounting',
                icon: 'shield-check',
                permission: 'system.finance.view',
            },
            {
                label: 'Financial Statements & Periods',
                href: '/backend/finance/statements',
                icon: 'file-chart',
                permission: 'system.finance.view',
            },
        ],
    },

    {
        label: 'Sales Tax Rates',
        href: '/backend/sales-tax',
        icon: 'receipt-tax',
        expandable: true,
        permission: 'system.sales_tax.view',
        children: [
            { label: 'Tax Overview', href: '/backend/sales-tax', icon: 'chart-bar', permission: 'system.sales_tax.view' },
            { label: 'Tax Rates', href: '/backend/sales-tax/rates', icon: 'chart-dots', permission: 'system.sales_tax.view' },
            { label: 'Tax Calculator', href: '/backend/sales-tax/calculator', icon: 'chart-infographic', permission: 'system.sales_tax.calculate' },
            { label: 'Tax Reports', href: '/backend/sales-tax/reports', icon: 'file-chart', permission: 'system.sales_tax.reports.view' },
        ],
    },

    {
        label: 'Procurement & Suppliers',
        icon: 'shopping-bag',
        expandable: true,
        permission: 'system.procurement.view',
        children: [
            {
                label: 'Procurement Overview',
                href: '/backend/procurement',
                icon: 'layout-dashboard',
                permission: 'system.procurement.view',
            },
        ],
    },

    {
        label: 'Shipping & Delivery',
        icon: 'truck-delivery',
        expandable: true,
        permission: 'system.shipping.view',
        children: [
            {
                label: 'Delivery Dashboard',
                href: '/backend/shipping-delivery',
                icon: 'route-square',
                permission: 'system.shipping.view',
            },
            {
                label: 'Delivery Partners',
                href: '/backend/shipping-delivery/courier-providers',
                icon: 'truck-loading',
                permission: 'system.shipping.view',
            },
        ],
    },

    {
        label: 'Payments',
        href: '/backend/payments',
        icon: 'credit-card',
        permission: 'system.payments.view',
    },

    {
        label: 'Warranty & Service',
        href: '/backend/warranty-service',
        icon: 'checkup-list',
        permission: 'system.warranty.view',
    },

    {
        label: 'Website Management',
        icon: 'layout-grid',
        expandable: true,
        permission: 'system.content.view',
        children: [
            {
                label: 'Website Overview',
                href: '/backend/website',
                icon: 'home-2',
                permission: 'system.content.view',
            },
            {
                label: 'Homepage Builder',
                href: '/backend/website/homepage',
                icon: 'box-model',
                permission: 'system.content.view',
            },
            {
                label: 'All Website Pages',
                href: '/backend/website/pages',
                icon: 'file-text',
                permission: 'system.content.view',
            },
            {
                label: 'Website Settings',
                href: '/backend/website/settings',
                icon: 'settings-2',
                permission: 'system.content.view',
            },
            {
                label: 'Design System',
                href: '/backend/website/design-system',
                icon: 'adjustments-horizontal',
                permission: 'system.content.view',
            },
            {
                label: 'Content Pages',
                href: '/backend/content/pages',
                icon: 'file-pencil',
                permission: 'system.content.view',
            },
            {
                label: 'Media Library',
                href: '/backend/content/media',
                icon: 'photo-plus',
                permission: 'system.content.view',
            },
            {
                label: 'Banner Management',
                href: '/backend/content/banners',
                icon: 'photo-off',
                permission: 'system.content.view',
            },
            {
                label: 'Reusable Sections',
                href: '/backend/content/sections',
                icon: 'stack-2',
                permission: 'system.content.view',
            },
            {
                label: 'SEO Management',
                href: '/backend/seo',
                icon: 'scan-eye',
                permission: 'system.seo.view',
            },
        ],
    },
    {
        label: 'Marketing',
        icon: 'bell-ringing',
        expandable: true,
        permission: 'system.marketing.view',
        children: [
            {
                label: 'Marketing Overview',
                href: '/backend/marketing',
                icon: 'chart-dots',
                permission: 'system.marketing.view',
            },
            {
                label: 'Campaigns',
                href: '/backend/marketing/campaigns',
                icon: 'direction-sign',
                permission: 'system.marketing.view',
            },
            {
                label: 'Coupons & Offers',
                href: '/backend/marketing/coupons',
                icon: 'receipt-tax',
                permission: 'system.marketing.view',
            },
        ],
    },
    {
        label: 'Analytics',
        icon: 'chart-bar',
        expandable: true,
        permission: 'system.analytics.view',
        children: [
            {
                label: 'Analytics Overview',
                href: '/backend/analytics',
                icon: 'chart-pie',
                permission: 'system.analytics.view',
            },
            {
                label: 'Sales Analytics',
                href: '/backend/analytics/sales',
                icon: 'chart-line',
                permission: 'system.analytics.view',
            },
            {
                label: 'Website Analytics',
                href: '/backend/analytics/website',
                icon: 'chart-arrows-vertical',
                permission: 'system.analytics.view',
            },
            {
                label: 'Marketing Analytics',
                href: '/backend/analytics/marketing',
                icon: 'activity-heartbeat',
                permission: 'system.analytics.view',
            },
            {
                label: 'Reports',
                href: '/backend/reports',
                icon: 'file-chart',
                permission: 'system.reports.view',
            },
        ],
    },

    {
        label: 'Team & Users',
        icon: 'user-cog',
        expandable: true,

        children: [
            {
                label: 'Users',
                href: '/backend/users',
                icon: 'user-x',
                permission: 'system.users.view',
            },
        ],
    },

    {
        label: 'Settings',
        icon: 'settings-cog',
        expandable: true,

        children: [
            {
                label: 'Role & Permissions',
                href: '/backend/settings/roles-permissions',
                icon: 'shield-check',
                permission: 'system.roles.view',
            },

            {
                label: 'System',
                href: '/backend/settings/system',
                icon: 'server-cog',
                permission: 'system.settings.view',
            },

            {
                label: 'Locations',
                href: '/backend/locations',
                icon: 'map-pins',
                permission: 'system.locations.view',
            },

            {
                label: 'Activity Logs',
                href: '/backend/settings/activity-logs',
                icon: 'file-time',
                permission: 'system.activity_logs.view',
            },
        ],
    },

    {
        label: 'Developer',
        icon: 'file-code',
        expandable: true,
        permission: 'system.system.view',
        developerOnly: true,

        children: [
            {
                label: 'API & Providers',
                href: '/backend/developer/api-providers',
                icon: 'git-branch',
                permission: 'system.api_providers.view',
            },
            {
                label: 'Module Management',
                href: '/backend/developer/modules',
                icon: 'layout-list',
                permission: 'system.modules.view',
            },
            {
                label: 'User Guide Management',
                href: '/backend/developer/user-guide',
                icon: 'clipboard-text',
            },
        ],
    },
];
