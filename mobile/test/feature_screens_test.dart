import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';
import 'package:mobile/core/app_controller.dart';
import 'package:mobile/core/token_store.dart';
import 'package:mobile/core/app_scope.dart';
import 'package:mobile/design/app_theme.dart';
import 'package:mobile/features/notifications/notifications_screen.dart';
import 'package:mobile/localization/app_strings.dart';

import 'fake_auth_repository.dart';
import 'fakes.dart';

Widget _wrapScreen(Widget child, [AppController? controller]) {
  final ctrl =
      controller ??
      AppController(
        initialLanguageCode: 'en',
        tokenStore: MemoryTokenStore(),
        auth: FakeAuthRepository(),
        train: FakeTrainRepository(),
        analytics: FakeAnalyticsRepository(),
        cardio: FakeCardioRepository(),
        progress: FakeProgressRepository(),
      );
  return AppScope(
    controller: ctrl,
    child: MaterialApp(
      theme: buildAppTheme(),
      home: AppStringsScope(strings: AppStrings.english, child: child),
    ),
  );
}

void main() {
  setUpAll(() async {
    await initializeDateFormatting('en', null);
    await initializeDateFormatting('ar', null);
  });

  group('Feature Screens Suite', () {
    testWidgets('D16: with no feed the screen shows the empty state and no '
        'fabricated demo items', (tester) async {
      await tester.pumpWidget(_wrapScreen(const NotificationsScreen()));
      await tester.pumpAndSettle();

      expect(find.text('NOTIFICATIONS'), findsOneWidget);
      expect(find.text(AppStrings.english.notificationsEmpty), findsOneWidget);
      expect(find.textContaining('Spartan Pro'), findsNothing);
      expect(find.textContaining('Upper Body Phalanx'), findsNothing);
      expect(find.text('Mark all read'), findsNothing);
    });

    testWidgets(
      'NotificationsScreen displays items and handles mark all read',
      (tester) async {
        await tester.pumpWidget(
          _wrapScreen(
            NotificationsScreen(
              notifications: [
                AppNotification(
                  id: 'n1',
                  title: 'Workout reminder',
                  body: 'Push day today.',
                  timestamp: DateTime(2026, 11, 11, 9),
                  type: NotificationType.training,
                ),
              ],
            ),
          ),
        );
        await tester.pumpAndSettle();

        expect(find.text('NOTIFICATIONS'), findsOneWidget);
        expect(find.text('Workout reminder'), findsOneWidget);
        expect(find.text('Mark all read'), findsOneWidget);

        await tester.tap(find.text('Mark all read'));
        await tester.pumpAndSettle();

        expect(find.text('Mark all read'), findsNothing);
      },
    );
  });
}
