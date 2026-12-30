# User Guide content and role synchronization

## Content coverage

The sync command creates 66 lessons:
- 1 shared Start Here lesson.
- 65 menu/submenu destination lessons derived from the uploaded `resources/js/config/navigation.ts`.

Covered areas include Workspace (Dashboard, Inbox), Sales (Orders, Returns), Product Management (Products, Categories, Brands, Units, Attributes), Inventory (Overview, Low Stock, Movements, Operations, Reservations), Customers (List, Groups, Segments), Sales CRM (Leads, Order Journey, Feedback, Returns/Cancellations, Support), B2B & Wholesale, Pricing & Promotions, Accounts & Finance (Overview, Transactions, Chart of Accounts, Journals, Controlled Accounting, Statements & Periods), Sales Tax (Overview, Rates, Calculator, Reports), Procurement, Shipping & Delivery, Payments, Warranty & Service, Website Management, Content & SEO, Marketing, Analytics & Reports, Team & Users, Settings, and Developer tools.

## Role assignment

The command uses live active roles and their permission slugs, not hard-coded role IDs. A lesson is assigned if the role has the relevant permission namespace. Developer gets all system lessons. The shared Start Here lesson is assigned to every active role.

This means role creation, permission updates, and new active roles are reflected on the next sync run. The role-based User Guide controller remains responsible for runtime access filtering.

## Standard controls explained

Each module lesson includes practical explanations of:
- Create/Add, View/Details, Edit/Update, Delete/Remove.
- Search, filters, sorting, pagination, status badges.
- Checkboxes and bulk actions.
- Dropdowns, date controls, required fields, toggles.
- Save/Submit/Approve/Publish and post-save verification.
- Draft, Pending, Approved/Confirmed, Completed/Delivered, Cancelled/Rejected.
- Permission-related missing actions, validation failures, empty search results, and troubleshooting.

## Operational safety

- Preview with `php artisan user-guides:sync --dry-run`.
- Apply with `php artisan user-guides:sync`.
- Rerun after role/permission/menu changes to refresh assignments.
- System lessons are updated by stable slug; custom lessons are not touched.
- No schema migration is required.
