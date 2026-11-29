<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('workspace_calendar_events')) return;
        Schema::create('workspace_calendar_events', function (Blueprint $table): void {
            $table->id();
            $table->string('title',180);
            $table->text('description')->nullable();
            $table->string('type',24)->default('task')->index();
            $table->timestamp('starts_at')->index();
            $table->timestamp('ends_at')->nullable();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->string('priority',16)->default('normal')->index();
            $table->string('status',24)->default('pending')->index();
            $table->timestamps();
            $table->index(['assigned_to','starts_at','status']);
        });
    }
    public function down(): void { Schema::dropIfExists('workspace_calendar_events'); }
};
