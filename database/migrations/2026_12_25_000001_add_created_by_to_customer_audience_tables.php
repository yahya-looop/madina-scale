<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Repair installations where the audience tables existed before the
     * create-if-missing migration ran and therefore missed created_by.
     *
     * The columns are nullable so existing customer groups and segments are
     * preserved without fabricating an owner.
     */
    public function up(): void
    {
        if (Schema::hasTable('customer_groups') && ! Schema::hasColumn('customer_groups', 'created_by')) {
            Schema::table('customer_groups', function (Blueprint $table): void {
                $table->foreignId('created_by')
                    ->nullable()
                    ->constrained('users')
                    ->nullOnDelete();
            });
        }

        if (Schema::hasTable('customer_segments') && ! Schema::hasColumn('customer_segments', 'created_by')) {
            Schema::table('customer_segments', function (Blueprint $table): void {
                $table->foreignId('created_by')
                    ->nullable()
                    ->constrained('users')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        // Keep this repair migration non-destructive. Rolling it back must not
        // remove ownership metadata or affect existing audience records.
    }
};
