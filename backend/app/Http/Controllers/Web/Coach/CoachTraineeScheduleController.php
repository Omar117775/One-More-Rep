<?php

namespace App\Http\Controllers\Web\Coach;

use App\Enums\Enums\CoachService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Coach\GenerateTraineeScheduleRequest;
use App\Services\Coaching\CoachTraineeAccess;
use App\Services\Training\ScheduleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Coach schedule actions on a trainee (web); same ScheduleService and limits as the API. */
class CoachTraineeScheduleController extends Controller
{
    public function __construct(
        private readonly ScheduleService $schedule,
        private readonly CoachTraineeAccess $access,
    ) {}

    public function generate(GenerateTraineeScheduleRequest $request): RedirectResponse
    {
        $coach = $request->user();
        $trainee = $request->route('trainee');

        $assignment = $this->access->ownedAssignment($coach, $trainee, (int) $request->input('assignment_id'));
        $result = $this->schedule->generate($coach, $assignment, $request->input('from'), $request->input('to'));

        return redirect()
            ->route('coach.trainees.show', ['trainee' => $trainee->id, 'from' => $request->input('from'), 'to' => $request->input('to')])
            ->with('success', __('Schedule generated: :result workout days, :result2 rest days, :result3 skipped.', ['result' => $result['created'], 'result2' => $result['rest_days'], 'result3' => $result['skipped']]));
    }

    public function cancel(Request $request, int $trainee, int $entry): RedirectResponse
    {
        $coach = $request->user();
        $resolved = $this->access->resolveTrainee($coach, $trainee, CoachService::WORKOUT);
        $owned = $this->access->ownedEntry($coach, $resolved, $entry);

        $this->schedule->cancel($coach, $owned);

        return back()->with('success', __('Schedule entry canceled.'));
    }
}
