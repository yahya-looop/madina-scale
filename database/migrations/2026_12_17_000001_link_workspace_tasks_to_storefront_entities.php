<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('workspace_calendar_events')) {
            return;
        }

        Schema::table('workspace_calendar_events', function (Blueprint $table): void {
            $table->string('source_type', 40)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->foreignId('sales_order_id')->nullable()->constrained('sales_orders')->nullOnDelete();
            $table->unique(['source_type', 'source_id'], 'workspace_calendar_source_unique');
        });

        // System-generated storefront follow-up tasks have no human creator.
        Schema::table('workspace_calendar_events', function (Blueprint $table): void {
            $table->dropForeign(['created_by']);
            $table->foreignId('created_by')->nullable()->change();
            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('workspace_calendar_events')) {
            return;
        }

        Schema::table('workspace_calendar_events', function (Blueprint $table): void {
            $table->dropUnique('workspace_calendar_source_unique');
            $table->dropForeign(['sales_order_id']);
            $table->dropColumn(['source_type', 'source_id', 'sales_order_id']);
        });
    }
};
