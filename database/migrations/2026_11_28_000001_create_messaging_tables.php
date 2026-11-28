<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('message_conversations', function (Blueprint $table): void {
            $table->id();
            $table->string('type', 24)->index(); // website | internal
            $table->string('status', 24)->default('open')->index();
            $table->string('subject', 180)->nullable();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->string('guest_token_hash', 64)->nullable()->unique();
            $table->string('guest_name', 160)->nullable();
            $table->string('guest_email', 190)->nullable();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_message_at')->nullable()->index();
            $table->timestamps();
            $table->index(['type', 'status', 'last_message_at']);
        });

        Schema::create('message_conversation_participants', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('conversation_id')->constrained('message_conversations')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->string('participant_type', 24); // staff | customer | guest
            $table->unsignedBigInteger('participant_id')->nullable();
            $table->timestamp('last_read_at')->nullable();
            $table->timestamps();
            $table->unique(['conversation_id', 'participant_type', 'participant_id'], 'msg_participant_unique');
            $table->index(['participant_type', 'participant_id']);
        });

        Schema::create('message_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('conversation_id')->constrained('message_conversations')->cascadeOnDelete();
            $table->string('sender_type', 24);
            $table->unsignedBigInteger('sender_id')->nullable();
            $table->string('sender_name', 160);
            $table->longText('body_ciphertext');
            $table->string('body_hash', 64)->index();
            $table->string('message_type', 24)->default('text');
            $table->timestamp('edited_at')->nullable();
            $table->timestamp('deleted_at')->nullable();
            $table->timestamps();
            $table->index(['conversation_id', 'id']);
        });

        Schema::create('message_privileged_access_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('conversation_id')->constrained('message_conversations')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('action', 40);
            $table->string('reason', 500);
            $table->ipAddress('ip_address')->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->timestamps();
            $table->index(['conversation_id', 'user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('message_privileged_access_logs');
        Schema::dropIfExists('message_messages');
        Schema::dropIfExists('message_conversation_participants');
        Schema::dropIfExists('message_conversations');
    }
};
