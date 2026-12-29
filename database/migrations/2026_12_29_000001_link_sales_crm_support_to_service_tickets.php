<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_crm_support_tickets', function (Blueprint $table): void {
            $table->foreignId('service_ticket_id')
                ->nullable()
                ->after('sales_order_id')
                ->unique()
                ->constrained('service_tickets')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('sales_crm_support_tickets', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('service_ticket_id');
        });
    }
};
