import 'app_strings.dart';

/// Copy for the 7-screen onboarding (EN/AR). Kept beside [AppStrings] so the
/// large constructor table stays untouched.
extension OnboardingStrings on AppStrings {
  bool get _ar => localeName == 'ar';

  String _t(String en, String ar) => _ar ? ar : en;

  int get onboardingSlideCount => 7;

  String get onbPrevious => _t('Previous', 'السابق');
  String get onbGetStarted => _t('Get Started', 'ابدأ الآن');

  /// Progress announcement; `{n}` and `{total}` are replaced by the caller.
  String get onbStepOf => _t('Step {n} of {total}', 'الخطوة {n} من {total}');

  String get onbReplay => _t('Replay onboarding', 'إعادة عرض المقدمة');
  String get onbReplaySub => _t(
    'See the introduction to One More Rep again',
    'شاهد مقدمة One More Rep مرة أخرى',
  );

  String onbTitle(int index) => switch (index) {
    0 => _t('Welcome to One More Rep', 'مرحبا بك في One More Rep'),
    1 => _t('Train With a Coach', 'تدرب مع مدرب'),
    2 => _t('Independent Workout Plans', 'خطط تمرين مستقلة'),
    3 => _t(
      'Exercise Tracking & Performance Progress',
      'تتبع التمارين وتطور الأداء',
    ),
    4 => _t('Nutrition Planning', 'تخطيط التغذية'),
    5 => _t('Chat with Spartan AI', 'تحدث مع Spartan AI'),
    _ => _t('Your Personal Fitness Journey', 'رحلتك الشخصية في اللياقة'),
  };

  String onbDescription(int index) => switch (index) {
    0 => _t(
      'Your premium fitness companion for training, nutrition and progress, '
          'built around one idea: one more rep.',
      'رفيقك الراقي للتدريب والتغذية والتقدم، مبني على فكرة واحدة: تكرار '
          'إضافي واحد.',
    ),
    1 => _t(
      'Connect with a coach who builds your plan, reviews your sessions and '
          'keeps you accountable.',
      'تواصل مع مدرب يبني خطتك ويراجع جلساتك ويبقيك ملتزما.',
    ),
    2 => _t(
      'No coach? Build your own programs from the exercise library and '
          'schedule them your way.',
      'ليس لديك مدرب؟ ابنِ برامجك بنفسك من مكتبة التمارين ونظمها كما تشاء.',
    ),
    3 => _t(
      'Log every set, rep and weight, then watch your records and trends '
          'show how far you have come.',
      'سجل كل مجموعة وتكرار ووزن، وراقب أرقامك القياسية واتجاهاتك لترى '
          'مدى تقدمك.',
    ),
    4 => _t(
      'Follow nutrition plans with clear calories and macros that match '
          'your goals.',
      'اتبع خطط تغذية بسعرات وعناصر غذائية واضحة تناسب أهدافك.',
    ),
    5 => _t(
      'Ask Spartan AI for guidance and ideas. Its suggestions are advice, '
          'not a replacement for your verified data.',
      'اسأل Spartan AI عن الإرشاد والأفكار. اقتراحاته نصائح وليست بديلا '
          'عن بياناتك الموثقة.',
    ),
    _ => _t(
      'Every session adds to your story. Continue to sign in or create an '
          'account to begin.',
      'كل جلسة تضيف إلى قصتك. تابع لتسجيل الدخول أو إنشاء حساب والبدء.',
    ),
  };

  /// Text alternative of the illustration on screen [index].
  String onbIllustration(int index) => switch (index) {
    0 => _t(
      'Illustration: a Spartan helmet above a barbell',
      'رسم توضيحي: خوذة سبارتية فوق بار حديد',
    ),
    1 => _t(
      'Illustration: a coach and a trainee with a training checklist',
      'رسم توضيحي: مدرب ومتدرب مع قائمة تدريب',
    ),
    2 => _t(
      'Illustration: a weekly workout plan with a highlighted day',
      'رسم توضيحي: خطة تمرين أسبوعية مع يوم مميز',
    ),
    3 => _t(
      'Illustration: rising progress bars with a personal record star',
      'رسم توضيحي: أعمدة تقدم صاعدة مع نجمة رقم قياسي',
    ),
    4 => _t(
      'Illustration: a plate with macro nutrient rings, fork and knife',
      'رسم توضيحي: طبق مع حلقات العناصر الغذائية وشوكة وسكين',
    ),
    5 => _t(
      'Illustration: a chat between you and Spartan AI',
      'رسم توضيحي: محادثة بينك وبين Spartan AI',
    ),
    _ => _t(
      'Illustration: a winding path up a mountain to a flag',
      'رسم توضيحي: طريق متعرج إلى قمة جبل وعلم',
    ),
  };
}
