import 'app_strings.dart';

/// Copy for the preview-only subscription checkout, payment statuses,
/// receipts and the legacy activation-code entry (EN/AR). Kept beside
/// [AppStrings] so the large constructor table stays untouched.
extension CheckoutStrings on AppStrings {
  bool get _ar => localeName == 'ar';

  String _t(String en, String ar) => _ar ? ar : en;

  // Price summary.
  String get checkoutPrice => _t('Price', 'السعر');
  String checkoutVoucherLine(String code, String percent) =>
      _t('Voucher $code ($percent%)', 'قسيمة $code ($percent%)');
  String get checkoutTotalDue => _t('Total due', 'المبلغ المستحق');

  // Voucher.
  String get checkoutVoucherTitle => _t('Discount voucher', 'قسيمة الخصم');
  String get checkoutVoucherLabel => _t('Voucher code', 'رمز القسيمة');
  String get checkoutVoucherEmpty =>
      _t('Enter a voucher code.', 'أدخل رمز القسيمة.');
  String get checkoutVoucherApply => _t('Apply', 'تطبيق');

  // Method and actions.
  String get checkoutMethodTitle => _t('Payment method', 'طريقة الدفع');
  String get checkoutMethodCard => _t('Card', 'بطاقة');
  String get checkoutMethodWallet => _t('Wallet', 'محفظة إلكترونية');
  String get checkoutMethodFullyDiscounted =>
      _t('Fully discounted', 'مخفّض بالكامل');
  String get checkoutMethodLegacy => _t('Manual payment', 'دفع يدوي');
  String checkoutPay(String amount) => _t('Pay $amount', 'ادفع $amount');

  // Preview-only subscription experience (no payment processing).
  String get previewBadge => _t('Preview', 'معاينة');
  String get previewDialogTitle => _t('Preview', 'معاينة');
  String get previewPaymentMessage => _t(
    'Payment functionality is not available yet. This is a preview of the upcoming subscription experience.',
    'خاصية الدفع غير متاحة حاليًا. هذه معاينة لشكل نظام الاشتراكات القادم.',
  );
  String get previewDialogClose => _t('Close', 'إغلاق');
  String get previewSuccessButton =>
      _t('Preview success screen', 'معاينة شاشة النجاح');
  String get previewFailureButton =>
      _t('Preview failure screen', 'معاينة شاشة الفشل');
  String get previewBanner => _t(
    'Preview only — no payment was made and no subscription was changed',
    'معاينة فقط — لم يتم أي دفع ولم يتغير أي اشتراك',
  );
  String get previewReviewOrder => _t('Review order', 'مراجعة الطلب');
  String get previewOrderSummary => _t('Order summary', 'ملخص الطلب');
  String get previewPlanLabel => _t('Plan', 'الخطة');
  String get previewDurationLabel => _t('Duration', 'المدة');
  String get previewBackToDetails => _t('Back', 'رجوع');
  String get previewSuccessTitle =>
      _t('Payment successful', 'تمت عملية الدفع بنجاح');
  String get previewSuccessBody => _t(
    'This is how your confirmation will look once subscriptions are available.',
    'هكذا ستظهر شاشة التأكيد عند توفر الاشتراكات.',
  );
  String get previewFailureTitle => _t('Payment failed', 'فشلت عملية الدفع');
  String get previewFailureBody => _t(
    'This is how a failed payment will look once subscriptions are available.',
    'هكذا ستظهر شاشة فشل الدفع عند توفر الاشتراكات.',
  );

  // Payment statuses and receipt rows.
  String get paymentStatusPaid => _t('Paid', 'مدفوع');
  String get paymentStatusFailed => _t('Failed', 'فشل');
  String get paymentStatusExpired => _t('Expired', 'منتهي');
  String get paymentStatusCanceled => _t('Canceled', 'ملغي');
  String get paymentStatusFullyDiscounted =>
      _t('Fully discounted', 'مخفّض بالكامل');
  String get receiptStatusRow => _t('Status', 'الحالة');
  String get receiptMethodRow => _t('Payment method', 'طريقة الدفع');
  String get receiptGatewayRef => _t('Gateway reference', 'مرجع بوابة الدفع');
  String get receiptPaidAt => _t('Paid on', 'تاريخ الدفع');

  // Refunds (display only; the backend decides every amount and status).
  String get refundsTitle => _t('Refunds', 'المبالغ المستردة');
  String get refundBadgeFull => _t('Refunded', 'تم الاسترداد');
  String get refundBadgePartial => _t('Partially refunded', 'استرداد جزئي');
  String get refundStatusProcessing => _t('Processing', 'قيد المعالجة');
  String get refundStatusDone => _t('Refunded', 'تم الاسترداد');
  String get refundKindRefund => _t('Refund', 'استرداد');
  String get refundKindVoid => _t('Void', 'إلغاء المعاملة');
  String get refundedRow => _t('Refunded amount', 'المبلغ المسترد');

  // Legacy activation code entry (existing codes only).
  String get legacyCodeEntry =>
      _t('Have an existing activation code?', 'لديك رمز تفعيل حالي؟');
  String get legacyCodeHide => _t('Hide', 'إخفاء');
  String get legacyCodeNote => _t(
    'Only codes you already received can be redeemed. New codes are no longer issued.',
    'يمكن استخدام الرموز التي حصلت عليها مسبقًا فقط. لم تعد رموز جديدة تُصدر.',
  );
  String get checkoutActBody => _t(
    'Choose a plan to explore the upcoming subscription experience. Payments are not available yet.',
    'اختر خطة لاستكشاف نظام الاشتراكات القادم. الدفع غير متاح حاليًا.',
  );
}
