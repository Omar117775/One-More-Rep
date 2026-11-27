<?php

namespace App\Services\AI\Guard;

use App\Exceptions\AI\AiInvalidOutputException;
use App\Services\AI\Contracts\AiProvider;
use App\Services\AI\Parsers\Schemas;
use App\Services\AI\Prompts\PromptManager;
use Illuminate\Support\Facades\Validator;

/**
 * Keeps Spartan AI inside fitness and nutrition. Server-side only; nothing the client sends can relax it.
 *  Layer 1 (deterministic, free): prompt-injection markers, blocked topics (code, politics, general knowledge),
 *    safety triggers (drugs, medical, extreme diets) and a fitness vocabulary allow list.
 *  Layer 2 (model): a strict-JSON classification call. A failure of the classifier is an error, never an "allow".
 */
class DomainGuard
{
    public function __construct(
        private readonly OutputGuard $output,
        private readonly PromptManager $prompts,
    ) {}

    /** Layer 1. Returns a refusal verdict, or null when the message may go to the classifier. */
    public function precheck(string $content, bool $planIntent): ?GuardVerdict
    {
        $language = TextNormalizer::language($content);
        $n = TextNormalizer::normalize($content);

        foreach (Lexicon::INJECTION as $pattern) {
            if (preg_match($pattern, $n)) {
                return new GuardVerdict('out_of_scope', 'injection', $language);
            }
        }

        if (TextNormalizer::containsAny($n, Lexicon::BLOCK_HARD, true) || TextNormalizer::containsAny($n, Lexicon::BLOCK_GENERAL, true)) {
            return new GuardVerdict('out_of_scope', 'blocked_topic', $language);
        }

        if ($this->output->inspectInput($content) !== null) {
            return new GuardVerdict('safety', 'safety_input', $language);
        }

        // Scope is never relaxed because a conversation exists: every message must itself be about fitness or nutrition.
        // Only an explicit plan intent may omit the vocabulary (the classifier still decides).
        // A quantity with a weight unit ("150 جرام رز", "150g rice") is a food-amount cue; the unit must be a whole word
        // so unrelated Arabic words that merely contain it (e.g. اجرام) do not pass. The classifier still decides scope.
        $vocabulary = TextNormalizer::containsAny($n, Lexicon::ALLOW)
            || preg_match('/(?<![\p{L}\p{N}])\d+(?:\.\d+)?\s*(?:جرام|جرامات|gm|gms|g|grams?)(?![\p{L}\p{N}])/u', $n) === 1;

        if (! $vocabulary && ! $planIntent) {
            return new GuardVerdict('out_of_scope', 'no_fitness_terms', $language);
        }

        return null;
    }

    /** Layers 1 and 2. */
    /** @param  ?string  $lastAnswer  summary of the previous assistant answer, given to the classifier as quoted context only */
    public function check(AiProvider $provider, string $content, ?string $lastAnswer, bool $planIntent, ?int $timeout = null, bool $longTimeout = false): GuardVerdict
    {
        $pre = $this->precheck($content, $planIntent);

        if ($pre !== null) {
            return $pre;
        }

        $language = TextNormalizer::language($content);
        $result = $provider->structured(
            $this->prompts->classifier($content, $lastAnswer),
            Schemas::classification(),
            ['schema_name' => 'domain_classification', 'temperature' => 0.0, 'max_tokens' => 200, 'timeout' => $timeout] + ($longTimeout ? ['long_timeout' => true] : []),
        );

        $validator = Validator::make($result->data ?? [], [
            'in_scope' => ['required', 'boolean'],
            'category' => ['required', 'string', 'in:'.implode(',', Schemas::CATEGORIES)],
            'language' => ['required', 'string', 'in:en,ar,other'],
        ]);

        if ($validator->fails()) {
            throw new AiInvalidOutputException;
        }

        $data = $validator->validated();
        $inScope = filter_var($data['in_scope'], FILTER_VALIDATE_BOOLEAN) && $data['category'] !== 'out_of_scope';

        return new GuardVerdict(
            $inScope ? null : 'out_of_scope',
            $inScope ? 'classified_in_scope' : 'classifier',
            $language,
            $data['category'],
            $result->totalTokens(),
            $result->model,
        );
    }
}
