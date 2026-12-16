<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leads', function (Blueprint $table): void {
            $table->string('normalized_phone', 32)->nullable();
            $table->index('normalized_phone', 'leads_normalized_phone_idx');
        });

        \App\Models\Lead::query()->select(['id', 'phone'])->chunkById(500, function ($leads): void {
            $identity = app(\App\Services\CustomerIdentityService::class);
            foreach ($leads as $lead) {
                \Illuminate\Support\Facades\DB::table('leads')->where('id', $lead->id)->update([
                    'normalized_phone' => $identity->normalizePhone($lead->phone),
                ]);
            }
        });

        Schema::create('abandoned_checkout_captures', function (Blueprint $table): void {
            $table->id();
            $table->char('dedupe_key', 64)->unique();
            $table->char('session_hash', 64)->index();
            $table->string('name', 160);
            $table->string('phone', 40);
            $table->string('normalized_phone', 32)->index();
            $table->string('email', 190)->nullable();
            $table->string('normalized_email', 190)->nullable()->index();
            $table->string('division', 120)->nullable();
            $table->string('district', 120)->nullable();
            $table->string('area', 120)->nullable();
            $table->string('address_line', 500)->nullable();
            $table->json('cart_snapshot')->nullable();
            $table->json('attribution')->nullable();
            $table->foreignId('marketing_campaign_id')->nullable()->constrained('marketing_campaigns')->nullOnDelete();
            $table->boolean('marketing_consent')->default(false);
            $table->timestampTz('marketing_consent_at')->nullable();
            $table->string('consent_source', 80)->nullable();
            $table->string('status', 24)->default('pending')->index();
            $table->timestampTz('abandoned_at')->nullable();
            $table->foreignId('lead_id')->nullable()->constrained('leads')->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->foreignId('sales_order_id')->nullable()->constrained('sales_orders')->nullOnDelete();
            $table->timestampsTz();
            $table->index(['status', 'created_at'], 'abandoned_checkout_due_idx');
            $table->index(['normalized_phone', 'created_at'], 'abandoned_checkout_phone_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('abandoned_checkout_captures');
        Schema::table('leads', function (Blueprint $table): void {
            $table->dropIndex('leads_normalized_phone_idx');
            $table->dropColumn('normalized_phone');
        });
    }
};
