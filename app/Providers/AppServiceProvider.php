<?php

namespace App\Providers;

use App\Models\Permission;
use App\Models\User;
use App\Models\SalesOrder;
use App\Services\AuthorizationService;
use App\Services\Payments\PaymentGatewayClient;
use App\Services\Payments\SslCommerzClient;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(PaymentGatewayClient::class, SslCommerzClient::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(
        AuthorizationService $authorizationService,
    ): void {
        $this->configureDefaults();

        $this->configureAuthorization($authorizationService);

        // New order alerts are delivered to the ERP notification stream,
        // never to the messaging unread counter.
        SalesOrder::created(function (SalesOrder $order): void {
            if (! DB::getSchemaBuilder()->hasTable('notifications')) {
                return;
            }

            User::query()->where('status', 'active')->get()->each(function (User $user) use ($order): void {
                if (! $user->can('system.orders.view')) {
                    return;
                }

                DB::table('notifications')->insert([
                    'id' => (string) Str::uuid(),
                    'type' => 'workspace.order.created',
                    'notifiable_type' => User::class,
                    'notifiable_id' => $user->id,
                    'data' => json_encode([
                        'category' => 'order',
                        'title' => 'New order received',
                        'body' => 'Order '.$order->order_number.' · '.($order->customer_name ?: 'Customer'),
                        'url' => '/backend/orders/'.$order->id,
                        'order_id' => $order->id,
                    ], JSON_THROW_ON_ERROR),
                    'read_at' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            });
        });

        SalesOrder::updated(function (SalesOrder $order): void {
            if (! $order->wasChanged(['status', 'payment_status']) || ! DB::getSchemaBuilder()->hasTable('notifications')) {
                return;
            }
            $changed = $order->wasChanged('payment_status') ? 'Payment status: '.$order->payment_status : 'Order status: '.$order->status;
            User::query()->where('status', 'active')->get()->each(function (User $user) use ($order, $changed): void {
                if (! $user->can('system.orders.view')) return;
                DB::table('notifications')->insert([
                    'id' => (string) Str::uuid(),
                    'type' => 'workspace.order.updated',
                    'notifiable_type' => User::class,
                    'notifiable_id' => $user->id,
                    'data' => json_encode([
                        'category' => 'order',
                        'title' => 'Order updated',
                        'body' => 'Order '.$order->order_number.' · '.$changed,
                        'url' => '/backend/orders/'.$order->id,
                        'order_id' => $order->id,
                    ], JSON_THROW_ON_ERROR),
                    'read_at' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            });
        });
    }

    /**
     * Configure application authorization.
     */
    protected function configureAuthorization(
        AuthorizationService $authorizationService,
    ): void {
        Gate::before(function (
            User $user,
            string $ability,
        ) use ($authorizationService): ?bool {
            /*
             * Application system permissions must always pass through
             * AuthorizationService, including unregistered system abilities.
             */
            if (str_starts_with($ability, 'system.')) {
                return $authorizationService->can(
                    $user,
                    $ability,
                );
            }

            /*
             * Resolve database-backed permissions through the central
             * authorization service without overriding unrelated Laravel
             * gates and policies.
             */
            $isDatabasePermission = Permission::query()
                ->where('slug', $ability)
                ->exists();

            if ($isDatabasePermission) {
                return $authorizationService->can(
                    $user,
                    $ability,
                );
            }

            /*
             * Leave unrelated Laravel gates and policies untouched.
             */
            return null;
        });
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(
            fn (): ?Password => app()->isProduction()
                ? Password::min(12)
                    ->mixedCase()
                    ->letters()
                    ->numbers()
                    ->symbols()
                    ->uncompromised()
                : null,
        );
    }
}
