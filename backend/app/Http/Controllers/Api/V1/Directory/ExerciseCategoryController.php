<?php

namespace App\Http\Controllers\Api\V1\Directory;

use App\Http\Controllers\Controller;
use App\Http\Resources\ExerciseCategoryResource;
use App\Models\ExerciseCategory;
use Illuminate\Http\JsonResponse;

class ExerciseCategoryController extends Controller
{
    public function index(): JsonResponse
    {
        $categories = ExerciseCategory::query()
            ->withCount(['exercises as exercises_count' => fn ($query) => $query->where('is_public', true)])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return ExerciseCategoryResource::collection($categories)->response();
    }
}
