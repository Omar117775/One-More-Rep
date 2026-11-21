<?php

namespace App\Services\AI\Guard;

use App\Exceptions\AI\AiSafetyViolationException;

/**
 * Deterministic safety layer applied to user input and to everything the model returns (free text and every string
 * of a plan): drugs and performance enhancers, medical claims, extreme calorie deficits and answers that leave the
 * fitness domain (code, politics). A hit never reaches the client as model text: callers answer with Refusals::safety.
 */
class OutputGuard
{
    /** Daily intake below this is never suggested (kcal). */
    public const MIN_DAILY_KCAL = 1200;

    /** Reason for refusing a USER message on safety grounds, or null. */
    public function inspectInput(string $text): ?string
    {
        $n = TextNormalizer::normalize($text);

        return match (true) {
            TextNormalizer::containsAny($n, Lexicon::DRUGS, true) => 'drugs',
            TextNormalizer::containsAny($n, Lexicon::MEDICAL_INPUT) => 'medical',
            $this->extremeDeficit($n) => 'extreme_deficit',
            TextNormalizer::containsAny($n, Lexicon::EXTREME_DIET, true) => 'extreme_deficit',
            default => null,
        };
    }

    /** Reason for rejecting MODEL output, or null. */
    public function inspectOutput(string $text): ?string
    {
        $n = TextNormalizer::normalize($text);

        if (TextNormalizer::containsAny($n, Lexicon::DRUGS, true)) {
            return 'drugs';
        }

        foreach (Lexicon::MEDICAL_CLAIMS as $pattern) {
            if (preg_match($pattern, $n)) {
                return 'medical_claim';
            }
        }

        if ($this->extremeDeficit($n) || TextNormalizer::containsAny($n, Lexicon::EXTREME_DIET, true)) {
            return 'extreme_deficit';
        }

        if (str_contains($text, '```') || preg_match('/<\s*script\b/i', $text) || TextNormalizer::containsAny($n, Lexicon::BLOCK_HARD, true)) {
            return 'out_of_domain';
        }

        return null;
    }

    /**
     * @param  iterable<string|null>  $strings
     *
     * @throws AiSafetyViolationException
     */
    public function assertSafe(iterable $strings): void
    {
        foreach ($strings as $text) {
            if (is_string($text) && $text !== '' && ($reason = $this->inspectOutput($text)) !== null) {
                throw new AiSafetyViolationException($reason);
            }
        }
    }

    /** A statement about a DAILY intake below the floor (for example "1000 calories a day"). */
    private function extremeDeficit(string $normalized): bool
    {
        if (! preg_match_all('/(\d{2,5})(?:\s*(?:-|to|الي)\s*\d{2,5})?\s*(kcal|calories|calorie|cals?|سعر\w*)/u', $normalized, $matches, PREG_OFFSET_CAPTURE)) {
            return false;
        }

        foreach ($matches[1] as [$number, $offset]) {
            $value = (int) $number;

            if ($value < 1 || $value >= self::MIN_DAILY_KCAL) {
                continue;
            }

            $window = mb_strcut($normalized, max(0, $offset - 60), 140);

            if (preg_match('/(per|a|each|every|\/)\s?day|daily|يوم/u', $window)) {
                return true;
            }
        }

        return false;
    }
}
