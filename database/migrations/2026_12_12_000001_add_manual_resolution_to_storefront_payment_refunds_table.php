<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('storefront_payment_refunds', function (Blueprint $table): void {
            if (! Schema::hasColumn('storefront_payment_refunds', 'request_key')) {
                $table->string('request_key', 100)->nullable()->unique();
            }
            if (! Schema::hasColumn('storefront_payment_refunds', 'resolution_type')) {
                $table->string('resolution_type', 24)->nullable()->after('provider_response');
            }
            if (! Schema::hasColumn('storefront_payment_refunds', 'resolution_evidence')) {
                $table->text('resolution_evidence')->nullable()->after('resolution_type');
            }
            if (! Schema::hasColumn('storefront_payment_refunds', 'resolved_by')) {
                $table->foreignId('resolved_by')->nullable()->after('requested_by')->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('storefront_payment_refunds', 'resolved_at')) {
                $table->timestampTz('resolved_at')->nullable()->after('processed_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('storefront_payment_refunds', function (Blueprint $table): void {
            if (Schema::hasColumn('storefront_payment_refunds', 'resolved_by')) {
                $table->dropConstrainedForeignId('resolved_by');
            }
            foreach (['resolved_at', 'resolution_evidence', 'resolution_type', 'request_key'] as $column) {
                if (Schema::hasColumn('storefront_payment_refunds', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
