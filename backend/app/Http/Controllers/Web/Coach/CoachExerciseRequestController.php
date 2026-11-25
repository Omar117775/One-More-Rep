<?php

namespace App\Http\Controllers\Web\Coach;

use App\Http\Controllers\Controller;
use App\Http\Requests\Coach\StoreExerciseRequestRequest;
use App\Models\ExerciseRequest;
use App\Services\Training\ExerciseRequestService;
use Illuminate\Http\RedirectResponse;

class CoachExerciseRequestController extends Controller
{
    public function __construct(private readonly ExerciseRequestService $requests) {}

    public function store(StoreExerciseRequestRequest $request): RedirectResponse
    {
        $this->authorize('create', ExerciseRequest::class);

        $this->requests->submit($request->user(), $request->validated());

        return redirect()->route('coach.exercises')->with('success', __('Your exercise request was submitted for review.'));
    }
}
