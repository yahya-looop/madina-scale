<?php

use App\Models\Customer;
use App\Services\CustomerIdentityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

it('normalizes Bangladeshi mobile formats to one canonical identity', function (): void {
    $identity = app(CustomerIdentityService::class);

    expect($identity->normalizePhone('01712-345678'))->toBe('01712345678')
        ->and($identity->normalizePhone('+880 1712 345678'))->toBe('01712345678')
        ->and($identity->normalizePhone('8801712345678'))->toBe('01712345678')
        ->and($identity->normalizePhone('০১৭১২৩৪৫৬৭৮'))->toBe('01712345678');
});

it('reuses a guest checkout customer when the same phone is verified for registration', function (): void {
    $identity = app(CustomerIdentityService::class);
    $guestCustomer = DB::transaction(fn () => $identity->resolveCheckout('+8801712345678', 'Checkout Buyer'));

    $registeredCustomer = DB::transaction(fn () => $identity->registerVerifiedPhone(
        '01712-345678',
        'buyer@example.test',
        'Verified Buyer',
        Hash::make('secret-password'),
    ));

    expect($registeredCustomer->id)->toBe($guestCustomer->id)
        ->and($registeredCustomer->name)->toBe('Verified Buyer')
        ->and($registeredCustomer->phone_verified_at)->not->toBeNull()
        ->and(Customer::query()->where('normalized_phone', '01712345678')->count())->toBe(1);
});

it('does not merge a verified phone into an already registered account', function (): void {
    $identity = app(CustomerIdentityService::class);
    DB::transaction(fn () => $identity->resolveCheckout('01712345678', 'Checkout Buyer'));
    DB::transaction(fn () => $identity->registerVerifiedPhone(
        '01712345678', null, 'Registered Buyer', Hash::make('secret-password'),
    ));

    expect(fn () => DB::transaction(fn () => $identity->registerVerifiedPhone(
        '01712345678', null, 'Another Buyer', Hash::make('another-password'),
    )))->toThrow(ValidationException::class);

    expect(Customer::query()->where('normalized_phone', '01712345678')->count())->toBe(1);
});


it('does not attach an unauthenticated guest checkout to a protected customer account', function (): void {
    Customer::query()->create([
        'customer_code' => 'CUS-VERIFIED-001',
        'name' => 'Protected Account',
        'phone' => '01712345678',
        'password' => Hash::make('secret-password'),
        'phone_verified_at' => now(),
        'status' => 'active',
    ]);

    expect(fn () => DB::transaction(
        fn () => app(CustomerIdentityService::class)->resolveCheckout('01712345678', 'Guest Checkout'),
    ))->toThrow(ValidationException::class);

    expect(Customer::query()->where('normalized_phone', '01712345678')->count())->toBe(1);
});


it('rejects lead conversion when the phone and email belong to different customers', function (): void {
    Customer::query()->create([
        'customer_code' => 'CUS-PHONE-OWNER',
        'name' => 'Phone Owner',
        'phone' => '01712345678',
        'status' => 'active',
    ]);
    Customer::query()->create([
        'customer_code' => 'CUS-EMAIL-OWNER',
        'name' => 'Email Owner',
        'phone' => '01812345678',
        'email' => 'other-owner@example.test',
        'status' => 'active',
    ]);

    $lead = \App\Models\Lead::query()->create([
        'lead_code' => 'LEAD-'.strtoupper(\Illuminate\Support\Str::random(8)),
        'name' => 'Conflicting Prospect',
        'phone' => '01712345678',
        'email' => 'other-owner@example.test',
        'source' => 'manual',
        'customer_type' => 'retail',
        'status' => 'qualified',
        'interest_level' => 'warm',
    ]);

    expect(fn () => DB::transaction(
        fn () => app(CustomerIdentityService::class)->resolveLead($lead),
    ))->toThrow(ValidationException::class);
});
