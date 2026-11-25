<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\LoginService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function __construct(private readonly LoginService $loginService) {}

    public function showLoginForm(): View|RedirectResponse
    {
        if (Auth::check()) {
            $user = Auth::user();
            if ($user->isSuperAdmin()) {
                return redirect()->intended('/admin/dashboard');
            }
            if ($user->isCoach()) {
                return redirect()->intended('/coach/dashboard');
            }
        }

        return view('auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        $remember = $request->boolean('remember');

        $this->loginService->assertNotLockedOut($credentials['email']);

        // Exactly one bcrypt check on every path (the constant dummy hash for an unknown email), so the response time
        // never reveals which staff emails exist. Auth::attempt skipped the hash for unknown emails (security review
        // 2026-11-23); the API login (LoginService::attempt) already works this way.
        $account = User::query()->where('email', strtolower(trim($credentials['email'])))->first();
        $passwordMatches = Hash::check($credentials['password'], $account !== null ? $account->password : LoginService::dummyHash());

        if ($account !== null && $passwordMatches) {
            Auth::login($account, $remember);
            $request->session()->regenerate();
            $user = $account;

            if (! $user->is_active) {
                Auth::logout();

                return back()->withErrors(['email' => __('This account has been disabled.')]);
            }

            if (! $user->hasVerifiedEmail()) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return back()->withErrors([
                    'email' => __('Verify your email address before accessing the web console.'),
                ])->onlyInput('email');
            }

            if ($user->isSuperAdmin()) {
                return redirect()->intended('/admin/dashboard');
            }

            if ($user->isCoach()) {
                return redirect()->intended('/coach/dashboard');
            }

            // Trainees use the Flutter mobile application
            Auth::logout();

            return back()->withErrors([
                'email' => __('Trainee accounts access One More Rep via the mobile app.'),
            ]);
        }

        $this->loginService->recordFailure($credentials['email'], $account, 'web');

        return back()->withErrors([
            'email' => __('The provided credentials do not match our records.'),
        ])->onlyInput('email');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login');
    }
}
