<?php

namespace App\Services;

use App\Models\AbandonedCheckoutCapture;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\SalesOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AbandonedCheckoutService
{
    /**
     * Withdraw abandoned-checkout marketing consent across all browser sessions
     * associated with the supplied canonical phone identity.
     *
     * Consent is a person-level preference, not a browser-session preference.
     * The same identity lock used by capture creation prevents a concurrent
     * capture from slipping in while the withdrawal is being committed.
     */
    public function revokeConsent(string $phoneValue): int
    {
        $identity = app(CustomerIdentityService::class);
        $phone = $identity->normalizePhone($phoneValue);

        if (! $phone) {
            return 0;
        }

        return DB::transaction(function () use ($phone): int {
            $lockKey = 'phone:'.hash('sha256', $phone);
            DB::table('customer_identity_locks')->insertOrIgnore([
                'identity_key' => $lockKey,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('customer_identity_locks')
                ->where('identity_key', $lockKey)
                ->lockForUpdate()
                ->first();

            $captures = AbandonedCheckoutCapture::query()
                ->where('normalized_phone', $phone)
                ->where('marketing_consent', true)
                ->lockForUpdate()
                ->get();

            $leadIds = $captures->pluck('lead_id')->filter()->unique()->values();

            foreach ($captures as $capture) {
                $capture->forceFill([
                    'marketing_consent' => false,
                    'marketing_consent_at' => null,
                    'consent_source' => null,
                    'status' => in_array($capture->status, ['pending', 'lead_created'], true)
                        ? 'revoked'
                        : $capture->status,
                ])->save();
            }

            $leads = Lead::query()
                ->where(function ($query) use ($phone, $leadIds): void {
                    $query->where(function ($identityQuery) use ($phone): void {
                        $identityQuery->where('normalized_phone', $phone)
                            ->where('source', 'website')
                            ->where('consent_source', 'storefront_checkout');
                    });

                    if ($leadIds->isNotEmpty()) {
                        $query->orWhereIn('id', $leadIds);
                    }
                })
                ->where('marketing_consent', true)
                ->lockForUpdate()
                ->get();

            foreach ($leads as $lead) {
                $lead->forceFill([
                    'marketing_consent' => false,
                    'marketing_consent_at' => null,
                    'consent_source' => null,
                ])->save();

                $lead->activities()->create([
                    'activity_type' => 'note',
                    'summary' => 'Customer withdrew marketing follow-up consent for the abandoned checkout.',
                    'occurred_at' => now(),
                ]);
                if (\Illuminate\Support\Facades\Schema::hasTable('workspace_calendar_events')) {
                    DB::table('workspace_calendar_events')
                        ->where('source_type', 'lead_follow_up')
                        ->where('source_id', $lead->id)
                        ->where('status', 'pending')
                        ->update(['status' => 'cancelled', 'updated_at' => now()]);
                }
            }

            return $captures->count() + $leads->count();
        }, 3);
    }

    /**
     * Convert due, explicitly consented checkout captures into CRM follow-up leads.
     * An order created after the capture wins over lead creation.
     *
     * @return array{processed:int,leads_created:int,orders_found:int,skipped:int}
     */
    public function processDue(int $limit = 100): array
    {
        $summary = ['processed' => 0, 'leads_created' => 0, 'orders_found' => 0, 'skipped' => 0];
        $ids = AbandonedCheckoutCapture::query()
            ->where('status', 'pending')
            ->where('marketing_consent', true)
            ->whereNotNull('marketing_consent_at')
            ->where('created_at', '<=', now()->subMinutes(60))
            ->orderBy('id')
            ->limit(max(1, min(500, $limit)))
            ->pluck('id');

        foreach ($ids as $id) {
            $result = DB::transaction(function () use ($id): string {
                $capture = AbandonedCheckoutCapture::query()->lockForUpdate()->find($id);
                if (! $capture || $capture->status !== 'pending' || ! $capture->marketing_consent || ! $capture->marketing_consent_at) {
                    return 'skipped';
                }

                // Serialize conversion for the canonical phone identity.
                $lockKey = 'phone:'.hash('sha256', $capture->normalized_phone);
                DB::table('customer_identity_locks')->insertOrIgnore([
                    'identity_key' => $lockKey,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                DB::table('customer_identity_locks')->where('identity_key', $lockKey)->lockForUpdate()->first();

                $customer = Customer::query()
                    ->where('normalized_phone', $capture->normalized_phone)
                    ->first();

                $order = $customer
                    ? SalesOrder::query()
                        ->where('customer_id', $customer->id)
                        ->where('created_at', '>=', $capture->created_at)
                        ->whereNotIn('status', ['cancelled'])
                        ->latest('id')
                        ->first()
                    : null;

                if ($order) {
                    $capture->forceFill([
                        'status' => 'ordered',
                        'customer_id' => $customer?->id,
                        'sales_order_id' => $order->id,
                    ])->save();

                    return 'ordered';
                }

                // Reuse an existing open website lead from the recent period
                // instead of creating a second follow-up for the same person.
                $lead = Lead::query()
                    ->where('normalized_phone', $capture->normalized_phone)
                    ->where('source', 'website')
                    ->where('marketing_consent', true)
                    ->where('created_at', '>=', now()->subDays(30))
                    ->whereNotIn('status', ['converted', 'lost'])
                    ->latest('id')
                    ->first();

                $created = false;
                if (! $lead) {
                    do {
                        $code = 'LEAD-'.now()->format('ym').'-'.Str::upper(Str::random(6));
                    } while (Lead::query()->where('lead_code', $code)->exists());

                    $attribution = $capture->attribution ?? [];
                    $lead = Lead::query()->create([
                        'lead_code' => $code,
                        'name' => $capture->name,
                        'phone' => $capture->phone,
                        'normalized_phone' => $capture->normalized_phone,
                        'email' => $capture->email,
                        'address_line' => $capture->address_line,
                        'area' => $capture->area,
                        'district' => $capture->district,
                        'division' => $capture->division,
                        'source' => 'website',
                        'source_detail' => mb_substr(
                            filled($attribution['utm_campaign'] ?? null)
                                ? 'Abandoned checkout · '.$attribution['utm_campaign']
                                : 'Abandoned checkout',
                            0,
                            190,
                        ),
                        'marketing_campaign_id' => $capture->marketing_campaign_id,
                        'customer_id' => $customer?->id,
                        'landing_page_url' => $attribution['landing_page_url'] ?? null,
                        'marketing_consent' => true,
                        'marketing_consent_at' => $capture->marketing_consent_at,
                        'consent_source' => $capture->consent_source,
                        'customer_type' => 'undecided',
                        'status' => 'new',
                        'interest_level' => 'warm',
                        'notes' => 'Consent-based abandoned checkout follow-up. Cart: '.collect($capture->cart_snapshot ?? [])
                            ->map(fn ($item) => ($item['product_name'] ?? 'Product').' × '.(int) ($item['quantity'] ?? 1))
                            ->take(20)->implode(', '),
                        'next_follow_up_at' => now()->addDay(),
                    ]);
                    $lead->activities()->create([
                        'activity_type' => 'note',
                        'summary' => 'Lead created automatically from an abandoned checkout after explicit marketing consent. Consent source: '.$capture->consent_source,
                        'occurred_at' => now(),
                    ]);
                    app(ActivityLogService::class)->recordSystem(
                        action: 'storefront.abandoned_checkout_lead_created',
                        module: 'storefront',
                        description: 'A CRM lead was created from a consented abandoned checkout.',
                        subject: $lead,
                        newValues: ['lead_code' => $lead->lead_code, 'status' => $lead->status, 'next_follow_up_at' => $lead->next_follow_up_at?->toIso8601String()],
                        metadata: ['source' => 'storefront_checkout'],
                    );
                    $created = true;
                } elseif ($customer && ! $lead->customer_id) {
                    $lead->forceFill(['customer_id' => $customer->id])->save();
                }

                $capture->forceFill([
                    'status' => 'lead_created',
                    'lead_id' => $lead->id,
                    'customer_id' => $customer?->id,
                    'abandoned_at' => now(),
                ])->save();

                $this->syncLeadFollowUpTask($lead);

                return $created ? 'lead_created' : 'linked_existing_lead';
            }, 3);

            if ($result === 'skipped') {
                $summary['skipped']++;
                continue;
            }

            $summary['processed']++;
            if ($result === 'ordered') {
                $summary['orders_found']++;
            } elseif ($result === 'lead_created') {
                $summary['leads_created']++;
            }
        }

        return $summary;
    }

    /**
     * Link any captured checkout from this session/phone to the final order.
     * If a lead was already created, convert it atomically and trace the order.
     */
    public function markOrdered(string $sessionId, string $phone, Customer $customer, SalesOrder $order): void
    {
        $sessionHash = hash('sha256', $sessionId);
        $normalizedPhone = app(CustomerIdentityService::class)->normalizePhone($phone);

        if (! $normalizedPhone) {
            return;
        }

        DB::transaction(function () use ($sessionHash, $normalizedPhone, $customer, $order): void {
            $captures = AbandonedCheckoutCapture::query()
                ->where('session_hash', $sessionHash)
                ->where('normalized_phone', $normalizedPhone)
                ->whereIn('status', ['pending', 'lead_created'])
                ->lockForUpdate()
                ->get();

            foreach ($captures as $capture) {
                if ($capture->lead_id) {
                    $lead = Lead::query()->lockForUpdate()->find($capture->lead_id);
                    if ($lead && $lead->status !== 'converted') {
                        $lead->forceFill([
                            'customer_id' => $customer->id,
                            'converted_order_id' => $order->id,
                            'status' => 'converted',
                        ])->save();
                        $lead->activities()->create([
                            'activity_type' => 'note',
                            'summary' => 'Abandoned-checkout lead converted when the customer completed order '.$order->order_number.'.',
                            'occurred_at' => now(),
                        ]);
                        DB::table('workspace_calendar_events')
                            ->where('source_type', 'lead_follow_up')
                            ->where('source_id', $lead->id)
                            ->where('status', 'pending')
                            ->update([
                                'status' => 'completed',
                                'sales_order_id' => $order->id,
                                'updated_at' => now(),
                            ]);
                        if (! $order->lead_id) {
                            $order->forceFill(['lead_id' => $lead->id])->save();
                        }
                    }
                }

                $capture->forceFill([
                    'status' => 'ordered',
                    'customer_id' => $customer->id,
                    'sales_order_id' => $order->id,
                ])->save();
            }

            // A customer may return in a different browser session. Link the
            // most recent consented website follow-up lead by canonical phone,
            // but never reassign a lead already owned by another customer.
            if (! $order->lead_id) {
                $returningLead = Lead::query()
                    ->where('normalized_phone', $normalizedPhone)
                    ->where('source', 'website')
                    ->where('marketing_consent', true)
                    ->where('created_at', '>=', now()->subDays(30))
                    ->whereNotIn('status', ['converted', 'lost'])
                    ->where(function ($query) use ($customer): void {
                        $query->whereNull('customer_id')->orWhere('customer_id', $customer->id);
                    })
                    ->lockForUpdate()
                    ->latest('id')
                    ->first();

                if ($returningLead) {
                    $returningLead->forceFill([
                        'customer_id' => $customer->id,
                        'converted_order_id' => $order->id,
                        'status' => 'converted',
                    ])->save();
                    $returningLead->activities()->create([
                        'activity_type' => 'note',
                        'summary' => 'Consented website follow-up lead converted when the customer completed order '.$order->order_number.'.',
                        'occurred_at' => now(),
                    ]);
                    $order->forceFill(['lead_id' => $returningLead->id])->save();
                }
            }
        }, 3);
    }

    /**
     * Mirror consented abandoned-checkout lead follow-ups into the shared team planner.
     * The unique source pair prevents duplicate calendar tasks when the capture is retried.
     */
    private function syncLeadFollowUpTask(Lead $lead): void
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('workspace_calendar_events')) {
            return;
        }

        $startsAt = $lead->next_follow_up_at ?? now()->addDay();
        DB::table('workspace_calendar_events')->updateOrInsert(
            ['source_type' => 'lead_follow_up', 'source_id' => $lead->id],
            [
                'title' => 'Follow up: '.$lead->name,
                'description' => 'Consent-based follow-up from an abandoned storefront checkout. Lead: '.$lead->lead_code,
                'type' => 'follow_up',
                'starts_at' => $startsAt,
                'ends_at' => null,
                'assigned_to' => $lead->assigned_to,
                'customer_id' => $lead->customer_id,
                'created_by' => null,
                'priority' => 'normal',
                'status' => 'pending',
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );
    }

}
