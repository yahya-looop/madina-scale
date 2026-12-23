<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('menu_items')) {
            return;
        }

        // WebsiteManagementMenuSeeder owns the canonical SEO menu record.
        // Remove the legacy record produced by MenuRegistrySeeder's module-based key.
        DB::table('menu_items')
            ->where('route', '/backend/seo')
            ->where('key', '!=', 'content.content.seo-management')
            ->delete();
    }

    public function down(): void
    {
        // Intentionally irreversible: restoring the removed row would recreate
        // the duplicate navigation item this migration corrects.
    }
};
