<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_ip_restrictions', function (Blueprint $table): void {
            $table->string('source', 20)->default('manual')->after('status')->index();
            $table->unsignedInteger('trigger_order_count')->nullable()->after('source');
            $table->unsignedInteger('detection_window_minutes')->nullable()->after('trigger_order_count');
        });
    }

    public function down(): void
    {
        Schema::table('order_ip_restrictions', function (Blueprint $table): void {
            $table->dropIndex(['source']);
            $table->dropColumn(['source', 'trigger_order_count', 'detection_window_minutes']);
        });
    }
};
