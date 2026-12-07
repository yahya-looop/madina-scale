
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Ensure the profile avatar column exists.
     *
     * This is intentionally guarded because an earlier avatar migration may
     * already be recorded in a database whose schema was not updated.
     */
    public function up(): void
    {
        if (Schema::hasColumn('users', 'avatar')) {
            return;
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->string('avatar', 32)->default('avatar-01');
        });
    }

    /**
     * This migration only repairs the schema.
     * The original avatar migration owns the column.
     */
    public function down(): void
    {
        // Intentionally left empty.
    }
};
