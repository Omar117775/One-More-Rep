<?php

namespace App\Services\Profile;

use App\Models\CoachProfile;
use App\Models\TraineeProfile;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Own-profile updates (Q-M5). The user row is locked so concurrent updates and first-time profile creation serialise. */
class ProfileService
{
    /** @param array<string, mixed> $data validated profile fields */
    public function update(User $user, array $data): User
    {
        DB::transaction(function () use ($user, $data): void {
            $locked = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

            $accountFields = array_intersect_key($data, array_flip(['name', 'locale', 'timezone']));
            if ($accountFields !== []) {
                $locked->update($accountFields);
            }

            if ($locked->isTrainee()) {
                $traineeFields = array_intersect_key($data, array_flip([
                    'date_of_birth', 'sex', 'height_cm', 'initial_weight_kg', 'timezone',
                ]));

                if ($traineeFields !== []) {
                    TraineeProfile::query()->createOrFirst(['user_id' => $locked->id])->update($traineeFields);
                }
            }

            if ($locked->isCoach()) {
                $coachFields = array_intersect_key($data, array_flip(['display_name', 'bio']));

                if ($coachFields !== []) {
                    CoachProfile::query()->createOrFirst(['user_id' => $locked->id])->update($coachFields);
                }
            }
        }, attempts: 3);

        return $user->fresh(['roles', 'coachProfile', 'traineeProfile']);
    }
}
