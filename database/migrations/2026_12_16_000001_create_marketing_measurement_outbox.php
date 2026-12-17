<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_orders', function (Blueprint $table): void {
            $table->json('marketing_attribution')->nullable();
            $table->json('marketing_consent')->nullable(); 
            $table->char('marketing_session_hash', 64)->nullable()->index();
            $table->string('marketing_event_id', 100)->nullable()->unique();
        });

        Schema::create('marketing_event_outbox', function (Blueprint $table): void {
            $table->id();
            $table->string('provider', 24);
            $table->string('event_name', 64);
            $table->string('event_id', 120);
            $table->foreignId('sales_order_id')->nullable()->constrained('sales_orders')->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->json('attribution')->nullable();
            $table->json('consent_snapshot')->nullable();
            $table->decimal('value', 14, 2)->default(0);
            $table->char('currency', 3)->default('BDT');
            $table->string('status', 20)->default('pending')->index();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestampTz('next_attempt_at')->nullable()->index();
            $table->timestampTz('delivered_at')->nullable();
            $table->json('provider_response')->nullable();
            $table->text('last_error')->nullable();
            $table->timestampsTz();
            $table->unique(['provider', 'event_id'], 'marketing_outbox_provider_event_unique');
            $table->index(['status', 'next_attempt_at'], 'marketing_outbox_due_idx');
            $table->index(['sales_order_id', 'event_name'], 'marketing_outbox_order_event_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketing_event_outbox');
        Schema::table('sales_orders', function (Blueprint $table): void {
            $table->dropUnique(['marketing_event_id']);
            $table->dropColumn(['marketing_attribution', 'marketing_consent', 'marketing_session_hash', 'marketing_event_id']);
        });
    }
};
