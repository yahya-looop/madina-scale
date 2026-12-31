<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    private const AVATARS = [
        'avatar-01', 'avatar-02', 'avatar-03', 'avatar-04', 'avatar-05',
        'avatar-06', 'avatar-07', 'avatar-08', 'avatar-09', 'avatar-10',
        'male-01', 'male-02', 'male-03', 'male-04',
        'female-01', 'female-02', 'female-03', 'female-04',
        'music-guitar', 'music-piano', 'music-drums', 'music-violin',
        'sport-football', 'sport-basketball', 'sport-cricket', 'sport-tennis',
        'tech-coder', 'tech-robotics', 'art-painter', 'travel-explorer',
        'photo-camera', 'science-lab', 'gaming-player', 'books-reader',
        'food-chef', 'nature-gardener', 'business-leader', 'medical-doctor',
        'fitness-athlete', 'design-creator',
    ];

    public function edit(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('Profile/Edit', [
            'flashMessage' => session('success'),
            'section' => (string) $request->route('section', 'profile'),
            'profile' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'designation' => $user->designation,
                'locale' => $user->locale ?: 'en',
                'timezone' => $user->timezone ?: 'Asia/Dhaka',
                'notification_preferences' => $user->notification_preferences ?: ['email' => true, 'in_app' => true, 'security' => true],
                'avatar' => $user->avatar ?: 'avatar-01',
                'status' => $user->status,
                'last_login_at' => $user->last_login_at?->toISOString(),
                'password_changed_at' => $user->password_changed_at?->toISOString(),
                'created_at' => $user->created_at?->toISOString(),
                'roles' => $user->roles()->where('is_active', true)->orderBy('name')->pluck('name')->values(),
                'locations' => $user->locations()->where('is_active', true)->orderBy('name')->pluck('name')->values(),
            ],
            'avatars' => self::AVATARS,
            'twoFactor' => [
                'enabled' => $user->two_factor_confirmed_at !== null,
                'confirmed_at' => $user->two_factor_confirmed_at?->toISOString(),
                'recovery_codes_remaining' => count($user->two_factor_recovery_codes ?? []),
                'setup_secret' => session()->get('two_factor_setup_secret'),
                'provisioning_uri' => session()->get('two_factor_provisioning_uri'),
                'recovery_codes' => session()->pull('two_factor_recovery_codes'),
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')->ignore($user->id)],
            'designation' => ['nullable', 'string', 'max:120'],
            'avatar' => ['required', 'string', Rule::in(self::AVATARS)],
        ]);

        $user->fill($data)->save();

        return back()->with('success', 'Your profile has been updated.');
    }

    public function updatePreferences(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'locale' => ['required', 'string', Rule::in(['en', 'bn'])],
            'timezone' => ['required', 'timezone'],
            'notification_preferences' => ['required', 'array'],
            'notification_preferences.email' => ['required', 'boolean'],
            'notification_preferences.in_app' => ['required', 'boolean'],
            'notification_preferences.security' => ['required', 'boolean'],
        ]);

        $request->user()->fill($data)->save();

        return back()->with('success', 'Your account preferences have been saved.');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'string', 'min:12', 'confirmed', 'different:current_password'],
        ]);

        $user = $request->user();
        $user->forceFill([
            'password' => Hash::make($data['password']),
            'password_changed_at' => now(),
        ])->save();

        return back()->with('success', 'Your password has been changed.');
    }

    public function beginTwoFactor(Request $request, \App\Services\TotpService $totp): RedirectResponse
    {
        $request->validate(['current_password' => ['required', 'current_password']]);
        $user = $request->user();
        abort_if($user->two_factor_confirmed_at !== null, 409, 'Two-factor authentication is already enabled.');

        $secret = $totp->generateSecret();
        $request->session()->put('two_factor_setup_secret', $secret);
        $request->session()->put('two_factor_provisioning_uri', $totp->provisioningUri($user, $secret));

        return back()->with('success', 'Scan or manually enter the authenticator setup key, then verify the code.');
    }

    public function confirmTwoFactor(Request $request, \App\Services\TotpService $totp): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'digits:6'],
            'current_password' => ['required', 'current_password'],
        ]);
        $secret = $request->session()->get('two_factor_setup_secret');
        if (! is_string($secret) || ! $totp->verify($secret, $data['code'])) {
            return back()->withErrors(['code' => 'The verification code is invalid or expired. Start setup again if needed.']);
        }

        $codes = $totp->generateRecoveryCodes();
        $request->user()->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_recovery_codes' => $totp->hashRecoveryCodes($codes),
            'two_factor_confirmed_at' => now(),
        ])->save();

        $request->session()->forget(['two_factor_setup_secret', 'two_factor_provisioning_uri']);
        $request->session()->flash('two_factor_recovery_codes', $codes);

        app(\App\Services\ActivityLogService::class)->recordForUser(
            $request->user(), 'two_factor_enabled', 'authentication',
            'Two-factor authentication was enabled for the account.',
        );

        return back()->with('success', 'Two-factor authentication is now enabled.');
    }

    public function disableTwoFactor(Request $request): RedirectResponse
    {
        $request->validate([
            'current_password' => ['required', 'current_password'],
            'code' => ['required', 'string', 'max:20'],
        ]);

        $user = $request->user();
        $valid = $user->two_factor_secret
            && app(\App\Services\TotpService::class)->verify($user->two_factor_secret, $request->string('code')->toString());

        if (! $valid) {
            $valid = app(\App\Services\TotpService::class)->consumeRecoveryCode($user, $request->string('code')->toString());
        }
        if (! $valid) {
            return back()->withErrors(['code' => 'Enter a valid authenticator code or an unused recovery code.']);
        }

        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();

        app(\App\Services\ActivityLogService::class)->recordForUser(
            $user, 'two_factor_disabled', 'authentication',
            'Two-factor authentication was disabled for the account.',
        );

        return back()->with('success', 'Two-factor authentication has been disabled.');
    }

    public function regenerateRecoveryCodes(Request $request, \App\Services\TotpService $totp): RedirectResponse
    {
        $request->validate([
            'current_password' => ['required', 'current_password'],
            'code' => ['required', 'digits:6'],
        ]);
        $user = $request->user();
        if (! $user->two_factor_secret || ! $totp->verify($user->two_factor_secret, $request->string('code')->toString())) {
            return back()->withErrors(['code' => 'A valid authenticator code is required.']);
        }

        $codes = $totp->generateRecoveryCodes();
        $user->forceFill(['two_factor_recovery_codes' => $totp->hashRecoveryCodes($codes)])->save();
        $request->session()->flash('two_factor_recovery_codes', $codes);

        app(\App\Services\ActivityLogService::class)->recordForUser(
            $user, 'two_factor_recovery_codes_regenerated', 'authentication',
            'Two-factor recovery codes were regenerated.',
        );

        return back()->with('success', 'New recovery codes generated. Previous codes are no longer valid.');
    }

}
