<?php

namespace Tests\Feature;

use App\Models\CourierProvider;
use App\Models\CourierCodSettlement;
use App\Models\CourierCodSettlementLine;
use App\Models\FinancialAccount;
use App\Models\JournalEntry;
use App\Models\SalesOrderRevenueRecognition;
use App\Models\Module;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SalesOrder;
use App\Models\SalesOrderShipment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Http;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ShippingDeliveryDashboardTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(string $accessLevel = 'manage'): array
    {
        $location = \inventoryTestLocation();
        $user = User::factory()->create();
        $module = Module::firstOrCreate(['slug' => 'shipping'], [
            'name' => 'Shipping & Delivery', 'description' => 'Shipping tests.', 'sort_order' => 80,
            'is_system' => true, 'is_active' => true,
        ]);
        $permissions = collect(['system.shipping.view', 'system.shipping.delivery.manage'])->map(fn ($slug) => Permission::firstOrCreate(['slug' => $slug], [
            'module_id' => $module->id, 'name' => $slug, 'description' => 'Shipping test permission.',
        ]));
        // Shipment booking routes are protected by the dedicated Orders permission,
        // not by the Shipping dashboard permissions. Keep the fixture aligned with
        // the production authorization contract while location access remains a
        // separate manage-level requirement inside the controller.
        $ordersModule = Module::firstOrCreate(['slug' => 'orders'], [
            'name' => 'Orders', 'description' => 'Order management.',
            'sort_order' => 30, 'is_system' => true, 'is_active' => true,
        ]);
        $shipmentPermission = Permission::firstOrCreate(['slug' => 'system.orders.shipment.manage'], [
            'module_id' => $ordersModule->id, 'name' => 'Manage order shipments',
            'description' => 'Allows courier shipment management.',
        ]);
        $role = Role::create(['name' => 'Shipping Test '.Str::random(8), 'slug' => 'shipping-test-'.Str::lower(Str::random(10)), 'description' => null, 'is_system' => false, 'is_active' => true]);
        $financeModule = Module::firstOrCreate(['slug' => 'finance'], [
            'name' => 'Finance & Accounting', 'description' => 'Finance tests.', 'sort_order' => 90,
            'is_system' => true, 'is_active' => true,
        ]);
        $financePostPermission = Permission::firstOrCreate(['slug' => 'system.finance.journals.post'], [
            'module_id' => $financeModule->id, 'name' => 'Post finance journals',
            'description' => 'Allows finance journal posting.',
        ]);
        $role->permissions()->attach($permissions->pluck('id')->push($shipmentPermission->id)->push($financePostPermission->id));
        $user->roles()->attach($role->id);
        $user->locations()->attach($location->id, ['access_level' => $accessLevel]);
        $order = SalesOrder::query()->create([
            'order_number' => 'SHIP-'.strtoupper(Str::random(8)), 'status' => 'confirmed', 'channel' => 'backoffice',
            'location_id' => $location->id, 'customer_name' => 'Shipping Customer', 'customer_phone' => '01711111111',
            'currency' => 'BDT', 'subtotal' => 100, 'discount_total' => 0, 'tax_total' => 0, 'grand_total' => 100,
            'created_by' => $user->id,
        ]);
        $shipment = SalesOrderShipment::query()->create([
            'sales_order_id' => $order->id, 'provider' => 'steadfast', 'idempotency_key' => 'ship-'.Str::uuid(),
            'tracking_code' => 'TRACK-'.Str::upper(Str::random(6)), 'status' => 'booked',
            'recipient_name' => 'Shipping Customer', 'recipient_phone' => '01711111111',
            'recipient_address' => 'Dhaka', 'cod_amount' => 100, 'created_by' => $user->id,
        ]);

        return compact('user', 'location', 'order', 'shipment');
    }

    public function test_delivery_dashboard_is_location_scoped_and_returns_summary(): void
    {
        ['user' => $user, 'shipment' => $shipment] = $this->fixture();
        $this->actingAs($user)->getJson('/api/v1/backend/shipping/overview')->assertOk()
            ->assertJsonPath('summary.total', 1)
            ->assertJsonPath('data.data.0.id', $shipment->id);
    }

    public function test_manual_delivery_status_change_is_transition_checked_and_audited(): void
    {
        ['user' => $user, 'shipment' => $shipment] = $this->fixture();
        $this->actingAs($user)->patchJson('/api/v1/backend/shipping/shipments/'.$shipment->id.'/status', [
            'status' => 'in_transit', 'reason' => 'Courier pickup confirmed by operations.',
        ])->assertOk()->assertJsonPath('data.status', 'in_transit');
        $this->assertDatabaseHas('sales_order_shipment_events', [
            'sales_order_shipment_id' => $shipment->id, 'provider' => 'manual',
            'previous_status' => 'booked', 'received_status' => 'in_transit', 'outcome' => 'applied',
        ]);
    }

    public function test_view_only_location_access_cannot_manually_change_delivery_status(): void
    {
        ['user' => $user, 'shipment' => $shipment] = $this->fixture('view');

        $this->actingAs($user)->patchJson('/api/v1/backend/shipping/shipments/'.$shipment->id.'/status', [
            'status' => 'in_transit',
            'reason' => 'Attempted update from a view-only location assignment.',
        ])->assertForbidden();

        $this->assertDatabaseHas('sales_order_shipments', [
            'id' => $shipment->id,
            'status' => 'booked',
        ]);
        $this->assertDatabaseMissing('sales_order_shipment_events', [
            'sales_order_shipment_id' => $shipment->id,
            'provider' => 'manual',
        ]);
    }

    public function test_invalid_delivery_transition_is_rejected(): void
    {
        ['user' => $user, 'shipment' => $shipment] = $this->fixture();
        $shipment->update(['status' => 'returned']);
        $this->actingAs($user)->patchJson('/api/v1/backend/shipping/shipments/'.$shipment->id.'/status', [
            'status' => 'in_transit', 'reason' => 'Trying to reopen a returned shipment.',
        ])->assertStatus(422);
        $this->assertDatabaseMissing('sales_order_shipment_events', ['sales_order_shipment_id' => $shipment->id, 'provider' => 'manual']);
    }

    public function test_steadfast_booking_uses_encrypted_admin_managed_credentials(): void
    {
        ['user' => $user, 'order' => $order, 'shipment' => $previousShipment] = $this->fixture();
        $previousShipment->update(['status' => 'returned']);
        CourierProvider::query()->updateOrCreate(['code' => 'steadfast'], [
            'name' => 'Steadfast',
            'is_enabled' => true,
            'priority' => 10,
            'environment' => 'production',
            'capabilities' => ['booking', 'tracking', 'cod', 'webhook'],
            'service_zones' => ['inside_dhaka', 'outside_dhaka', 'remote_special'],
            'credentials' => [
                'api_key' => 'admin-managed-api-key',
                'secret_key' => 'admin-managed-secret-key',
                'base_url' => 'https://portal.packzy.com/api/v1',
            ],
            'settings' => [],
        ]);

        Http::fake([
            'portal.packzy.com/api/v1/create_order' => Http::response([
                'status' => 200,
                'consignment' => [
                    'consignment_id' => 987654,
                    'tracking_code' => 'STF-ADMIN-CONFIG-001',
                ],
            ], 200),
        ]);

        $shipment = app(\App\Services\CourierIntegrationService::class)->book($order, 'steadfast', [
            'idempotency_key' => 'steadfast-admin-config-'.Str::uuid(),
            'recipient_name' => $order->customer_name,
            'recipient_phone' => $order->customer_phone,
            'recipient_address' => 'House 1, Road 2, Dhaka',
            'cod_amount' => 100,
        ], $user->id);

        $this->assertSame('booked', $shipment->status);
        $this->assertSame('STF-ADMIN-CONFIG-001', $shipment->tracking_code);
        Http::assertSent(fn ($request): bool =>
            $request->hasHeader('Api-Key', 'admin-managed-api-key')
            && $request->hasHeader('Secret-Key', 'admin-managed-secret-key')
        );
    }


    public function test_steadfast_sandbox_never_falls_back_to_the_production_host(): void
    {
        ['user' => $user, 'order' => $order, 'shipment' => $previousShipment] = $this->fixture();
        $previousShipment->update(['status' => 'returned']);
        CourierProvider::query()->updateOrCreate(['code' => 'steadfast'], [
            'name' => 'Steadfast',
            'is_enabled' => true,
            'priority' => 10,
            'environment' => 'sandbox',
            'capabilities' => ['booking', 'tracking', 'cod'],
            'service_zones' => ['inside_dhaka'],
            'credentials' => [
                'api_key' => 'sandbox-api-key',
                'secret_key' => 'sandbox-secret-key',
            ],
            'settings' => [],
        ]);

        Http::fake();

        try {
            app(\App\Services\CourierIntegrationService::class)->book($order, 'steadfast', [
                'idempotency_key' => 'steadfast-sandbox-'.Str::uuid(),
                'recipient_name' => $order->customer_name,
                'recipient_phone' => $order->customer_phone,
                'recipient_address' => 'House 1, Road 2, Dhaka',
                'cod_amount' => 100,
            ], $user->id);
            $this->fail('A sandbox provider without an explicit sandbox host must not book against the production host.');
        } catch (ValidationException) {
            Http::assertNothingSent();
        }
    }



    public function test_steadfast_tracking_refresh_updates_canonical_status_and_records_poll_event(): void
    {
        ['user' => $user, 'shipment' => $shipment] = $this->fixture();
        CourierProvider::query()->updateOrCreate(['code' => 'steadfast'], [
            'name' => 'Steadfast', 'is_enabled' => true, 'priority' => 10, 'environment' => 'production',
            'capabilities' => ['booking', 'tracking', 'cod'], 'service_zones' => ['inside_dhaka'],
            'credentials' => ['api_key' => 'test-key', 'secret_key' => 'test-secret', 'base_url' => 'https://portal.packzy.com/api/v1'],
            'settings' => [],
        ]);
        Http::fake(['portal.packzy.com/api/v1/status_by_trackingcode/*' => Http::response(['status' => 'delivered'], 200)]);

        $this->actingAs($user)->postJson('/api/v1/backend/shipping/shipments/'.$shipment->id.'/sync-tracking')
            ->assertOk()->assertJsonPath('data.status', 'delivered')->assertJsonPath('changed', true);

        $this->assertDatabaseHas('sales_order_shipments', ['id' => $shipment->id, 'status' => 'delivered']);
        $this->assertDatabaseHas('sales_order_shipment_events', [
            'sales_order_shipment_id' => $shipment->id, 'provider' => 'steadfast',
            'previous_status' => 'booked', 'received_status' => 'delivered', 'outcome' => 'applied',
        ]);
    }

    public function test_steadfast_cod_statement_import_matches_shipment_and_reconciles_actual_payout(): void
    {
        ['user' => $user, 'shipment' => $shipment] = $this->fixture();
        CourierProvider::query()->updateOrCreate(['code' => 'steadfast'], [
            'name' => 'Steadfast', 'is_enabled' => true, 'priority' => 10, 'environment' => 'production',
            'capabilities' => ['booking', 'tracking', 'cod'], 'service_zones' => ['inside_dhaka'],
            'credentials' => [], 'settings' => [],
        ]);
        $csv = "tracking_code,invoice_reference,gross_cod,delivery_charge,cod_fee,return_charge,adjustment,net_payable\n"
            .$shipment->tracking_code.',SHIPMENT-INV,100.00,10.00,1.00,0.00,0.00,89.00'."\n";
        $file = UploadedFile::fake()->createWithContent('steadfast-statement.csv', $csv);

        $response = $this->actingAs($user)->post('/api/v1/backend/shipping/cod-settlements/import', [
            'statement' => $file, 'statement_reference' => 'STF-STATEMENT-'.Str::upper(Str::random(8)),
            'payout_reference' => 'BANK-REF-001', 'payout_date' => now()->toDateString(),
        ]);
        $response->assertCreated()->assertJsonPath('data.imported_rows', 1)->assertJsonPath('data.matched_rows', 1);
        $settlementId = (int) $response->json('data.settlement.id');
        $this->assertDatabaseHas('courier_cod_settlement_lines', [
            'courier_cod_settlement_id' => $settlementId, 'sales_order_shipment_id' => $shipment->id, 'match_status' => 'matched',
        ]);

        $shipment->update(['status' => 'delivered', 'delivered_at' => now()]);
        $codClearing = FinancialAccount::query()->where('code', '1040')->firstOrFail();
        $salesRevenue = FinancialAccount::query()->where('code', '4000')->firstOrFail();
        $revenueJournal = JournalEntry::query()->create([
            'entry_number' => 'JE-COD-'.Str::upper(Str::random(8)),
            'entry_date' => now()->toDateString(),
            'description' => 'Test delivered COD revenue recognition',
            'status' => 'posted',
            'source' => 'sales_delivery_revenue',
            'reference' => $shipment->tracking_code,
            'location_id' => $shipment->order->location_id,
            'posted_at' => now(),
        ]);
        $revenueJournal->lines()->createMany([
            ['account_id' => $codClearing->id, 'location_id' => $shipment->order->location_id, 'debit' => '100.00', 'credit' => '0.00'],
            ['account_id' => $salesRevenue->id, 'location_id' => $shipment->order->location_id, 'debit' => '0.00', 'credit' => '100.00'],
        ]);
        SalesOrderRevenueRecognition::query()->create([
            'sales_order_id' => $shipment->sales_order_id,
            'sales_order_shipment_id' => $shipment->id,
            'journal_entry_id' => $revenueJournal->id,
            'recognized_amount' => '100.00', 'revenue_amount' => '100.00', 'tax_amount' => '0.00',
            'customer_advance_applied' => '0.00', 'courier_cod_receivable' => '100.00',
            'accounts_receivable' => '0.00', 'recognized_at' => now(),
        ]);
        $bankAccount = FinancialAccount::query()->where('code', '1010')->firstOrFail();
        $this->actingAs($user)->postJson('/api/v1/backend/shipping/cod-settlements/'.$settlementId.'/reconcile', [
            'received_amount' => '89.00', 'received_at' => now()->toIso8601String(),
            'payout_reference' => 'BANK-REF-001', 'bank_account_id' => $bankAccount->id,
            'notes' => 'Bank payout matched with courier statement.',
        ])->assertOk()->assertJsonPath('data.status', 'reconciled');

        $this->assertDatabaseHas('courier_cod_settlements', [
            'id' => $settlementId, 'status' => 'reconciled', 'received_amount' => '89.00',
        ]);
        $this->assertDatabaseHas('journal_entries', [
            'id' => CourierCodSettlement::query()->findOrFail($settlementId)->journal_entry_id,
            'source' => 'courier_cod_settlement', 'status' => 'posted',
        ]);

        // A repeated reconcile request must not create another ledger journal.
        $this->assertDatabaseCount('courier_cod_settlement_journals', 1);
        $this->actingAs($user)->postJson('/api/v1/backend/shipping/cod-settlements/'.$settlementId.'/reconcile', [
            'received_amount' => '89.00', 'received_at' => now()->toIso8601String(),
            'payout_reference' => 'BANK-REF-001', 'bank_account_id' => $bankAccount->id,
            'notes' => 'Repeated request must not duplicate accounting entries.',
        ])->assertUnprocessable();
        $this->assertDatabaseCount('courier_cod_settlement_journals', 1);
        $this->assertDatabaseCount('journal_entries', 2); // revenue recognition + one COD settlement journal

        $settlementJournal = JournalEntry::query()->where('source', 'courier_cod_settlement')->firstOrFail();
        $this->assertSame(
            0,
            bccomp(
                (string) $settlementJournal->lines()->sum('debit'),
                (string) $settlementJournal->lines()->sum('credit'),
                2,
            ),
            'The courier COD settlement journal must balance debits and credits.',
        );
    }


    public function test_cod_settlement_reconciliation_requires_finance_journal_post_permission(): void
    {
        ['user' => $user] = $this->fixture();

        $financePermission = Permission::query()
            ->where('slug', 'system.finance.journals.post')
            ->firstOrFail();

        // Keep Shipping delivery management, but remove Finance journal posting.
        $user->roles()->firstOrFail()->permissions()->detach($financePermission->id);

        $settlement = CourierCodSettlement::query()->create([
            'provider' => 'steadfast',
            'statement_reference' => 'STF-AUTH-'.Str::upper(Str::random(8)),
            'net_payable' => '89.00',
            'status' => 'imported',
            'imported_by' => $user->id,
        ]);

        $this->actingAs($user)
            ->postJson('/api/v1/backend/shipping/cod-settlements/'.$settlement->id.'/reconcile', [
                'received_amount' => '89.00',
                'received_at' => now()->toIso8601String(),
                'bank_account_id' => 1,
                'notes' => 'Attempt reconciliation without finance posting permission.',
            ])
            ->assertForbidden();

        $this->assertDatabaseHas('courier_cod_settlements', [
            'id' => $settlement->id,
            'status' => 'imported',
            'received_amount' => null,
            'journal_entry_id' => null,
        ]);
    }

    public function test_steadfast_cod_statement_rejects_duplicate_tracking_rows(): void
    {
        ['user' => $user, 'shipment' => $shipment] = $this->fixture();
        $line = $shipment->tracking_code.',INV-1,100,10,1,0,0,89';
        $csv = "tracking_code,invoice_reference,gross_cod,delivery_charge,cod_fee,return_charge,adjustment,net_payable\n{$line}\n{$line}\n";
        $file = UploadedFile::fake()->createWithContent('duplicate-statement.csv', $csv);
        $this->actingAs($user)->post('/api/v1/backend/shipping/cod-settlements/import', [
            'statement' => $file, 'statement_reference' => 'STF-DUP-'.Str::upper(Str::random(8)),
        ])->assertUnprocessable()->assertJsonValidationErrors('statement');
        $this->assertDatabaseCount('courier_cod_settlements', 0);
    }


    public function test_courier_provider_api_never_returns_encrypted_credentials_on_update(): void
    {
        ['user' => $user] = $this->fixture();
        $module = Module::firstOrCreate(['slug' => 'shipping'], [
            'name' => 'Shipping & Delivery', 'description' => 'Shipping tests.', 'sort_order' => 80,
            'is_system' => true, 'is_active' => true,
        ]);
        $permission = Permission::firstOrCreate(['slug' => 'system.shipping.update'], [
            'module_id' => $module->id, 'name' => 'Update shipping', 'description' => 'Update courier provider configuration.',
        ]);
        $user->roles()->first()->permissions()->attach($permission->id);
        $provider = CourierProvider::query()->where('code', 'steadfast')->firstOrFail();

        $this->actingAs($user)->putJson('/api/v1/backend/shipping/courier-providers/'.$provider->id, [
            'credentials' => [
                'api_key' => 'do-not-return-api-key', 'secret_key' => 'do-not-return-secret',
                'webhook_token' => 'do-not-return-webhook-token', 'base_url' => 'https://portal.packzy.com/api/v1',
            ],
        ])->assertOk()->assertJsonPath('data.has_credentials', true)
            ->assertJsonMissing(['api_key' => 'do-not-return-api-key'])
            ->assertJsonMissing(['secret_key' => 'do-not-return-secret'])
            ->assertJsonMissing(['webhook_token' => 'do-not-return-webhook-token']);
    }

    public function test_new_courier_booking_is_blocked_when_order_already_has_active_shipment(): void
    {
        ['user' => $user, 'order' => $order, 'shipment' => $shipment] = $this->fixture();
        CourierProvider::query()->updateOrCreate(['code' => 'steadfast'], [
            'name' => 'Steadfast', 'is_enabled' => true, 'priority' => 10, 'environment' => 'production',
            'capabilities' => ['booking', 'tracking', 'cod'], 'service_zones' => ['inside_dhaka'],
            'credentials' => ['api_key' => 'test-key', 'secret_key' => 'test-secret', 'base_url' => 'https://portal.packzy.com/api/v1'],
            'settings' => [],
        ]);
        Http::fake();
        $this->actingAs($user)->postJson('/api/v1/backend/orders/'.$order->id.'/shipments', [
            'provider' => 'steadfast', 'idempotency_key' => 'different-key-'.Str::uuid(),
            'recipient_address' => 'House 1, Road 2, Dhaka', 'cod_amount' => 100,
        ])->assertStatus(409);
        Http::assertNothingSent();
        $this->assertDatabaseHas('sales_order_shipments', ['id' => $shipment->id, 'status' => 'booked']);
    }


    public function test_ambiguous_steadfast_booking_is_held_for_review_and_blocks_second_consignment(): void
    {
        ['user' => $user, 'order' => $order, 'shipment' => $previousShipment] = $this->fixture();
        $previousShipment->update(['status' => 'returned']);
        CourierProvider::query()->updateOrCreate(['code' => 'steadfast'], [
            'name' => 'Steadfast', 'is_enabled' => true, 'priority' => 10, 'environment' => 'production',
            'capabilities' => ['booking', 'tracking', 'cod'], 'service_zones' => ['inside_dhaka'],
            'credentials' => ['api_key' => 'test-key', 'secret_key' => 'test-secret', 'base_url' => 'https://portal.packzy.com/api/v1'],
            'settings' => [],
        ]);
        // Use Laravel's rejected transport promise so the HTTP client records the
        // attempted request before surfacing a connection timeout. Throwing from
        // the fake callback bypasses the transport recorder and falsely reports
        // that no request was sent.
        Http::fake(Http::failedConnection('Simulated timeout after request dispatch.'));

        $this->actingAs($user)->postJson('/api/v1/backend/orders/'.$order->id.'/shipments', [
            'provider' => 'steadfast', 'idempotency_key' => 'ambiguous-'.Str::uuid(),
            'recipient_address' => 'House 1, Road 2, Dhaka', 'cod_amount' => 100,
        ])->assertUnprocessable();

        $this->assertDatabaseHas('sales_order_shipments', ['sales_order_id' => $order->id, 'provider' => 'steadfast', 'status' => 'booking']);
        $this->actingAs($user)->postJson('/api/v1/backend/orders/'.$order->id.'/shipments', [
            'provider' => 'steadfast', 'idempotency_key' => 'second-attempt-'.Str::uuid(),
            'recipient_address' => 'House 1, Road 2, Dhaka', 'cod_amount' => 100,
        ])->assertStatus(409);
        Http::assertSentCount(1);
    }


    public function test_courier_provider_location_override_is_saved_with_an_audit_record(): void
    {
        ['user' => $user, 'location' => $location] = $this->fixture();
        $module = Module::firstOrCreate(['slug' => 'shipping'], [
            'name' => 'Shipping & Delivery', 'description' => 'Shipping tests.', 'sort_order' => 80,
            'is_system' => true, 'is_active' => true,
        ]);
        $permission = Permission::firstOrCreate(['slug' => 'system.shipping.update'], [
            'module_id' => $module->id, 'name' => 'Update shipping', 'description' => 'Update shipping configuration.',
        ]);
        $user->roles()->first()->permissions()->attach($permission->id);
        $provider = CourierProvider::query()->where('code', 'steadfast')->firstOrFail();

        $this->actingAs($user)->putJson('/api/v1/backend/shipping/courier-providers/'.$provider->id.'/locations/'.$location->id, [
            'is_enabled' => false, 'service_zones' => ['inside_dhaka'],
            'pickup_address' => 'Warehouse 1, Dhaka', 'pickup_phone' => '01700000000',
        ])->assertOk()->assertJsonPath('data.is_enabled', false);

        $this->assertDatabaseHas('courier_provider_location_settings', [
            'courier_provider_id' => $provider->id, 'location_id' => $location->id, 'is_enabled' => false,
        ]);
        $this->assertDatabaseHas('courier_provider_audits', [
            'courier_provider_id' => $provider->id, 'actor_id' => $user->id, 'action' => 'location_settings_updated',
        ]);
    }

}
