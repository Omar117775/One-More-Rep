/// Nutrition domain models and ALL JSON parsing for the nutrition API
/// (`/trainee/nutrition-plans` and the coach workspace `nutrition` section).
/// The backend contract is isolated here so a contract change stays local.
library;

import '../../core/formatters.dart';
import '../../core/parsing.dart';

/// Backend `FoodUnit` values (sent verbatim).
enum FoodUnit {
  g,
  kg,
  ml,
  l,
  piece,
  cup,
  tbsp,
  tsp,
  serving;

  String get wire => name;

  static FoodUnit? parse(Object? raw) {
    final value = raw?.toString();
    for (final unit in values) {
      if (unit.name == value) return unit;
    }
    return null;
  }
}

enum NutritionSource {
  coach,
  trainee,
  ai,
  unknown;

  static NutritionSource parse(Object? raw) => switch (raw?.toString()) {
    'coach' => coach,
    'trainee' => trainee,
    'ai' => ai,
    _ => unknown,
  };
}

/// Computed totals (kcal, macros in grams, item count). Never stored.
class NutritionTotals {
  const NutritionTotals({
    this.kcal = 0,
    this.proteinG = 0,
    this.carbsG = 0,
    this.fatG = 0,
    this.itemCount = 0,
  });

  static const zero = NutritionTotals();

  final double kcal;
  final double proteinG;
  final double carbsG;
  final double fatG;
  final int itemCount;

  NutritionTotals operator +(NutritionTotals other) => NutritionTotals(
    kcal: kcal + other.kcal,
    proteinG: proteinG + other.proteinG,
    carbsG: carbsG + other.carbsG,
    fatG: fatG + other.fatG,
    itemCount: itemCount + other.itemCount,
  );

  static NutritionTotals? tryParse(dynamic raw) {
    if (raw is! Map) return null;
    return NutritionTotals(
      kcal: parseDecimal(raw['kcal']) ?? 0,
      proteinG: parseDecimal(raw['protein_g']) ?? 0,
      carbsG: parseDecimal(raw['carbs_g']) ?? 0,
      fatG: parseDecimal(raw['fat_g']) ?? 0,
      itemCount: parseInt(raw['item_count']) ?? 0,
    );
  }
}

/// How a plan's headline figure relates to one day.
enum DailyFigureKind {
  /// The total of the plan's single every-day row.
  perDay,

  /// Plan total divided by the number of planned days (needs the detail).
  averagePerDay,

  /// Only the plan total is known; it may be a weekly sum, so it must never
  /// be presented as a daily figure.
  planTotal,
}

/// The kcal/macro figure a plan card shows, with what it actually means.
class NutritionDailyFigure {
  const NutritionDailyFigure(this.kind, this.totals);

  final DailyFigureKind kind;
  final NutritionTotals totals;
}

class NutritionItem {
  const NutritionItem({
    required this.foodName,
    this.foodNameAr,
    required this.quantity,
    required this.unit,
    required this.kcal,
    this.id,
    this.proteinG = 0,
    this.carbsG = 0,
    this.fatG = 0,
    this.sortOrder = 0,
    this.foodId,
    this.foodPortionId,
    this.grams,
  });

  final Object? id;
  final String foodName;

  /// Catalogue link (null for free-text items), the portion used and the
  /// server-computed grams.
  final Object? foodId;
  final Object? foodPortionId;
  final double? grams;

  /// Optional Arabic name (`food_name_ar` or `food.name_ar`) sent next to the
  /// stored `food_name`.
  final String? foodNameAr;
  final double quantity;
  final FoodUnit unit;
  final double kcal;
  final double proteinG;
  final double carbsG;
  final double fatG;
  final int sortOrder;

  /// Name shown to the user: Arabic when available, else the stored name.
  String name(String locale) =>
      locale == 'ar' && (foodNameAr?.isNotEmpty ?? false)
      ? applyArabicDigitPolicy(foodNameAr!, locale: 'ar')
      : foodName;

  NutritionTotals get totals => NutritionTotals(
    kcal: kcal,
    proteinG: proteinG,
    carbsG: carbsG,
    fatG: fatG,
    itemCount: 1,
  );

  factory NutritionItem.fromJson(dynamic raw) {
    if (raw is! Map) throw const FormatException('nutrition item');
    return NutritionItem(
      id: raw['id'],
      foodName: raw['food_name']?.toString() ?? '',
      foodNameAr: _arabicFoodName(raw),
      quantity: parseDecimal(raw['quantity']) ?? 0,
      unit: FoodUnit.parse(raw['unit']) ?? FoodUnit.g,
      kcal: parseDecimal(raw['kcal']) ?? 0,
      proteinG: parseDecimal(raw['protein_g']) ?? 0,
      carbsG: parseDecimal(raw['carbs_g']) ?? 0,
      fatG: parseDecimal(raw['fat_g']) ?? 0,
      sortOrder: parseInt(raw['sort_order']) ?? 0,
      foodId: raw['food_id'],
      foodPortionId: raw['food_portion_id'],
      grams: parseDecimal(raw['grams']),
    );
  }
}

class NutritionMeal {
  const NutritionMeal({
    required this.name,
    required this.totals,
    this.id,
    this.mealTime,
    this.sortOrder = 0,
    this.notes = '',
    this.items = const [],
  });

  final Object? id;
  final String name;

  /// `HH:MM` or null.
  final String? mealTime;
  final int sortOrder;
  final String notes;
  final NutritionTotals totals;
  final List<NutritionItem> items;

  factory NutritionMeal.fromJson(dynamic raw) {
    if (raw is! Map) throw const FormatException('nutrition meal');
    final items = mapList(raw['items'], NutritionItem.fromJson)
      ..sort((a, b) => a.sortOrder.compareTo(b.sortOrder));
    return NutritionMeal(
      id: raw['id'],
      name: raw['name']?.toString() ?? '',
      mealTime: _hhmm(raw['meal_time']),
      sortOrder: parseInt(raw['sort_order']) ?? 0,
      notes: raw['notes']?.toString() ?? '',
      // Server totals win; derived from items only when absent.
      totals:
          NutritionTotals.tryParse(raw['totals']) ??
          items.fold(NutritionTotals.zero, (sum, i) => sum + i.totals),
      items: items,
    );
  }
}

/// One plan day: [dayOfWeek] 1..7 (Monday..Sunday) or null = every day.
class NutritionPlanDay {
  const NutritionPlanDay({
    required this.totals,
    this.id,
    this.dayOfWeek,
    this.meals = const [],
  });

  final Object? id;
  final int? dayOfWeek;
  final NutritionTotals totals;
  final List<NutritionMeal> meals;

  bool get isEveryDay => dayOfWeek == null;

  factory NutritionPlanDay.fromJson(dynamic raw) {
    if (raw is! Map) throw const FormatException('nutrition day');
    final meals = mapList(raw['meals'], NutritionMeal.fromJson)
      ..sort((a, b) => a.sortOrder.compareTo(b.sortOrder));
    final dow = parseInt(raw['day_of_week']);
    return NutritionPlanDay(
      id: raw['id'],
      dayOfWeek: dow != null && dow >= 1 && dow <= 7 ? dow : null,
      meals: meals,
      totals:
          NutritionTotals.tryParse(raw['totals']) ??
          meals.fold(NutritionTotals.zero, (sum, m) => sum + m.totals),
    );
  }
}

class NutritionPlan {
  const NutritionPlan({
    required this.id,
    required this.source,
    required this.title,
    required this.totals,
    this.coachId,
    this.notes = '',
    this.isActive = false,
    this.startsOn,
    this.endsOn,
    this.days = const [],
    this.hasTree = false,
  });

  final Object? id;
  final NutritionSource source;
  final Object? coachId;
  final String title;
  final String notes;
  final bool isActive;
  final DateTime? startsOn;
  final DateTime? endsOn;

  /// Plan total = sum of its day rows (an every-day row counts once).
  final NutritionTotals totals;
  final List<NutritionPlanDay> days;

  /// True when the payload carried the days/meals/items tree (list payloads
  /// do not).
  final bool hasTree;

  /// Plan `totals` sum every day row, so a specific-days plan's total is a
  /// weekly sum. List payloads carry no days, so the per-day figure is only
  /// derived when the detail tree is present; otherwise the plan total is
  /// returned and flagged as such.
  NutritionDailyFigure get dailyFigure {
    if (!hasTree || days.isEmpty) {
      return NutritionDailyFigure(DailyFigureKind.planTotal, totals);
    }
    if (days.length == 1 && days.first.isEveryDay) {
      return NutritionDailyFigure(DailyFigureKind.perDay, days.first.totals);
    }
    final sum = days.fold(NutritionTotals.zero, (s, d) => s + d.totals);
    final n = days.length;
    return NutritionDailyFigure(
      DailyFigureKind.averagePerDay,
      NutritionTotals(
        kcal: sum.kcal / n,
        proteinG: sum.proteinG / n,
        carbsG: sum.carbsG / n,
        fatG: sum.fatG / n,
        itemCount: sum.itemCount,
      ),
    );
  }

  bool get isCoach => source == NutritionSource.coach;
  bool get isOwn =>
      source == NutritionSource.trainee || source == NutritionSource.ai;
  bool get isAi => source == NutritionSource.ai;

  factory NutritionPlan.fromJson(dynamic raw) {
    final data = raw is Map && raw['data'] is Map ? raw['data'] : raw;
    if (data is! Map) throw const FormatException('nutrition plan');
    final hasTree = data['days'] is List;
    final days = mapList(data['days'], NutritionPlanDay.fromJson)
      ..sort((a, b) => (a.dayOfWeek ?? 0).compareTo(b.dayOfWeek ?? 0));
    return NutritionPlan(
      id: data['id'],
      source: NutritionSource.parse(data['source']),
      coachId: data['coach_id'],
      title: data['title']?.toString() ?? '',
      notes: data['notes']?.toString() ?? '',
      isActive: parseBool(data['is_active']),
      startsOn: parseDate(data['starts_on']),
      endsOn: parseDate(data['ends_on']),
      totals:
          NutritionTotals.tryParse(data['totals']) ??
          days.fold(NutritionTotals.zero, (sum, d) => sum + d.totals),
      days: days,
      hasTree: hasTree,
    );
  }

  /// Parses a list payload (`data` array, bare array or already-unwrapped
  /// entries); malformed entries are skipped. Spartan AI plans (`source = ai`) are the
  /// trainee's own plans and are kept.
  static List<NutritionPlan> parseList(dynamic raw) {
    final entries = raw is Map ? raw['data'] : raw;
    return mapList(entries, NutritionPlan.fromJson);
  }
}

/// The `nutrition` section of `GET /trainee/coaches/{coach}/workspace`:
/// `{status: 'available'|'not_included', plans: [...]}`. Anything else
/// (missing, `coming_soon`) is treated as not available.
class WorkspaceNutrition {
  const WorkspaceNutrition({this.available = false, this.plans = const []});

  static const unavailable = WorkspaceNutrition();

  final bool available;
  final List<NutritionPlan> plans;

  /// [onlyCoachId] drops plans written by any other coach (defensive: a
  /// workspace never mixes coaches).
  factory WorkspaceNutrition.fromJson(dynamic raw, {Object? onlyCoachId}) {
    if (raw is! Map) return unavailable;
    if (raw['status']?.toString() != 'available') return unavailable;
    return WorkspaceNutrition(
      available: true,
      plans: [
        for (final plan in NutritionPlan.parseList(raw['plans']))
          if (onlyCoachId == null ||
              plan.coachId == null ||
              '${plan.coachId}' == '$onlyCoachId')
            plan,
      ],
    );
  }
}

/// Normalises `H:i`/`H:i:s` to `HH:MM`; null when absent or malformed.
String? _hhmm(Object? raw) {
  final value = raw?.toString().trim();
  if (value == null || value.isEmpty) return null;
  final match = RegExp(r'^(\d{1,2}):(\d{2})').firstMatch(value);
  if (match == null) return null;
  return '${match.group(1)!.padLeft(2, '0')}:${match.group(2)}';
}

/// Documented BMR formula (Mifflin-St Jeor), kcal/day. Always an ESTIMATE,
/// distinct from recorded measurements.
double bmrMifflinStJeor({
  required double weightKg,
  required double heightCm,
  required int ageYears,
  required bool isMale,
}) {
  final base = 10 * weightKg + 6.25 * heightCm - 5 * ageYears;
  return base + (isMale ? 5 : -161);
}

/// Estimated daily energy expenditure (activity factor 1.55). ESTIMATE only.
double tdeeEstimate({
  required double weightKg,
  required double heightCm,
  required int ageYears,
  required bool isMale,
}) =>
    bmrMifflinStJeor(
      weightKg: weightKg,
      heightCm: heightCm,
      ageYears: ageYears,
      isMale: isMale,
    ) *
    1.55;

String? _arabicFoodName(Map raw) {
  final flat = raw['food_name_ar'];
  if (flat is String && flat.trim().isNotEmpty) return flat;
  final food = raw['food'];
  if (food is Map && food['name_ar'] is String) {
    final nested = (food['name_ar'] as String).trim();
    if (nested.isNotEmpty) return nested;
  }
  return null;
}
