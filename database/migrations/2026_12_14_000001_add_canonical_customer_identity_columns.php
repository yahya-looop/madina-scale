<?php

use App\Services\CustomerIdentityService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            $table->string('normalized_phone', 32)->nullable();
            $table->string('normalized_email', 190)->nullable();
            $table->index('normalized_phone', 'customers_normalized_phone_idx');
            $table->index('normalized_email', 'customers_normalized_email_idx');
        });

        $identity = app(CustomerIdentityService::class);
        \App\Models\Customer::query()->select(['id', 'phone', 'email'])->chunkById(500, function ($customers) use ($identity): void {
            foreach ($customers as $customer) {
                \Illuminate\Support\Facades\DB::table('customers')->where('id', $customer->id)->update([
                    'normalized_phone' => $identity->normalizePhone($customer->phone),
                    'normalized_email' => $identity->normalizeEmail($customer->email),
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            $table->dropIndex('customers_normalized_phone_idx');
            $table->dropIndex('customers_normalized_email_idx');
            $table->dropColumn(['normalized_phone', 'normalized_email']);
        });
    }
};
