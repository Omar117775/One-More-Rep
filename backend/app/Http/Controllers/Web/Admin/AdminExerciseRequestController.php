<?php

namespace App\Http\Controllers\Web\Admin;

use App\Enums\Enums\ExerciseEquipment;
use App\Enums\Enums\ExerciseMuscleGroup;
use App\Enums\Enums\ExerciseRequestStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ApproveExerciseRequestRequest;
use App\Http\Requests\Admin\RejectExerciseRequestRequest;
use App\Models\ExerciseRequest;
use App\Services\Training\ExerciseRequestService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class AdminExerciseRequestController extends Controller
{
    public function __construct(private readonly ExerciseRequestService $requests) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', ExerciseRequest::class);

        $filters = $request->validate([
            'status' => ['nullable', Rule::enum(ExerciseRequestStatus::class)],
        ]);
        $status = $filters['status'] ?? ExerciseRequestStatus::PENDING->value;

        $exerciseRequests = $this->requests
            ->listQuery(['status' => $status])
            ->with('requester')
            ->paginate(15)
            ->withQueryString();

        return view('admin.exercise-requests.index', [
            'exerciseRequests' => $exerciseRequests,
            'status' => $status,
            'statuses' => ExerciseRequestStatus::values(),
            'muscleGroups' => ExerciseMuscleGroup::values(),
            'equipment' => ExerciseEquipment::values(),
        ]);
    }

    public function approve(ApproveExerciseRequestRequest $request, int $id): RedirectResponse
    {
        $model = ExerciseRequest::query()->findOrFail($id);
        $this->authorize('approve', $model);

        try {
            $this->requests->approve($request->user(), $model, $request->validated());
        } catch (ConflictHttpException $exception) {
            return redirect()->route('admin.exercise-requests')->with('error', $exception->getMessage());
        }

        return redirect()->route('admin.exercise-requests')->with('success', __('Request approved and exercise published to the library.'));
    }

    public function reject(RejectExerciseRequestRequest $request, int $id): RedirectResponse
    {
        $model = ExerciseRequest::query()->findOrFail($id);
        $this->authorize('reject', $model);

        try {
            $this->requests->reject($request->user(), $model, $request->validated()['reason']);
        } catch (ConflictHttpException $exception) {
            return redirect()->route('admin.exercise-requests')->with('error', $exception->getMessage());
        }

        return redirect()->route('admin.exercise-requests')->with('success', __('Request rejected.'));
    }
}
