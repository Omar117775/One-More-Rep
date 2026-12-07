import '../../../core/parsing.dart';

/// One serving size of a catalogue food (`portions[]` of the picker API).
class PickerPortion {
  const PickerPortion({
    required this.id,
    required this.nameEn,
    required this.grams,
    this.nameAr,
    this.isDefault = false,
  });

  final Object? id;
  final String nameEn;
  final String? nameAr;
  final double grams;
  final bool isDefault;

  String name(String locale) =>
      locale.startsWith('ar') && (nameAr?.isNotEmpty ?? false)
      ? nameAr!
      : nameEn;

  static PickerPortion? tryParse(dynamic raw) {
    if (raw is! Map) return null;
    final grams = parseDecimal(raw['grams']);
    if (raw['id'] == null || grams == null) return null;
    return PickerPortion(
      id: raw['id'],
      nameEn: raw['name_en']?.toString() ?? '',
      nameAr: raw['name_ar']?.toString(),
      grams: grams,
      isDefault: raw['is_default'] == true,
    );
  }
}

/// Estimated nutrition for an amount. Display only: the backend recomputes
/// grams, kcal and macros on save.
class PickerEstimate {
  const PickerEstimate({
    required this.grams,
    required this.kcal,
    required this.proteinG,
    required this.carbsG,
    required this.fatG,
  });

  final double grams;
  final double kcal;
  final double proteinG;
  final double carbsG;
  final double fatG;
}

/// A catalogue food from `GET /foods/picker`.
class PickerFood {
  const PickerFood({
    required this.id,
    required this.nameEn,
    required this.kcalPer100g,
    this.nameAr,
    this.proteinPer100g = 0,
    this.carbsPer100g = 0,
    this.fatPer100g = 0,
    this.portions = const [],
    this.recentlyUsed = false,
  });

  final Object? id;
  final String nameEn;
  final String? nameAr;
  final double kcalPer100g;
  final double proteinPer100g;
  final double carbsPer100g;
  final double fatPer100g;
  final List<PickerPortion> portions;
  final bool recentlyUsed;

  /// Arabic name when available, else the English one.
  String name(String locale) =>
      locale.startsWith('ar') && (nameAr?.isNotEmpty ?? false)
      ? nameAr!
      : (nameEn.isNotEmpty ? nameEn : (nameAr ?? ''));

  PickerPortion? get defaultPortion {
    for (final p in portions) {
      if (p.isDefault) return p;
    }
    return portions.isEmpty ? null : portions.first;
  }

  PickerEstimate estimateForGrams(double grams) {
    final f = grams / 100;
    return PickerEstimate(
      grams: grams,
      kcal: kcalPer100g * f,
      proteinG: proteinPer100g * f,
      carbsG: carbsPer100g * f,
      fatG: fatPer100g * f,
    );
  }

  /// [count] servings of [portion].
  PickerEstimate estimateForPortion(PickerPortion portion, double count) =>
      estimateForGrams(portion.grams * count);

  static PickerFood? tryParse(dynamic raw) {
    if (raw is! Map || raw['id'] == null) return null;
    final per = raw['per_100g'] is Map ? raw['per_100g'] as Map : const {};
    return PickerFood(
      id: raw['id'],
      nameEn: raw['name_en']?.toString() ?? '',
      nameAr: raw['name_ar']?.toString(),
      kcalPer100g: parseDecimal(per['kcal']) ?? 0,
      proteinPer100g: parseDecimal(per['protein_g']) ?? 0,
      carbsPer100g: parseDecimal(per['carbs_g']) ?? 0,
      fatPer100g: parseDecimal(per['fat_g']) ?? 0,
      portions: [
        for (final p in raw['portions'] is List ? raw['portions'] as List : [])
          ?PickerPortion.tryParse(p),
      ],
      recentlyUsed: raw['recently_used'] == true,
    );
  }
}

/// One page of picker results.
class PickerPage {
  const PickerPage({
    required this.foods,
    this.page = 1,
    this.lastPage = 1,
    this.total,
  });

  final List<PickerFood> foods;
  final int page;
  final int lastPage;
  final int? total;

  bool get hasMore => page < lastPage;

  factory PickerPage.fromJson(dynamic body) {
    final data = body is Map && body['data'] is List
        ? body['data'] as List
        : (body is List ? body : const []);
    final meta = body is Map && body['meta'] is Map
        ? body['meta'] as Map
        : const {};
    return PickerPage(
      foods: [for (final f in data) ?PickerFood.tryParse(f)],
      page: parseInt(meta['current_page']) ?? 1,
      lastPage: parseInt(meta['last_page']) ?? 1,
      total: parseInt(meta['total']),
    );
  }
}

/// What the user chose in the picker: a food plus either a portion count or
/// grams. Never carries macros as authoritative values.
class FoodPickerResult {
  const FoodPickerResult({
    required this.food,
    required this.amount,
    required this.estimate,
    this.portion,
  });

  final PickerFood food;

  /// Null when the amount is in grams.
  final PickerPortion? portion;

  /// Portion count, or grams when [portion] is null.
  final double amount;
  final PickerEstimate estimate;
}
