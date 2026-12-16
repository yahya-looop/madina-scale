<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Some installations may already contain one or more audience tables
        // from an earlier/manual setup. Never drop or recreate existing data.
        if (! Schema::hasTable('customer_groups')) {
            Schema::create('customer_groups', function (Blueprint $table): void {
                $table->id();
                $table->string('name', 120)->unique();
                $table->string('description', 500)->nullable();
                $table->string('color', 20)->default('blue');
                $table->boolean('is_active')->default(true)->index();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('customer_group_memberships')) {
            Schema::create('customer_group_memberships', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('customer_group_id')->constrained('customer_groups')->cascadeOnDelete();
                $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
                $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->unique(['customer_group_id', 'customer_id']);
                $table->index(['customer_id', 'customer_group_id']);
            });
        }

        if (! Schema::hasTable('customer_segments')) {
            Schema::create('customer_segments', function (Blueprint $table): void {
                $table->id();
                $table->string('name', 120)->unique();
                $table->string('description', 500)->nullable();
                $table->json('rules');
                $table->boolean('is_active')->default(true)->index();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        // Intentionally non-destructive: this migration may adopt tables that
        // existed before it was recorded. Rolling it back must not delete data.
    }
};
