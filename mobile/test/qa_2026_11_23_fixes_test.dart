import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/components/states.dart';
import 'package:mobile/core/api_exception.dart';
import 'package:mobile/data/models/analytics_summary.dart';
import 'package:mobile/features/home/home_view_model.dart';
import 'package:mobile/features/progress/progress_view_model.dart';
import 'package:mobile/localization/app_strings.dart';
import 'package:mobile/localization/connection_strings.dart';

import 'fakes.dart';

class _ThrowingAnalytics extends FakeAnalyticsRepository {
  @override
  Future<AnalyticsSummary> fetch({DateTime? from, DateTime? to}) async {
    throw StateError('boom');
  }
}

void main() {
  group('progress window uses the device-local calendar', () {
    test('never sends to; from is local today minus rangeDays - 1', () async {
      final analytics = FakeAnalyticsRepository();
      final vm = ProgressViewModel(
        progressRepo: FakeProgressRepository(),
        analyticsRepo: analytics,
        // 18:20 local on Nov 23 (already Nov 24 in UTC for US Pacific).
        nowProvider: () => DateTime(2026, 11, 23, 18, 20),
      );

      await vm.load();

      expect(analytics.lastTo, isNull);
      expect(analytics.lastFrom!.isUtc, isFalse);
      expect(analytics.lastFrom, DateTime(2026, 10, 25));
      expect(vm.status, ProgressStatus.ready);

      vm.setRange(7);
      await Future<void>.delayed(Duration.zero);

      expect(analytics.calls, 2);
      expect(analytics.lastTo, isNull);
      expect(analytics.lastFrom, DateTime(2026, 11, 17));
    });
  });

  group('unexpected errors are not shown as raw text', () {
    test('progress and home clear errorMessage', () async {
      final progress = ProgressViewModel(
        progressRepo: FakeProgressRepository(),
        analyticsRepo: _ThrowingAnalytics(),
      );
      await progress.load();
      expect(progress.status, ProgressStatus.error);
      expect(progress.errorMessage, isNull);

      final home = HomeViewModel(
        train: FakeTrainRepository(),
        analytics: _ThrowingAnalytics(),
        nowProvider: () => DateTime(2026, 11, 23, 12),
      );
      await home.load();
      expect(home.status, HomeStatus.error);
      expect(home.errorMessage, isNull);
    });

    test('generic copy exists in EN and AR', () {
      expect(AppStrings.english.errorGeneric, isNotEmpty);
      expect(AppStrings.arabic.errorGeneric, isNotEmpty);
    });
  });

  group('Request failed (NNN) fallback is localized', () {
    const fallback = 'Request failed (404)';
    ApiException notFound(String message) => ApiException(
      message: message,
      kind: ApiExceptionKind.server,
      statusCode: 404,
    );

    test('ConnectionStrings.messageFor EN and AR', () {
      expect(
        ConnectionStrings.english.messageFor(notFound(fallback)),
        'Something went wrong (error 404). Please try again.',
      );
      expect(
        ConnectionStrings.arabic.messageFor(notFound(fallback)),
        'حدث خطأ (رمز الخطأ 404). يرجى المحاولة مرة أخرى.',
      );
      expect(
        ConnectionStrings.arabic.messageFor(notFound('Program not found.')),
        'Program not found.',
      );
    });

    test('AppStrings.localizedError EN and AR', () {
      expect(
        AppStrings.english.localizedError(fallback),
        'Something went wrong (error 404). Please try again.',
      );
      expect(
        AppStrings.arabic.localizedError(fallback),
        'حدث خطأ (رمز الخطأ 404). يرجى المحاولة مرة أخرى.',
      );
      expect(
        AppStrings.arabic.localizedError('Real server message'),
        'Real server message',
      );
    });
  });

  group('shared error panel localizes the Request failed fallback', () {
    Future<void> pump(WidgetTester tester, AppStrings strings, String msg) =>
        tester.pumpWidget(
          MaterialApp(
            home: AppStringsScope(
              strings: strings,
              child: Scaffold(body: OmrErrorPanel(message: msg)),
            ),
          ),
        );

    testWidgets('Arabic and English copy, server text unchanged', (
      tester,
    ) async {
      await pump(tester, AppStrings.arabic, 'Request failed (404)');
      expect(find.text('Request failed (404)'), findsNothing);
      expect(
        find.text(
          ConnectionStrings.arabic.localizeFallback('Request failed (404)'),
        ),
        findsOneWidget,
      );
      await pump(tester, AppStrings.english, 'Request failed (404)');
      expect(
        find.text(
          ConnectionStrings.english.localizeFallback('Request failed (404)'),
        ),
        findsOneWidget,
      );
      await pump(tester, AppStrings.arabic, 'رسالة من الخادم');
      expect(find.text('رسالة من الخادم'), findsOneWidget);
    });
  });

  group('state panels never overflow in short viewports', () {
    testWidgets('error and empty panels scroll at 640x200, text scale 1.3', (
      tester,
    ) async {
      tester.view.physicalSize = const Size(640, 200);
      tester.view.devicePixelRatio = 1.0;
      addTearDown(tester.view.resetPhysicalSize);
      addTearDown(tester.view.resetDevicePixelRatio);
      final long = List.filled(
        6,
        ConnectionStrings.arabic.serverUnreachable,
      ).join(' ');
      for (final panel in <Widget>[
        OmrErrorPanel(message: long, onRetry: () {}),
        OmrEmptyPanel(icon: Icons.inbox_outlined, title: long, subtitle: long),
      ]) {
        await tester.pumpWidget(
          MaterialApp(
            home: MediaQuery(
              data: const MediaQueryData(
                size: Size(640, 200),
                textScaler: TextScaler.linear(1.3),
              ),
              child: AppStringsScope(
                strings: AppStrings.arabic,
                child: Directionality(
                  textDirection: TextDirection.rtl,
                  child: Scaffold(body: panel),
                ),
              ),
            ),
          ),
        );
        expect(tester.takeException(), isNull);
      }
    });
  });

  group('empty states support pull-to-refresh', () {
    testWidgets('OmrRefreshableEmpty refreshes and never overflows', (
      tester,
    ) async {
      tester.view.physicalSize = const Size(640, 200);
      tester.view.devicePixelRatio = 1.0;
      addTearDown(tester.view.resetPhysicalSize);
      addTearDown(tester.view.resetDevicePixelRatio);
      var refreshes = 0;
      final long = List.filled(
        4,
        ConnectionStrings.arabic.serverUnreachable,
      ).join(' ');
      await tester.pumpWidget(
        MaterialApp(
          home: MediaQuery(
            data: const MediaQueryData(
              size: Size(640, 200),
              textScaler: TextScaler.linear(1.3),
            ),
            child: AppStringsScope(
              strings: AppStrings.arabic,
              child: Scaffold(
                body: OmrRefreshableEmpty(
                  onRefresh: () async => refreshes++,
                  child: OmrEmptyPanel(
                    icon: Icons.inbox_outlined,
                    title: long,
                    subtitle: long,
                  ),
                ),
              ),
            ),
          ),
        ),
      );
      expect(tester.takeException(), isNull);
      // Start the drag inside the visible 200 px viewport (the long panel's
      // centre is off-screen).
      await tester.flingFrom(const Offset(320, 40), const Offset(0, 300), 1000);
      await tester.pump();
      await tester.pump(const Duration(seconds: 1));
      await tester.pumpAndSettle();
      expect(refreshes, 1);
      expect(tester.takeException(), isNull);
    });
  });
}
