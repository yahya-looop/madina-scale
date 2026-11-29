<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('message_conversation_assignment_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('conversation_id')->constrained('message_conversations')->cascadeOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('previous_assignee')->nullable()->constrained('users')->nullOnDelete();
            $table->string('assigned_to_name', 160);
            $table->string('assigned_by_name', 160);
            $table->string('previous_assignee_name', 160)->nullable();
            $table->string('action', 32);
            $table->ipAddress('ip_address')->nullable();
            $table->timestamps();
            $table->index(['conversation_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('message_conversation_assignment_logs');
    }
};
