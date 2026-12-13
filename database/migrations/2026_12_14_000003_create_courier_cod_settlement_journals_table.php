<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('courier_cod_settlement_journals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('courier_cod_settlement_id')->constrained('courier_cod_settlements')->cascadeOnDelete();
            $table->foreignId('location_id')->constrained('locations')->restrictOnDelete();
            $table->foreignId('journal_entry_id')->unique()->constrained('journal_entries')->restrictOnDelete();
            $table->timestampsTz();
            $table->unique(['courier_cod_settlement_id', 'location_id'], 'courier_cod_settlement_journals_location_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('courier_cod_settlement_journals');
    }
};
