<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('courier_provider_location_settings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('courier_provider_id')->constrained('courier_providers')->cascadeOnDelete();
            $table->foreignId('location_id')->constrained('locations')->cascadeOnDelete();
            $table->boolean('is_enabled')->default(true);
            $table->jsonb('service_zones')->nullable();
            $table->string('pickup_address', 500)->nullable();
            $table->string('pickup_phone', 40)->nullable();
            $table->timestampsTz();
            $table->unique(['courier_provider_id', 'location_id'], 'courier_provider_location_settings_unique');
            $table->index(['location_id', 'is_enabled']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('courier_provider_location_settings');
    }
};
