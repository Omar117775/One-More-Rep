<?php

namespace App\Services\AI\Prompts;

/**
 * The ONLY personal context Spartan AI may receive: coarse, optional, explicitly client-sent values. Every field is an
 * enumerated token or a small integer, so free text can never reach the system prompt through it. Never name, email,
 * payment, coach or any stored profile data.
 */
final class ClientContext
{
    public const GOALS = ['lose_fat', 'build_muscle', 'strength', 'endurance', 'general_fitness', 'maintain'];

    public const EXPERIENCE = ['beginner', 'intermediate', 'advanced'];

    public const EQUIPMENT = ['bodyweight', 'dumbbells', 'barbell', 'machines', 'cables', 'kettlebells', 'bands', 'full_gym', 'home_gym'];

    public const UNITS = ['metric', 'imperial'];

    /**
     * Whitelists the client value; anything else is dropped.
     *
     * @return array{goal?: string, experience?: string, days_per_week?: int, equipment?: list<string>, units?: string}
     */
    public static function sanitize(mixed $input): array
    {
        if (! is_array($input)) {
            return [];
        }

        $clean = [];

        if (is_string($input['goal'] ?? null) && in_array($input['goal'], self::GOALS, true)) {
            $clean['goal'] = $input['goal'];
        }

        if (is_string($input['experience'] ?? null) && in_array($input['experience'], self::EXPERIENCE, true)) {
            $clean['experience'] = $input['experience'];
        }

        $days = $input['days_per_week'] ?? null;
        if ((is_int($days) || (is_string($days) && ctype_digit($days))) && (int) $days >= 1 && (int) $days <= 7) {
            $clean['days_per_week'] = (int) $days;
        }

        if (is_array($input['equipment'] ?? null)) {
            $equipment = array_values(array_unique(array_filter(
                $input['equipment'],
                fn ($item) => is_string($item) && in_array($item, self::EQUIPMENT, true),
            )));

            if ($equipment !== []) {
                $clean['equipment'] = $equipment;
            }
        }

        if (is_string($input['units'] ?? null) && in_array($input['units'], self::UNITS, true)) {
            $clean['units'] = $input['units'];
        }

        return $clean;
    }
}
