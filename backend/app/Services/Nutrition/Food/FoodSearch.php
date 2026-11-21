<?php

namespace App\Services\Nutrition\Food;

use App\Enums\Enums\AliasStatus;
use App\Models\Food;
use App\Support\Database\LikeEscaper;
use App\Support\Text\FoodQuery;
use App\Support\Text\FoodState;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Food search over names and aliases, using the same normalizer as storage (docs/architecture/FOOD_DATABASE.md).
 *
 * `locale` only breaks ties (English and Arabic names and every alias are always searched). The query is split into
 * food words (any order, stop-words and cooking-state words removed, safe English plural stems, light Arabic prefix
 * strip). Match tier per food (best term): 0 exact, 1 every word starts a word of the term, 2 fuzzy (PostgreSQL
 * pg_trgm: every word reaches the configured word_similarity; other drivers: any word starts a word).
 *
 * Order: tier, state compatibility, processed form, whole word vs word prefix, preferred locale, similarity,
 * shorter name, id. The returned rows carry `match_rank` (0..2) and `whole_rank` (0 first word, 1 whole words, 2 word prefixes only) for callers that need them,
 * and `approved_match_rank` / `approved_whole_rank`: the same ranks computed over names and APPROVED aliases only. Pending
 * (curated, unreviewed) aliases are searchable, so a user can find and choose the food, but they never raise the approved
 * ranks, which are what automatic matching uses.
 */
class FoodSearch
{
    private const ESCAPE = " ESCAPE '\\'";

    /**
     * @param  array{q?: string|null, locale?: string|null, kind?: string|null, state?: string|null, approved_first?: bool}  $filters  `state` and `approved_first` are internal (a canonical state requested by the AI parse; automatic matching wants foods that match through names or APPROVED aliases first, so pending aliases can never crowd them out of a limited window)
     * @param  bool  $admin  admins also see inactive foods
     */
    public function query(array $filters, bool $admin = false): Builder
    {
        $query = Food::query()->with('portions');
        if (! $admin) {
            $query->where('foods.is_active', true);
        }
        if (! empty($filters['kind'])) {
            $query->where('foods.kind', $filters['kind']);
        }

        if (($filters['q'] ?? '') === '' || $filters['q'] === null) {
            return $query->orderBy('foods.name_en_normalized')->orderBy('foods.id');
        }
        $parsed = FoodQuery::parse($filters['q'], $filters['state'] ?? null);
        if ($parsed->tokens === []) {
            return $query->whereRaw('1 = 0');
        }

        [$stateSql, $stateBindings] = $this->stateOrder($parsed);
        [$processedSql, $processedBindings] = $this->processedOrder($parsed);

        return $query->joinSub($this->ranked($parsed, $filters['locale'] ?? null, $admin), 'r', 'r.food_id', '=', 'foods.id')
            ->select('foods.*')
            ->addSelect('r.match_rank', 'r.whole_rank', 'r.approved_match_rank', 'r.approved_whole_rank')
            ->when(! empty($filters['approved_first']), fn ($b) => $b
                ->orderByRaw('CASE WHEN r.approved_match_rank <= 1 AND r.approved_whole_rank <= 1 THEN 0 ELSE 1 END')
                ->orderBy('r.approved_match_rank')
                ->orderBy('r.approved_whole_rank'))
            ->orderBy('r.match_rank')
            ->when($stateSql !== null, fn ($b) => $b->orderByRaw($stateSql, $stateBindings))
            ->when($processedSql !== null, fn ($b) => $b->orderByRaw($processedSql, $processedBindings))
            ->orderBy('r.whole_rank')
            ->orderBy('r.pref_rank')
            ->orderByDesc('r.sim')
            ->orderByRaw('LENGTH(foods.name_en_normalized)')
            ->orderBy('foods.id');
    }

    private function ranked(FoodQuery $q, ?string $locale, bool $admin): \Illuminate\Database\Query\Builder
    {
        $liveFood = fn ($query) => $query->whereNull('foods.deleted_at')->when(! $admin, fn ($b) => $b->where('foods.is_active', true));

        $terms = DB::table('foods')->selectRaw("foods.id as food_id, foods.name_en_normalized as term, 'en' as loc, 1 as approved")->tap($liveFood);
        $terms->unionAll(
            DB::table('foods')->selectRaw("foods.id as food_id, foods.name_ar_normalized as term, 'ar' as loc, 1 as approved")->whereNotNull('foods.name_ar_normalized')->tap($liveFood)
        );
        $terms->unionAll(
            DB::table('food_aliases')->join('foods', 'foods.id', '=', 'food_aliases.food_id')
                ->selectRaw("food_aliases.food_id as food_id, food_aliases.alias_normalized as term, food_aliases.locale as loc, CASE WHEN food_aliases.status = 'approved' THEN 1 ELSE 0 END as approved")
                // Rejected aliases are tombstones: never searchable.
                ->whereIn('food_aliases.status', [AliasStatus::PENDING->value, AliasStatus::APPROVED->value])->tap($liveFood)
        );

        $pgsql = DB::getDriverName() === 'pgsql';

        [$exactSql, $exactB] = $this->exact($q);
        [$startSql, $startB] = $this->allTokens($q->tokens, false);
        [$wholeSql, $wholeB] = $this->allTokens($q->tokens, true);
        [$firstSql, $firstB] = $this->firstWhole($q->tokens[0]);
        [$fuzzySql, $fuzzyB] = $pgsql ? $this->trigramTokens($q->tokens) : $this->anyToken($q->tokens);

        $preferred = match ($locale) {
            'en' => ['en'],
            'ar', 'ar-EG' => ['ar', 'ar-EG'],
            default => [],
        };
        $prefSql = $preferred === [] ? '0' : 'CASE WHEN t.loc IN ('.implode(', ', array_fill(0, count($preferred), '?')).') THEN 0 ELSE 1 END';

        $select = "t.food_id as food_id, MIN(CASE WHEN {$exactSql} THEN 0 WHEN {$startSql} THEN 1 ELSE 2 END) as match_rank, "
            ."MIN(CASE WHEN {$wholeSql} AND {$firstSql} THEN 0 WHEN {$wholeSql} THEN 1 ELSE 2 END) as whole_rank, "
            ."MIN(CASE WHEN t.approved = 1 AND {$exactSql} THEN 0 WHEN t.approved = 1 AND {$startSql} THEN 1 ELSE 2 END) as approved_match_rank, "
            ."MIN(CASE WHEN t.approved = 1 AND {$wholeSql} AND {$firstSql} THEN 0 WHEN t.approved = 1 AND {$wholeSql} THEN 1 ELSE 2 END) as approved_whole_rank, "
            ."MIN({$prefSql}) as pref_rank, "
            .($pgsql ? 'MAX(word_similarity(?, t.term))' : 'MAX(0)').' as sim';
        $selectBindings = [
            ...$exactB, ...$startB, ...$wholeB, ...$firstB, ...$wholeB,
            ...$exactB, ...$startB, ...$wholeB, ...$firstB, ...$wholeB,
            ...$preferred,
            ...($pgsql ? [$q->foodText()] : []),
        ];

        // Rank bindings come before the WHERE bindings in the final SQL, so they are added via selectRaw first.
        // Typo tolerance is a fallback: when some term already matches the words directly, fuzzy matches would only add
        // noise ("tuna" ~ "turnips"), so they are left out.
        $direct = DB::query()->fromSub(clone $terms, 't')->whereRaw("({$exactSql} OR {$startSql})", [...$exactB, ...$startB])->exists();

        return DB::query()->fromSub($terms, 't')
            ->selectRaw($select, $selectBindings)
            ->when(
                $direct,
                fn ($b) => $b->whereRaw("({$exactSql} OR {$startSql})", [...$exactB, ...$startB]),
                fn ($b) => $b->whereRaw("({$exactSql} OR {$startSql} OR {$fuzzySql})", [...$exactB, ...$startB, ...$fuzzyB]),
            )
            ->groupBy('t.food_id');
    }

    /** @return array{0: string, 1: list<string>} the term equals the query (or its food words) */
    private function exact(FoodQuery $q): array
    {
        $terms = $q->exactTerms();

        return ['t.term IN ('.implode(', ', array_fill(0, count($terms), '?')).')', $terms];
    }

    /**
     * Every food token (any of its variants) starts a word of the term, or (whole) is a whole word of it
     * (singular or a simple plural of the variant).
     *
     * @param  list<list<string>>  $tokens
     * @return array{0: string, 1: list<string>}
     */
    private function allTokens(array $tokens, bool $whole): array
    {
        $parts = [];
        $bindings = [];
        foreach ($tokens as $variants) {
            $ors = [];
            foreach ($variants as $variant) {
                foreach ($this->forms($variant, $whole) as [$form, $wholeWord]) {
                    $ors[] = "(' ' || t.term || ' ') LIKE ?".self::ESCAPE;
                    $bindings[] = '% '.LikeEscaper::escape($form).($wholeWord ? ' %' : '%');
                }
            }
            $parts[] = '('.implode(' OR ', $ors).')';
        }

        return [implode(' AND ', $parts), $bindings];
    }

    /** Arabic inflection endings a food word may carry: singular ة/ه, plurals ات/ين/ون, dual ان. */
    private const ARABIC_SUFFIXES = ['', 'ة', 'ه', 'ات', 'ان', 'ين', 'ون'];

    /**
     * LIKE forms for one token variant, each as [form, whole word?].
     *
     * English: an open word prefix ("chick" finds "chicken"); whole words also accept simple plurals.
     * Arabic words of 3+ letters: whole word with an inflection ending only. An open prefix would let a root match
     * an unrelated word ("بيض" eggs matched "بيضاء" white, so white beans appeared for eggs: QA D15, 2026-11-11).
     * Shorter Arabic fragments keep the open prefix so live search while typing still works.
     *
     * @return list<array{0: string, 1: bool}>
     */
    private function forms(string $variant, bool $whole): array
    {
        if (preg_match('/\p{Arabic}/u', $variant) === 1 && mb_strlen($variant) >= 3) {
            return array_map(fn (string $suffix) => [$variant.$suffix, true], self::ARABIC_SUFFIXES);
        }

        return $whole
            ? [[$variant, true], [$variant.'s', true], [$variant.'es', true]]
            : [[$variant, false]];
    }

    /**
     * PostgreSQL tier 2: every food token is word-similar (pg_trgm) to some part of the term, so a typo in each word
     * still matches inside long USDA names. Tokens are compared one by one: similarity of the whole phrase would be
     * diluted by the words between them.
     *
     * @param  list<list<string>>  $tokens
     * @return array{0: string, 1: list<string|float>}
     */
    private function trigramTokens(array $tokens): array
    {
        $threshold = (float) config('food_search.fuzzy_threshold', 0.4);
        $parts = [];
        $bindings = [];
        foreach ($tokens as $variants) {
            $parts[] = 'word_similarity(?, t.term) >= CAST(? AS float4)';
            array_push($bindings, $variants[0], $threshold);
        }

        return ['('.implode(' AND ', $parts).')', $bindings];
    }

    /**
     * @param  list<list<string>>  $tokens
     * @return array{0: string, 1: list<string>}
     */
    private function anyToken(array $tokens): array
    {
        $ors = [];
        $bindings = [];
        foreach ($tokens as $variants) {
            foreach ($variants as $variant) {
                $ors[] = "(' ' || t.term || ' ') LIKE ?".self::ESCAPE;
                $bindings[] = '% '.LikeEscaper::escape($variant).'%';
            }
        }

        return ['('.implode(' OR ', $ors).')', $bindings];
    }

    /**
     * The term STARTS with the first food token as a whole word.
     *
     * @param  list<string>  $variants
     * @return array{0: string, 1: list<string>}
     */
    private function firstWhole(array $variants): array
    {
        $ors = [];
        $bindings = [];
        foreach ($variants as $variant) {
            foreach ([$variant, $variant.'s', $variant.'es'] as $form) {
                $ors[] = "(t.term || ' ') LIKE ?".self::ESCAPE;
                $bindings[] = LikeEscaper::escape($form).' %';
            }
        }

        return ['('.implode(' OR ', $ors).')', $bindings];
    }

    /** 0 compatible state, 1 no detectable state, 2 another state (null: no requested state). @return array{0: string|null, 1: list<string>} */
    private function stateOrder(FoodQuery $q): array
    {
        if ($q->state === null) {
            return [null, []];
        }
        $compatible = $this->nameHasAny(FoodState::foodWordsFor(FoodState::compatibleStates($q->state)));
        $any = $this->nameHasAny(FoodState::allFoodWords());

        return ["CASE WHEN {$compatible[0]} THEN 0 WHEN NOT ({$any[0]}) THEN 1 ELSE 2 END", [...$compatible[1], ...$any[1]]];
    }

    /** @return array{0: string|null, 1: list<string>} */
    private function processedOrder(FoodQuery $q): array
    {
        $words = $q->processedWords();
        if ($words === []) {
            return [null, []];
        }
        $has = $this->nameHasAny($words);

        return ["CASE WHEN {$has[0]} THEN 1 ELSE 0 END", $has[1]];
    }

    /**
     * @param  list<string>  $words  trusted vocabulary (never user input)
     * @return array{0: string, 1: list<string>}
     */
    private function nameHasAny(array $words): array
    {
        $ors = [];
        $bindings = [];
        foreach ($words as $word) {
            $ors[] = "(' ' || foods.name_en_normalized || ' ') LIKE ?".self::ESCAPE;
            $bindings[] = '% '.LikeEscaper::escape($word).' %';
        }

        return ['('.implode(' OR ', $ors).')', $bindings];
    }
}
