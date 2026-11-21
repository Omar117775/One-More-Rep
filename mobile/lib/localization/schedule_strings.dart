import 'app_strings.dart';

/// Extra schedule copy (EN/AR), kept beside [AppStrings] so the large
/// constructor table stays untouched.
extension ScheduleStrings on AppStrings {
  bool get _ar => localeName == 'ar';

  String _t(String en, String ar) => _ar ? ar : en;

  /// A rest-day entry is removable, but it is not a workout (QA D17).
  String get scheduleRemoveRestDay => _t('Remove rest day', 'إزالة يوم الراحة');
  String get scheduleRemoveRestDayConfirm => _t(
    'Remove this rest day from your schedule?',
    'إزالة يوم الراحة هذا من جدولك؟',
  );
}
