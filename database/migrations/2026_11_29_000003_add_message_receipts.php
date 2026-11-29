<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('message_messages', function (Blueprint $table): void {
            $table->timestamp('delivered_at')->nullable()->after('message_type');
            $table->timestamp('read_at')->nullable()->after('delivered_at');
        });
    }

    public function down(): void
    {
        Schema::table('message_messages', function (Blueprint $table): void {
            $table->dropColumn(['delivered_at', 'read_at']);
        });
    }
};
