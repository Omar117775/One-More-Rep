<?php

namespace App\Http\Controllers\Web;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Account\AccountDeletionService;
use App\Services\Auth\LoginService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

/**
 * Public account-deletion page (Google Play data-deletion URL). Nobody is signed in: the email and password
 * submitted are verified here. Every credential failure (unknown email, wrong password, disabled, already
 * deleted, super admin) returns the SAME generic message, so the page never reveals whether an account exists.
 * Only after correct credentials may the user be told that a relationship or pending payment blocks deletion.
 */
class AccountDeletionController extends Controller
{
    private const GENERIC_FAILURE = 'We could not delete an account with those details. Check your email and password and try again, or contact support.';

    public function __construct(
        private readonly AccountDeletionService $deletion,
        private readonly LoginService $login,
    ) {}

    public function show(): View
    {
        return view('account.delete');
    }

    public function done(): View
    {
        return view('account.deleted');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $input = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
            'confirm' => ['accepted'],
        ], [
            'confirm.accepted' => 'Tick the box to confirm that you want to permanently delete your account.',
        ]);

        $email = strtolower(trim($input['email']));

        // Shares the per-account failed-login budget, so this form cannot be used to guess passwords.
        $this->login->assertNotLockedOut($email);

        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            Hash::check($input['password'], LoginService::dummyHash());
            $this->login->recordFailure($email, null, 'web_account_deletion');

            return $this->failure($email);
        }

        if (! Hash::check($input['password'], $user->password) || ! $user->is_active || $user->account_deleted_at !== null) {
            $this->login->recordFailure($email, $user, 'web_account_deletion');

            return $this->failure($email);
        }

        try {
            $this->deletion->delete($user, AccountDeletionService::ORIGIN_SELF_WEB);
        } catch (ApiException $e) {
            if (in_array($e->errorCode, ['account_deletion_blocked_relationship', 'account_deletion_blocked_pending_payment'], true)) {
                return back()->withInput(['email' => $email])->withErrors([
                    'account' => 'Your account cannot be deleted automatically right now. Please contact support and we will help you.',
                ]);
            }

            // Super admin (or a concurrent deletion): indistinguishable from bad credentials.
            return $this->failure($email);
        }

        if (Auth::check() && Auth::id() === $user->id) {
            Auth::logout();
        }

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return redirect()->route('account.delete.done', [], 303);
    }

    private function failure(string $email): RedirectResponse
    {
        return back()->withInput(['email' => $email])->withErrors(['account' => self::GENERIC_FAILURE]);
    }
}
