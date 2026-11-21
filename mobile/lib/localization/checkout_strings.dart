import 'app_strings.dart';

/// Copy for the online (Paymob) checkout, payment statuses, receipts and the
/// legacy activation-code entry (EN/AR). Kept beside [AppStrings] so the
/// large constructor table stays untouched.
extension CheckoutStrings on AppStrings {
  bool get _ar => localeName == 'ar';

  String _t(String en, String ar) => _ar ? ar : en;

  // Price summary.
  String get checkoutPrice => _t('Price', 'السعر');
  String get checkoutDiscount => _t('Discount', 'الخصم');
  String checkoutVoucherLine(String code, String percent) =>
      _t('Voucher $code ($percent%)', 'قسيمة $code ($percent%)');
  String get checkoutTotalDue => _t('Total due', 'المبلغ المستحق');
  String get checkoutNothingDue => _t(
    'Nothing to pay. This voucher covers the full price.',
    'لا يوجد مبلغ مستحق. تغطي هذه القسيمة السعر بالكامل.',
  );
  String get checkoutServerNote => _t(
    'Prices and discounts are confirmed by our servers.',
    'تؤكد خوادمنا الأسعار والخصومات.',
  );

  // Voucher.
  String get checkoutVoucherTitle => _t('Discount voucher', 'قسيمة الخصم');
  String get checkoutVoucherLabel => _t('Voucher code', 'رمز القسيمة');
  String get checkoutVoucherEmpty =>
      _t('Enter a voucher code.', 'أدخل رمز القسيمة.');
  String get checkoutVoucherApply => _t('Apply', 'تطبيق');
  String get checkoutVoucherRemove => _t('Remove voucher', 'إزالة القسيمة');
  String get checkoutVoucherInvalid => _t(
    'This voucher cannot be used for this purchase.',
    'لا يمكن استخدام هذه القسيمة في هذه العملية.',
  );
  String checkoutVoucherApplied(String code, String percent) => _t(
    'Voucher $code applied: $percent% off',
    'تم تطبيق القسيمة $code: خصم $percent%',
  );

  // Method and actions.
  String get checkoutMethodTitle => _t('Payment method', 'طريقة الدفع');
  String get checkoutMethodCard => _t('Card', 'بطاقة');
  String get checkoutMethodWallet => _t('Wallet', 'محفظة إلكترونية');
  String get checkoutMethodFullyDiscounted =>
      _t('Fully discounted', 'مخفّض بالكامل');
  String get checkoutMethodLegacy => _t('Manual payment', 'دفع يدوي');
  String checkoutPay(String amount) => _t('Pay $amount', 'ادفع $amount');
  String get checkoutActivate => _t('Activate subscription', 'فعّل الاشتراك');
  String get checkoutSecureNote => _t(
    'You will pay on a secure Paymob page in your browser. Card details never enter this app.',
    'ستدفع عبر صفحة Paymob الآمنة في متصفحك. لا تُدخل بيانات البطاقة في هذا التطبيق.',
  );
  String get checkoutLoadFailed => _t(
    'Could not load the price. Please try again.',
    'تعذّر تحميل السعر. يرجى المحاولة مرة أخرى.',
  );

  // Pending.
  String get checkoutPendingTitle => _t('Waiting for payment', 'بانتظار الدفع');
  String get checkoutPendingBody => _t(
    'Finish the payment in your browser, then come back. We confirm it with our servers; returning to the app alone does not activate anything.',
    'أكمل الدفع في متصفحك ثم عد إلى التطبيق. نتحقق منه عبر خوادمنا؛ العودة إلى التطبيق وحدها لا تفعّل شيئًا.',
  );
  String get checkoutChecking =>
      _t('Checking payment status…', 'جارٍ التحقق من حالة الدفع…');
  String get checkoutStillProcessing => _t(
    'Still processing. This can take a moment. Tap the button to check again.',
    'ما زال قيد المعالجة وقد يستغرق لحظات. اضغط الزر للتحقق مرة أخرى.',
  );
  String get checkoutCheckStatus => _t(
    'I have completed payment / Check status',
    'أكملت الدفع / تحقق من الحالة',
  );
  String get checkoutAttemptDeclined => _t(
    'The last attempt was declined. You can try again in the checkout page or wait.',
    'تم رفض المحاولة الأخيرة. يمكنك المحاولة مرة أخرى في صفحة الدفع أو الانتظار.',
  );
  String get checkoutOpenAgain => _t('Open payment page', 'افتح صفحة الدفع');
  String get checkoutLaunchFailed => _t(
    'Could not open the browser. Tap "Open payment page" to try again.',
    'تعذّر فتح المتصفح. اضغط «افتح صفحة الدفع» للمحاولة مرة أخرى.',
  );
  String get checkoutStatusNetwork => _t(
    'Could not reach the server to check. Your payment is safe; try again shortly.',
    'تعذّر الوصول إلى الخادم للتحقق. دفعتك آمنة؛ حاول مرة أخرى بعد قليل.',
  );

  // Results.
  String get checkoutSuccessTitle => _t('Payment confirmed', 'تم تأكيد الدفع');
  String get checkoutActivatedTitle =>
      _t('Subscription activated', 'تم تفعيل الاشتراك');
  String checkoutReceiptNumber(String number) =>
      _t('Receipt $number', 'الإيصال $number');
  String get checkoutFailedTitle => _t('Payment failed', 'فشلت عملية الدفع');
  String get checkoutFailedBody => _t(
    'The payment was not completed. You can try again.',
    'لم تكتمل عملية الدفع. يمكنك المحاولة مرة أخرى.',
  );
  String get checkoutCanceledTitle => _t('Payment canceled', 'تم إلغاء الدفع');
  String get checkoutCanceledBody => _t(
    'The payment was canceled. You can try again.',
    'تم إلغاء الدفع. يمكنك المحاولة مرة أخرى.',
  );
  String get checkoutExpiredTitle => _t('Payment expired', 'انتهت مهلة الدفع');
  String get checkoutExpiredBody => _t(
    'The payment window closed. Start again to get a new payment page.',
    'انتهت مهلة الدفع. ابدأ من جديد للحصول على صفحة دفع جديدة.',
  );
  String get checkoutTryAgain => _t('Try again', 'حاول مرة أخرى');

  // Cancel checkout.
  String get checkoutCancel => _t('Cancel checkout', 'إلغاء عملية الدفع');
  String get checkoutCancelConfirmTitle =>
      _t('Cancel this checkout?', 'إلغاء عملية الدفع؟');
  String get checkoutCancelConfirmBody => _t(
    'The payment page will stop working. You can start a new checkout afterwards.',
    'ستتوقف صفحة الدفع عن العمل. يمكنك بدء عملية دفع جديدة بعد ذلك.',
  );
  String get checkoutCancelConfirm => _t('Cancel checkout', 'إلغاء الدفع');
  String get checkoutCancelKeep => _t('Keep waiting', 'متابعة الانتظار');
  String get checkoutCancelNotPossible => _t(
    'This payment can no longer be canceled. Its status was refreshed.',
    'لم يعد بالإمكان إلغاء هذه الدفعة. تم تحديث حالتها.',
  );

  // Issues.
  String get checkoutPaymentsUnavailable => _t(
    'Online payment is not available right now. Please try again later.',
    'الدفع الإلكتروني غير متاح حاليًا. يرجى المحاولة لاحقًا.',
  );
  String get checkoutGatewayError => _t(
    'The payment service had a problem. Please try again.',
    'حدثت مشكلة في خدمة الدفع. يرجى المحاولة مرة أخرى.',
  );
  String get checkoutNetworkRetry => _t(
    'No connection. Tap again to retry; you will not be charged twice.',
    'لا يوجد اتصال. اضغط مرة أخرى لإعادة المحاولة؛ لن يتم خصم المبلغ مرتين.',
  );
  String get checkoutThrottled => _t(
    'Too many attempts. Please wait a moment and try again.',
    'محاولات كثيرة. يرجى الانتظار قليلًا ثم المحاولة مرة أخرى.',
  );
  String get checkoutConflict => _t(
    'This purchase changed. Please review it and try again.',
    'تغيّرت هذه العملية. يرجى مراجعتها والمحاولة مرة أخرى.',
  );
  String get checkoutForbidden => _t(
    'This account cannot make this purchase. Verify your email or contact support.',
    'لا يمكن لهذا الحساب إتمام هذه العملية. تحقق من بريدك الإلكتروني أو تواصل مع الدعم.',
  );
  String get checkoutRetired =>
      _t('This option is no longer available.', 'لم يعد هذا الخيار متاحًا.');
  String get checkoutGenericError => _t(
    'Something went wrong. Please try again.',
    'حدث خطأ ما. يرجى المحاولة مرة أخرى.',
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
    'Choose a plan and pay securely online. Your account is activated as soon as the payment is confirmed.',
    'اختر خطة وادفع بأمان عبر الإنترنت. يتم تفعيل حسابك فور تأكيد الدفع.',
  );
}
