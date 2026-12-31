<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_ip_restrictions', function (Blueprint $table): void {
            $table->id();
            $table->string('ip_address', 45)->index();
            $table->string('reason', 500);
            $table->string('status', 20)->default('active')->index();
            $table->timestampTz('starts_at');
            $table->timestampTz('expires_at')->nullable()->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('released_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('released_at')->nullable();
            $table->string('release_note', 500)->nullable();
            $table->timestampsTz();
            $table->index(['ip_address', 'status', 'expires_at']);
        });
    }

    public function down(): void { Schema::dropIfExists('order_ip_restrictions'); }
};
