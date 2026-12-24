<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_orders', function (Blueprint $table): void {
            $table->string('delivery_address', 500)->nullable()->after('customer_phone');
            $table->string('recipient_alternative_phone', 40)->nullable()->after('delivery_address');
        });

        Schema::table('sales_order_shipments', function (Blueprint $table): void {
            $table->string('alternative_phone', 40)->nullable()->after('recipient_phone');
        });
    }

    public function down(): void
    {
        Schema::table('sales_order_shipments', function (Blueprint $table): void {
            $table->dropColumn('alternative_phone');
        });
        Schema::table('sales_orders', function (Blueprint $table): void {
            $table->dropColumn(['delivery_address', 'recipient_alternative_phone']);
        });
    }
};
