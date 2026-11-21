import 'app_strings.dart';

/// Copy for registration and the activation gate (EN/AR). Kept beside
/// [AppStrings] so the large constructor table stays untouched.
extension ActivationStrings on AppStrings {
  bool get _ar => localeName == 'ar';

  String _t(String en, String ar) => _ar ? ar : en;

  // Registration.
  String get registerCreateAccount => _t('Create account', 'إنشاء حساب');
  String get registerTitle => _t('Create your account', 'أنشئ حسابك');
  String get registerSubtitle => _t(
    'Join One More Rep as a trainee. It takes a minute.',
    'انضم إلى One More Rep كمتدرب. تستغرق دقيقة واحدة.',
  );
  String get registerName => _t('Full name', 'الاسم الكامل');
  String get registerConfirmPassword =>
      _t('Confirm password', 'تأكيد كلمة المرور');
  String get registerAcceptPrefix => _t('I accept the ', 'أوافق على ');
  String get registerTermsLabel => _t('Terms of Service', 'شروط الخدمة');
  String get registerAnd => _t(' and the ', ' و');
  String get registerPrivacyLabel => _t('Privacy Policy', 'سياسة الخصوصية');
  String get registerHaveAccount =>
      _t('Already have an account? Sign in', 'لديك حساب؟ سجّل الدخول');
  String get registerErrName => _t(
    'Enter your name (2 to 120 characters).',
    'أدخل اسمك (من ٢ إلى ١٢٠ حرفًا).',
  );
  String get registerErrPassword => _t(
    'Use at least 10 characters with letters and numbers.',
    'استخدم ١٠ أحرف على الأقل مع حروف وأرقام.',
  );
  String get registerErrMismatch =>
      _t('Passwords do not match.', 'كلمتا المرور غير متطابقتين.');
  String get registerErrTerms =>
      _t('Accept the terms to continue.', 'وافق على الشروط للمتابعة.');
  String get registerRateLimited => _t(
    'Too many attempts. Please try again later.',
    'محاولات كثيرة. يرجى المحاولة لاحقًا.',
  );
  String get registerFailed => _t(
    'Could not create your account. Please try again.',
    'تعذر إنشاء حسابك. يرجى المحاولة مرة أخرى.',
  );

  // Activation screen.
  String get actTitle => _t('Activate your account', 'فعّل حسابك');
  String get actSubtitle => _t(
    'One step before you start training.',
    'خطوة واحدة قبل أن تبدأ التدريب.',
  );
  String get actWhyTitle => _t('Why activation?', 'لماذا التفعيل؟');
  String get actWhyBody => _t(
    'Activate your account by choosing a plan and paying securely online. Your data is saved until you do.',
    'فعّل حسابك باختيار خطة والدفع بأمان عبر الإنترنت. بياناتك محفوظة حتى تفعل ذلك.',
  );

  // Code entry.
  String get actCodeTitle => _t('Have your code?', 'لديك الرمز؟');
  String get actCodeLabel => _t('Activation code', 'رمز التفعيل');
  String get actCodeEmpty => _t('Enter your code.', 'أدخل الرمز.');
  String get actRedeemCta => _t('Activate', 'تفعيل');
  String get actCodeInvalid => _t(
    'This code is invalid or has expired.',
    'هذا الرمز غير صالح أو منتهي الصلاحية.',
  );
  String get actLockout => _t(
    'Too many attempts. Please wait a while before trying again.',
    'محاولات كثيرة. يرجى الانتظار قليلًا قبل المحاولة مرة أخرى.',
  );

  // Email verification.
  String get actVerifyTitle =>
      _t('Verify your email first', 'تحقق من بريدك الإلكتروني أولًا');
  String get actVerifyBody => _t(
    'We sent a verification link to your email. Open it, then come back to choose your plan.',
    'أرسلنا رابط تحقق إلى بريدك الإلكتروني. افتحه ثم عد لاختيار خطتك.',
  );
  String get actVerifyResend =>
      _t('Resend verification email', 'إعادة إرسال رسالة التحقق');
  String get actVerifySent =>
      _t('Verification email sent.', 'تم إرسال رسالة التحقق.');
  String get actVerifyRefresh =>
      _t("I've verified my email", 'لقد تحققت من بريدي');
  String get actVerifyStill => _t(
    'Your email is not verified yet.',
    'لم يتم التحقق من بريدك الإلكتروني بعد.',
  );

  // Success moment.
  String get actSuccessTitle => _t('Your account is active', 'حسابك مفعّل');
  String get actSuccessBody => _t(
    'Welcome to One More Rep. Everything is unlocked.',
    'مرحبًا بك في One More Rep. تم فتح كل شيء.',
  );
  String get actEnter => _t('Enter the app', 'ادخل إلى التطبيق');
}
