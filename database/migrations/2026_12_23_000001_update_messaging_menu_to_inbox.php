<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('menu_items')
            ->where('route', '/backend/messaging')
            ->update([
                'label' => 'Inbox',
                'icon' => 'message-circle',
                'sort_order' => 15,
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        DB::table('menu_items')
            ->where('route', '/backend/messaging')
            ->update([
                'label' => 'Messaging',
                'sort_order' => 190,
                'updated_at' => now(),
            ]);
    }
};
