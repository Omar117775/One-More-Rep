<?php

namespace App\Policies;

use App\Models\PersonalRecord;
use App\Models\User;

class PersonalRecordPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isCoach() || $user->isTrainee();
    }

    public function view(User $user, PersonalRecord $record): bool
    {
        if ($user->isTrainee()) {
            return $record->trainee_id === $user->id;
        }

        if ($user->isCoach()) {
            $trainee = $record->trainee;

            return $trainee !== null && $trainee->is_active && $user->isCoaching($trainee);
        }

        return false;
    }
}
