import '../features/food_log/food_log_failure.dart';
import '../features/food_log/food_log_models.dart';
import '../core/formatters.dart';
import 'app_strings.dart';
import 'plan_strings.dart';

/// Copy for the trainee food log and Spartan AI food description (EN/AR).
extension FoodLogStrings on AppStrings {
  bool get _ar => localeName == 'ar';

  String _t(String en, String ar) => _ar ? ar : en;

  // Entry point and chrome.
  String get foodLogTitle => _t('Food log', 'سجل الطعام');
  String get foodLogOpen => _t('Daily food log', 'سجل الطعام اليومي');
  String get foodLogPrevDay => _t('Previous day', 'اليوم السابق');
  String get foodLogNextDay => _t('Next day', 'اليوم التالي');
  String get foodLogPickDate => _t('Choose date', 'اختيار التاريخ');

  // Totals.
  String get foodLogTotals => _t('Daily totals', 'إجمالي اليوم');
  String get foodLogTarget => _t('Target', 'الهدف');
  String get foodLogRemaining => _t('Remaining', 'المتبقي');
  String foodLogPlanTarget(String title) =>
      _t('Targets from $title', 'الأهداف من $title');
  String get foodLogFiber => _t('Fiber', 'الألياف');
  String get foodLogSodium => _t('Sodium', 'الصوديوم');
  String get foodLogUnknown => _t('Unknown', 'غير معروف');
  String get foodLogUnknownNote => _t(
    'Some foods have no fiber or sodium data, so those totals are unknown.',
    'بعض الأطعمة لا تحتوي على بيانات الألياف أو الصوديوم، لذا هذه الإجماليات غير معروفة.',
  );
  String get unitMg => _t('mg', 'ملغ');

  // Meals.
  String foodMealLabel(FoodMeal meal) => switch (meal) {
    FoodMeal.breakfast => _t('Breakfast', 'الإفطار'),
    FoodMeal.lunch => _t('Lunch', 'الغداء'),
    FoodMeal.dinner => _t('Dinner', 'العشاء'),
    FoodMeal.snack => _t('Snack', 'وجبة خفيفة'),
    FoodMeal.other => _t('Other', 'أخرى'),
  };

  // Entries.
  String get foodLogEmptyTitle =>
      _t('Nothing logged yet', 'لم تسجّل شيئًا بعد');
  String get foodLogEmptySub => _t(
    'Add what you ate to see your totals for this day.',
    'أضف ما تناولته لتظهر إجماليات هذا اليوم.',
  );
  String get foodLogAddFood => _t('Add food', 'إضافة طعام');
  String get foodLogEdit => _t('Edit entry', 'تعديل السجل');
  String get foodLogDeleteTitle => _t('Delete this entry?', 'حذف هذا السجل؟');
  String get foodLogDeleteBody => _t(
    'It will be removed from your totals for this day.',
    'ستتم إزالته من إجماليات هذا اليوم.',
  );
  String get foodLogDeleted => _t('Entry deleted', 'تم حذف السجل');
  String get foodLogAdded => _t('Food added', 'تمت إضافة الطعام');
  String get foodLogUpdated => _t('Entry updated', 'تم تحديث السجل');

  // Amount editor.
  String get foodAmount => _t('Amount', 'الكمية');
  String get foodGramsLabel => _t('Grams', 'جرام');
  String get foodPortionLabel => _t('Portion', 'حصة');
  String get foodCountLabel => _t('Number of portions', 'عدد الحصص');
  String get foodMealLabelTitle => _t('Meal', 'الوجبة');
  String get foodAiMealTotal => _t('Meal total', 'إجمالي الوجبة');
  String get foodSave => _t('Save', 'حفظ');
  String get foodAmountInvalid =>
      _t('Enter an amount above zero', 'أدخل كمية أكبر من صفر');
  String get foodEstimateLabel => _t(
    'Estimate from per-100 g values. Saved values come from the food database.',
    'تقدير من قيم كل ١٠٠ جم. القيم المحفوظة تأتي من قاعدة بيانات الأطعمة.',
  );
  String foodPortionGrams(String name, String grams) => '$name ($grams)';

  // Search.
  String get foodSearchTitle => _t('Search foods', 'البحث عن الأطعمة');
  String get foodSearchHint => _t('Search by food name', 'ابحث باسم الطعام');
  String get foodSearchMin =>
      _t('Type at least 2 characters.', 'اكتب حرفين على الأقل.');
  String get foodSearchNone => _t('No foods found', 'لا توجد أطعمة');
  String get foodSearchNoneSub => _t(
    'Try another spelling or describe it with Spartan AI.',
    'جرّب كتابة أخرى أو صفه عبر سبارتان AI.',
  );
  String foodPer100(String kcal) => _t('$kcal per 100 g', '$kcal لكل ١٠٠ جم');
  String get foodUnreviewed => _t('Unreviewed', 'غير مراجَع');
  String get foodVerified => _t('Reviewed', 'تمت مراجعته');
  String foodSource(String source) => _t(
    'Source: ${foodSourceLabel(source)}',
    'المصدر: ${foodSourceLabel(source)}',
  );

  /// Label for a server food source (`FoodRecordSource`); never a raw token.
  String foodSourceLabel(String source) => switch (source) {
    'usda_fdc' => _t('USDA FoodData Central', 'قاعدة بيانات USDA للأغذية'),
    'admin' => _t('One More Rep team', 'فريق One More Rep'),
    'recipe' => _t('Recipe', 'وصفة'),
    'owner_dataset' => _t('Curated dataset', 'مجموعة بيانات منتقاة'),
    _ => _t('Other source', 'مصدر آخر'),
  };
  String foodQualityLabel(String? quality) => switch (quality) {
    // Values sent by the API (backend FoodDataQuality enum).
    'measured' => _t('Measured', 'مُقاس'),
    'estimate' => _t('Estimate', 'تقديري'),
    'calculated' => _t('Calculated', 'محسوب'),
    // Never show a raw API token (e.g. an unknown future value) to the user.
    _ => _t('Unknown quality', 'جودة غير معروفة'),
  };

  // AI describe.
  String get foodAiEntry =>
      _t('Describe with Spartan AI', 'صِف وجبتك مع سبارتان AI');
  String get foodAiTitle => _t('Describe your meal', 'صِف وجبتك');
  String get foodAiHint =>
      _t('e.g. 2 eggs and a slice of toast', 'مثال: بيضتان وشريحة توست');
  String get foodAiAnalyze => _t('Analyze', 'تحليل');
  String get foodAiDisclaimer => _t(
    'AI-extracted. Nutrition values come from the food database.',
    'استخراج بالذكاء الاصطناعي. القيم الغذائية تأتي من قاعدة بيانات الأطعمة.',
  );
  String get foodAiNotSaved =>
      _t('Nothing is saved until you confirm.', 'لن يتم حفظ أي شيء حتى تؤكد.');
  String get foodAiQuestions => _t('Spartan AI asks', 'سبارتان AI يسأل');
  String get foodAiChooseFood => _t('Choose the food', 'اختر الطعام');
  String get foodAiQuantityNeeded => _t('Enter an amount', 'أدخل الكمية');
  String get foodAiPortionNeeded =>
      _t('Choose a portion or grams', 'اختر حصة أو جرامات');
  String get foodAiRemoveLine => _t('Remove this item', 'إزالة هذا العنصر');
  String get foodAiConfirm => _t('Confirm and save', 'تأكيد وحفظ');
  String get foodAiSearchManually =>
      _t('Search food manually', 'ابحث عن الطعام يدويًا');
  String get foodAiNoItems => _t('No items to save', 'لا توجد عناصر للحفظ');
  String get foodAiSaved => _t('Meal saved', 'تم حفظ الوجبة');

  // Failures.
  String get foodAddManually => _t('Add food manually', 'أضف الطعام يدويًا');
  String foodRetryIn(int seconds) => _t(
    'Retry in $seconds s',
    'أعد المحاولة بعد ${toArabicIndicDigits('$seconds')} ث',
  );

  String foodFailureText(FoodLogFailure failure) => switch (failure.kind) {
    FoodLogFailureKind.aiUnavailable => _t(
      'Spartan AI is not available right now. Add food manually.',
      'سبارتان AI غير متاح الآن. أضف الطعام يدويًا.',
    ),
    FoodLogFailureKind.aiTimeout => _t(
      'Spartan AI took too long to answer. Try again or add food manually.',
      'استغرق سبارتان AI وقتًا طويلًا. حاول مجددًا أو أضف الطعام يدويًا.',
    ),
    FoodLogFailureKind.busy => _t(
      'Spartan AI is busy. Try again shortly or add food manually.',
      'سبارتان AI مشغول. حاول بعد قليل أو أضف الطعام يدويًا.',
    ),
    FoodLogFailureKind.aiInvalidOutput => _t(
      'Spartan AI could not read that. Try again or add food manually.',
      'تعذّر على سبارتان AI فهم ذلك. حاول مجددًا أو أضف الطعام يدويًا.',
    ),
    FoodLogFailureKind.notFound => _t(
      'This description expired. Describe your meal again.',
      'انتهت صلاحية هذا الوصف. صِف وجبتك مرة أخرى.',
    ),
    FoodLogFailureKind.subscriptionExpired => subRequiredBody,
    FoodLogFailureKind.network => localizedError(
      failure.message ?? errorGeneric,
    ),
    FoodLogFailureKind.featureRequired => featureRequiredTitle(failure.feature),
    FoodLogFailureKind.validation ||
    FoodLogFailureKind.other => localizedError(failure.message ?? errorGeneric),
  };
}
