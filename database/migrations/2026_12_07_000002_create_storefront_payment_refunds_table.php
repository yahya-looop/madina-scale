<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('storefront_payment_refunds', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payment_attempt_id')->constrained('storefront_payment_attempts')->restrictOnDelete();
            $table->string('refund_reference', 64)->unique();
            $table->decimal('amount', 14, 2);
            $table->string('remarks', 255);
            $table->string('status', 24)->default('initiating')->index();
            $table->string('provider_reference', 100)->nullable()->index();
            $table->json('provider_response')->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('processed_at')->nullable();
            $table->timestampsTz();
            $table->index(['payment_attempt_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('storefront_payment_refunds');
    }
};
