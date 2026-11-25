<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CancelSubscriptionRequest;
use App\Http\Requests\Admin\GrantSubscriptionRequest;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Subscriptions\SubscriptionService;
use Illuminate\Http\RedirectResponse;

class AdminUserSubscriptionController extends Controller
{
    public function __construct(private readonly SubscriptionService $subscriptions) {}

    public function grant(GrantSubscriptionRequest $request, int $id): RedirectResponse
    {
        $this->authorize('grant', Subscription::class);

        $user = User::query()->findOrFail($id);
        $plan = SubscriptionPlan::query()->findOrFail($request->validated()['plan_id']);

        $subscription = $this->subscriptions->grant($request->user(), $user, $plan, $request->validated()['reason']);

        return redirect()->route('admin.users.show', $user->id)->with(
            'success',
            __('Subscription granted (:plan_name), :format to :format2 UTC.', ['plan_name' => $subscription->plan_name, 'format' => $subscription->starts_at->utc()->format('Y-m-d'), 'format2' => $subscription->ends_at->utc()->format('Y-m-d')])
        );
    }

    public function cancel(CancelSubscriptionRequest $request, int $id): RedirectResponse
    {
        $subscription = Subscription::query()->findOrFail($id);
        $this->authorize('cancel', $subscription);

        $canceled = $this->subscriptions->cancel($request->user(), $subscription, $request->validated()['reason']);

        return redirect()->route('admin.users.show', $canceled->user_id)->with('success', __('Subscription canceled.'));
    }
}
