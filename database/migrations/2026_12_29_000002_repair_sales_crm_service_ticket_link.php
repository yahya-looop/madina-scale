<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('sales_crm_support_tickets')) {
            return;
        }

        // The original migration may already be recorded as completed on a
        // database where the column was not actually created. Repair safely.
        if (! Schema::hasColumn('sales_crm_support_tickets', 'service_ticket_id')) {
            Schema::table('sales_crm_support_tickets', function (Blueprint $table): void {
                $table->foreignId('service_ticket_id')
                    ->nullable()
                    ->unique()
                    ->constrained('service_tickets')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('sales_crm_support_tickets')
            && Schema::hasColumn('sales_crm_support_tickets', 'service_ticket_id')) {
            Schema::table('sales_crm_support_tickets', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('service_ticket_id');
            });
        }
    }
};
