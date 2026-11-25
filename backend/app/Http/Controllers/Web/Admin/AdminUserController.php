<?php

namespace App\Http\Controllers\Web\Admin;

use App\Enums\Enums\SubscriptionAccountResolution;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreUserRequest;
use App\Models\AuditLog;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Accounts\AccountProvisioningService;
use App\Services\Subscriptions\SubscriptionPlanService;
use App\Services\Subscriptions\SubscriptionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class AdminUserController extends Controller
{
    public function __construct(
        private readonly AccountProvisioningService $accounts,
        private readonly SubscriptionService $subscriptions,
        private readonly SubscriptionPlanService $plans,
    ) {}

    public function show(int $id): View
    {
        $user = User::query()
            ->with(['roles:id,name', 'coachProfile', 'traineeProfile'])
            ->findOrFail($id);
        $this->authorize('view', $user);

        // Only fields rendered by the view are exposed; credentials never reach it.
        $asTrainee = $user->isTrainee()
            ? $user->traineeRelationships()->with('coach:id,name,email')->orderByDesc('id')->limit(100)->get()
            : collect();
        $asCoach = $user->isCoach()
            ? $user->coachingRelationships()->with('trainee:id,name,email')->orderByDesc('id')->limit(100)->get()
            : collect();

        $auditEvents = AuditLog::query()
            ->with('actor:id,name,email')
            ->where('entity_type', $user->getMorphClass())
            ->where('entity_id', $user->id)
            ->orderByDesc('id')
            ->limit(15)
            ->get();

        // Subscriptions apply to coaches and trainees only; plans offered are limited to the user's account type.
        $accountType = $this->subscriptions->accountTypeFor($user);
        $subscriptionHistory = $accountType === null
            ? collect()
            : Subscription::query()->where('user_id', $user->id)->orderByDesc('starts_at')->orderByDesc('id')->limit(100)->get();
        $grantablePlans = $accountType === null ? collect() : $this->plans->availableFor($accountType)->get();

        return view('admin.users.show', [
            'subscriptionAccountType' => $accountType,
            'subscriptionAmbiguous' => $this->subscriptions->resolution($user) === SubscriptionAccountResolution::AMBIGUOUS,
            'subscriptionHistory' => $subscriptionHistory,
            'grantablePlans' => $grantablePlans,
            'user' => $user,
            'asTrainee' => $asTrainee,
            'asCoach' => $asCoach,
            'auditEvents' => $auditEvents,
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', User::class);

        return view('admin.users.create');
    }

    public function store(StoreUserRequest $request): RedirectResponse
    {
        $user = $this->accounts->create($request->user(), $request->validated());

        if (! $this->accounts->resetLinkSent()) {
            return redirect()->route('admin.users')->with(
                'error',
                __('Account :email was created, but the set-password email could not be sent. Ask the user to use the password reset flow.', ['email' => $user->email])
            );
        }

        return redirect()->route('admin.users')->with(
            'success',
            __('Account :email was created. A set-password link has been emailed.', ['email' => $user->email])
        );
    }
}
