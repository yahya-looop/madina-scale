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
}
