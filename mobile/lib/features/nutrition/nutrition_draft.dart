import '../../core/parsing.dart';
import 'nutrition.dart';
import 'picker/food_picker_models.dart';

/// Mirrors the backend `StoreNutritionPlanRequest` limits. The backend stays
/// the authority; these only give instant feedback.
class NutritionLimits {
  const NutritionLimits._();

  static const titleMin = 2;
  static const titleMax = 120;
  static const notesMax = 5000;
  static const maxDays = 7;
  static const maxMealsPerDay = 10;
  static const maxItemsPerMeal = 30;
  static const mealNameMax = 100;
  static const foodNameMax = 150;
  static const quantityMax = 99999;
  static const kcalMax = 99999;
  static const macroMax = 9999;
}

/// Local validation outcomes (localized in the UI layer).
enum NutritionIssue {
  required,
  titleLength,
  notesLength,
  textLength,
  number,
  time,
  dateOrder,
  noDays,
  noMeals,
  noItems,
  tooManyMeals,
  tooManyItems,
}

/// Converts Arabic-Indic digits and the Arabic decimal separator to ASCII.
String normalizeDigits(String input) {
  const arabic = '٠١٢٣٤٥٦٧٨٩';
  const persian = '۰۱۲۳۴۵۶۷۸۹';
  final out = StringBuffer();
  for (final rune in input.runes) {
    final ch = String.fromCharCode(rune);
    final a = arabic.indexOf(ch);
    final p = persian.indexOf(ch);
    if (a >= 0) {
      out.write(a);
    } else if (p >= 0) {
      out.write(p);
    } else if (ch == '٫' || ch == ',') {
      out.write('.');
    } else {
      out.write(ch);
    }
  }
  return out.toString().trim();
}

/// Parses a user-typed decimal; null when blank or not a plain number.
double? parseDraftNumber(String input) {
  final cleaned = normalizeDigits(input);
  if (cleaned.isEmpty) return null;
  // At most 2 decimals, mirroring the backend.
  if (!RegExp(r'^\d+(\.\d{1,2})?$').hasMatch(cleaned)) return null;
  return double.tryParse(cleaned);
}

final _timePattern = RegExp(r'^([01]\d|2[0-3]):[0-5]\d$');

class DraftFoodItem {
  DraftFoodItem({
    this.food = '',
    this.quantity = '',
    this.unit = FoodUnit.g,
    this.kcal = '',
    this.protein = '',
    this.carbs = '',
    this.fat = '',
    this.foodId,
    this.foodPortionId,
    this.estimated = false,
  }) : baseQuantity = parseDraftNumber(quantity);

  String food;
  String quantity;
  FoodUnit unit;
  String kcal;
  String protein;
  String carbs;
  String fat;

  /// Catalogue link. When set the item is saved as `food_id` (+ portion) and
  /// the backend computes grams and macros; client macros are never sent.
  Object? foodId;
  Object? foodPortionId;

  /// True when kcal/macros are a local estimate (newly picked), false when
  /// they came from the server.
  bool estimated;

  /// Quantity the shown kcal/macros correspond to (for the live rescale).
  final double? baseQuantity;

  bool get isLinked => foodId != null;

  /// Linked item measured in grams (no portion).
  bool get byGrams => isLinked && foodPortionId == null;

  /// Shown value rescaled to the current quantity ("" when unknown).
  double? scaled(String raw) {
    final value = parseDraftNumber(raw);
    final now = parseDraftNumber(quantity);
    final base = baseQuantity;
    if (value == null || now == null || base == null || base <= 0) return null;
    return value * now / base;
  }

  factory DraftFoodItem.fromItem(NutritionItem item) {
    final linked = item.foodId != null;
    final grams = linked && item.foodPortionId == null;
    return DraftFoodItem(
      food: item.foodName,
      quantity: _fmt(grams ? (item.grams ?? item.quantity) : item.quantity),
      unit: item.unit,
      kcal: _fmt(item.kcal),
      protein: _fmt(item.proteinG),
      carbs: _fmt(item.carbsG),
      fat: _fmt(item.fatG),
      foodId: item.foodId,
      foodPortionId: item.foodPortionId,
    );
  }

  /// Item created from the available-meals picker (values are an estimate).
  factory DraftFoodItem.fromPicker(FoodPickerResult pick, String locale) =>
      DraftFoodItem(
        food: pick.food.name(locale),
        quantity: _fmt(pick.amount),
        kcal: _fmt(pick.estimate.kcal.roundToDouble()),
        protein: _fmt(_round1(pick.estimate.proteinG)),
        carbs: _fmt(_round1(pick.estimate.carbsG)),
        fat: _fmt(_round1(pick.estimate.fatG)),
        foodId: pick.food.id,
        foodPortionId: pick.portion?.id,
        estimated: true,
      );
}

double _round1(double v) => (v * 10).roundToDouble() / 10;

class DraftMeal {
  DraftMeal({this.name = '', this.time = '', List<DraftFoodItem>? items})
    : items = items ?? [DraftFoodItem()];

  String name;

  /// `HH:MM` or blank.
  String time;
  final List<DraftFoodItem> items;

  factory DraftMeal.fromMeal(NutritionMeal meal) => DraftMeal(
    name: meal.name,
    time: meal.mealTime ?? '',
    items: [for (final i in meal.items) DraftFoodItem.fromItem(i)],
  );
}

/// [dayOfWeek] 1..7 (Monday..Sunday); null = every day.
class DraftPlanDay {
  DraftPlanDay({this.dayOfWeek, List<DraftMeal>? meals})
    : meals = meals ?? [DraftMeal()];

  int? dayOfWeek;
  final List<DraftMeal> meals;

  factory DraftPlanDay.fromDay(NutritionPlanDay day) => DraftPlanDay(
    dayOfWeek: day.dayOfWeek,
    meals: [for (final m in day.meals) DraftMeal.fromMeal(m)],
  );
}

class NutritionPlanDraft {
  NutritionPlanDraft({
    this.title = '',
    this.notes = '',
    this.startsOn,
    this.endsOn,
    this.isActive = true,
    List<DraftPlanDay>? days,
  }) : days = days ?? [DraftPlanDay()];

  String title;
  String notes;
  DateTime? startsOn;
  DateTime? endsOn;
  bool isActive;
  final List<DraftPlanDay> days;

  factory NutritionPlanDraft.fromPlan(NutritionPlan plan) => NutritionPlanDraft(
    title: plan.title,
    notes: plan.notes,
    startsOn: plan.startsOn,
    endsOn: plan.endsOn,
    isActive: plan.isActive,
    days: plan.days.isEmpty
        ? null
        : [for (final d in plan.days) DraftPlanDay.fromDay(d)],
  );

  bool get isEveryDay => days.length == 1 && days.first.dayOfWeek == null;

  /// Issues keyed by the backend field path (`days.0.meals.1.items.2.kcal`).
  Map<String, NutritionIssue> validate() {
    final issues = <String, NutritionIssue>{};
    final titleLength = title.trim().length;
    if (titleLength == 0) {
      issues['title'] = NutritionIssue.required;
    } else if (titleLength < NutritionLimits.titleMin ||
        titleLength > NutritionLimits.titleMax) {
      issues['title'] = NutritionIssue.titleLength;
    }
    if (notes.length > NutritionLimits.notesMax) {
      issues['notes'] = NutritionIssue.notesLength;
    }
    final start = startsOn;
    final end = endsOn;
    if (start != null && end != null && end.isBefore(start)) {
      issues['ends_on'] = NutritionIssue.dateOrder;
    }

    if (days.isEmpty) {
      issues['days'] = NutritionIssue.noDays;
    }
    for (var d = 0; d < days.length; d++) {
      final day = days[d];
      final dayPath = 'days.$d';
      if (day.meals.isEmpty) {
        issues['$dayPath.meals'] = NutritionIssue.noMeals;
      } else if (day.meals.length > NutritionLimits.maxMealsPerDay) {
        issues['$dayPath.meals'] = NutritionIssue.tooManyMeals;
      }
      for (var m = 0; m < day.meals.length; m++) {
        final meal = day.meals[m];
        final mealPath = '$dayPath.meals.$m';
        final name = meal.name.trim();
        if (name.isEmpty) {
          issues['$mealPath.name'] = NutritionIssue.required;
        } else if (name.length > NutritionLimits.mealNameMax) {
          issues['$mealPath.name'] = NutritionIssue.textLength;
        }
        final time = meal.time.trim();
        if (time.isNotEmpty && !_timePattern.hasMatch(normalizeDigits(time))) {
          issues['$mealPath.meal_time'] = NutritionIssue.time;
        }
        if (meal.items.isEmpty) {
          issues['$mealPath.items'] = NutritionIssue.noItems;
        } else if (meal.items.length > NutritionLimits.maxItemsPerMeal) {
          issues['$mealPath.items'] = NutritionIssue.tooManyItems;
        }
        for (var i = 0; i < meal.items.length; i++) {
          _validateItem(issues, '$mealPath.items.$i', meal.items[i]);
        }
      }
    }
    return issues;
  }

  void _validateItem(
    Map<String, NutritionIssue> issues,
    String path,
    DraftFoodItem item,
  ) {
    if (item.isLinked) {
      // Catalogue item: only the amount is the client's input.
      final raw = item.quantity.trim();
      final key = item.byGrams ? 'grams' : 'quantity';
      if (raw.isEmpty) {
        issues['$path.$key'] = NutritionIssue.required;
      } else {
        final value = parseDraftNumber(raw);
        if (value == null ||
            value <= 0 ||
            value > NutritionLimits.quantityMax) {
          issues['$path.$key'] = NutritionIssue.number;
        }
      }
      return;
    }
    final food = item.food.trim();
    if (food.isEmpty) {
      issues['$path.food_name'] = NutritionIssue.required;
    } else if (food.length > NutritionLimits.foodNameMax) {
      issues['$path.food_name'] = NutritionIssue.textLength;
    }
    void number(String key, String raw, num max, {required bool required}) {
      if (raw.trim().isEmpty) {
        if (required) issues['$path.$key'] = NutritionIssue.required;
        return;
      }
      final value = parseDraftNumber(raw);
      if (value == null || value < 0 || value > max) {
        issues['$path.$key'] = NutritionIssue.number;
      }
    }

    number(
      'quantity',
      item.quantity,
      NutritionLimits.quantityMax,
      required: true,
    );
    number('kcal', item.kcal, NutritionLimits.kcalMax, required: true);
    number(
      'protein_g',
      item.protein,
      NutritionLimits.macroMax,
      required: false,
    );
    number('carbs_g', item.carbs, NutritionLimits.macroMax, required: false);
    number('fat_g', item.fat, NutritionLimits.macroMax, required: false);
  }

  /// Request body. Never carries source/coach/trainee ids (the backend
  /// rejects them). Blank optional macros are omitted (backend default 0).
  Map<String, dynamic> toJson() {
    final notesText = notes.trim();
    return {
      'title': title.trim(),
      'notes': notesText.isEmpty ? null : notesText,
      'is_active': isActive,
      'starts_on': formatDateYdm(startsOn),
      'ends_on': formatDateYdm(endsOn),
      'days': [
        for (final day in days)
          {
            'day_of_week': day.dayOfWeek,
            'meals': [
              for (var m = 0; m < day.meals.length; m++)
                {
                  'name': day.meals[m].name.trim(),
                  'meal_time': day.meals[m].time.trim().isEmpty
                      ? null
                      : normalizeDigits(day.meals[m].time),
                  'sort_order': m,
                  'items': [
                    for (var i = 0; i < day.meals[m].items.length; i++)
                      _itemJson(day.meals[m].items[i], i),
                  ],
                },
            ],
          },
      ],
    };
  }

  Map<String, dynamic> _itemJson(DraftFoodItem item, int order) {
    double? macro(String raw) => parseDraftNumber(raw);
    if (item.isLinked) {
      // The backend computes grams, kcal, macros and the stored name.
      return {
        'food_id': item.foodId,
        if (item.byGrams)
          'grams': parseDraftNumber(item.quantity)
        else ...{
          'food_portion_id': item.foodPortionId,
          'quantity': parseDraftNumber(item.quantity),
        },
        'sort_order': order,
      };
    }
    return {
      'food_name': item.food.trim(),
      'quantity': parseDraftNumber(item.quantity),
      'unit': item.unit.wire,
      'kcal': parseDraftNumber(item.kcal),
      if (macro(item.protein) != null) 'protein_g': macro(item.protein),
      if (macro(item.carbs) != null) 'carbs_g': macro(item.carbs),
      if (macro(item.fat) != null) 'fat_g': macro(item.fat),
      'sort_order': order,
    };
  }
}

String _fmt(double value) {
  if (value == value.roundToDouble()) return value.toInt().toString();
  return value.toString();
}
