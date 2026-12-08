<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AuthController extends Controller
{
    private const LOGIN_DECAY_SECONDS = 60;

    public function showLogin(): View
    {
        return view('auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'npp' => ['required', 'string', User::NPP_VALIDATION_PATTERN],
            'password' => ['required', 'string', 'regex:/\A[^\x00]{1,72}\z/'],
        ]);

        $ip = (string) $request->ip();
        $ipKey = 'login:ip:'.hash('sha256', $ip);
        $accountKey = 'login:account:'.hash('sha256', $credentials['npp']);

        if (RateLimiter::tooManyAttempts($accountKey, 5) || RateLimiter::tooManyAttempts($ipKey, 25)) {
            $seconds = max(RateLimiter::availableIn($accountKey), RateLimiter::availableIn($ipKey));

            throw ValidationException::withMessages([
                'npp' => "Terlalu banyak percobaan masuk. Coba lagi dalam {$seconds} detik.",
            ])->status(429);
        }

        if (Auth::attempt($credentials + ['is_active' => true, 'role' => User::ROLES], $request->boolean('remember'))) {
            RateLimiter::clear($accountKey);
            $request->session()->regenerate();
            ActivityLog::record(Auth::user(), 'login', 'Masuk ke ruang kerja Serap.', 'User', Auth::id(), $request->ip());

            return redirect()->intended(route('dashboard'));
        }

        RateLimiter::hit($accountKey, self::LOGIN_DECAY_SECONDS);
        RateLimiter::hit($ipKey, self::LOGIN_DECAY_SECONDS);

        return back()
            ->withInput($request->only('npp'))
            ->withErrors(['npp' => 'NPP atau kata sandi salah, atau akun dinonaktifkan.']);
    }

    public function logout(Request $request): RedirectResponse
    {
        ActivityLog::record($request->user(), 'logout', 'Keluar dari ruang kerja Serap.', 'User', $request->user()?->id, $request->ip());
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
