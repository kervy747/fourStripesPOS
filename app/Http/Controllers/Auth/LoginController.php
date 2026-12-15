<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class LoginController extends Controller
{
    // SHOW LOGIN FORM
    public function showLoginForm()
    {
        return view('auth.login');
    }

    // HANDLE LOGIN ATTEMPT
    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        $key = $this->throttleKey($request);

        // BLOCK IF TOO MANY FAILED ATTEMPTS
        if (RateLimiter::tooManyAttempts($key, 5)) {
            $seconds = RateLimiter::availableIn($key);

            return back()->withErrors([
                'email' => "Too many login attempts. Please try again in {$seconds} seconds.",
            ])->onlyInput('email');
        }

        // ACTIVE ACCOUNTS ONLY
        $credentials['is_active'] = true;

        if (Auth::attempt($credentials)) {
            RateLimiter::clear($key);

            $request->session()->regenerate();

            AuditLog::record(
                action: 'login',
                description: 'User logged in.',
            );

            return redirect()->intended(route('dashboard.index'));
        }

        // COUNT THE FAILED ATTEMPT (LOCKOUT WINDOW: 60 SECONDS)
        RateLimiter::hit($key, 60);

        return back()->withErrors([
            'email' => 'These credentials do not match our records.',
        ])->onlyInput('email');
    }

    // LOGOUT
    public function logout(Request $request)
    {
        AuditLog::record(
            action: 'logout',
            description: 'User logged out.',
        );

        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    // UNIQUE KEY PER EMAIL + IP
    protected function throttleKey(Request $request): string
    {
        return Str::transliterate(Str::lower($request->input('email')) . '|' . $request->ip());
    }
}