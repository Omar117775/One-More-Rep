import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/features/food_log/food_log_models.dart';
import 'package:mobile/features/nutrition/nutrition.dart';
import 'package:mobile/localization/app_strings.dart';
import 'package:mobile/localization/food_log_strings.dart';

void main() {
  Map<String, dynamic> food({Object? categoryAr}) => {
    'id': 1,
    'name_en': 'Oats',
    'name_ar': 'شوفان',
    'category': 'Cereal grains and pasta',
    'category_ar': ?categoryAr,
    'per_100g': {'kcal': 380},
    'portions': [
      {'id': 7, 'name_en': 'Cup', 'name_ar': 'كوب', 'grams': 80},
    ],
  };

  test('food category uses category_ar in Arabic, English otherwise', () {
    final f = Food.fromJson(food(categoryAr: 'الحبوب والمعكرونة'));
    expect(f.categoryLabel('ar'), 'الحبوب والمعكرونة');
    expect(f.categoryLabel('en'), 'Cereal grains and pasta');
  });

  test('missing category_ar falls back to the stored category', () {
    final f = Food.fromJson(food());
    expect(f.categoryAr, isNull);
    expect(f.categoryLabel('ar'), 'Cereal grains and pasta');
    expect(
      Food.fromJson({...food(), 'category': null}).categoryLabel('ar'),
      isNull,
    );
  });

  test('Arabic catalogue names follow the Arabic digit policy', () {
    // Device QA 2026-11-22: the stored Arabic names carry Western digits
    // ("1 حصة مرجعية (RACC)") next to app-formatted Arabic-Indic grams.
    final f = Food.fromJson({
      'id': 2,
      'name_en': 'Beef, ground, 80% lean meat / 20% fat, raw',
      'name_ar': 'لحم بقري مفروم، 80% لحم صافٍ / 20% دهون، نيء',
      'per_100g': {'kcal': 254},
      'portions': [
        {
          'id': 9,
          'name_en': '1 serving (RACC)',
          'name_ar': '1 حصة مرجعية (RACC)',
          'grams': 114,
        },
      ],
    });
    expect(f.name('ar'), 'لحم بقري مفروم، ٨٠% لحم صافٍ / ٢٠% دهون، نيء');
    expect(f.name('en'), 'Beef, ground, 80% lean meat / 20% fat, raw');
    expect(f.portions.single.name('ar'), '١ حصة مرجعية (RACC)');
    expect(f.portions.single.name('en'), '1 serving (RACC)');
  });

  test('food and portion names are localized', () {
    final f = Food.fromJson(food());
    expect(f.name('ar'), 'شوفان');
    expect(f.name('en'), 'Oats');
    expect(f.portions.single.name('ar'), 'كوب');
    expect(f.portions.single.name('en'), 'Cup');
  });

  test('log entries and plan items prefer an Arabic name when sent', () {
    final entry = FoodLogEntry.fromJson({
      'id': 1,
      'food_name': 'Oats',
      'food': {'name_ar': 'شوفان'},
      'meal': 'breakfast',
      'quantity': 100,
      'unit': 'g',
    });
    expect(entry.name('ar'), 'شوفان');
    expect(entry.name('en'), 'Oats');

    final plain = FoodLogEntry.fromJson({'id': 2, 'food_name': 'Rice'});
    expect(plain.name('ar'), 'Rice');

    final item = NutritionItem.fromJson({
      'food_name': 'Rice',
      'food_name_ar': 'أرز',
      'quantity': 1,
      'unit': 'g',
    });
    expect(item.name('ar'), 'أرز');
    expect(item.name('en'), 'Rice');
  });

  test('food sources never show a raw API token', () {
    for (final s in [AppStrings.english, AppStrings.arabic]) {
      for (final type in [
        'usda_fdc',
        'admin',
        'recipe',
        'owner_dataset',
        'x_new',
      ]) {
        expect(s.foodSource(type), isNot(contains('_')), reason: type);
      }
    }
  });
}
