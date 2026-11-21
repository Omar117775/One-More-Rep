import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/features/schedule/schedule_entry.dart';
import 'package:mobile/features/schedule/schedule_screen.dart';
import 'package:mobile/localization/app_strings.dart';
import 'package:mobile/localization/schedule_strings.dart';

/// QA D17 (2026-11-11): every generated rest day offered "Cancel workout".
void main() {
  test(
    'D17: rest days say "Remove rest day"; workouts keep "Cancel workout"',
    () {
      const en = AppStrings.english;
      expect(
        scheduleCancelLabel(en, ScheduleStatus.restDay),
        en.scheduleRemoveRestDay,
      );
      expect(
        scheduleCancelLabel(en, ScheduleStatus.restDay),
        'Remove rest day',
      );
      expect(
        scheduleCancelLabel(en, ScheduleStatus.scheduled),
        en.scheduleCancelEntry,
      );

      const ar = AppStrings.arabic;
      expect(
        scheduleCancelLabel(ar, ScheduleStatus.restDay),
        'إزالة يوم الراحة',
      );
      expect(
        scheduleCancelLabel(ar, ScheduleStatus.scheduled),
        ar.scheduleCancelEntry,
      );
    },
  );
}
