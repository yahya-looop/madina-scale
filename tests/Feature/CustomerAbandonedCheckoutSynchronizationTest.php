<?php

use App\Models\AbandonedCheckoutCapture;
use App\Models\Customer;
use App\Models\Lead;
use App\Services\AbandonedCheckoutService;
use App\Services\CustomerIdentityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

it('creates an abandoned checkout lead only after explicit consent and the grace period', function (): void {
    $capture = AbandonedCheckoutCapture::query()->create([
        'dedupe_key' => hash('sha256', 'consented-checkout'),
        'session_hash' => hash('sha256', 'session-1'),
        'name' => 'Checkout Prospect',
        'phone' => '01712345678',
        'normalized_phone' => '01712345678',
        'email' => 'prospect@example.test',
        'normalized_email' => 'prospect@example.test',
        'cart_snapshot' => [['variant_id' => 10, 'product_name' => 'Scale X', 'quantity' => 2]],
        'attribution' => [
            'landing_page_url' => 'https://shop.example.test/checkout',
            'utm_campaign' => 'winter-sale',
        ],
        'marketing_consent' => true,
        'marketing_consent_at' => now()->subHours(2),
        'consent_source' => 'storefront_checkout',
        'status' => 'pending',
    ]);
    DB::table('abandoned_checkout_captures')->where('id', $capture->id)->update([
        'created_at' => now()->subMinutes(90),
        'updated_at' => now()->subMinutes(90),
    ]);

    $summary = app(AbandonedCheckoutService::class)->processDue();

    expect($summary['leads_created'])->toBe(1)
        ->and($summary['processed'])->toBe(1);

    $lead = Lead::query()->where('normalized_phone', '01712345678')->firstOrFail();

    expect($lead->source)->toBe('website')
        ->and($lead->marketing_consent)->toBeTrue()
        ->and($lead->consent_source)->toBe('storefront_checkout')
        ->and($lead->marketing_consent_at)->not->toBeNull()
        ->and($lead->landing_page_url)->toBe('https://shop.example.test/checkout')
        ->and($lead->source_detail)->toContain('winter-sale')
        ->and($capture->fresh()->status)->toBe('lead_created')
        ->and($capture->fresh()->lead_id)->toBe($lead->id);

    expect($lead->activities()->where('activity_type', 'note')->exists())->toBeTrue()
        ->and(DB::table('workspace_calendar_events')
            ->where('source_type', 'lead_follow_up')
            ->where('source_id', $lead->id)
            ->where('status', 'pending')
            ->exists())->toBeTrue();
});

it('does not create a lead when consent is absent or revoked', function (): void {
    AbandonedCheckoutCapture::query()->create([
        'dedupe_key' => hash('sha256', 'no-consent-checkout'),
        'session_hash' => hash('sha256', 'session-2'),
        'name' => 'No Consent',
        'phone' => '01812345678',
        'normalized_phone' => '01812345678',
        'marketing_consent' => false,
        'status' => 'revoked',
    ]);

    $summary = app(AbandonedCheckoutService::class)->processDue();

    expect($summary['leads_created'])->toBe(0)
        ->and(Lead::query()->where('normalized_phone', '01812345678')->exists())->toBeFalse();
});

it('deduplicates recent consented abandoned checkout leads by normalized phone', function (): void {
    $existing = Lead::query()->create([
        'lead_code' => 'LEAD-'.strtoupper(\Illuminate\Support\Str::random(8)),
        'name' => 'Existing Prospect',
        'phone' => '+8801712345678',
        'source' => 'website',
        'customer_type' => 'undecided',
        'status' => 'new',
        'interest_level' => 'warm',
        'marketing_consent' => true,
        'marketing_consent_at' => now()->subDays(2),
        'consent_source' => 'storefront_checkout',
    ]);

    $capture = AbandonedCheckoutCapture::query()->create([
        'dedupe_key' => hash('sha256', 'duplicate-consented-checkout'),
        'session_hash' => hash('sha256', 'session-3'),
        'name' => 'Existing Prospect',
        'phone' => '01712345678',
        'normalized_phone' => '01712345678',
        'marketing_consent' => true,
        'marketing_consent_at' => now()->subHours(2),
        'consent_source' => 'storefront_checkout',
        'status' => 'pending',
    ]);
    DB::table('abandoned_checkout_captures')->where('id', $capture->id)->update([
        'created_at' => now()->subMinutes(90),
        'updated_at' => now()->subMinutes(90),
    ]);

    $summary = app(AbandonedCheckoutService::class)->processDue();

    expect($summary['leads_created'])->toBe(0)
        ->and(Lead::query()->where('normalized_phone', '01712345678')->count())->toBe(1)
        ->and($capture->fresh()->lead_id)->toBe($existing->id);
});

it('normalizes lead phones on every save for reliable CRM deduplication', function (): void {
    $lead = Lead::query()->create([
        'lead_code' => 'LEAD-'.strtoupper(\Illuminate\Support\Str::random(8)),
        'name' => 'Formatted Phone Lead',
        'phone' => '+880 1712-345678',
        'source' => 'website',
        'customer_type' => 'undecided',
        'status' => 'new',
        'interest_level' => 'warm',
    ]);

    expect($lead->normalized_phone)->toBe('01712345678');
});

it('refuses to match a lead to a customer by unverified email alone', function (): void {
    Customer::query()->create([
        'customer_code' => 'CUS-EMAIL-001',
        'name' => 'Email Owner',
        'phone' => '01912345678',
        'email' => 'owned@example.test',
        'status' => 'active',
    ]);

    $lead = Lead::query()->create([
        'lead_code' => 'LEAD-'.strtoupper(\Illuminate\Support\Str::random(8)),
        'name' => 'Unverified Prospect',
        'phone' => '---',
        'email' => 'owned@example.test',
        'source' => 'manual',
        'customer_type' => 'retail',
        'status' => 'qualified',
        'interest_level' => 'warm',
    ]);

    expect(fn () => DB::transaction(fn () => app(CustomerIdentityService::class)->resolveLead($lead)))
        ->toThrow(ValidationException::class);
});


it('revokes abandoned-checkout consent across browser sessions and linked leads', function (): void {
    $lead = Lead::query()->create([
        'lead_code' => 'LEAD-'.strtoupper(\Illuminate\Support\Str::random(8)),
        'name' => 'Cross-session Prospect',
        'phone' => '01712345678',
        'source' => 'website',
        'customer_type' => 'undecided',
        'status' => 'new',
        'interest_level' => 'warm',
        'marketing_consent' => true,
        'marketing_consent_at' => now()->subDays(2),
        'consent_source' => 'storefront_checkout',
    ]);

    $first = AbandonedCheckoutCapture::query()->create([
        'dedupe_key' => hash('sha256', 'cross-session-one'),
        'session_hash' => hash('sha256', 'browser-one'),
        'name' => 'Cross-session Prospect',
        'phone' => '01712345678',
        'normalized_phone' => '01712345678',
        'marketing_consent' => true,
        'marketing_consent_at' => now()->subDays(2),
        'consent_source' => 'storefront_checkout',
        'status' => 'lead_created',
        'lead_id' => $lead->id,
    ]);

    $second = AbandonedCheckoutCapture::query()->create([
        'dedupe_key' => hash('sha256', 'cross-session-two'),
        'session_hash' => hash('sha256', 'browser-two'),
        'name' => 'Cross-session Prospect',
        'phone' => '01712345678',
        'normalized_phone' => '01712345678',
        'marketing_consent' => true,
        'marketing_consent_at' => now()->subHours(2),
        'consent_source' => 'storefront_checkout',
        'status' => 'pending',
    ]);

    $ordered = AbandonedCheckoutCapture::query()->create([
        'dedupe_key' => hash('sha256', 'cross-session-ordered'),
        'session_hash' => hash('sha256', 'browser-three'),
        'name' => 'Cross-session Prospect',
        'phone' => '01712345678',
        'normalized_phone' => '01712345678',
        'marketing_consent' => true,
        'marketing_consent_at' => now()->subDays(3),
        'consent_source' => 'storefront_checkout',
        'status' => 'ordered',
    ]);

    DB::table('workspace_calendar_events')->insert([
        'title' => 'Follow up: '.$lead->name,
        'description' => 'Consent-based follow-up task.',
        'type' => 'follow_up',
        'starts_at' => now()->addDay(),
        'created_by' => null,
        'source_type' => 'lead_follow_up',
        'source_id' => $lead->id,
        'priority' => 'normal',
        'status' => 'pending',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $revokedCount = app(AbandonedCheckoutService::class)->revokeConsent('+8801712345678');

    expect($revokedCount)->toBe(4)
        ->and($first->fresh()->marketing_consent)->toBeFalse()
        ->and($first->fresh()->status)->toBe('revoked')
        ->and($second->fresh()->marketing_consent)->toBeFalse()
        ->and($second->fresh()->status)->toBe('revoked')
        ->and($ordered->fresh()->marketing_consent)->toBeFalse()
        ->and($ordered->fresh()->status)->toBe('ordered')
        ->and($lead->fresh()->marketing_consent)->toBeFalse()
        ->and($lead->activities()->where('summary', 'like', '%withdrew marketing follow-up consent%')->exists())->toBeTrue()
        ->and(DB::table('workspace_calendar_events')->where('source_type', 'lead_follow_up')->where('source_id', $lead->id)->value('status'))->toBe('cancelled');
});

