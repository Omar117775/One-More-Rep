<?php

namespace App\Services\AI\FoodParse;

use App\Enums\Enums\AliasStatus;
use App\Models\Food;
use App\Services\Nutrition\Food\FoodSearch;
use App\Support\Text\FoodQuery;
use App\Support\Text\FoodState;
use App\Support\Text\FoodTextNormalizer;
use Illuminate\Support\Collection;

/**
 * Matches a food phrase to database foods through FoodSearch (names and Egyptian/English aliases, same normalizer
 * as storage; inactive and deleted foods never appear). A match is "confident" only when exactly one food has the
 * phrase as an exact normalized name or APPROVED alias (pending aliases only offer candidates); everything else is offered as candidates and the user decides.
 */
class FoodMatcher
{
    /**
     * Rows examined per phrase. The search puts foods matching through names or APPROVED aliases first (`approved_first`),
     * and the window is wide enough that the exact/plain counts used for automatic matching are not cut short.
     */
    private const SEARCH_LIMIT = 30;

    private const MAX_CANDIDATES = 5;

    private const MAX_SPANS = 60;

    private const MAX_TOKENS = 30;

    /** USDA categories of foods normally cooked before eating (as are eggs). */
    private const NEEDS_COOKING_CATEGORIES = [
        'Poultry Products', 'Beef Products', 'Pork Products', 'Lamb, Veal, and Game Products',
        'Finfish and Shellfish Products', 'Cereal Grains and Pasta', 'Legumes and Legume Products',
    ];

    public function __construct(private readonly FoodSearch $search) {}

    /**
     * A match is "confident" when exactly one food has the phrase as exact name or alias, or exactly one food matches
     * every food word (a whole word, compatible with the requested state, if any) among the non-processed foods; and its
     * cooking state is safe: never a state incompatible with the requested one, and with no requested state never a
     * food normally not eaten raw/dried/frozen/unspecified (needs cooking). Otherwise candidates are offered.
     *
     * @param  string|null  $requestedState  a canonical state from the caller (e.g. a verified preparation); the phrase's own state words win
     * @return array{match: Food|null, candidates: list<Food>, state: array{requested: string|null, reason: string|null, available: list<string>}}
     *                                                                                                                                             candidates never include the match; `state` is internal
     */
    public function matchPhrase(string $phrase, ?string $requestedState = null): array
    {
        $query = FoodQuery::parse($phrase, $requestedState);
        $requested = $query->state;
        $exact = [];
        $others = [];
        $words = [];

        foreach ($this->variants($phrase, true) as $variant) {
            foreach ($this->find($variant, $requested) as $food) {
                $rank = (int) $food->getAttribute('approved_match_rank');
                // A word that merely starts a longer word ("chick" for chicken) is never a confident match.
                $rank = (int) $food->getAttribute('approved_whole_rank') > 1 ? max($rank, 2) : $rank;
                $words[$food->id] = [$food, min($rank, $words[$food->id][1] ?? 2)];
                if ($this->isExact($food, $variant)) {
                    $exact[$food->id] = $food;
                } else {
                    $others[$food->id] = $food;
                }
            }
        }

        $close = array_values(array_map(fn (array $pair) => $pair[0], array_filter($words, fn (array $pair) => $pair[1] <= 1)));
        $compatible = $requested === null ? $close : array_values(array_filter($close, fn (Food $f) => $this->stateOk($f, $requested)));

        // Processed forms (dried, flour, lunchmeat...) never compete for, or become, the confident match.
        $plain = array_values(array_filter($compatible, fn (Food $f) => ! $query->isProcessed($f->name_en_normalized)));

        $match = null;
        if (count($exact) === 1 && $this->gateOk(array_values($exact)[0], $requested)) {
            $match = array_values($exact)[0];
        } elseif (count($plain) === 1 && $this->gateOk($plain[0], $requested)) {
            $match = $plain[0];
        }

        $reason = null;
        if ($match === null && $close !== []) {
            if ($requested !== null) {
                $reason = $plain === [] ? 'state_unavailable' : null;
            } else {
                $sole = count($exact) === 1 ? array_values($exact)[0] : (count($plain) === 1 ? $plain[0] : null);
                $reason = $sole !== null && ! $this->gateOk($sole, null) ? 'state_ambiguous' : null;
            }
        }

        $available = [];
        foreach ($close as $food) {
            array_push($available, ...FoodState::ofFoodName($food->name_en_normalized));
        }
        $state = ['requested' => $requested, 'reason' => $reason, 'available' => array_values(array_unique($available))];

        if ($match !== null) {
            unset($others[$match->id], $exact[$match->id]);

            return ['match' => $match, 'candidates' => array_slice(array_values($exact + $others), 0, self::MAX_CANDIDATES), 'state' => $state];
        }

        return ['match' => null, 'candidates' => array_slice(array_values($exact + $others), 0, self::MAX_CANDIDATES), 'state' => $state];
    }

    /** Null when the food may be auto-selected for the requested state, otherwise the reason (internal). */
    public function stateReason(Food $food, ?string $requested): ?string
    {
        if ($this->gateOk($food, $requested)) {
            return null;
        }

        return $requested === null ? 'state_ambiguous' : 'state_unavailable';
    }

    /** Explicit requested state: compatible, or an unspecified food that is neither a "needs cooking" food nor a product form. */
    private function stateOk(Food $food, string $requested): bool
    {
        $states = FoodState::ofFoodName($food->name_en_normalized);
        if ($states === []) {
            return ! $this->needsCooking($food) && ! in_array($requested, ['dried', 'canned', 'frozen'], true);
        }

        // Auto-selection is stricter than ranking: "cooked" never silently becomes fried, roasted, grilled or baked.
        if ($requested === 'cooked') {
            return array_intersect($states, (array) config('food_search.auto_match_generic_cooked', ['cooked'])) !== [];
        }

        return FoodState::compatible($requested, $states);
    }

    private function gateOk(Food $food, ?string $requested): bool
    {
        if ($requested !== null) {
            return $this->stateOk($food, $requested);
        }

        return ! ($this->needsCooking($food) && FoodState::notReadyToEat(FoodState::ofFoodName($food->name_en_normalized)));
    }

    private function needsCooking(Food $food): bool
    {
        $first = explode(' ', (string) $food->name_en_normalized)[0];

        return in_array($food->category, self::NEEDS_COOKING_CATEGORIES, true) || in_array($first, ['egg', 'eggs'], true);
    }

    /**
     * Foods named verbatim in the user text (Arabic spans, longest first, non-overlapping), in text order. Used when
     * the model translated a name: the original Arabic wording is matched against the aliases instead.
     *
     * @return list<Food>
     */
    public function foodsNamedIn(string $text): array
    {
        $tokens = array_slice(explode(' ', FoodTextNormalizer::normalize($text)), 0, self::MAX_TOKENS);
        $eligible = array_map(fn (string $t) => preg_match('/^\p{Arabic}{2,}$/u', $t) === 1, $tokens);
        $spans = [];

        foreach ([3, 2, 1] as $n) {
            for ($start = 0; $start + $n <= count($tokens); $start++) {
                if (in_array(false, array_slice($eligible, $start, $n), true)) {
                    continue;
                }
                $spans[] = [$start, $n];
            }
        }

        $used = [];
        $found = [];
        foreach (array_slice($spans, 0, self::MAX_SPANS) as [$start, $n]) {
            $positions = range($start, $start + $n - 1);
            if (array_intersect($positions, $used) !== []) {
                continue;
            }
            $phrase = implode(' ', array_slice($tokens, $start, $n));
            foreach ($this->variants($phrase, false) as $variant) {
                $exact = array_values(array_filter($this->find($variant)->all(), fn (Food $f) => $this->isExact($f, $variant)));
                if (count($exact) === 1) {
                    $found[$start] = $exact[0];
                    $used = array_merge($used, $positions);

                    break;
                }
            }
        }

        ksort($found);

        return array_values($found);
    }

    /** @return Collection<int, Food> */
    private function find(string $query, ?string $state = null)
    {
        return $this->search->query(['q' => $query, 'state' => $state, 'approved_first' => true])->with('aliases')->limit(self::SEARCH_LIMIT)->get();
    }

    /** @return list<string> normalized variants: as typed, without the Arabic "و" (and) prefix, without the "ال" article. */
    private function variants(string $phrase, bool $all): array
    {
        $base = FoodTextNormalizer::normalize($phrase);
        if ($base === '') {
            return [];
        }
        $noAnd = (string) preg_replace('/^و(?=\p{Arabic}{3,})/u', '', $base);
        $noArticle = (string) preg_replace('/^ال(?=\p{Arabic}{3,})/u', '', $noAnd);

        $variants = $all ? [$base, $noAnd, $noArticle] : [$base, $noArticle];

        return array_values(array_unique(array_filter($variants, fn (string $v) => $v !== '')));
    }

    private function isExact(Food $food, string $normalized): bool
    {
        if ($normalized === $food->name_en_normalized || $normalized === $food->name_ar_normalized) {
            return true;
        }

        // Only reviewed aliases count as an exact name; a pending alias merely offers the food as a candidate.
        return $food->aliases->contains(fn ($alias) => $alias->alias_normalized === $normalized && $alias->status === AliasStatus::APPROVED);
    }
}
