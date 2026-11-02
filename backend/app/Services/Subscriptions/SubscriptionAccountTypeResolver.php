<?php

namespace App\Services\Subscriptions;

use App\Enums\Enums\SubscriptionAccountResolution;
use App\Enums\Enums\SubscriptionAccountType;
use App\Models\User;

/**
 * The single, fail-closed rule that maps a user's roles to a subscription account type
 * (docs/architecture/SUBSCRIPTIONS.md, "Role resolution"):
 *
 *  - pure super_admin            -> no subscription needed
 *  - exactly one of coach/trainee -> that account type
 *  - both coach and trainee, or super_admin combined with coach and/or trainee -> AMBIGUOUS: never resolved to either type
 *  - neither                     -> NONE: no access
 */
class SubscriptionAccountTypeResolver
{
    public const AMBIGUOUS_CODE = 'account_type_ambiguous';

    public const AMBIGUOUS_MESSAGE = 'This account holds a combination of roles that cannot hold a subscription, so its subscription account type is ambiguous. Contact support.';

    public function resolve(User $user): SubscriptionAccountResolution
    {
        $coach = $user->isCoach();
        $trainee = $user->isTrainee();

        return match (true) {
            // A super admin who also holds coach or trainee is fail-closed too (owner has not confirmed an exemption).
            $user->isSuperAdmin() => ($coach || $trainee) ? SubscriptionAccountResolution::AMBIGUOUS : SubscriptionAccountResolution::SUPER_ADMIN,
            $coach && $trainee => SubscriptionAccountResolution::AMBIGUOUS,
            $coach => SubscriptionAccountResolution::COACH,
            $trainee => SubscriptionAccountResolution::TRAINEE,
            default => SubscriptionAccountResolution::NONE,
        };
    }

    /** The unambiguous account type, or null for super admins, ambiguous and role-less users. */
    public function accountTypeFor(User $user): ?SubscriptionAccountType
    {
        return match ($this->resolve($user)) {
            SubscriptionAccountResolution::COACH => SubscriptionAccountType::COACH,
            SubscriptionAccountResolution::TRAINEE => SubscriptionAccountType::TRAINEE,
            default => null,
        };
    }

    public function isAmbiguous(User $user): bool
    {
        return $this->resolve($user) === SubscriptionAccountResolution::AMBIGUOUS;
    }
}
