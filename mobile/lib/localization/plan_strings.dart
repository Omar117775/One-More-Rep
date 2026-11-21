import 'app_strings.dart';

/// Copy for the plan-based subscription flow (EN/AR): plans list, plan detail
/// with payment instructions and code entry, feature gating. Kept beside
/// [AppStrings] so the large constructor table stays untouched.
extension PlanStrings on AppStrings {
  bool get _ar => localeName == 'ar';

  String _t(String en, String ar) => _ar ? ar : en;

  // Plans list.
  String get planChooseTitle => _t('Choose your plan', 'اختر خطتك');
  String get planChooseBody => _t(
    'Pick a plan and pay securely online. Your subscription starts as soon as the payment is confirmed.',
    'اختر خطة وادفع بأمان عبر الإنترنت. يبدأ اشتراكك فور تأكيد الدفع.',
  );
  String get planChoose => _t('Choose plan', 'اختر الخطة');
  String get planBadgeWorkout => _t('Workout', 'التمارين');
  String get planBadgeNutrition => _t('Nutrition', 'التغذية');
  String get planIncludesLabel => _t('Includes', 'تشمل');
  String get plansNoneTitle =>
      _t('No plans available right now', 'لا توجد خطط متاحة حاليًا');
  String get plansNoneBody =>
      _t('Please check again later.', 'يرجى المحاولة مرة أخرى لاحقًا.');

  // Plan detail.
  String get planBack => _t('Back to plans', 'العودة إلى الخطط');
  String get planYourPlan => _t('Your plan', 'خطتك');
  String get planPayOutside => _t(
    'Payment is completed outside the app. After you pay you receive an activation code for this plan.',
    'يتم الدفع خارج التطبيق. بعد الدفع تحصل على رمز تفعيل لهذه الخطة.',
  );
  String get planCodeTitle =>
      _t('Enter your activation code', 'أدخل رمز التفعيل');
  String get planRedeemCta => _t('Activate this plan', 'فعّل هذه الخطة');
  String get planCodeSingleUse => _t(
    'Each code can be used once and works only for the plan you selected.',
    'يمكن استخدام كل رمز مرة واحدة فقط، ويعمل مع الخطة التي اخترتها فقط.',
  );
  String get planClearCode => _t('Clear code', 'مسح الرمز');
  String get planMismatch => _t(
    'This code belongs to a different plan. Go back and choose the plan your code is for, or check the code.',
    'هذا الرمز يخص خطة مختلفة. ارجع واختر الخطة الخاصة برمزك، أو تحقق من الرمز.',
  );
  String get planVerifyHint => _t(
    'Your email is not verified yet. Verify it to activate.',
    'لم يتم التحقق من بريدك الإلكتروني بعد. تحقق منه لإتمام التفعيل.',
  );

  // Success.
  String get planSuccessTitle => _t('Plan activated', 'تم تفعيل الخطة');
  String planActiveUntil(String date) =>
      _t('Active until $date', 'نشطة حتى $date');
  String get planDone => _t('Done', 'تم');

  // Entry points.
  String get planRenewTitle => _t('Renew / extend', 'تجديد / تمديد');
  String get planRenewSub =>
      _t('See the plans and pay online', 'اطلع على الخطط وادفع عبر الإنترنت');
  String get planCurrentIncludes =>
      _t('Included in your plan', 'ما تشمله خطتك');

  // Feature gating (403 subscription_feature_required).
  String featureName(String? feature) => switch (feature) {
    'nutrition' => planBadgeNutrition,
    'workout' => planBadgeWorkout,
    _ => _t('this feature', 'هذه الميزة'),
  };
  String featureRequiredTitle(String? feature) {
    final name = featureName(feature);
    return _t("Your plan doesn't include $name", 'خطتك لا تشمل $name');
  }

  String get featureRequiredBody => _t(
    'Choose a plan that includes it to keep going.',
    'اختر خطة تشمله لتواصل.',
  );
  String get featureViewPlans => _t('View plans', 'عرض الخطط');
}
