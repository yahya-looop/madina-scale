<?php

namespace Tests\Feature;

use App\Models\Module;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class SalesCrmOrderJourneyTest extends TestCase
{
    use RefreshDatabase;

    public function test_order_journey_monitor_is_available_to_order_view_users(): void
    {
        $user = User::factory()->create();
        $module = Module::firstOrCreate(
            ['slug' => 'orders'],
            [
                'name' => 'Orders',
                'description' => 'Sales order management.',
                'sort_order' => 30,
                'is_system' => true,
                'is_active' => true,
            ]
        );
        $permission = Permission::firstOrCreate(
            ['slug' => 'system.orders.view'],
            [
                'module_id' => $module->id,
                'name' => 'View orders',
                'description' => 'View sales orders.',
            ]
        );
        $role = Role::create([
            'name' => 'Order Journey Viewer',
            'slug' => 'order-journey-'.Str::lower(Str::random(10)),
            'description' => null,
            'is_system' => false,
            'is_active' => true,
        ]);
        $role->permissions()->attach($permission->id);
        $user->roles()->attach($role->id);

        $this->actingAs($user)
            ->get('/backend/sales-crm/order-journey')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('SalesCRM/OrderJourney/Index')
                ->where('userName', $user->name)
            );
    }

    public function test_order_journey_monitor_denies_users_without_order_view_permission(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/backend/sales-crm/order-journey')
            ->assertForbidden();
    }
}
