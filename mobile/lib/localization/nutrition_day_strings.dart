import 'app_strings.dart';

/// Copy for the food log day: macro rows, meal checklist and water (EN/AR).
extension NutritionDayStrings on AppStrings {
  bool get _ar => localeName == 'ar';

  String _t(String en, String ar) => _ar ? ar : en;

  // Macro rows and calories ring.
  String get foodLogCalories => _t('Calories', 'السعرات');
  String get foodLogProtein => _t('Protein', 'بروتين');
  String get foodLogCarbs => _t('Carbs', 'كربوهيدرات');
  String get foodLogFat => _t('Fat', 'دهون');
  String get foodLogReached => _t('Target reached', 'تم بلوغ الهدف');

  // Meal checklist.
  String get mealsTodayTitle => _t("Today's meals", 'وجبات اليوم');
  String get mealsDayTitle => _t('Meals', 'الوجبات');
  String get mealsNoPlanHint => _t(
    'No active nutrition plan for this day.',
    'لا توجد خطة تغذية فعّالة لهذا اليوم.',
  );
  String get mealEaten => _t('Eaten', 'تم تناولها');
  String get mealSkipped => _t('Skipped', 'تخطيتها');
  String get mealUndo => _t('Undo', 'تراجع');
  String get mealNext => _t('Next', 'التالية');
  String get mealStatusEaten => _t('Eaten', 'تم تناولها');
  String get mealStatusSkipped => _t('Skipped', 'تم تخطيها');
  String get planItemNotCounted =>
      _t('Not counted in totals', 'غير محسوب في الإجمالي');
  String get mealNoItemsNote => _t('Not logged yet', 'لم تُسجَّل بعد');

  // Water.
  String get waterTitle => _t('Water', 'الماء');
  String waterGoalLine(String goal) => _t('Goal $goal', 'الهدف $goal');
  String get waterGoalReached => _t('Goal reached', 'تم بلوغ الهدف');
  String get waterCustom => _t('Custom', 'كمية أخرى');
  String get waterUndoLast => _t('Undo last', 'تراجع عن الأخيرة');
  String get waterEditGoal => _t('Edit goal', 'تعديل الهدف');
  String get waterCustomTitle => _t('Add water', 'إضافة ماء');
  String get waterAmountLabel => _t('Amount (ml)', 'الكمية (مل)');
  String waterAmountInvalid(String min, String max) => _t(
    'Enter a whole number from $min to $max ml.',
    'أدخل رقمًا صحيحًا من $min إلى $max مل.',
  );
  String get waterGoalTitle => _t('Daily water goal', 'هدف الماء اليومي');
  String get waterGoalLabel => _t('Goal (liters)', 'الهدف (لتر)');
  String waterGoalInvalid(String min, String max) => _t(
    'Enter a number from $min to $max liters.',
    'أدخل رقمًا من $min إلى $max لتر.',
  );
  String get waterAdded => _t('Water added', 'تمت إضافة الماء');
  String get waterGoalSaved => _t('Goal updated', 'تم تحديث الهدف');
  String get unitLiter => _t('L', 'لتر');
}
