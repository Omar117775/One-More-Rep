import '../../core/parsing.dart';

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

/// Planned nutrients of one plan meal (server values, never computed here).
class PlannedMacros {
  const PlannedMacros({this.kcal, this.proteinG, this.carbsG, this.fatG});

  static PlannedMacros? fromJson(Object? json) {
    if (json is! Map) return null;
    final m = _map(json);
    return PlannedMacros(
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

/// Status of a meal on the day checklist.
enum MealStatus {
  eaten,
  skipped;

  static MealStatus? parse(Object? raw) {
    for (final s in values) {
      if (s.name == raw) return s;
    }
    return null;
  }
}

/// One meal of the active plan for the day.
class DayMeal {
  const DayMeal({
    required this.id,
    required this.name,
    this.mealTime,
    this.sortOrder = 0,
    this.planned,
    this.status,
    this.logId,
    this.isNext = false,
    this.isPending = false,
  });

  factory DayMeal.fromJson(Object? json) {
    final m = _map(json);
    return DayMeal(
      id: parseInt(m['id']) ?? 0,
      name: (m['name'] as String?)?.trim() ?? '',
      mealTime: _clock(m['meal_time']),
      sortOrder: parseInt(m['sort_order']) ?? 0,
      planned: PlannedMacros.fromJson(m['planned']),
      status: MealStatus.parse(m['status']),
      logId: m['log_id'],
      isNext: parseBool(m['is_next']),
    );
  }

  final int id;
  final String name;

  /// `HH:MM` (seconds from the server are dropped), null when untimed.
  final String? mealTime;
  final int sortOrder;
  final PlannedMacros? planned;
  final MealStatus? status;
  final Object? logId;
  final bool isNext;

  /// The shown status is a queued offline change that has not synced yet.
  final bool isPending;

  /// Display-only copy with a queued status applied (null clears it).
  DayMeal withPendingStatus(MealStatus? next) => DayMeal(
    id: id,
    name: name,
    mealTime: mealTime,
    sortOrder: sortOrder,
    planned: planned,
    status: next,
    logId: logId,
    isNext: isNext,
    isPending: true,
  );

  int? get hour => _part(0);
  int? get minute => _part(1);

  int? _part(int i) {
    final t = mealTime;
    if (t == null) return null;
    return int.tryParse(t.split(':')[i]);
  }

  /// Parses `HH:MM[:SS]`; null for anything else.
  static String? _clock(Object? raw) {
    if (raw is! String) return null;
    final match = RegExp(r'^(\d{1,2}):(\d{2})(?::\d{2})?$').firstMatch(raw);
    if (match == null) return null;
    final h = int.parse(match.group(1)!);
    final min = int.parse(match.group(2)!);
    if (h > 23 || min > 59) return null;
    return '${h.toString().padLeft(2, '0')}:${match.group(2)}';
  }
}

class WaterEntry {
  const WaterEntry({
    required this.id,
    required this.amountMl,
    this.loggedOn,
    this.isPending = false,
  });

  factory WaterEntry.fromJson(Object? json) {
    final m = _map(_unwrap(json));
    return WaterEntry(
      id: m['id'],
      amountMl: parseInt(m['amount_ml']) ?? 0,
      loggedOn: m['logged_on'] as String?,
    );
  }

  final Object? id;
  final int amountMl;
  final String? loggedOn;

  /// Queued drink that has not synced yet (its id is `pending:<entry id>`).
  final bool isPending;
}

/// Water of one day. Total, remaining and `reached` are server values.
class WaterDay {
  const WaterDay({
    required this.goalMl,
    required this.totalMl,
    required this.remainingMl,
    required this.reached,
    this.entries = const [],
  });

  factory WaterDay.fromJson(Object? body) {
    final m = _map(_unwrap(body));
    return WaterDay(
      goalMl: parseInt(m['goal_ml']) ?? 0,
      totalMl: parseInt(m['total_ml']) ?? 0,
      remainingMl: parseInt(m['remaining_ml']) ?? 0,
      reached: parseBool(m['reached']),
      entries: [for (final e in _maps(m['entries'])) WaterEntry.fromJson(e)],
    );
  }

  final int goalMl;
  final int totalMl;
  final int remainingMl;
  final bool reached;
  final List<WaterEntry> entries;

  WaterEntry? get lastEntry => entries.isEmpty ? null : entries.last;

  bool get hasPending => entries.any((e) => e.isPending);

  /// Display-only: the cached day plus queued drinks. Total and remaining move
  /// by the queued amounts; the server's day replaces this after the sync.
  WaterDay withPendingDrinks(List<WaterEntry> drinks) {
    if (drinks.isEmpty) return this;
    final added = drinks.fold<int>(0, (sum, e) => sum + e.amountMl);
    final total = totalMl + added;
    return WaterDay(
      goalMl: goalMl,
      totalMl: total,
      remainingMl: remainingMl > added ? remainingMl - added : 0,
      reached: reached || (goalMl > 0 && total >= goalMl),
      entries: [...entries, ...drinks],
    );
  }
}

/// `GET /trainee/nutrition/day`.
class NutritionDay {
  const NutritionDay({
    this.date,
    this.planId,
    this.planTitle,
    this.meals = const [],
    this.water,
  });

  factory NutritionDay.fromJson(Object? body) {
    final m = _map(_unwrap(body));
    final plan = m['plan'];
    final water = m['water'];
    return NutritionDay(
      date: m['date'] as String?,
      planId: plan is Map ? plan['id'] : null,
      planTitle: plan is Map ? plan['title'] as String? : null,
      meals: [for (final e in _maps(m['meals'])) DayMeal.fromJson(e)]
        ..sort((a, b) => a.sortOrder.compareTo(b.sortOrder)),
      water: water is Map ? WaterDay.fromJson(water) : null,
    );
  }

  final String? date;
  final Object? planId;
  final String? planTitle;
  final List<DayMeal> meals;
  final WaterDay? water;

  bool get hasPlan => planId != null || planTitle != null;
}
