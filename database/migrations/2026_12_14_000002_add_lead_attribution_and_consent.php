<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leads', function (Blueprint $table): void {
            $table->foreignId('marketing_campaign_id')->nullable()->after('source_detail')
                ->constrained('marketing_campaigns')->nullOnDelete();
            $table->string('landing_page_url', 2048)->nullable()->after('marketing_campaign_id');
            $table->boolean('marketing_consent')->default(false)->after('landing_page_url');
            $table->timestampTz('marketing_consent_at')->nullable()->after('marketing_consent');
            $table->string('consent_source', 80)->nullable()->after('marketing_consent_at');
            $table->index(['marketing_campaign_id', 'created_at'], 'leads_campaign_created_idx');
            $table->index(['marketing_consent', 'created_at'], 'leads_consent_created_idx');
        });
    }

    public function down(): void
    {
        Schema::table('leads', function (Blueprint $table): void {
            $table->dropIndex('leads_campaign_created_idx');
            $table->dropIndex('leads_consent_created_idx');
            $table->dropConstrainedForeignId('marketing_campaign_id');
            $table->dropColumn(['landing_page_url', 'marketing_consent', 'marketing_consent_at', 'consent_source']);
        });
    }
};
