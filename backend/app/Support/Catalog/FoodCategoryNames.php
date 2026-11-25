<?php

namespace App\Support\Catalog;

/**
 * Display names for food categories. `foods.category` stores the source dataset's own English category text (USDA
 * FoodData Central food categories for Foundation / SR Legacy imports, free text for admin foods), so it stays the
 * stored value and the filter key; only the label shown to users is translated here. Unknown categories (free text,
 * FNDDS WWEIA categories) fall back to the stored English text, never to an empty label.
 */
final class FoodCategoryNames
{
    /** @var array<string, string> lowercase English category => Arabic label */
    private const ARABIC = [
        'dairy and egg products' => 'منتجات الألبان والبيض',
        'spices and herbs' => 'التوابل والأعشاب',
        'baby foods' => 'أغذية الرضع',
        'fats and oils' => 'الدهون والزيوت',
        'poultry products' => 'منتجات الدواجن',
        'soups, sauces, and gravies' => 'الشوربات والصلصات والمرق',
        'sausages and luncheon meats' => 'النقانق واللحوم الباردة',
        'breakfast cereals' => 'حبوب الإفطار',
        'fruits and fruit juices' => 'الفواكه وعصائرها',
        'pork products' => 'منتجات لحم الخنزير',
        'vegetables and vegetable products' => 'الخضروات ومنتجاتها',
        'nut and seed products' => 'المكسرات والبذور',
        'beef products' => 'منتجات لحم البقر',
        'beverages' => 'المشروبات',
        'finfish and shellfish products' => 'الأسماك والمأكولات البحرية',
        'legumes and legume products' => 'البقوليات ومنتجاتها',
        'lamb, veal, and game products' => 'لحم الضأن والعجل ولحوم الصيد',
        'baked products' => 'المخبوزات',
        'sweets' => 'الحلويات',
        'cereal grains and pasta' => 'الحبوب والمعكرونة',
        'fast foods' => 'الوجبات السريعة',
        'meals, entrees, and side dishes' => 'الوجبات والأطباق الرئيسية والجانبية',
        'snacks' => 'الوجبات الخفيفة',
        'american indian/alaska native foods' => 'أطعمة السكان الأصليين في أمريكا وألاسكا',
        'restaurant foods' => 'أطعمة المطاعم',
        'alcoholic beverages' => 'المشروبات الكحولية',
        'quality control materials' => 'مواد مراقبة الجودة',
        'uncategorized' => 'غير مصنف',
    ];

    /** Arabic label for a stored category, or null when the category has no curated translation. */
    public static function arabic(?string $category): ?string
    {
        if ($category === null) {
            return null;
        }

        return self::ARABIC[mb_strtolower(trim($category))] ?? null;
    }

    /** Label for the given locale (default: the current app locale); falls back to the stored English text. */
    public static function label(?string $category, ?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        $category = trim((string) $category);

        if (str_starts_with($locale, 'ar')) {
            return self::arabic($category) ?? $category;
        }

        return $category;
    }

    /** @return list<string> every English category that has an Arabic label (lowercase) */
    public static function known(): array
    {
        return array_keys(self::ARABIC);
    }
}
