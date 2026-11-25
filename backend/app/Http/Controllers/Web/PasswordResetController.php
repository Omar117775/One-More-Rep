<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\Auth\PasswordResetService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\View\View;

class PasswordResetController extends Controller
{
    public function __construct(private readonly PasswordResetService $passwordResets) {}

    public function showForgotForm(): View
    {
        return view('auth.forgot-password');
    }

    public function sendResetLink(Request $request): RedirectResponse
    {
        $request->validate(['email' => ['required', 'email']]);

        $email = strtolower(trim((string) $request->input('email')));

        // Deferred and outcome ignored so neither the response nor its timing reveals whether the account exists.
        defer(fn () => Password::sendResetLink(['email' => $email]));

        return back()->with('status', __('If the account exists, a password reset link has been sent.'));
    }

    public function showResetForm(Request $request, string $token): View
    {
        return view('auth.reset-password', [
            'token' => $token,
            'email' => (string) $request->query('email', ''),
        ]);
    }

    public function reset(Request $request): RedirectResponse
    {
        $validator = Validator::make($request->all(), [
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::defaults()],
        ]);

        if ($validator->fails()) {
            // Redirect explicitly and flash only the email so the token and passwords are never stored in the session.
            return redirect()
                ->route('password.reset', ['token' => (string) $request->input('token'), 'email' => (string) $request->input('email')])
                ->withErrors($validator)
                ->withInput($request->only('email'));
        }

        $data = $validator->validated();

        $status = $this->passwordResets->reset(
            $data['email'],
            $data['token'],
            $data['password'],
            (string) $request->input('password_confirmation'),
            'web',
        );

        if ($status !== Password::PASSWORD_RESET) {
            return redirect()
                ->route('password.reset', ['token' => $data['token'], 'email' => $data['email']])
                ->withErrors(['email' => __('This password reset link is invalid or has expired. Please request a new one.')]);
        }

        return redirect()->route('login')->with(
            'status',
            __('Your password has been set. You can now sign in. Trainees should sign in through the One More Rep mobile app.')
        );
    }
}
