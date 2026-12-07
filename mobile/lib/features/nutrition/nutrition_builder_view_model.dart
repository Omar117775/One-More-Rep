import 'package:flutter/foundation.dart';

import 'nutrition.dart';
import 'nutrition_draft.dart';
import 'nutrition_repository.dart';
import 'picker/food_picker_repository.dart';
import 'nutrition_view_model.dart';

/// State for creating/editing an own plan. Local validation is a UX
/// courtesy; server 422 errors are kept per field path and shown inline.
/// Network failures keep every input (the draft is never cleared).
class NutritionBuilderViewModel extends ChangeNotifier {
  NutritionBuilderViewModel({
    required this.repository,
    required this.draft,
    this.editingId,
    this.pickerRepository,
  });

  final NutritionRepository repository;
  final NutritionPlanDraft draft;

  /// Catalogue search override (tests); null uses the API client.
  final FoodPickerRepository? pickerRepository;

  /// Null when creating.
  final Object? editingId;

  bool get isEditing => editingId != null;

  bool saving = false;

  /// Local issues by backend path, shown after the first save attempt.
  Map<String, NutritionIssue> issues = const {};

  /// Failure of the last save.
  NutritionWriteFailure? failure;

  bool _attempted = false;

  /// First server message for [path] (exact key), if any.
  String? serverError(String path) {
    final list = failure?.fieldErrors[path];
    return list == null || list.isEmpty ? null : list.join(' ');
  }

  static final _fieldKey = RegExp(
    r'^(title|notes|starts_on|ends_on|is_active'
    r'|days\.\d+\.meals'
    r'|days\.\d+\.day_of_week'
    r'|days\.\d+\.meals\.\d+\.(name|meal_time|items)'
    r'|days\.\d+\.meals\.\d+\.items\.\d+\.'
    r'(food_name|food_id|food_portion_id|grams|quantity|unit|kcal'
    r'|protein_g|carbs_g|fat_g))$',
  );

  /// Server errors that do not belong to a visible field, shown in a banner.
  List<String> get unattachedServerErrors {
    final errors = failure?.fieldErrors;
    if (errors == null) return const [];
    final out = <String>[];
    errors.forEach((key, value) {
      if (!_fieldKey.hasMatch(key)) out.addAll(value);
    });
    return out;
  }

  void touch() => notifyListeners();

  void revalidate() {
    if (_attempted) {
      issues = draft.validate();
      notifyListeners();
    }
  }

  // --- days ------------------------------------------------------------------

  /// Switches between "every day" (one row) and "specific days".
  void setEveryDay(bool everyDay) {
    if (everyDay == draft.isEveryDay) return;
    final first = draft.days.isEmpty ? DraftPlanDay() : draft.days.first;
    draft.days
      ..clear()
      ..add(first..dayOfWeek = everyDay ? null : 1);
    _afterStructureChange();
  }

  bool hasWeekday(int dow) => draft.days.any((d) => d.dayOfWeek == dow);

  /// Adds or removes a weekday row (specific-days mode); rows stay ordered.
  void toggleWeekday(int dow) {
    if (draft.isEveryDay) return;
    final index = draft.days.indexWhere((d) => d.dayOfWeek == dow);
    if (index >= 0) {
      draft.days.removeAt(index);
    } else {
      draft.days.add(DraftPlanDay(dayOfWeek: dow));
      draft.days.sort((a, b) => a.dayOfWeek!.compareTo(b.dayOfWeek!));
    }
    _afterStructureChange();
  }

  // --- meals / items -----------------------------------------------------------

  bool canAddMeal(int day) =>
      draft.days[day].meals.length < NutritionLimits.maxMealsPerDay;

  void addMeal(int day) {
    if (!canAddMeal(day)) return;
    draft.days[day].meals.add(DraftMeal());
    _afterStructureChange();
  }

  void removeMeal(int day, int meal) {
    draft.days[day].meals.removeAt(meal);
    _afterStructureChange();
  }

  void moveMeal(int day, int meal, int delta) {
    final list = draft.days[day].meals;
    final target = meal + delta;
    if (target < 0 || target >= list.length) return;
    list.insert(target, list.removeAt(meal));
    _afterStructureChange();
  }

  bool canAddItem(int day, int meal) =>
      draft.days[day].meals[meal].items.length <
      NutritionLimits.maxItemsPerMeal;

  void addItem(int day, int meal) {
    if (!canAddItem(day, meal)) return;
    draft.days[day].meals[meal].items.add(DraftFoodItem());
    _afterStructureChange();
  }

  /// Appends a catalogue item chosen in the picker. A single blank
  /// placeholder row (the default new meal) is replaced instead of kept.
  void addPickedItem(int day, int meal, DraftFoodItem item) {
    if (!canAddItem(day, meal)) return;
    final items = draft.days[day].meals[meal].items;
    if (items.length == 1 && _isBlank(items.first)) items.clear();
    items.add(item);
    _afterStructureChange();
  }

  static bool _isBlank(DraftFoodItem i) =>
      !i.isLinked &&
      i.food.trim().isEmpty &&
      i.quantity.trim().isEmpty &&
      i.kcal.trim().isEmpty;

  void removeItem(int day, int meal, int item) {
    draft.days[day].meals[meal].items.removeAt(item);
    _afterStructureChange();
  }

  /// Positions shift on reorder/removal, so stale server errors would point
  /// at the wrong rows: drop them.
  void _afterStructureChange() {
    failure = null;
    if (_attempted) issues = draft.validate();
    notifyListeners();
  }

  // --- saving ------------------------------------------------------------------

  /// Returns the saved plan, or null when validation/the server rejected.
  Future<NutritionPlan?> save() async {
    if (saving) return null;
    _attempted = true;
    failure = null;
    issues = draft.validate();
    if (issues.isNotEmpty) {
      notifyListeners();
      return null;
    }
    saving = true;
    notifyListeners();
    NutritionPlan? saved;
    try {
      saved = isEditing
          ? await repository.update(editingId, draft)
          : await repository.create(draft);
    } catch (error) {
      failure = NutritionWriteFailure.from(error);
    }
    saving = false;
    notifyListeners();
    return saved;
  }
}
