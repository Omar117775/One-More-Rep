<?php

namespace App\Services\AI\FoodParse;

use App\Models\Food;
use App\Models\FoodPortion;
use App\Support\Text\FoodTextNormalizer;
use Illuminate\Support\Collection;

/**
 * Maps a canonical unit (piece, loaf, plate, sandwich, cup, slice, spoon) to an EXISTING portion of a food by its
 * normalized name. It never invents a gram weight: no matching portion means the caller must ask for one.
 */
final class FoodUnitResolver
{
    /** @var array<string, list<string>> normalized keywords per unit */
    private const KEYWORDS = [
        'piece' => ['piece', 'each', 'حته', 'قطعه'],
        'loaf' => ['loaf', 'loaves', 'رغيف'],
        'plate' => ['plate', 'طبق'],
        'sandwich' => ['sandwich', 'سندوتش', 'ساندويتش', 'ساندوتش', 'سندويتش'],
        'cup' => ['cup', 'glass', 'كوب', 'كبايه', 'كاس'],
        'slice' => ['slice', 'شريحه'],
        'spoon' => ['spoon', 'tablespoon', 'teaspoon', 'tbsp', 'tsp', 'معلقه', 'ملعقه'],
        'tbsp' => ['tablespoon', 'tbsp'],
        'tsp' => ['teaspoon', 'tsp'],
    ];

    private const SIZE_WORDS = [
        'small' => ['small', 'صغير'],
        'medium' => ['medium', 'وسط', 'متوسط'],
        'large' => ['large', 'big', 'كبير'],
    ];

    /** The portion of `$food` whose name matches the unit (a size match is preferred, then the default first). */
    public function forUnit(Food $food, string $unit, ?string $size = null): ?FoodPortion
    {
        $keywords = self::KEYWORDS[$unit] ?? null;
        if ($keywords === null) {
            return null;
        }

        $matches = $food->portions->filter(fn (FoodPortion $p) => $this->named($p, $keywords))->values();

        return $this->preferSize($matches, $size)?->first() ?? $matches->first();
    }

    /** The default portion for a unit-less count ("2 eggs"); null when the food has no default. */
    public function defaultPortion(Food $food, ?string $size = null): ?FoodPortion
    {
        $default = $food->portions->firstWhere('is_default', true);
        if ($default === null) {
            return null;
        }

        return $this->preferSize($food->portions, $size)?->first() ?? $default;
    }

    /**
     * @param  Collection<int, FoodPortion>  $portions
     * @return Collection<int, FoodPortion>|null
     */
    private function preferSize(Collection $portions, ?string $size): ?Collection
    {
        if ($size === null || ! isset(self::SIZE_WORDS[$size])) {
            return null;
        }
        $sized = $portions->filter(fn (FoodPortion $p) => $this->named($p, self::SIZE_WORDS[$size]))->values();

        return $sized->isEmpty() ? null : $sized;
    }

    /** @param  list<string>  $keywords */
    private function named(FoodPortion $portion, array $keywords): bool
    {
        $text = FoodTextNormalizer::normalize($portion->name_en).' '.FoodTextNormalizer::normalize($portion->name_ar);
        foreach (explode(' ', trim($text)) as $token) {
            foreach ($keywords as $keyword) {
                $arabic = preg_match('/\p{Arabic}/u', $keyword) === 1;
                if ($token === $keyword || ($arabic && str_starts_with($token, $keyword)) || (! $arabic && $token === $keyword.'s')) {
                    return true;
                }
            }
        }

        return false;
    }
}
