<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_guide_articles', function (Blueprint $table): void {
            $table->id();
            $table->string('title', 180);
            $table->string('slug', 200)->unique();
            $table->string('excerpt', 500)->nullable();
            $table->string('chapter', 160)->default('Getting Started');
            $table->string('menu_label', 160)->nullable();
            $table->string('menu_path', 255)->nullable();
            $table->json('blocks');
            $table->text('search_text')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->unsignedInteger('estimated_read_minutes')->default(3);
            $table->string('status', 20)->default('draft')->index();
            $table->timestamp('published_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['chapter', 'sort_order']);
        });

        Schema::create('user_guide_article_role', function (Blueprint $table): void {
            $table->foreignId('article_id')->constrained('user_guide_articles')->cascadeOnDelete();
            $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            $table->primary(['article_id', 'role_id']);
        });

        Schema::create('user_guide_revisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('article_id')->constrained('user_guide_articles')->cascadeOnDelete();
            $table->foreignId('edited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->json('snapshot');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_guide_revisions');
        Schema::dropIfExists('user_guide_article_role');
        Schema::dropIfExists('user_guide_articles');
    }
};
