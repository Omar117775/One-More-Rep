import 'app_strings.dart';

/// Copy for the available-meals picker in the nutrition plan builder.
extension NutritionPickerStrings on AppStrings {
  bool get _ar => localeName == 'ar';

  String _t(String en, String ar) => _ar ? ar : en;

  String get mealPickerAddFromList =>
      _t('Add from available meals', 'إضافة من الوجبات المتاحة');

  String get mealPickerTitle => _t('Available meals', 'الوجبات المتاحة');
  String get mealPickerSearchHint => _t('Search foods', 'ابحث عن طعام');
  String get mealPickerRecentlyUsed => _t('Recently used', 'استخدمته مؤخرًا');
  String get mealPickerEmptyTitle =>
      _t('No foods found', 'لم يتم العثور على أطعمة');
  String get mealPickerEmptyBody => _t(
    'Try another spelling or add a custom food.',
    'جرّب كتابة مختلفة أو أضف طعامًا مخصصًا.',
  );
  String get mealPickerLoadMore => _t('Load more', 'عرض المزيد');
  String get mealPickerAmountTitle => _t('Choose amount', 'اختر الكمية');
  String get mealPickerPortionLabel => _t('Serving', 'الحصة');
  String get mealPickerGramsOption => _t('Grams', 'جرامات');
  String get mealPickerPortionCount => _t('Number of servings', 'عدد الحصص');
  String get mealPickerGramsField => _t('Amount (g)', 'الكمية (جم)');
  String get mealPickerEstimateTitle =>
      _t('Estimate (not final)', 'تقدير (غير نهائي)');
  String get mealPickerEstimateNote => _t(
    'Estimated values. Final values are calculated when you save.',
    'قيم تقديرية. تُحسب القيم النهائية عند الحفظ.',
  );
  String get mealPickerServerValues =>
      _t('Calculated by the server', 'محسوبة من الخادم');
  String get mealPickerAdd => _t('Add to meal', 'إضافة إلى الوجبة');
  String get mealPickerInvalidAmount =>
      _t('Enter an amount above zero.', 'أدخل كمية أكبر من صفر.');
  String get mealPickerFromList =>
      _t('From available meals', 'من الوجبات المتاحة');
  String mealPickerPortionOption(String name, String grams) =>
      _t('$name ($grams)', '$name ($grams)');
}
