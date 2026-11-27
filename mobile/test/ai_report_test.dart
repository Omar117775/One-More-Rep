import 'dart:async';
import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:intl/date_symbol_data_local.dart';
import 'package:mobile/core/api_client.dart';
import 'package:mobile/core/api_exception.dart';
import 'package:mobile/core/app_controller.dart';
import 'package:mobile/core/app_scope.dart';
import 'package:mobile/core/token_store.dart';
import 'package:mobile/design/app_theme.dart';
import 'package:mobile/features/shell/spartan_ai_screen.dart';
import 'package:mobile/features/spartan_ai/ai_models.dart';
import 'package:mobile/features/spartan_ai/ai_repository.dart';
import 'package:mobile/features/spartan_ai/ai_view_model.dart';
import 'package:mobile/features/train/workout_path.dart';
import 'package:mobile/localization/ai_strings.dart';
import 'package:mobile/localization/app_strings.dart';

import 'fake_ai_repository.dart';
import 'fake_auth_repository.dart';
import 'fake_program_repository.dart';
import 'fakes.dart';

ApiException _server(int status, {String? code}) => ApiException.server(
  message: 'server says no',
  statusCode: status,
  code: code,
  fieldErrors: const {},
);

AppStrings get _en => AppStrings.english;
AppStrings get _ar => AppStrings.arabic;

Future<FakeAiRepository> _open(
  WidgetTester tester, {
  bool arabic = false,
}) async {
  tester.view.physicalSize = const Size(390, 844);
  tester.view.devicePixelRatio = 1.0;
  addTearDown(tester.view.resetPhysicalSize);
  addTearDown(tester.view.resetDevicePixelRatio);

  final fake = FakeAiRepository();
  final controller = AppController(
    initialLanguageCode: 'en',
    tokenStore: MemoryTokenStore(),
    auth: FakeAuthRepository(),
    train: FakeTrainRepository(),
    analytics: FakeAnalyticsRepository(),
    cardio: FakeCardioRepository(),
    progress: FakeProgressRepository(),
    programs: FakeProgramRepository(own: [fakeProgram(id: 55, name: 'P')]),
    ai: fake,
    aiContext: MemoryAiContextStore(),
    aiPlanRequests: MemoryAiPlanRequestStore(),
    workoutPathStore: MemoryWorkoutPathStore(WorkoutPath.coach),
  );
  controller.api.authToken = 'test-token';
  controller.user = testUser();
  if (arabic) controller.setLocale(const Locale('ar'));

  await tester.pumpWidget(
    AppScope(
      controller: controller,
      child: MaterialApp(
        theme: buildAppTheme(),
        locale: controller.locale,
        builder: (context, child) => Directionality(
          textDirection: controller.isArabic
              ? TextDirection.rtl
              : TextDirection.ltr,
          child: AppStringsScope(strings: controller.strings, child: child!),
        ),
        home: const SpartanAiScreen(active: true),
      ),
    ),
  );
  await tester.pump();
  await tester.pump(const Duration(milliseconds: 50));
  return fake;
}

Future<void> _settle(WidgetTester tester) async {
  await tester.pump();
  await tester.pump(const Duration(milliseconds: 100));
  await tester.pump(const Duration(milliseconds: 400));
}

/// Sends one message so an assistant reply (server id 901) is on screen.
Future<void> _chat(WidgetTester tester) async {
  await tester.enterText(find.byKey(const ValueKey('ai-input')), 'Hi');
  await tester.pump();
  await tester.tap(find.byKey(const ValueKey('ai-send')));
  await _settle(tester);
}

Finder get _flag => find.byKey(const ValueKey('ai-report-1'));

Future<void> _openSheet(WidgetTester tester) async {
  await tester.tap(_flag);
  await _settle(tester);
}

Future<void> _pickReason(WidgetTester tester, String wire) async {
  await tester.tap(find.byKey(ValueKey('ai-report-reason-$wire')));
  await tester.pump();
}

Future<void> _submit(WidgetTester tester) async {
  await tester.tap(find.byKey(const ValueKey('ai-report-submit')));
  await _settle(tester);
}

void main() {
  setUpAll(() async {
    await initializeDateFormatting('en', null);
    await initializeDateFormatting('ar', null);
  });

  group('repository request shape', () {
    late List<http.Request> requests;

    ApiAiRepository repo() {
      requests = [];
      final client = ApiClient(
        baseUrl: 'https://x.test/api/v1',
        client: MockClient((request) async {
          requests.add(request);
          return http.Response(
            jsonEncode({
              'data': {'reported': true, 'message_id': 9},
            }),
            200,
          );
        }),
      )..authToken = 'tok';
      return ApiAiRepository(client);
    }

    test('posts reason and trimmed note', () async {
      await repo().reportMessage(
        9,
        reason: AiReportReason.harmful,
        note: '  bad advice  ',
      );
      final request = requests.single;
      expect(request.method, 'POST');
      expect(request.url.path, '/api/v1/ai/messages/9/report');
      expect(jsonDecode(request.body), {
        'reason': 'harmful',
        'note': 'bad advice',
      });
    });

    test('omits an empty note', () async {
      await repo().reportMessage(9, reason: AiReportReason.other, note: '   ');
      expect(jsonDecode(requests.single.body), {'reason': 'other'});
    });
  });

  group('view model', () {
    test('marks reported and ignores a concurrent second call', () async {
      final fake = FakeAiRepository()..reportGate = Completer<void>();
      final vm = SpartanAiViewModel(
        repository: fake,
        contextStore: MemoryAiContextStore(),
      );
      final message = aiTextReply('x');
      final first = vm.reportMessage(message, reason: AiReportReason.other);
      final second = await vm.reportMessage(
        message,
        reason: AiReportReason.other,
      );
      expect(second, isFalse);
      fake.reportGate!.complete();
      expect(await first, isTrue);
      expect(fake.reports, hasLength(1));
      expect(vm.isReported(message), isTrue);
      vm.dispose();
    });

    test('failure is kept and message stays unreported', () async {
      final fake = FakeAiRepository()..reportErrors.add(_server(429));
      final vm = SpartanAiViewModel(
        repository: fake,
        contextStore: MemoryAiContextStore(),
      );
      final message = aiTextReply('x');
      expect(
        await vm.reportMessage(message, reason: AiReportReason.other),
        isFalse,
      );
      expect(vm.reportFailure, isNotNull);
      expect(vm.isReported(message), isFalse);
      vm.dispose();
    });
  });

  group('screen', () {
    testWidgets('flag only on assistant messages', (tester) async {
      await _open(tester);
      await _chat(tester);
      expect(_flag, findsOneWidget);
      expect(find.byTooltip(_en.aiReportAction), findsOneWidget);
    });

    testWidgets('sheet renders in English (LTR)', (tester) async {
      await _open(tester);
      await _chat(tester);
      await _openSheet(tester);
      expect(find.text(_en.aiReportTitle), findsOneWidget);
      for (final r in AiReportReason.values) {
        expect(find.text(_en.aiReportReasonLabel(r)), findsOneWidget);
      }
      expect(find.text('0 / 500'), findsOneWidget);
      expect(
        Directionality.of(tester.element(find.text(_en.aiReportTitle))),
        TextDirection.ltr,
      );
      final submit = tester.widget<FilledButton>(
        find.descendant(
          of: find.byKey(const ValueKey('ai-report-submit')),
          matching: find.byType(FilledButton),
        ),
      );
      expect(submit.onPressed, isNull);
    });

    testWidgets('sheet renders in Arabic (RTL)', (tester) async {
      await _open(tester, arabic: true);
      await _chat(tester);
      await _openSheet(tester);
      expect(find.text(_ar.aiReportTitle), findsOneWidget);
      for (final r in AiReportReason.values) {
        expect(find.text(_ar.aiReportReasonLabel(r)), findsOneWidget);
      }
      expect(
        Directionality.of(tester.element(find.text(_ar.aiReportTitle))),
        TextDirection.rtl,
      );
    });

    testWidgets('submit success marks the message reported', (tester) async {
      final fake = await _open(tester);
      await _chat(tester);
      await _openSheet(tester);
      await _pickReason(tester, 'inaccurate');
      await tester.enterText(
        find.byKey(const ValueKey('ai-report-note')),
        'wrong number',
      );
      await tester.pump();
      await _submit(tester);

      expect(fake.reports.single['id'], 901);
      expect(fake.reports.single['reason'], AiReportReason.inaccurate);
      expect(fake.reports.single['note'], 'wrong number');
      expect(find.text(_en.aiReportTitle), findsNothing);
      expect(find.text(_en.aiReportThanks), findsOneWidget);
      expect(find.byTooltip(_en.aiReportedLabel), findsOneWidget);
      expect(tester.widget<IconButton>(_flag).onPressed, isNull);
      // The conversation stays visible.
      expect(find.text('Eat 1.6 g of protein per kg.'), findsOneWidget);
    });

    testWidgets('double tap on submit sends one report', (tester) async {
      final fake = await _open(tester);
      fake.reportGate = Completer<void>();
      await _chat(tester);
      await _openSheet(tester);
      await _pickReason(tester, 'other');
      final submit = find.byKey(const ValueKey('ai-report-submit'));
      await tester.tap(submit);
      await tester.pump();
      await tester.tap(submit, warnIfMissed: false);
      await tester.pump();
      expect(fake.reports, hasLength(1));
      fake.reportGate!.complete();
      await _settle(tester);
      expect(fake.reports, hasLength(1));
    });

    for (final (name, error) in [
      ('429', _server(429, code: 'too_many_requests')),
      ('404', _server(404)),
      ('network', ApiException.failure(NetworkFailureKind.noNetwork)),
    ]) {
      testWidgets('$name error shows in the sheet and allows retry', (
        tester,
      ) async {
        final fake = await _open(tester);
        fake.reportErrors.add(error);
        await _chat(tester);
        await _openSheet(tester);
        await _pickReason(tester, 'offensive');
        await _submit(tester);

        expect(find.byKey(const ValueKey('ai-report-error')), findsOneWidget);
        expect(find.text(_en.aiReportTitle), findsOneWidget);
        expect(tester.widget<IconButton>(_flag).onPressed, isNotNull);

        await _submit(tester);
        expect(fake.reports, hasLength(2));
        expect(find.text(_en.aiReportTitle), findsNothing);
        expect(find.text(_en.aiReportThanks), findsOneWidget);
      });
    }
  });
}
