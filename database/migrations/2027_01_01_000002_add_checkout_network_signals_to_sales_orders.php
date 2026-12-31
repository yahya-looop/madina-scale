<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_orders', function (Blueprint $table): void {
            $table->string('checkout_ip_address', 45)->nullable()->index();
            $table->char('checkout_user_agent_hash', 64)->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('sales_orders', function (Blueprint $table): void {
            $table->dropIndex(['checkout_ip_address']);
            $table->dropIndex(['checkout_user_agent_hash']);
            $table->dropColumn(['checkout_ip_address', 'checkout_user_agent_hash']);
        });
    }
};
