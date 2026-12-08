import 'app_strings.dart';

/// Copy for local reminders (EN/AR): notification texts, which carry no
/// personal or health data, and the reminder settings screen.
extension ReminderStrings on AppStrings {
  bool get _ar => localeName == 'ar';

  String _t(String en, String ar) => _ar ? ar : en;

  // Notification texts.
  String get remWorkoutTitle =>
      _t("Time for today's workout 💪", 'معاد تمرينك النهارده 💪');
  String get remWorkoutBody => _t(
    'One more rep starts with the first one.',
    'العدّة الزيادة بتبدأ بأول عدّة.',
  );
  String get remMealTitle => _t('Log your meal', 'سجّل وجبتك');
  String remMealBody(String meal) =>
      _t('Add your $meal to the food log.', 'أضف $meal إلى سجل الطعام.');
  String remMealPlanBody(String meal) => _t(
    'Time for $meal. Mark it as eaten in your food log.',
    'حان وقت $meal. سجّلها كمتناولة في سجل الطعام.',
  );
  String get remMealBreakfast => _t('breakfast', 'الفطار');
  String get remMealLunch => _t('lunch', 'الغدا');
  String get remMealDinner => _t('dinner', 'العشا');
  String get remWaterTitle => _t('Drink some water 💧', 'اشرب مية 💧');
  String get remWaterBody =>
      _t('A glass now keeps you on track.', 'كوباية دلوقتي تخليك على الطريق.');
  String remWaterRemainingBody(String amount) => _t(
    "$amount left to reach today's goal.",
    'متبقي $amount لبلوغ هدف اليوم.',
  );
  String get remWeighInTitle => _t('Weekly weigh-in', 'الوزن الأسبوعي');
  String get remWeighInBody =>
      _t('Record this week\'s measurements.', 'سجّل قياسات الأسبوع ده.');
  String get remSubscriptionTitle =>
      _t('Your plan ends soon', 'خطتك هتخلص قريب');
  String remSubscriptionBody(int days) => days == 1
      ? _t(
          'Your plan ends tomorrow. Renew to keep going.',
          'خطتك بتخلص بكرة. جدّدها عشان تكمّل.',
        )
      : _t(
          'Your plan ends in $days days. Renew to keep going.',
          'خطتك بتخلص خلال $days أيام. جدّدها عشان تكمّل.',
        );
  String get remInactivityTitle =>
      _t('No workout in 3 days', 'مفيش تمرين من 3 أيام');
  String get remInactivityBody =>
      _t('A short session today counts.', 'جلسة قصيرة النهارده تفرق.');

  // Android channel names (shown in system settings).
  String get remChannelWorkout => _t('Workout reminders', 'تذكيرات التمرين');
  String get remChannelMeals => _t('Meal logging', 'تسجيل الوجبات');
  String get remChannelWater => _t('Water', 'الماء');
  String get remChannelWeighIn => _t('Weekly weigh-in', 'الوزن الأسبوعي');
  String get remChannelSubscription => _t('Subscription', 'الاشتراك');
  String get remChannelInactivity => _t('Activity nudges', 'تذكيرات النشاط');

  // Settings screen.
  String get remSettingsRow => _t('Reminders', 'التذكيرات');
  String get remSettingsRowSub =>
      _t('Workout, meals, water, weigh-in', 'التمرين، الوجبات، الماء، الوزن');
  String get remSettingsTitle => _t('Reminders', 'التذكيرات');
  String get remSettingsIntro => _t(
    'Reminders are scheduled on this phone and work offline. They never show your weights or health details.',
    'تُجدول التذكيرات على هذا الهاتف وتعمل دون إنترنت، ولا تعرض أبدًا وزنك أو تفاصيلك الصحية.',
  );
  String get remWorkoutLabel => _t('Workout reminder', 'تذكير التمرين');
  String get remWorkoutDays => _t('Days', 'الأيام');
  String get remTime => _t('Time', 'الوقت');
  String get remMealsLabel => _t('Meal logging', 'تسجيل الوجبات');
  String get remBreakfast => _t('Breakfast', 'الإفطار');
  String get remLunch => _t('Lunch', 'الغداء');
  String get remDinner => _t('Dinner', 'العشاء');
  String get remWaterLabel => _t('Water', 'الماء');
  String remWaterEvery(int hours) => hours == 1
      ? _t('Every hour', 'كل ساعة')
      : _t('Every $hours hours', 'كل $hours ساعات');
  String get remWaterFrom => _t('From', 'من');
  String get remWaterTo => _t('To', 'إلى');
  String get remWeighInLabel => _t('Weekly weigh-in', 'الوزن الأسبوعي');
  String get remWeighInDayLabel => _t('Day', 'اليوم');
  String get remSubscriptionLabel =>
      _t('Subscription ending', 'اقتراب انتهاء الاشتراك');
  String get remSubscriptionSub =>
      _t('3 days and 1 day before', 'قبل الانتهاء بثلاثة أيام وبيوم');
  String get remInactivityLabel =>
      _t('No workout in 3 days', 'لا تمرين منذ 3 أيام');
  String get remInactivitySub => _t(
    'Moves forward every time you log a workout',
    'يتأجل كلما سجّلت تمرينًا',
  );
  String get remPermissionDenied => _t(
    'Notifications are turned off for One More Rep. Turn them on in system settings to get reminders.',
    'الإشعارات متوقفة لتطبيق One More Rep. فعّلها من إعدادات النظام لتصلك التذكيرات.',
  );
  String get remOpenSettings => _t('Open settings', 'فتح الإعدادات');

  /// Short weekday names, ISO order (Monday first).
  List<String> get remWeekdaysShort => _ar
      ? const ['اثنين', 'ثلاثاء', 'أربعاء', 'خميس', 'جمعة', 'سبت', 'أحد']
      : const ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
}
