<?php

namespace App\Http\Controllers\Web\Admin;

use App\Enums\Enums\CoachService;
use App\Enums\Enums\RelationshipStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\GrantRelationshipServiceRequest;
use App\Http\Requests\Admin\RevokeRelationshipServiceRequest;
use App\Http\Requests\Admin\StoreRelationshipRequest;
use App\Models\CoachTraineeRelationship;
use App\Models\ServiceEntitlement;
use App\Models\User;
use App\Services\Relationships\RelationshipService;
use App\Support\Database\LikeEscaper;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AdminRelationshipController extends Controller
{
    private const PICKER_LIMIT = 500;

    public function __construct(private readonly RelationshipService $relationships) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', CoachTraineeRelationship::class);

        $filters = $request->validate([
            'status' => ['nullable', Rule::in([...RelationshipStatus::values(), 'all'])],
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $status = $filters['status'] ?? RelationshipStatus::ACTIVE->value;
        $search = trim((string) ($filters['search'] ?? ''));

        $rows = CoachTraineeRelationship::query()
            ->with(['coach:id,name,email', 'trainee:id,name,email', 'services'])
            ->when($status !== 'all', fn (Builder $q) => $q->where('status', $status))
            ->when($search !== '', function (Builder $q) use ($search) {
                $q->where(function (Builder $group) use ($search) {
                    $group->whereHas('coach', fn (Builder $u) => LikeEscaper::whereContains($u, ['name'], $search))
                        ->orWhereHas('trainee', fn (Builder $u) => LikeEscaper::whereContains($u, ['name'], $search));
                });
            })
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return view('admin.relationships.index', [
            'relationships' => $rows,
            'status' => $status,
            'search' => $search,
            'statuses' => RelationshipStatus::values(),
            'coaches' => $this->pickerUsers('coach', true),
            'trainees' => $this->pickerUsers('trainee', false),
        ]);
    }

    public function store(StoreRelationshipRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $this->relationships->assign(
            $request->user(),
            (int) $data['coach_id'],
            (int) $data['trainee_id'],
            array_map(fn (string $service) => CoachService::from($service), $data['services'] ?? []),
            $data['reason'] ?? null,
        );

        return redirect()->route('admin.relationships')->with('success', __('Trainee assigned to coach.'));
    }

    public function grantService(GrantRelationshipServiceRequest $request, int $id): RedirectResponse
    {
        $this->relationships->grantService(
            $request->user(),
            CoachTraineeRelationship::query()->findOrFail($id),
            CoachService::from($request->validated('service')),
            $request->startsAt(),
            $request->endsAt(),
            $request->validated('reason'),
        );

        return redirect()->back()->with('success', __('Service granted.'));
    }

    public function revokeService(RevokeRelationshipServiceRequest $request, int $id): RedirectResponse
    {
        $this->relationships->revokeService(
            $request->user(),
            ServiceEntitlement::query()->findOrFail($id),
            $request->validated('reason'),
        );

        return redirect()->back()->with('success', __('Service revoked. History has been kept.'));
    }

    public function end(Request $request, int $id): RedirectResponse
    {
        $relationship = CoachTraineeRelationship::query()->findOrFail($id);

        $this->relationships->end($request->user(), $relationship);

        return redirect()->back()->with('success', __('Assignment ended. History has been kept.'));
    }

    /**
     * @return Collection<int, User>
     */
    private function pickerUsers(string $role, bool $verifiedOnly)
    {
        return User::query()
            ->where('is_active', true)
            ->when($verifiedOnly, fn (Builder $q) => $q->whereNotNull('email_verified_at'))
            ->whereHas('roles', fn (Builder $q) => $q->where('name', $role))
            ->orderBy('name')
            ->limit(self::PICKER_LIMIT)
            ->get(['id', 'name', 'email']);
    }
}
