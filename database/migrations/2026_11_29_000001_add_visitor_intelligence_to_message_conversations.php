<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('message_conversations', function (Blueprint $table): void {
            $table->string('guest_phone', 32)->nullable()->after('guest_name');
            $table->string('visitor_ip', 45)->nullable()->after('guest_phone');
            $table->string('visitor_country', 100)->nullable()->after('visitor_ip');
            $table->string('visitor_region', 120)->nullable()->after('visitor_country');
            $table->string('visitor_city', 120)->nullable()->after('visitor_region');
            $table->string('visitor_isp', 160)->nullable()->after('visitor_city');
            $table->string('visitor_device', 40)->nullable()->after('visitor_isp');
            $table->string('visitor_browser', 80)->nullable()->after('visitor_device');
            $table->string('visitor_os', 80)->nullable()->after('visitor_browser');
            $table->text('visitor_user_agent')->nullable()->after('visitor_os');
            $table->timestamp('visitor_first_seen_at')->nullable()->after('visitor_user_agent');
            $table->timestamp('visitor_last_seen_at')->nullable()->after('visitor_first_seen_at');
        });
    }

    public function down(): void
    {
        Schema::table('message_conversations', function (Blueprint $table): void {
            $table->dropColumn([
                'guest_phone', 'visitor_ip', 'visitor_country', 'visitor_region',
                'visitor_city', 'visitor_isp', 'visitor_device', 'visitor_browser',
                'visitor_os', 'visitor_user_agent', 'visitor_first_seen_at', 'visitor_last_seen_at',
            ]);
        });
    }
};
