import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';
import 'package:mobile/core/api_exception.dart';
import 'package:mobile/core/app_controller.dart';
import 'package:mobile/core/app_scope.dart';
import 'package:mobile/core/token_store.dart';
import 'package:mobile/design/app_theme.dart';
import 'package:mobile/features/shell/spartan_ai_screen.dart';
import 'package:mobile/features/spartan_ai/ai_failure.dart';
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

ApiException _server(int status, {String? code, String? openId}) =>
    ApiException.server(
      message: 'server says no',
      statusCode: status,
      code: code,
      openRequestId: openId,
    );

const _network = ApiException.network('offline');

AppStrings get _en => AppStrings.english;
AppStrings get _ar => AppStrings.arabic;

AiPlanRequest _done(String kind, {Object? id = 903}) => aiPlanRequest(
  'req-1',
  'succeeded',
  intent: kind,
  resultJson: aiPlanResultJson(kind, id: id),
);

AiConversationDetail _detail(List<Map<String, Object?>> messages) =>
    AiConversationDetail.fromJson({
      'data': {'id': 101, 'title': 'Plan', 'messages': messages},
    });

Map<String, Object?> _userJson(int id, String text) => {
  'id': id,
  'role': 'user',
  'kind': 'text',
  'content': text,
};

Future<AppController> _open(
  WidgetTester tester,
  FakeAiRepository ai, {
  bool arabic = false,
  MemoryAiPlanRequestStore? store,
}) async {
  tester.view.physicalSize = const Size(390, 844);
  tester.view.devicePixelRatio = 1.0;
  addTearDown(tester.view.resetPhysicalSize);
  addTearDown(tester.view.resetDevicePixelRatio);
  final controller = AppController(
    initialLanguageCode: 'en',
    tokenStore: MemoryTokenStore(),
    auth: FakeAuthRepository(),
    train: FakeTrainRepository(),
    analytics: FakeAnalyticsRepository(),
    cardio: FakeCardioRepository(),
    progress: FakeProgressRepository(),
    programs: FakeProgramRepository(own: [fakeProgram(id: 55, name: 'P')]),
    ai: ai,
    aiContext: MemoryAiContextStore(),
    aiPlanRequests: store ?? MemoryAiPlanRequestStore(),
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
        home: Directionality(
          textDirection: controller.isArabic
              ? TextDirection.rtl
              : TextDirection.ltr,
          child: AppStringsScope(
            strings: controller.strings,
            child: const SpartanAiScreen(),
          ),
        ),
      ),
    ),
  );
  await tester.pump();
  await tester.pump(const Duration(milliseconds: 50));
  return controller;
}

Future<void> _sendPlan(WidgetTester tester, String text) async {
  await tester.tap(find.text('Build me a 4-day split'));
  await tester.pump();
  await tester.pump(const Duration(milliseconds: 50));
}

Future<void> _elapse(WidgetTester tester, int seconds) async {
  await tester.pump(Duration(seconds: seconds));
  await tester.pump(const Duration(milliseconds: 50));
}

SpartanAiViewModel _vm(
  FakeAiRepository ai, {
  MemoryAiPlanRequestStore? store,
}) => SpartanAiViewModel(
  repository: ai,
  contextStore: MemoryAiContextStore(),
  planRequestStore: store,
);

void main() {
  setUpAll(() async {
    await initializeDateFormatting('en', null);
    await initializeDateFormatting('ar', null);
  });

  group('back-off', () {
    test('schedule is 3, 5, 8 then 10 seconds; server hint is a floor', () {
      expect(
        [for (var i = 0; i < 6; i++) aiPollDelay(i).inSeconds],
        [3, 5, 8, 10, 10, 10],
      );
      expect(aiPollDelay(0, serverHintSeconds: 7).inSeconds, 7);
      expect(aiPollDelay(3, serverHintSeconds: 3).inSeconds, 10);
    });

    testWidgets('polls at 3 s, then 5 s, then 8 s, then 10 s', (tester) async {
      final ai = FakeAiRepository();
      final vm = _vm(ai);
      await vm.send('plan', intent: AiIntent.workoutPlan);
      expect(vm.drafting, isTrue);
      expect(ai.planGets, 0);
      await tester.pump(const Duration(milliseconds: 2900));
      expect(ai.planGets, 0);
      await tester.pump(const Duration(milliseconds: 200));
      expect(ai.planGets, 1);
      await tester.pump(const Duration(seconds: 4));
      expect(ai.planGets, 1);
      await tester.pump(const Duration(seconds: 1));
      expect(ai.planGets, 2);
      await tester.pump(const Duration(seconds: 8));
      expect(ai.planGets, 3);
      await tester.pump(const Duration(seconds: 10));
      expect(ai.planGets, 4);
      await tester.pump(const Duration(seconds: 10));
      expect(ai.planGets, 5);
      vm.dispose();
    });

    testWidgets('polling stops when the view model is disposed', (
      tester,
    ) async {
      final ai = FakeAiRepository();
      final vm = _vm(ai);
      await vm.send('plan', intent: AiIntent.workoutPlan);
      await tester.pump(const Duration(seconds: 3));
      expect(ai.planGets, 1);
      vm.dispose();
      await tester.pump(const Duration(seconds: 60));
      expect(ai.planGets, 1);
    });
  });

  group('flow', () {
    testWidgets(
      'queued, running, succeeded shows the preview; adopt is manual',
      (tester) async {
        final ai = FakeAiRepository()
          ..planPolls.addAll([
            aiPlanRequest('req-1', 'running'),
            _done('workout_plan'),
          ]);
        // Server is the source of truth: reload returns both messages.
        ai.details['101'] = _detail([
          _userJson(1, 'Build me a 4-day split'),
          aiPlanResultJson('workout_plan'),
        ]);
        await _open(tester, ai);
        await _sendPlan(tester, 'x');

        expect(ai.sent, isEmpty, reason: 'plans never use the sync endpoint');
        expect(ai.planCreates.single['intent'], AiIntent.workoutPlan);
        expect(find.text(_en.aiDrafting), findsOneWidget);
        expect(find.text(_en.aiChooseWorkout), findsNothing);

        await _elapse(tester, 3); // running
        expect(find.text(_en.aiDrafting), findsOneWidget);
        await _elapse(tester, 5); // succeeded
        expect(find.text(_en.aiDrafting), findsNothing);
        expect(find.text('Here is your workout plan.'), findsOneWidget);
        expect(find.text(_en.aiChooseWorkout), findsOneWidget);
        // Adoption still needs the explicit tap.
        expect(ai.adoptedWorkout, isEmpty);
      },
    );

    testWidgets('a failed request maps to localized copy and shows no plan', (
      tester,
    ) async {
      final ai = FakeAiRepository()
        ..planPolls.add(
          aiPlanRequest('req-1', 'failed', errorCode: 'ai_invalid_output'),
        );
      await _open(tester, ai);
      await _sendPlan(tester, 'x');
      await _elapse(tester, 3);
      expect(find.text(_en.aiDrafting), findsNothing);
      expect(
        find.text(
          _en.aiFailureText(const AiFailure(AiFailureKind.invalidOutput)),
        ),
        findsOneWidget,
      );
      expect(find.text(_en.aiChooseWorkout), findsNothing);
    });

    test('plan error codes map onto failure kinds', () {
      AiFailureKind kind(String c) => AiFailure.fromPlanErrorCode(c).kind;
      expect(kind('ai_timeout'), AiFailureKind.providerError);
      expect(kind('ai_invalid_output'), AiFailureKind.invalidOutput);
      expect(kind('ai_unavailable'), AiFailureKind.unavailable);
      expect(kind('ai_budget_exhausted'), AiFailureKind.dailyLimit);
      expect(kind('ai_conversation_full'), AiFailureKind.conversationLimit);
      expect(
        kind('ai_conversation_unavailable'),
        AiFailureKind.conversationLimit,
      );
      expect(kind('ai_internal_error'), AiFailureKind.providerError);
      expect(
        AiFailure.from(_server(429, code: 'ai_plan_daily_limit')).kind,
        AiFailureKind.dailyLimit,
      );
      expect(
        AiFailure.from(_server(429, code: 'too_many_requests')).kind,
        AiFailureKind.rateLimited,
      );
    });

    testWidgets('a refusal result is a normal assistant refusal, not a plan', (
      tester,
    ) async {
      final ai = FakeAiRepository()
        ..planPolls.add(
          aiPlanRequest(
            'req-1',
            'succeeded',
            resultJson: {
              'id': 902,
              'role': 'assistant',
              'kind': 'refusal',
              'content': aiRefusalText,
              'structured': null,
              'language': 'en',
            },
          ),
        );
      ai.details['101'] = _detail([
        _userJson(1, 'Build me a 4-day split'),
        {
          'id': 902,
          'role': 'assistant',
          'kind': 'refusal',
          'content': aiRefusalText,
        },
      ]);
      await _open(tester, ai);
      await _sendPlan(tester, 'x');
      await _elapse(tester, 3);
      expect(find.text(aiRefusalText), findsOneWidget);
      expect(find.text(_en.aiRefusalLabel), findsOneWidget);
      expect(find.text(_en.aiChooseWorkout), findsNothing);
    });

    testWidgets('success still shows the answer when the reload fails', (
      tester,
    ) async {
      final ai = FakeAiRepository()..planPolls.add(_done('workout_plan'));
      ai.openError = _network;
      await _open(tester, ai);
      await _sendPlan(tester, 'x');
      await _elapse(tester, 3);
      expect(find.text(_en.aiChooseWorkout), findsOneWidget);
    });

    testWidgets('Cancel stops drafting and shows no plan', (tester) async {
      final ai = FakeAiRepository();
      final store = MemoryAiPlanRequestStore();
      await _open(tester, ai, store: store);
      await _sendPlan(tester, 'x');
      expect(find.text(_en.aiDraftingCancel), findsOneWidget);
      expect(store.values, isNotEmpty);
      await tester.tap(find.byKey(const ValueKey('ai-drafting-cancel')));
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 50));
      expect(ai.planCancels, ['req-1']);
      expect(find.text(_en.aiDrafting), findsNothing);
      expect(store.values, isEmpty);
      await tester.pump(const Duration(seconds: 30));
      expect(ai.planGets, 0);
    });

    testWidgets('cancel after it already finished shows the final state', (
      tester,
    ) async {
      final ai = FakeAiRepository()
        ..cancelResult = _server(409, code: 'ai_plan_request_finished')
        ..planPolls.add(_done('workout_plan'));
      ai.details['101'] = _detail([
        _userJson(1, 'Build me a 4-day split'),
        aiPlanResultJson('workout_plan'),
      ]);
      await _open(tester, ai);
      await _sendPlan(tester, 'x');
      await tester.tap(find.byKey(const ValueKey('ai-drafting-cancel')));
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 50));
      expect(ai.planGets, 1);
      expect(find.text(_en.aiChooseWorkout), findsOneWidget);
    });

    testWidgets('409 open request resumes tracking that id', (tester) async {
      final ai = FakeAiRepository()
        ..planCreateError = _server(
          409,
          code: 'ai_plan_request_open',
          openId: 'open-9',
        )
        ..planPolls.add(_done('workout_plan'));
      ai.details['101'] = _detail([
        _userJson(1, 'Build me a 4-day split'),
        aiPlanResultJson('workout_plan'),
      ]);
      await _open(tester, ai);
      await _sendPlan(tester, 'x');
      expect(ai.planGetIds, ['open-9']);
      expect(find.text(_en.aiChooseWorkout), findsOneWidget);
    });

    testWidgets('a daily-limit rejection marks the message failed', (
      tester,
    ) async {
      final ai = FakeAiRepository()
        ..planCreateError = _server(429, code: 'ai_plan_daily_limit');
      await _open(tester, ai);
      await _sendPlan(tester, 'x');
      expect(
        find.text(_en.aiFailureText(const AiFailure(AiFailureKind.dailyLimit))),
        findsOneWidget,
      );
      expect(find.text(_en.aiDrafting), findsNothing);
    });
  });

  group('connection errors and resume', () {
    testWidgets('transient errors retry, then give up after 5 with Retry', (
      tester,
    ) async {
      final ai = FakeAiRepository()..planPolls.add(_network);
      final vm = _vm(ai);
      await vm.send('plan', intent: AiIntent.workoutPlan);
      // 3 + 5 + 8 + 10 + 10 seconds covers five attempts.
      for (final s in [3, 5, 8, 10, 10]) {
        expect(vm.pollingStalled, isFalse);
        await tester.pump(Duration(seconds: s));
      }
      expect(ai.planGets, 5);
      expect(vm.pollingStalled, isTrue);
      expect(vm.planFailure?.kind, AiFailureKind.network);
      await tester.pump(const Duration(seconds: 60));
      expect(ai.planGets, 5);

      ai.planPolls
        ..clear()
        ..add(_done('workout_plan'));
      ai.details['101'] = _detail([aiPlanResultJson('workout_plan')]);
      vm.retryPolling();
      await tester.pump(const Duration(milliseconds: 50));
      expect(vm.drafting, isFalse);
      expect(vm.entries.last.message?.workout, isNotNull);
      vm.dispose();
    });

    testWidgets('a recovered connection resets the failure count', (
      tester,
    ) async {
      final ai = FakeAiRepository()
        ..planPolls.addAll([
          _network,
          _network,
          aiPlanRequest('req-1', 'running'),
          _network,
          _network,
          aiPlanRequest('req-1', 'running'),
        ]);
      final vm = _vm(ai);
      await vm.send('plan', intent: AiIntent.workoutPlan);
      for (var i = 0; i < 12; i++) {
        await tester.pump(const Duration(seconds: 10));
      }
      expect(vm.pollingStalled, isFalse);
      vm.dispose();
    });

    testWidgets('resumes from the stored id when the conversation opens', (
      tester,
    ) async {
      final store = MemoryAiPlanRequestStore()..values['101'] = 'stored-1';
      final ai = FakeAiRepository()..planPolls.add(_done('workout_plan'));
      ai.details['101'] = _detail([
        _userJson(1, 'Build me a 4-day split'),
        aiPlanResultJson('workout_plan'),
      ]);
      final vm = _vm(ai, store: store);
      expect(await vm.openConversation(101), isTrue);
      await tester.pump(const Duration(milliseconds: 50));
      expect(ai.planGetIds, ['stored-1']);
      expect(vm.drafting, isFalse);
      expect(store.values, isEmpty);
      expect(vm.entries.last.message?.workout, isNotNull);
      vm.dispose();
    });

    testWidgets('a stored request that is still open keeps polling', (
      tester,
    ) async {
      final store = MemoryAiPlanRequestStore()..values['101'] = 'stored-1';
      final ai = FakeAiRepository();
      ai.details['101'] = _detail([_userJson(1, 'Plan please')]);
      final vm = _vm(ai, store: store);
      await vm.openConversation(101);
      await tester.pump(const Duration(milliseconds: 50));
      expect(vm.drafting, isTrue);
      await tester.pump(const Duration(seconds: 3));
      expect(ai.planGets, 2);
      vm.dispose();
    });

    testWidgets('a stored request that failed clears and reports it', (
      tester,
    ) async {
      final store = MemoryAiPlanRequestStore()..values['101'] = 'stored-1';
      final ai = FakeAiRepository()
        ..planPolls.add(
          aiPlanRequest('stored-1', 'failed', errorCode: 'ai_timeout'),
        );
      ai.details['101'] = _detail([_userJson(1, 'Plan please')]);
      final vm = _vm(ai, store: store);
      await vm.openConversation(101);
      await tester.pump(const Duration(milliseconds: 50));
      expect(vm.drafting, isFalse);
      expect(store.values, isEmpty);
      expect(vm.planFailure?.kind, AiFailureKind.providerError);
      expect(vm.entries.every((e) => e.message?.hasPlan != true), isTrue);
      vm.dispose();
    });
  });

  group('Arabic RTL', () {
    testWidgets('the drafting state renders right-to-left in Arabic', (
      tester,
    ) async {
      final ai = FakeAiRepository();
      await _open(tester, ai, arabic: true);
      await tester.tap(find.text('ابنِ لي برنامج 4 أيام'));
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 50));
      expect(find.text(_ar.aiDrafting), findsOneWidget);
      expect(find.text(_ar.aiDraftingCancel), findsOneWidget);
      final context = tester.element(find.byKey(const ValueKey('ai-drafting')));
      expect(Directionality.of(context), TextDirection.rtl);
      final bubble = tester.getTopRight(
        find.byKey(const ValueKey('ai-drafting')),
      );
      final screen = tester.getSize(find.byType(SpartanAiScreen));
      // Assistant-side bubble is anchored to the right edge in RTL.
      expect(bubble.dx, greaterThan(screen.width - 40));
      expect(tester.takeException(), isNull);
    });
  });

  group('max wait and synchronous results', () {
    testWidgets('queued forever: stops at 3 min, cancels, Retry re-submits', (
      tester,
    ) async {
      final ai = FakeAiRepository();
      final vm = _vm(ai);
      await vm.send('plan', intent: AiIntent.workoutPlan);
      expect(vm.drafting, isTrue);
      await tester.pump(aiPlanMaxWait - const Duration(seconds: 1));
      expect(vm.drafting, isTrue);
      await tester.pump(const Duration(seconds: 2));
      await tester.pump();
      expect(vm.drafting, isFalse);
      expect(vm.pending, isFalse);
      final gets = ai.planGets;
      expect(ai.planCancels, ['req-1']);
      final entry = vm.entries.single;
      expect(entry.failure?.kind, AiFailureKind.planTimeout);
      expect(entry.failure!.retryable, isTrue);
      await tester.pump(const Duration(minutes: 2));
      expect(ai.planGets, gets, reason: 'polling stopped');
      await vm.retry(entry);
      expect(ai.planCreates, hasLength(2));
      expect(ai.planCreates[1]['content'], ai.planCreates[0]['content']);
      expect(ai.planCreates[1]['intent'], AiIntent.workoutPlan);
      vm.dispose();
    });

    testWidgets('timeout message and Retry show in English and Arabic', (
      tester,
    ) async {
      for (final arabic in [false, true]) {
        final ai = FakeAiRepository();
        await _open(tester, ai, arabic: arabic);
        await tester.tap(
          find.text(
            arabic ? 'ابنِ لي برنامج 4 أيام' : 'Build me a 4-day split',
          ),
        );
        await tester.pump();
        await tester.pump(const Duration(milliseconds: 50));
        await tester.pump(aiPlanMaxWait + const Duration(seconds: 1));
        await tester.pump(const Duration(milliseconds: 50));
        final strings = arabic ? _ar : _en;
        expect(
          find.text(
            strings.aiFailureText(const AiFailure(AiFailureKind.planTimeout)),
          ),
          findsOneWidget,
        );
        expect(find.text(strings.retry), findsOneWidget);
        await tester.tap(find.text(strings.retry));
        await tester.pump();
        expect(ai.planCreates, hasLength(2));
        await tester.pumpWidget(const SizedBox());
        await tester.pump(aiPlanMaxWait + const Duration(minutes: 1));
      }
      expect(
        _en.aiFailureText(const AiFailure(AiFailureKind.planTimeout)),
        'Spartan is taking too long to build this plan. Please try again.',
      );
      expect(
        _ar.aiFailureText(const AiFailure(AiFailureKind.planTimeout)),
        'سبارتان أخد وقت طويل في تجهيز الخطة. حاول تاني.',
      );
    });

    testWidgets('an initial succeeded response shows the plan, no polling', (
      tester,
    ) async {
      final ai = FakeAiRepository()..planCreateResult = _done('workout_plan');
      ai.details['101'] = _detail([
        _userJson(1, 'Build me a 4-day split'),
        aiPlanResultJson('workout_plan'),
      ]);
      await _open(tester, ai);
      await _sendPlan(tester, 'x');
      expect(find.text(_en.aiChooseWorkout), findsOneWidget);
      expect(find.text(_en.aiDrafting), findsNothing);
      await tester.pump(const Duration(seconds: 30));
      expect(ai.planGets, 0);
    });

    testWidgets('an initial ai_timeout failure shows the message and Retry', (
      tester,
    ) async {
      final ai = FakeAiRepository()
        ..planCreateResult = aiPlanRequest(
          'req-1',
          'failed',
          errorCode: 'ai_timeout',
        );
      await _open(tester, ai);
      await _sendPlan(tester, 'x');
      expect(
        find.text(
          _en.aiFailureText(const AiFailure(AiFailureKind.providerError)),
        ),
        findsOneWidget,
      );
      expect(find.text(_en.retry), findsOneWidget);
      expect(ai.planGets, 0);
    });

    testWidgets('an initial ai_unavailable failure shows message and Retry', (
      tester,
    ) async {
      final ai = FakeAiRepository()
        ..planCreateResult = aiPlanRequest(
          'req-1',
          'failed',
          errorCode: 'ai_unavailable',
        );
      await _open(tester, ai);
      await _sendPlan(tester, 'x');
      expect(
        find.text(
          _en.aiFailureText(const AiFailure(AiFailureKind.unavailable)),
        ),
        findsOneWidget,
      );
      expect(find.text(_en.retry), findsOneWidget);
    });
  });
}
