import 'app_strings.dart';

/// Copy for account deletion, the legal section and the AI meal preview
/// (EN/AR). Kept beside [AppStrings] so the large constructor table stays
/// untouched.
extension AccountStrings on AppStrings {
  bool get _ar => localeName == 'ar';

  String _t(String en, String ar) => _ar ? ar : en;

  // Password visibility toggle: tooltip and screen-reader label.
  String get showPassword => _t('Show password', 'إظهار كلمة المرور');
  String get hidePassword => _t('Hide password', 'إخفاء كلمة المرور');

  // Legal section.
  String get legalSection => _t('Legal', 'القانونية');
  String get legalPrivacyRow => _t('Privacy Policy', 'سياسة الخصوصية');
  String get legalTermsRow => _t('Terms of Service', 'شروط الخدمة');
  String get legalUnavailable =>
      _t('Not available in this build', 'غير متاح في هذا الإصدار');

  // Account deletion entry point.
  String get deleteAccountRow => _t('Delete account', 'حذف الحساب');
  String get deleteAccountRowSub => _t(
    'Permanently delete your account and data',
    'احذف حسابك وبياناتك نهائيًا',
  );

  // Account deletion screen.
  String get deleteAccountTitle => _t('Delete account', 'حذف الحساب');
  String get deleteAccountIntro => _t(
    'Deleting your account is immediate and cannot be undone.',
    'حذف حسابك فوري ولا يمكن التراجع عنه.',
  );
  String get deleteAccountDeletedHeader =>
      _t('What will be deleted', 'ما الذي سيتم حذفه');
  String get deleteAccountDeletedBody => _t(
    'Your profile, workouts, cardio, measurements, personal records, '
        'schedule, nutrition logs and plans, custom exercises and AI '
        'conversations.',
    'ملفك الشخصي وتمارينك والكارديو والقياسات والأرقام القياسية والجدول '
        'وسجلات التغذية وخططها والتمارين المخصصة ومحادثات الذكاء الاصطناعي.',
  );
  String get deleteAccountKeptHeader =>
      _t('What is kept', 'ما الذي سيتم الاحتفاظ به');
  String get deleteAccountKeptBody => _t(
    'For legal and accounting reasons, payments, receipts, subscriptions, '
        'activation records and audit entries are kept without your name or '
        'email.',
    'لأسباب قانونية ومحاسبية، يتم الاحتفاظ بالمدفوعات والإيصالات والاشتراكات '
        'وسجلات التفعيل وسجلات التدقيق دون اسمك أو بريدك الإلكتروني.',
  );
  String get deleteAccountForfeit => _t(
    'Any remaining subscription time is forfeited.',
    'سيُفقد أي وقت متبقٍ في اشتراكك.',
  );
  String get deleteAccountPasswordLabel =>
      _t('Current password', 'كلمة المرور الحالية');
  String get deleteAccountConfirmCheck => _t(
    'I understand that my account and data will be permanently deleted.',
    'أفهم أن حسابي وبياناتي سيُحذفان نهائيًا.',
  );
  String get deleteAccountButton => _t('Delete my account', 'احذف حسابي');
  String get deleteAccountDialogTitle =>
      _t('Delete your account?', 'حذف حسابك؟');
  String get deleteAccountDialogBody => _t(
    'This is immediate and irreversible. Your data will be deleted now.',
    'هذا الإجراء فوري ولا يمكن التراجع عنه. سيتم حذف بياناتك الآن.',
  );

  // Account deletion outcomes.
  String get accountDeletedNotice =>
      _t('Your account has been deleted.', 'تم حذف حسابك.');
  String get deleteErrPassword =>
      _t('The password is incorrect.', 'كلمة المرور غير صحيحة.');
  String get deleteErrConfirm => _t(
    'Please confirm that you want to delete your account.',
    'يرجى تأكيد رغبتك في حذف حسابك.',
  );
  String get deleteErrRelationship => _t(
    'You have an active coach relationship. Please contact support to end it '
        'before deleting your account.',
    'لديك علاقة تدريب نشطة. يرجى التواصل مع الدعم لإنهائها قبل حذف حسابك.',
  );
  String get deleteErrPendingPayment => _t(
    'A payment is waiting for review. You can delete your account after it '
        'is reviewed.',
    'هناك دفعة قيد المراجعة. يمكنك حذف حسابك بعد مراجعتها.',
  );
  String get deleteErrForbidden => _t(
    'This account cannot be deleted from the app.',
    'لا يمكن حذف هذا الحساب من التطبيق.',
  );
  String get deleteErrRateLimited => _t(
    'Too many attempts. Please try again later.',
    'محاولات كثيرة. يرجى المحاولة لاحقًا.',
  );
  String get deleteErrGeneric => _t(
    'Could not delete your account. Please try again.',
    'تعذر حذف حسابك. يرجى المحاولة مرة أخرى.',
  );

  // AI meal-parse preview.
  String get foodPreviewSource =>
      _t('Calculated from the food database', 'محسوب من قاعدة بيانات الأطعمة');
}
