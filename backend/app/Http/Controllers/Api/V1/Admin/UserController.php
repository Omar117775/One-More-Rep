<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReasonRequest;
use App\Http\Requests\Admin\StoreUserRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\Account\AccountDeletionService;
use App\Services\Accounts\AccountProvisioningService;
use App\Support\Database\LikeEscaper;
use App\Support\Pagination\PaginationConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function __construct(private readonly AccountProvisioningService $accounts) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', User::class);

        $filters = $request->validate([
            'role' => ['sometimes', Rule::in(['super_admin', 'coach', 'trainee'])],
            'active' => ['sometimes', 'boolean'],
            'search' => ['sometimes', 'nullable', 'string', 'max:80'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $users = User::query()
            ->with('roles')
            ->when(isset($filters['role']), fn ($q) => $q->whereHas('roles', fn ($r) => $r->where('name', $filters['role'])))
            ->when(array_key_exists('active', $filters), fn ($q) => $q->where('is_active', $request->boolean('active')))
            ->when(isset($filters['search']) && $filters['search'] !== '', fn ($q) => LikeEscaper::whereContains($q, ['name', 'email'], (string) $filters['search']))
            ->orderBy('id')
            ->paginate(PaginationConfig::perPage($filters['per_page'] ?? null));

        return UserResource::collection($users)->response();
    }

    /** Super-admin account deletion (origin `admin`): same service, mandatory reason; refused for super admins and while links/payments are open. */
    public function deleteAccount(ReasonRequest $request, User $user, AccountDeletionService $deletion): JsonResponse
    {
        $deletion->delete($user, AccountDeletionService::ORIGIN_ADMIN, $request->user(), $request->validated('reason'));

        return response()->json(['message' => __('The account has been deleted.'), 'code' => 'account_deleted'], 200);
    }

    public function store(StoreUserRequest $request): JsonResponse
    {
        $user = $this->accounts->create($request->user(), $request->validated());

        return (new UserResource($user))
            ->additional(['meta' => ['reset_link_sent' => $this->accounts->resetLinkSent()]])
            ->response()
            ->setStatusCode(201);
    }
}
