<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Services\AuthenticationService;
use App\Models\User;
use App\Services\TotpService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class LoginController extends Controller
{
    public function __construct(
        protected AuthenticationService $authentication,
    ) {}

    /**
     * Show the login page.
     */
    public function create(Request $request): Response
    {
        return Inertia::render('Auth/Login', [
            'twoFactorChallenge' => $request->session()->has('pending_two_factor_user_id'),
        ]);
    }

    /**
     * Authenticate the user.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $this->authentication->authenticate(
            email: $request->string('email')->toString(),
            password: $request->string('password')->toString(),
            ipAddress: $request->ip(),
            remember: $request->boolean('remember'),
        );

        $user = $request->user();
        if ($user instanceof User && $user->two_factor_confirmed_at !== null) {
            Auth::logout();
            $request->session()->regenerate();
            $request->session()->put('pending_two_factor_user_id', $user->id);
            $request->session()->put('pending_two_factor_remember', $request->boolean('remember'));
            $request->session()->put('pending_two_factor_expires_at', now()->addMinutes(5)->timestamp);

            return redirect()->route('login');
        }

        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'));
    }

    public function verifyTwoFactor(Request $request, TotpService $totp): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:20']]);
        $userId = $request->session()->get('pending_two_factor_user_id');
        $expiresAt = (int) $request->session()->get('pending_two_factor_expires_at', 0);

        if (! $userId || $expiresAt < now()->timestamp) {
            $request->session()->forget(['pending_two_factor_user_id', 'pending_two_factor_remember', 'pending_two_factor_expires_at']);
            return redirect()->route('login')->withErrors(['email' => 'Your verification session expired. Please sign in again.']);
        }

        $user = User::query()->find($userId);
        if (! $user || $user->two_factor_confirmed_at === null || $user->status !== 'active') {
            $request->session()->forget(['pending_two_factor_user_id', 'pending_two_factor_remember', 'pending_two_factor_expires_at']);
            return redirect()->route('login');
        }

        $code = trim($data['code']);
        $valid = $user->two_factor_secret && $totp->verify($user->two_factor_secret, $code);
        if (! $valid) {
            $valid = $totp->consumeRecoveryCode($user, $code);
        }
        if (! $valid) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'code' => 'The verification code is invalid. Try again or use an unused recovery code.',
            ]);
        }

        $remember = (bool) $request->session()->pull('pending_two_factor_remember', false);
        $request->session()->forget(['pending_two_factor_user_id', 'pending_two_factor_expires_at']);
        Auth::login($user, $remember);
        $request->session()->regenerate();

        app(\App\Services\ActivityLogService::class)->recordForUser(
            $user, 'login_mfa_verified', 'authentication',
            'User completed multi-factor authentication.',
        );

        return redirect()->intended(route('dashboard'));
    }

    /**
     * Log out the authenticated user.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $this->authentication->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
