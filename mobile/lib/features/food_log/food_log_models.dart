import '../../core/formatters.dart';
import '../../core/parsing.dart';

/// Meal slots accepted by the backend (`App\Enums\MealType`).
enum FoodMeal {
  breakfast,
  lunch,
  dinner,
  snack,
  other;

  static FoodMeal parse(Object? raw) {
    for (final meal in values) {
      if (meal.name == raw) return meal;
    }
    return FoodMeal.other;
  }
}

Map<String, dynamic> _map(Object? raw) =>
    raw is Map ? Map<String, dynamic>.from(raw) : const {};

List<Map<String, dynamic>> _maps(Object? raw) => raw is List
    ? [
        for (final e in raw)
          if (e is Map) _map(e),
      ]
    : const [];

Object? _unwrap(Object? body) =>
    body is Map && body.containsKey('data') ? body['data'] : body;

/// Nutrient values for an amount of food. [fiberG] / [sodiumMg] are null when
/// the source does not provide them (unknown, never zero).
class FoodNutrients {
  const FoodNutrients({
    required this.kcal,
    required this.proteinG,
    required this.carbsG,
    required this.fatG,
    this.fiberG,
    this.sodiumMg,
  });

  factory FoodNutrients.fromJson(Object? json) {
    final m = _map(json);
    return FoodNutrients(
      kcal: parseDecimal(m['kcal']) ?? 0,
      proteinG: parseDecimal(m['protein_g']) ?? 0,
      carbsG: parseDecimal(m['carbs_g']) ?? 0,
      fatG: parseDecimal(m['fat_g']) ?? 0,
      fiberG: parseDecimal(m['fiber_g']),
      sodiumMg: parseDecimal(m['sodium_mg']),
    );
  }

  final double kcal;
  final double proteinG;
  final double carbsG;
  final double fatG;
  final double? fiberG;
  final double? sodiumMg;

  /// Display-only scaling (per-100 g values x grams / 100).
  FoodNutrients scaled(double grams) {
    final f = grams / 100;
    return FoodNutrients(
      kcal: kcal * f,
      proteinG: proteinG * f,
      carbsG: carbsG * f,
      fatG: fatG * f,
      fiberG: fiberG == null ? null : fiberG! * f,
      sodiumMg: sodiumMg == null ? null : sodiumMg! * f,
    );
  }
}

class FoodPortion {
  const FoodPortion({
    required this.id,
    required this.nameEn,
    required this.nameAr,
    required this.grams,
    this.isDefault = false,
  });

  factory FoodPortion.fromJson(Object? json) {
    final m = _map(json);
    return FoodPortion(
      id: m['id'],
      nameEn: '${m['name_en'] ?? ''}',
      nameAr: '${m['name_ar'] ?? ''}',
      grams: parseDecimal(m['grams']) ?? 0,
      isDefault: parseBool(m['is_default']),
    );
  }

  final Object? id;
  final String nameEn;
  final String nameAr;
  final double grams;
  final bool isDefault;

  String name(String locale) => locale == 'ar' && nameAr.isNotEmpty
      ? applyArabicDigitPolicy(nameAr, locale: 'ar')
      : nameEn;
}

class FoodSource {
  const FoodSource({this.type, this.ref, this.license, this.note});

  factory FoodSource.fromJson(Object? json) {
    final m = _map(json);
    String? s(Object? v) => v == null || '$v'.isEmpty ? null : '$v';
    return FoodSource(
      type: s(m['type']),
      ref: s(m['ref']),
      license: s(m['license']),
      note: s(m['note']),
    );
  }

  final String? type;
  final String? ref;
  final String? license;
  final String? note;
}

/// A food from the reference database (`GET /foods`).
class Food {
  const Food({
    required this.id,
    required this.nameEn,
    required this.nameAr,
    required this.per100g,
    this.kind,
    this.category,
    this.categoryAr,
    this.brand,
    this.dataQuality,
    this.source = const FoodSource(),
    this.reviewed = false,
    this.portions = const [],
  });

  factory Food.fromJson(Object? json) {
    final m = _map(json);
    return Food(
      id: m['id'],
      nameEn: '${m['name_en'] ?? ''}',
      nameAr: '${m['name_ar'] ?? ''}',
      kind: m['kind'] as String?,
      category: m['category'] as String?,
      categoryAr: m['category_ar'] as String?,
      brand: m['brand'] as String?,
      per100g: FoodNutrients.fromJson(m['per_100g']),
      dataQuality: m['data_quality'] as String?,
      source: FoodSource.fromJson(m['source']),
      reviewed: parseBool(m['reviewed']),
      portions: [for (final p in _maps(m['portions'])) FoodPortion.fromJson(p)],
    );
  }

  /// Parses a paginated `{data: [...]}` list body.
  static List<Food> parseList(Object? body) => [
    for (final e in _maps(body is Map ? body['data'] : body)) Food.fromJson(e),
  ];

  final Object? id;
  final String nameEn;
  final String nameAr;
  final String? kind;
  final String? category;

  /// Optional Arabic category label (`category_ar`); `category` stays the
  /// stored English text and filter key.
  final String? categoryAr;
  final String? brand;
  final FoodNutrients per100g;
  final String? dataQuality;
  final FoodSource source;
  final bool reviewed;
  final List<FoodPortion> portions;

  String name(String locale) => locale == 'ar' && nameAr.isNotEmpty
      ? applyArabicDigitPolicy(nameAr, locale: 'ar')
      : nameEn;

  /// Category label for [locale]: Arabic when the server sent one, otherwise
  /// the stored text. Null when the food has no category.
  String? categoryLabel(String locale) {
    final ar = categoryAr?.trim() ?? '';
    if (locale == 'ar' && ar.isNotEmpty) return ar;
    final en = category?.trim() ?? '';
    return en.isEmpty ? null : en;
  }

  FoodPortion? get defaultPortion {
    for (final p in portions) {
      if (p.isDefault) return p;
    }
    return portions.isEmpty ? null : portions.first;
  }
}

/// One saved food-log entry. Values are the server's, never client-computed.
class FoodLogEntry {
  const FoodLogEntry({
    required this.id,
    required this.foodName,
    this.foodNameAr,
    required this.meal,
    required this.quantity,
    required this.unit,
    required this.nutrients,
    this.foodId,
    this.portionId,
    this.grams,
    this.loggedOn,
    this.dataQuality,
    this.clientEntryId,
  });

  factory FoodLogEntry.fromJson(Object? json) {
    final m = _map(json);
    return FoodLogEntry(
      id: m['id'],
      foodId: m['food_id'],
      foodName: '${m['food_name'] ?? ''}',
      foodNameAr: _arabicName(m),
      meal: FoodMeal.parse(m['meal']),
      loggedOn: m['logged_on'] as String?,
      quantity: parseDecimal(m['quantity']) ?? 0,
      unit: '${m['unit'] ?? 'g'}',
      portionId: m['portion_id'],
      grams: parseDecimal(m['grams']),
      nutrients: FoodNutrients.fromJson(m['nutrients']),
      dataQuality: m['data_quality'] as String?,
      clientEntryId: m['client_entry_id'] as String?,
    );
  }

  final Object? id;
  final Object? foodId;
  final String foodName;

  /// Optional Arabic name (`food_name_ar` or `food.name_ar`) when the server
  /// sends one next to the stored `food_name`.
  final String? foodNameAr;
  final FoodMeal meal;
  final String? loggedOn;
  final double quantity;

  /// `g` or `portion`.
  final String unit;
  final Object? portionId;
  final double? grams;
  final FoodNutrients nutrients;
  final String? dataQuality;
  final String? clientEntryId;

  bool get isPortion => unit == 'portion';

  /// Name shown to the user: Arabic when available, else the stored name.
  String name(String locale) =>
      locale == 'ar' && (foodNameAr?.isNotEmpty ?? false)
      ? applyArabicDigitPolicy(foodNameAr!, locale: 'ar')
      : foodName;
}

/// Optional Arabic food name next to a stored `food_name`.
String? _arabicName(Map<String, dynamic> m) {
  final flat = m['food_name_ar'];
  if (flat is String && flat.trim().isNotEmpty) return flat;
  final food = m['food'];
  if (food is Map && food['name_ar'] is String) {
    final nested = (food['name_ar'] as String).trim();
    if (nested.isNotEmpty) return nested;
  }
  return null;
}

class FoodTotals {
  const FoodTotals({
    this.kcal = 0,
    this.proteinG = 0,
    this.carbsG = 0,
    this.fatG = 0,
    this.fiberG,
    this.sodiumMg,
    this.unknown = const {},
  });

  factory FoodTotals.fromJson(Object? json) {
    final m = _map(json);
    return FoodTotals(
      kcal: parseDecimal(m['kcal']) ?? 0,
      proteinG: parseDecimal(m['protein_g']) ?? 0,
      carbsG: parseDecimal(m['carbs_g']) ?? 0,
      fatG: parseDecimal(m['fat_g']) ?? 0,
      fiberG: parseDecimal(m['fiber_g']),
      sodiumMg: parseDecimal(m['sodium_mg']),
      unknown: {
        if (m['unknown'] is List)
          for (final n in m['unknown'] as List) '$n',
      },
    );
  }

  final double kcal;
  final double proteinG;
  final double carbsG;
  final double fatG;
  final double? fiberG;
  final double? sodiumMg;

  /// Nutrient names the backend could not total (e.g. `fiber_g`).
  final Set<String> unknown;

  bool get fiberUnknown => unknown.contains('fiber_g') || fiberG == null;
  bool get sodiumUnknown => unknown.contains('sodium_mg') || sodiumMg == null;
}

class FoodLogDay {
  const FoodLogDay({
    required this.date,
    required this.entries,
    required this.totals,
  });

  factory FoodLogDay.fromJson(Object? body) {
    final m = _map(_unwrap(body));
    return FoodLogDay(
      date: m['date'] as String?,
      entries: [for (final e in _maps(m['entries'])) FoodLogEntry.fromJson(e)],
      totals: FoodTotals.fromJson(m['totals']),
    );
  }

  final String? date;
  final List<FoodLogEntry> entries;
  final FoodTotals totals;
}

/// Macro goals. Present only when the backend returns them.
class FoodTargets {
  const FoodTargets({
    required this.kcal,
    required this.proteinG,
    required this.carbsG,
    required this.fatG,
  });

  static FoodTargets? fromJson(Object? json) {
    if (json is! Map) return null;
    final m = _map(json);
    return FoodTargets(
      kcal: parseDecimal(m['kcal']),
      proteinG: parseDecimal(m['protein_g']),
      carbsG: parseDecimal(m['carbs_g']),
      fatG: parseDecimal(m['fat_g']),
    );
  }

  final double? kcal;
  final double? proteinG;
  final double? carbsG;
  final double? fatG;
}

class FoodSummary {
  const FoodSummary({
    required this.entryCount,
    required this.totals,
    this.planTitle,
    this.targets,
    this.remaining,
  });

  factory FoodSummary.fromJson(Object? body) {
    final m = _map(_unwrap(body));
    final plan = m['plan'];
    return FoodSummary(
      entryCount: parseInt(m['entry_count']) ?? 0,
      totals: FoodTotals.fromJson(m['totals']),
      planTitle: plan is Map ? plan['title'] as String? : null,
      targets: FoodTargets.fromJson(m['targets']),
      remaining: FoodTargets.fromJson(m['remaining']),
    );
  }

  final int entryCount;
  final FoodTotals totals;
  final String? planTitle;
  final FoodTargets? targets;
  final FoodTargets? remaining;
}

/// Amount for a write: grams, or a portion with a count.
class FoodAmount {
  const FoodAmount.grams(double this.grams) : portionId = null, count = null;
  const FoodAmount.portion(Object this.portionId, double this.count)
    : grams = null;

  final double? grams;
  final Object? portionId;
  final double? count;

  Map<String, dynamic> toJson() => portionId == null
      ? {'grams': grams}
      : {'portion_id': portionId, 'count': count};
}

// ---- AI describe ----------------------------------------------------------

class ParsedCandidate {
  const ParsedCandidate({
    required this.foodId,
    required this.nameEn,
    required this.nameAr,
    this.dataQuality,
    this.reviewed = false,
  });

  factory ParsedCandidate.fromJson(Object? json) {
    final m = _map(json);
    return ParsedCandidate(
      foodId: m['food_id'],
      nameEn: '${m['name_en'] ?? ''}',
      nameAr: '${m['name_ar'] ?? ''}',
      dataQuality: m['data_quality'] as String?,
      reviewed: parseBool(m['reviewed']),
    );
  }

  final Object? foodId;
  final String nameEn;
  final String nameAr;
  final String? dataQuality;
  final bool reviewed;

  String name(String locale) => locale == 'ar' && nameAr.isNotEmpty
      ? applyArabicDigitPolicy(nameAr, locale: 'ar')
      : nameEn;
}

/// Nutrients the backend engine calculated for a parsed line (or the whole
/// parse). Each value is null when the server sent null: unknown is never
/// shown as zero, and the app never computes nutrients itself.
class ParsedPreview {
  const ParsedPreview({this.kcal, this.proteinG, this.carbsG, this.fatG});

  factory ParsedPreview.fromJson(Object? json) {
    final m = _map(json);
    return ParsedPreview(
      kcal: parseDecimal(m['kcal']),
      proteinG: parseDecimal(m['protein_g']),
      carbsG: parseDecimal(m['carbs_g']),
      fatG: parseDecimal(m['fat_g']),
    );
  }

  final double? kcal;
  final double? proteinG;
  final double? carbsG;
  final double? fatG;

  bool get isEmpty =>
      kcal == null && proteinG == null && carbsG == null && fatG == null;
}

class ParsedItem {
  const ParsedItem({
    required this.lineId,
    required this.foodText,
    required this.needs,
    this.quantity,
    this.unit,
    this.match,
    this.candidates = const [],
    this.portionId,
    this.portionNameEn,
    this.portionNameAr,
    this.grams,
    this.preview,
  });

  factory ParsedItem.fromJson(Object? json) {
    final m = _map(json);
    final match = m['match'] is Map ? _map(m['match']) : null;
    final portion = m['portion'] is Map ? _map(m['portion']) : null;
    return ParsedItem(
      lineId: m['line_id'],
      foodText: '${m['food_text'] ?? ''}',
      quantity: parseDecimal(m['quantity']),
      unit: m['unit'] as String?,
      match: match == null ? null : ParsedCandidate.fromJson(match),
      candidates: [
        for (final c in _maps(m['candidates'])) ParsedCandidate.fromJson(c),
      ],
      portionId: portion?['id'],
      portionNameEn: portion?['name_en'] as String?,
      portionNameAr: portion?['name_ar'] as String?,
      grams: parseDecimal(m['grams']),
      needs: [
        if (m['needs'] is List)
          for (final n in m['needs'] as List) '$n',
      ],
      preview: m['preview'] is Map
          ? ParsedPreview.fromJson(m['preview'])
          : null,
    );
  }

  final Object? lineId;
  final String foodText;
  final double? quantity;
  final String? unit;
  final ParsedCandidate? match;
  final List<ParsedCandidate> candidates;
  final Object? portionId;
  final String? portionNameEn;
  final String? portionNameAr;
  final double? grams;
  final List<String> needs;
  final ParsedPreview? preview;

  bool get needsFood => needs.contains('food');
  bool get needsQuantity => needs.contains('quantity');
  bool get needsPortion => needs.contains('portion');

  String? portionName(String locale) =>
      locale == 'ar' && (portionNameAr?.isNotEmpty ?? false)
      ? applyArabicDigitPolicy(portionNameAr!, locale: 'ar')
      : portionNameEn;
}

class FoodParse {
  const FoodParse({
    required this.parseId,
    required this.status,
    required this.items,
    required this.questions,
    this.meal,
    this.date,
    this.totalsPreview,
    this.disclaimer,
    this.model,
  });

  factory FoodParse.fromJson(Object? body) {
    final root = body is Map ? _map(body) : const <String, dynamic>{};
    final m = _map(_unwrap(body));
    final meta = _map(root['meta']);
    return FoodParse(
      parseId: m['parse_id'],
      status: '${m['status'] ?? 'needs_clarification'}',
      meal: m['meal'] == null ? null : FoodMeal.parse(m['meal']),
      date: m['date'] as String?,
      items: [for (final e in _maps(m['items'])) ParsedItem.fromJson(e)],
      questions: [
        if (m['questions'] is List)
          for (final q in m['questions'] as List) '$q',
      ],
      totalsPreview: m['totals_preview'] is Map
          ? ParsedPreview.fromJson(m['totals_preview'])
          : null,
      disclaimer: meta['disclaimer'] as String?,
      model: meta['model'] as String?,
    );
  }

  final Object? parseId;
  final String status;
  final FoodMeal? meal;
  final String? date;
  final List<ParsedItem> items;
  final List<String> questions;
  final ParsedPreview? totalsPreview;
  final String? disclaimer;
  final String? model;
}

/// A line the user confirmed. Exactly one of grams / portion+count is set.
class ConfirmLine {
  const ConfirmLine({
    required this.lineId,
    required this.foodId,
    required this.amount,
    required this.clientEntryId,
  });

  final Object? lineId;
  final Object? foodId;
  final FoodAmount amount;
  final String clientEntryId;

  Map<String, dynamic> toJson() => {
    'line_id': lineId,
    'food_id': foodId,
    ...amount.toJson(),
    'client_entry_id': clientEntryId,
  };
}
