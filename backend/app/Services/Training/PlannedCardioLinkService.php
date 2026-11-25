<?php

namespace App\Services\Training;

use App\Enums\Enums\ScheduleEntryStatus;
use App\Enums\Enums\WorkoutAssignmentStatus;
use App\Models\CardioSession;
use App\Models\ScheduleEntry;
use App\Models\User;
use App\Models\WorkoutDayCardioItem;
use App\Models\WorkoutProgram;
use Illuminate\Validation\ValidationException;

/**
 * Verifies that a cardio session may fulfil a planned cardio item (PRODUCT_DECISIONS_R1 #4).
 * Never trusts client ids: the entry and item must belong to the trainee's own active assignment.
 */
class PlannedCardioLinkService
{
    /** The program of a schedule entry's assignment (null if unknown); used for the feature check of linked cardio. */
    public function programForEntry(int $entryId): ?WorkoutProgram
    {
        $programId = ScheduleEntry::query()->join('workout_assignments', 'workout_assignments.id', '=', 'schedule_entries.workout_assignment_id')
            ->where('schedule_entries.id', $entryId)->value('workout_assignments.workout_program_id');

        return $programId === null ? null : WorkoutProgram::query()->find($programId);
    }

    /**
     * Call inside a transaction. Locks the schedule entry so concurrent completions serialise.
     */
    public function assertLinkable(User $trainee, int $itemId, int $entryId): void
    {
        $unavailable = fn (string $field) => ValidationException::withMessages([
            $field => __('The selected planned cardio item is not available.'),
        ]);

        $entry = ScheduleEntry::query()->lockForUpdate()->with('assignment')->find($entryId);

        if (! $entry
            || $entry->trainee_id !== $trainee->id
            || $entry->workout_program_day_id === null
            || ! in_array($entry->status, [ScheduleEntryStatus::SCHEDULED, ScheduleEntryStatus::COMPLETED, ScheduleEntryStatus::MISSED], true)
            || $entry->assignment === null
            || $entry->assignment->trainee_id !== $trainee->id
            || $entry->assignment->status !== WorkoutAssignmentStatus::ACTIVE) {
            throw $unavailable('schedule_entry_id');
        }

        $item = WorkoutDayCardioItem::query()->find($itemId);

        if (! $item || $item->workout_program_day_id !== $entry->workout_program_day_id) {
            throw $unavailable('workout_day_cardio_item_id');
        }

        $alreadyDone = CardioSession::query()
            ->where('schedule_entry_id', $entry->id)
            ->where('workout_day_cardio_item_id', $item->id)
            ->exists();

        if ($alreadyDone) {
            throw ValidationException::withMessages([
                'workout_day_cardio_item_id' => __('This planned cardio item has already been completed for this schedule entry.'),
            ]);
        }
    }
}
