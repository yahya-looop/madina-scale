<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Lead;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CustomerIdentityService
{
    /**
     * Canonicalize Bangladeshi mobile numbers to 01XXXXXXXXX. Other valid
     * international numbers are retained as digits (country code included).
     */
    public function normalizePhone(?string $phone): ?string
    {
        $phone = strtr((string) $phone, [
            '০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4',
            '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9',
        ]);
        $digits = preg_replace('/\D+/', '', $phone) ?: '';

        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }
        if (strlen($digits) === 13 && str_starts_with($digits, '8801')) {
            $digits = '0'.substr($digits, 3);
        }

        if (strlen($digits) === 11 && preg_match('/^01[3-9]\d{8}$/', $digits)) {
            return $digits;
        }

        return strlen($digits) >= 7 && strlen($digits) <= 15 ? $digits : null;
    }

    public function normalizeEmail(?string $email): ?string
    {
        $email = mb_strtolower(trim((string) $email));

        return $email === '' ? null : $email;
    }

    /**
     * Lock all identity keys in stable order. Callers must invoke this inside
     * a database transaction so concurrent requests serialize on the same key.
     *
     * @return array{phone:?string,email:?string}
     */
    private function lockIdentity(?string $phoneValue, ?string $emailValue): array
    {
        $phone = $this->normalizePhone($phoneValue);
        $email = $this->normalizeEmail($emailValue);
        $keys = array_values(array_unique(array_filter([
            $phone ? 'phone:'.hash('sha256', $phone) : null,
            $email ? 'email:'.hash('sha256', $email) : null,
        ])));
        sort($keys, SORT_STRING);

        foreach ($keys as $key) {
            DB::table('customer_identity_locks')->insertOrIgnore([
                'identity_key' => $key, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        if ($keys) {
            DB::table('customer_identity_locks')->whereIn('identity_key', $keys)
                ->orderBy('identity_key')->lockForUpdate()->get();
        }

        return ['phone' => $phone, 'email' => $email];
    }

    /** Reject normalized identity collisions for manual customer create/update. */
    public function assertAvailable(?string $phoneValue, ?string $emailValue, ?int $ignoreCustomerId = null): void
    {
        $identity = $this->lockIdentity($phoneValue, $emailValue);
        $phone = $identity['phone'];
        $email = $identity['email'];
        if (! $phone && ! $email) {
            return;
        }

        $duplicate = Customer::query()
            ->when($ignoreCustomerId, fn ($q) => $q->whereKeyNot($ignoreCustomerId))
            ->where(function ($query) use ($phone, $email): void {
                if ($phone) {
                    $query->orWhere('normalized_phone', $phone);
                }
                if ($email) {
                    $query->orWhere('normalized_email', $email);
                }
            })->first();

        if ($duplicate) {
            throw ValidationException::withMessages([
                'phone' => 'A customer with this phone number or email already exists.',
            ]);
        }
    }

    /** Resolve a checkout identity while holding its canonical identity lock. */
    public function resolveCheckout(?string $phoneValue, ?string $name = null): Customer
    {
        $identity = $this->lockIdentity($phoneValue, null);
        $phone = $identity['phone'];
        if (! $phone) {
            throw ValidationException::withMessages([
                'customer_phone' => 'A valid phone number is required to identify the customer.',
            ]);
        }

        $authenticated = Auth::guard('customer')->user();
        if ($authenticated instanceof Customer) {
            if ($this->normalizePhone($authenticated->phone) !== $phone) {
                throw ValidationException::withMessages([
                    'customer_phone' => 'The checkout phone number must match your signed-in account.',
                ]);
            }

            return $authenticated;
        }

        $matches = Customer::query()->where('normalized_phone', $phone)->lockForUpdate()->get();
        if ($matches->count() > 1) {
            throw ValidationException::withMessages([
                'customer_phone' => 'Multiple customer records use this phone number. Please contact support before checkout.',
            ]);
        }

        if ($customer = $matches->first()) {
            if ($customer->status !== 'active') {
                throw ValidationException::withMessages([
                    'customer_phone' => 'This customer account is inactive. Please contact support.',
                ]);
            }

            // Never attach an unauthenticated guest order to a protected
            // customer account solely because the guest typed its phone.
            // Verified/password accounts must sign in or complete OTP first.
            if ($customer->password || $customer->phone_verified_at) {
                throw ValidationException::withMessages([
                    'customer_phone' => 'This phone belongs to a verified customer account. Please sign in or verify the phone before checking out.',
                ]);
            }

            return $customer;
        }

        do {
            $code = 'CUS-'.now()->format('ym').'-'.Str::upper(Str::random(6));
        } while (Customer::query()->where('customer_code', $code)->exists());

        return Customer::query()->create([
            'customer_code' => $code,
            'name' => trim((string) $name) ?: 'Online Customer',
            'phone' => $phone,
            'normalized_phone' => $phone,
            'status' => 'active',
        ]);
    }

    /**
     * Resolve a lead only through its canonical phone identity. Email-only
     * matches are not safe because this application does not verify email
     * ownership; conflicting phone/email owners must be reviewed manually.
     */
    public function resolveLead(Lead $lead): Customer
    {
        $identity = $this->lockIdentity($lead->phone, $lead->email);
        $phone = $identity['phone'];
        $email = $identity['email'];

        if (! $phone) {
            throw ValidationException::withMessages([
                'customer' => 'A verified phone number is required to safely identify a customer. Email-only matching is disabled until email verification is available.',
            ]);
        }

        $phoneMatches = Customer::query()
            ->where('normalized_phone', $phone)
            ->lockForUpdate()
            ->get();

        if ($phoneMatches->count() > 1) {
            throw ValidationException::withMessages([
                'customer' => 'Multiple customer records use this phone number. Resolve the duplicate records before converting this lead.',
            ]);
        }

        $customer = $phoneMatches->first();
        $emailOwner = $email
            ? Customer::query()->where('normalized_email', $email)->first()
            : null;

        if ($customer && $emailOwner && (int) $customer->id !== (int) $emailOwner->id) {
            throw ValidationException::withMessages([
                'customer' => 'The supplied phone and email belong to different customer records. Resolve the identity conflict before converting this lead.',
            ]);
        }

        if ($customer) {
            if ($customer->status !== 'active') {
                throw ValidationException::withMessages([
                    'customer' => 'The matched customer is inactive. Reactivate or review the customer before conversion.',
                ]);
            }

            return $customer;
        }

        if ($emailOwner) {
            throw ValidationException::withMessages([
                'customer' => 'This email is already linked to another customer, but the phone does not match. Verify ownership or resolve the records before conversion.',
            ]);
        }

        do {
            $code = 'CUS-'.now()->format('ym').'-'.Str::upper(Str::random(6));
        } while (Customer::query()->where('customer_code', $code)->exists());

        return Customer::query()->create([
            'customer_code' => $code,
            'name' => $lead->name,
            'phone' => trim((string) $lead->phone) ?: null,
            'normalized_phone' => $phone,
            'email' => $email,
            'normalized_email' => $email,
            'address_line' => $lead->address_line,
            'area' => $lead->area,
            'district' => $lead->district,
            'division' => $lead->division,
            'notes' => $lead->notes,
            'status' => 'active',
        ]);
    }
    /**
     * Claim an unregistered checkout customer only after successful phone OTP
     * verification. Existing authenticated accounts are never silently merged.
     */
    public function registerVerifiedPhone(string $phoneValue, ?string $emailValue, string $name, string $password): Customer
    {
        $identity = $this->lockIdentity($phoneValue, $emailValue);
        $phone = $identity['phone'];
        $email = $identity['email'];
        if (! $phone) {
            throw ValidationException::withMessages(['phone' => 'A valid phone number is required.']);
        }

        $matches = Customer::query()->where('normalized_phone', $phone)->lockForUpdate()->get();
        if ($matches->count() > 1) {
            throw ValidationException::withMessages(['phone' => 'Multiple customer records use this phone number. Please contact support.']);
        }

        $customer = $matches->first();
        $emailOwner = $email ? Customer::query()->where('normalized_email', $email)
            ->when($customer, fn ($query) => $query->whereKeyNot($customer->id))->exists() : false;
        if ($emailOwner) {
            throw ValidationException::withMessages(['email' => 'This email address is already linked to another customer.']);
        }

        if ($customer) {
            if ($customer->status !== 'active') {
                throw ValidationException::withMessages(['phone' => 'This customer record is inactive. Please contact support.']);
            }
            if ($customer->password) {
                throw ValidationException::withMessages(['phone' => 'An account already exists for this number. Please sign in instead.']);
            }

            $customer->forceFill([
                'name' => trim($name),
                'email' => $email,
                'password' => $password,
                'phone_verified_at' => $customer->phone_verified_at ?: now(),
            ])->save();

            return $customer->refresh();
        }

        do {
            $code = 'CUS-'.now()->format('ym').'-'.Str::upper(Str::random(6));
        } while (Customer::query()->where('customer_code', $code)->exists());

        return Customer::query()->create([
            'customer_code' => $code,
            'name' => trim($name),
            'phone' => $phone,
            'normalized_phone' => $phone,
            'email' => $email,
            'normalized_email' => $email,
            'password' => $password,
            'phone_verified_at' => now(),
            'status' => 'active',
        ]);
    }

}
