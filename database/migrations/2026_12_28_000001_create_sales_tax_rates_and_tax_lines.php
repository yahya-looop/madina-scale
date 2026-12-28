<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Upgrade the legacy sales_tax_rates table in place.
     *
     * This migration deliberately preserves the pre-existing table and its rows.
     * Older installations already have name/code/rate/is_active/is_default, so
     * creating the table again would fail and dropping it would destroy tax data.
     */
    public function up(): void
    {
        if (! Schema::hasTable('sales_tax_rates')) {
            Schema::create('sales_tax_rates', function (Blueprint $table): void {
                $table->id();
                $table->string('code', 32)->unique();
                $table->string('name', 140);
                $table->decimal('rate_percent', 7, 4);
                $table->string('tax_behavior', 16)->default('exclusive');
                $table->foreignId('product_category_id')->nullable()->constrained('product_categories')->nullOnDelete();
                $table->boolean('is_default')->default(false);
                $table->boolean('is_active')->default(true);
                $table->date('effective_from');
                $table->date('effective_to')->nullable();
                $table->foreignId('financial_account_id')->nullable()->constrained('financial_accounts')->nullOnDelete();
                $table->text('description')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestampsTz();
                $table->index(['is_active', 'effective_from', 'effective_to'], 'sales_tax_rates_active_effective_idx');
                $table->index(['product_category_id', 'is_active'], 'sales_tax_rates_category_active_idx');
            });
        } else {
            $this->upgradeExistingRatesTable();
        }

        if (! Schema::hasTable('sales_order_tax_lines')) {
            Schema::create('sales_order_tax_lines', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('sales_order_id')->constrained('sales_orders')->cascadeOnDelete();
                $table->foreignId('sales_order_item_id')->nullable()->constrained('sales_order_items')->nullOnDelete();
                $table->foreignId('sales_tax_rate_id')->nullable()->constrained('sales_tax_rates')->nullOnDelete();
                $table->string('rate_code', 32);
                $table->string('rate_name', 140);
                $table->decimal('rate_percent', 7, 4);
                $table->string('tax_behavior', 16);
                $table->decimal('taxable_amount', 16, 2);
                $table->decimal('tax_amount', 16, 2);
                $table->string('product_name')->nullable();
                $table->string('category_name')->nullable();
                $table->timestampsTz();
                $table->index(['sales_order_id', 'sales_order_item_id'], 'sales_order_tax_lines_order_item_idx');
                $table->index(['rate_code', 'created_at'], 'sales_order_tax_lines_rate_created_idx');
            });
        }
    }

    private function upgradeExistingRatesTable(): void
    {
        // Legacy columns name, code, rate, is_active and is_default are retained.
        Schema::table('sales_tax_rates', function (Blueprint $table): void {
            if (! Schema::hasColumn('sales_tax_rates', 'rate_percent')) {
                $table->decimal('rate_percent', 7, 4)->nullable();
            }
            if (! Schema::hasColumn('sales_tax_rates', 'tax_behavior')) {
                $table->string('tax_behavior', 16)->default('exclusive');
            }
            if (! Schema::hasColumn('sales_tax_rates', 'product_category_id')) {
                $table->foreignId('product_category_id')->nullable();
            }
            if (! Schema::hasColumn('sales_tax_rates', 'effective_from')) {
                $table->date('effective_from')->nullable();
            }
            if (! Schema::hasColumn('sales_tax_rates', 'effective_to')) {
                $table->date('effective_to')->nullable();
            }
            if (! Schema::hasColumn('sales_tax_rates', 'financial_account_id')) {
                $table->foreignId('financial_account_id')->nullable();
            }
            if (! Schema::hasColumn('sales_tax_rates', 'description')) {
                $table->text('description')->nullable();
            }
        });

        // Preserve existing percentage values from the legacy "rate" column.
        if (Schema::hasColumn('sales_tax_rates', 'rate')) {
            DB::table('sales_tax_rates')
                ->whereNull('rate_percent')
                ->update(['rate_percent' => DB::raw('COALESCE(rate, 0)')]);
        } else {
            DB::table('sales_tax_rates')->whereNull('rate_percent')->update(['rate_percent' => 0]);
        }

        DB::table('sales_tax_rates')
            ->whereNull('effective_from')
            ->update(['effective_from' => DB::raw('CURRENT_DATE')]);

        // New tax rates should always have a rate and an effective-from date.
        DB::statement('ALTER TABLE sales_tax_rates ALTER COLUMN rate_percent SET NOT NULL');
        DB::statement('ALTER TABLE sales_tax_rates ALTER COLUMN effective_from SET NOT NULL');

        // Add the foreign keys only after the nullable columns exist.
        $this->addForeignKeyIfMissing('sales_tax_rates', 'product_category_id', 'product_categories', 'sales_tax_rates_product_category_id_foreign');
        $this->addForeignKeyIfMissing('sales_tax_rates', 'financial_account_id', 'financial_accounts', 'sales_tax_rates_financial_account_id_foreign');

        // Existing rates should point to the established Sales Tax Payable ledger account.
        if (Schema::hasTable('financial_accounts')) {
            $payableAccountId = DB::table('financial_accounts')->where('code', '2200')->value('id');
            if ($payableAccountId !== null) {
                DB::table('sales_tax_rates')
                    ->whereNull('financial_account_id')
                    ->update(['financial_account_id' => $payableAccountId]);
            }
        }

        $this->addIndexIfMissing('sales_tax_rates', 'sales_tax_rates_active_effective_idx', ['is_active', 'effective_from', 'effective_to']);
        $this->addIndexIfMissing('sales_tax_rates', 'sales_tax_rates_category_active_idx', ['product_category_id', 'is_active']);
    }

    private function addForeignKeyIfMissing(string $table, string $column, string $referencedTable, string $constraintName): void
    {
        if (! Schema::hasTable($referencedTable) || ! Schema::hasColumn($table, $column)) {
            return;
        }

        $exists = DB::table('information_schema.table_constraints')
            ->where('constraint_schema', 'public')
            ->where('table_name', $table)
            ->where('constraint_name', $constraintName)
            ->exists();

        if (! $exists) {
            Schema::table($table, function (Blueprint $blueprint) use ($column, $referencedTable): void {
                $blueprint->foreign($column)->references('id')->on($referencedTable)->nullOnDelete();
            });
        }
    }

    private function addIndexIfMissing(string $table, string $indexName, array $columns): void
    {
        $exists = DB::table('pg_indexes')
            ->where('schemaname', 'public')
            ->where('tablename', $table)
            ->where('indexname', $indexName)
            ->exists();

        if (! $exists) {
            Schema::table($table, function (Blueprint $blueprint) use ($columns, $indexName): void {
                $blueprint->index($columns, $indexName);
            });
        }
    }

    public function down(): void
    {
        // Intentionally do not drop sales_tax_rates or its upgraded columns:
        // this migration may have upgraded a pre-existing production table.
        Schema::dropIfExists('sales_order_tax_lines');
    }
};
