<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Hash;

class LoginService
{
    private static ?string $dummyHash = null;

    private static function dummyHash(): string
    {
        // Hashed once per process with the configured driver; never matches a real password.
        return self::$dummyHash ??= Hash::make(bin2hex(random_bytes(16)));
    }

    public function attempt(string $email, string $password): ?User
    {
        $email = strtolower(trim($email));
        $user = User::where('email', $email)->first();

        if (! $user) {
            // Equalize timing with the found-user path so account existence is not revealed.
            Hash::check($password, self::dummyHash());

            return null;
        }

        if (! Hash::check($password, $user->password)) {
            return null;
        }

        if (! $user->is_active) {
            return null;
        }

        $user->last_login_at = now();
        $user->save();

        return $user->fresh(['roles', 'coachProfile', 'traineeProfile']);
    }
}
