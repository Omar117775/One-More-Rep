import 'app_strings.dart';

/// Copy for the server-priced checkout (voucher, test-mode payment), payment statuses,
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
  String get checkoutMethodCard => _t('Card', 'بطاقة');
  String get checkoutMethodWallet => _t('Wallet', 'محفظة إلكترونية');
  String get checkoutMethodFullyDiscounted =>
      _t('Fully discounted', 'مخفّض بالكامل');
  String get checkoutMethodLegacy => _t('Manual payment', 'دفع يدوي');

  // Checkout (server quote, voucher, test-mode payment).
  String get checkoutReview => _t('Order summary', 'ملخص الطلب');
  String get checkoutLoadFailed => _t(
    'Could not load the price. Check your connection and try again.',
    'تعذّر تحميل السعر. تحقق من اتصالك وحاول مرة أخرى.',
  );
  String get checkoutDiscount => _t('Discount', 'الخصم');
  String get checkoutVoucherInvalid =>
      _t('This voucher code is not valid', 'رمز القسيمة هذا غير صالح');
  String checkoutVoucherApplied(String code) =>
      _t('Voucher applied: $code', 'تم تطبيق القسيمة: $code');
  String get checkoutVoucherRemove => _t('Remove voucher', 'إزالة القسيمة');
  String get checkoutActivateFree => _t('Activate for free', 'فعّل مجانًا');
  String get checkoutContinue =>
      _t('Continue to test payment', 'المتابعة إلى الدفع التجريبي');
  String get checkoutTestBanner => _t(
    'Test mode — no real payment, no card needed',
    'وضع تجريبي — لا يوجد دفع حقيقي ولا حاجة لبطاقة',
  );
  String get checkoutTestTitle => _t('Test payment', 'دفع تجريبي');
  String get checkoutSimulateSuccess =>
      _t('Simulate successful payment', 'محاكاة دفع ناجح');
  String get checkoutSimulateDecline =>
      _t('Simulate declined payment', 'محاكاة دفع مرفوض');
  String get checkoutDeclined => _t(
    'The test payment was declined. You can try again.',
    'تم رفض الدفع التجريبي. يمكنك المحاولة مرة أخرى.',
  );
  String get checkoutUnavailable => _t(
    'Payments are not available right now. Please try again later.',
    'الدفع غير متاح حاليًا. يرجى المحاولة لاحقًا.',
  );
  String get checkoutRateLimited => _t(
    'Too many attempts. Please wait a moment and try again.',
    'محاولات كثيرة. انتظر قليلًا ثم حاول مرة أخرى.',
  );
  String get checkoutConflict => _t(
    'This order changed. Please try again.',
    'تغيّر هذا الطلب. يرجى المحاولة مرة أخرى.',
  );
  String get checkoutGatewayError => _t(
    'The payment service had a problem. Please try again.',
    'حدثت مشكلة في خدمة الدفع. يرجى المحاولة مرة أخرى.',
  );
  String get checkoutNotFound => _t(
    'This payment could not be found.',
    'تعذّر العثور على عملية الدفع هذه.',
  );
  String get checkoutFailed => _t(
    'The payment could not be completed. Please try again.',
    'تعذّر إتمام الدفع. يرجى المحاولة مرة أخرى.',
  );
  String get checkoutSuccessTitle => _t('All set', 'تم بنجاح');
  String get checkoutSuccessBody =>
      _t('Your purchase is confirmed.', 'تم تأكيد عملية الشراء.');
  String checkoutReceipt(String number) =>
      _t('Receipt $number', 'الإيصال $number');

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
  String get checkoutActBody =>
      _t('Choose a plan to activate your account.', 'اختر خطة لتفعيل حسابك.');
}
