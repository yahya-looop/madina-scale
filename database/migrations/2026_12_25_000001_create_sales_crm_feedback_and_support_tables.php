<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_crm_feedback', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('sales_order_id')->constrained('sales_orders')->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->foreignId('called_by')->constrained('users')->restrictOnDelete();
            $table->unsignedTinyInteger('rating')->nullable();
            $table->string('outcome', 32)->default('answered');
            $table->string('sentiment', 24)->default('neutral');
            $table->text('feedback')->nullable();
            $table->text('issue_notes')->nullable();
            $table->timestampTz('contacted_at');
            $table->timestampTz('next_follow_up_at')->nullable();
            $table->timestampsTz();
            $table->index(['contacted_at', 'outcome']);
            $table->index(['sales_order_id', 'contacted_at']);
        });

        Schema::create('sales_crm_support_tickets', function (Blueprint $table): void {
            $table->id();
            $table->string('ticket_number', 32)->unique();
            $table->foreignId('sales_order_id')->constrained('sales_orders')->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('category', 48)->default('general');
            $table->string('priority', 16)->default('normal');
            $table->string('status', 24)->default('open');
            $table->string('subject', 180);
            $table->text('description');
            $table->text('resolution')->nullable();
            $table->timestampTz('resolved_at')->nullable();
            $table->timestampsTz();
            $table->index(['status', 'priority']);
            $table->index(['sales_order_id', 'status']);
        });

        Schema::create('sales_crm_support_updates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ticket_id')->constrained('sales_crm_support_tickets')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('event', 32);
            $table->text('note')->nullable();
            $table->json('meta')->nullable();
            $table->timestampsTz();
            $table->index(['ticket_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_crm_support_updates');
        Schema::dropIfExists('sales_crm_support_tickets');
        Schema::dropIfExists('sales_crm_feedback');
    }
};
