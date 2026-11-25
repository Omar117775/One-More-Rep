<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ShortReasonRequest;
use App\Models\ActivationCode;
use App\Models\ActivationRequest;
use App\Models\User;
use App\Services\Activation\ActivationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** One user's activation state and history; activation without a code (reason required, audited). */
class AdminUserActivationController extends Controller
{
    public function __construct(private readonly ActivationService $activation) {}

    public function show(int $id): View
    {
        $this->authorize('activate', ActivationRequest::class);

        $user = User::query()->with('roles')->findOrFail($id);

        return view('admin.users.activation', [
            'user' => $user,
            'requires' => $this->activation->requiresActivation($user),
            'requests' => ActivationRequest::query()->where('user_id', $user->id)->orderByDesc('id')->limit(50)->get(),
            'codes' => ActivationCode::query()->with('items')->where('user_id', $user->id)->orderByDesc('id')->limit(50)->get(),
        ]);
    }

    public function activate(ShortReasonRequest $request, int $id): RedirectResponse
    {
        $this->authorize('activate', ActivationRequest::class);

        $this->activation->adminActivate($request->user(), User::query()->findOrFail($id), $request->validated()['reason']);

        return redirect()->route('admin.users.activation', $id)->with('success', __('Account activated.'));
    }
}
