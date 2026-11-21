<?php

namespace App\Http\Controllers\Api\V1\Coach;

use App\Http\Controllers\Controller;
use App\Http\Resources\CoachTraineeRelationshipResource;
use App\Models\CoachTraineeRelationship;
use App\Support\Pagination\PaginationConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Read-only view of the authenticated coach's current (active) relationships.
 * Relationships are managed exclusively by Super Admin; ended, rejected,
 * cancelled and legacy pending rows are never exposed to the coach.
 */
class RelationshipController extends Controller
{
    public function indexRelationships(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'status' => ['sometimes', 'string', 'in:active'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $relationships = CoachTraineeRelationship::query()
            ->where('coach_id', $request->user()->id)
            ->active()
            ->with(['trainee', 'services' => fn ($q) => $q->live()])
            ->orderByDesc('id')
            ->paginate(PaginationConfig::perPage($filters['per_page'] ?? null));

        return CoachTraineeRelationshipResource::collection($relationships)->response();
    }
}
