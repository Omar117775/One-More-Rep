<?php

namespace App\Http\Controllers\Api\V1\Coach;

use App\Http\Controllers\Controller;
use App\Http\Resources\TraineeSummaryResource;
use App\Models\User;
use App\Services\Coaching\CoachServiceAccess;
use App\Support\Pagination\PaginationConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

class TraineeController extends Controller
{
    public function __construct(private readonly CoachServiceAccess $access) {}

    public function index(Request $request): JsonResponse
    {
        $coach = $request->user();
        $request->validate(['per_page' => ['sometimes', 'integer', 'min:1', 'max:100']]);
        $perPage = PaginationConfig::perPage($request->integer('per_page') ?: null);

        // Tenant isolation: trainees with any active relationship to this coach (roster only; data endpoints
        // additionally require a live service entitlement).
        $trainees = User::query()
            ->select(['id', 'name', 'is_active'])
            ->whereHas('traineeRelationships', function ($query) use ($coach) {
                $query->where('coach_id', $coach->id)
                    ->where('status', 'active')
                    ->whereNull('ended_at');
            })
            ->whereHas('roles', fn ($query) => $query->where('name', 'trainee'))
            ->orderBy('id')
            ->paginate($perPage);

        $this->attachServices($coach, $trainees->getCollection());

        return TraineeSummaryResource::collection($trainees)->response();
    }

    public function show(Request $request, int $trainee): JsonResponse
    {
        // S-L3: a missing id and an unrelated trainee return the identical 404 (no existence oracle). The id is
        // resolved here instead of by route-model binding, which would 404 only for missing rows.
        $model = User::query()->find($trainee);

        abort_unless($model !== null && Gate::forUser($request->user())->allows('access-trainee', $model), 404);

        $trainee = $model;

        $this->attachServices($request->user(), collect([$trainee]));

        return (new TraineeSummaryResource($trainee))->response();
    }

    private function attachServices(User $coach, Collection $trainees): void
    {
        $services = $this->access->servicesForTrainees($coach, $trainees->pluck('id')->all());

        foreach ($trainees as $trainee) {
            $trainee->setAttribute('coach_services', $services[$trainee->id] ?? []);
        }
    }
}
