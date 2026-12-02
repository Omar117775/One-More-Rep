import 'dart:async';
import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:intl/date_symbol_data_local.dart';
import 'package:mobile/components/subscription_required.dart';
import 'package:mobile/core/api_client.dart';
import 'package:mobile/core/api_exception.dart';
import 'package:mobile/core/app_controller.dart';
import 'package:mobile/core/app_scope.dart';
import 'package:mobile/core/token_store.dart';
import 'package:mobile/data/models/assignment.dart';
import 'package:mobile/design/app_theme.dart';
import 'package:mobile/features/nutrition/nutrition.dart';
import 'package:mobile/features/nutrition/nutrition_detail_screen.dart';
import 'package:mobile/features/nutrition/nutrition_draft.dart';
import 'package:mobile/features/nutrition/nutrition_repository.dart';
import 'package:mobile/features/nutrition/nutrition_screen.dart';
import 'package:mobile/features/nutrition/nutrition_ui.dart';
import 'package:mobile/features/programs/program_detail_screen.dart';
import 'package:mobile/features/programs/programs_screen.dart';
import 'package:mobile/features/programs/workout_program.dart';
import 'package:mobile/features/shell/shell_tabs.dart';
import 'package:mobile/features/shell/spartan_ai_screen.dart';
import 'package:mobile/features/spartan_ai/ai_chat_widgets.dart';
import 'package:mobile/features/spartan_ai/ai_failure.dart';
import 'package:mobile/features/spartan_ai/ai_models.dart';
import 'package:mobile/features/spartan_ai/ai_repository.dart';
import 'package:mobile/features/train/workout_path.dart';
import 'package:mobile/localization/ai_strings.dart';
import 'package:mobile/localization/app_strings.dart';

import 'fake_ai_repository.dart';
import 'fake_auth_repository.dart';
import 'fake_program_repository.dart';
import 'fakes.dart';

// ---------------------------------------------------------------------------
// Fixtures and harness
// ---------------------------------------------------------------------------

ApiException _server(
  int status, {
  String? code,
  Map<String, List<String>>? fields,
}) => ApiException.server(
  message: 'server says no',
  statusCode: status,
  code: code,
  fieldErrors: fields ?? const {},
);

class _Nutrition implements NutritionRepository {
  _Nutrition(this.items);

  List<NutritionPlan> items;

  @override
  Future<List<NutritionPlan>> plans() async => items;

  @override
  Future<NutritionPlan> plan(Object? id) async =>
      items.firstWhere((p) => '${p.id}' == '$id');

  @override
  Future<NutritionPlan> create(NutritionPlanDraft draft) async =>
      throw UnimplementedError();

  @override
  Future<NutritionPlan> update(Object? id, NutritionPlanDraft draft) async =>
      throw UnimplementedError();

  @override
  Future<void> delete(Object? id) async {}
}

NutritionPlan _aiNutritionPlan() => NutritionPlan.fromJson({
  'id': 77,
  'source': 'ai',
  'title': 'Cutting plan',
  'is_active': true,
  'totals': {'kcal': 2200, 'protein_g': 180, 'carbs_g': 200, 'fat_g': 70},
  'days': const [],
});

class _Harness {
  _Harness(this.controller, this.ai, this.navigated, this.context);

  final AppController controller;
  final FakeAiRepository ai;
  final List<int> navigated;
  final MemoryAiContextStore context;
}

Future<_Harness> _open(
  WidgetTester tester, {
  FakeAiRepository? ai,
  bool arabic = false,
  Size size = const Size(390, 844),
  double textScale = 1.0,
  bool reducedMotion = false,
  bool active = true,
  MemoryAiContextStore? contextStore,
}) async {
  tester.view.physicalSize = size;
  tester.view.devicePixelRatio = 1.0;
  tester.platformDispatcher.textScaleFactorTestValue = textScale;
  addTearDown(tester.view.resetPhysicalSize);
  addTearDown(tester.view.resetDevicePixelRatio);
  addTearDown(tester.platformDispatcher.clearTextScaleFactorTestValue);

  final fake = ai ?? FakeAiRepository();
  final store = contextStore ?? MemoryAiContextStore();
  final controller = AppController(
    initialLanguageCode: 'en',
    tokenStore: MemoryTokenStore(),
    auth: FakeAuthRepository(),
    train: FakeTrainRepository(),
    analytics: FakeAnalyticsRepository(),
    cardio: FakeCardioRepository(),
    progress: FakeProgressRepository(),
    programs: FakeProgramRepository(
      own: [fakeProgram(id: 55, name: 'Spartan 4-day split')],
    ),
    nutrition: _Nutrition([_aiNutritionPlan()]),
    ai: fake,
    aiContext: store,
    aiPlanRequests: MemoryAiPlanRequestStore(),
    workoutPathStore: MemoryWorkoutPathStore(WorkoutPath.coach),
  );
  controller.api.authToken = 'test-token';
  controller.user = testUser();
  if (arabic) controller.setLocale(const Locale('ar'));
  final navigated = <int>[];

  await tester.pumpWidget(_host(controller, navigated, active, reducedMotion));
  await tester.pump();
  await tester.pump(const Duration(milliseconds: 50));
  return _Harness(controller, fake, navigated, store);
}

Widget _host(
  AppController controller,
  List<int> navigated,
  bool active,
  bool reducedMotion,
) => AppScope(
  controller: controller,
  child: MaterialApp(
    theme: buildAppTheme(),
    locale: controller.locale,
    builder: (context, child) => MediaQuery(
      data: MediaQuery.of(context).copyWith(disableAnimations: reducedMotion),
      child: child!,
    ),
    home: Directionality(
      textDirection: controller.isArabic
          ? TextDirection.rtl
          : TextDirection.ltr,
      child: AppStringsScope(
        strings: controller.strings,
        child: SpartanAiScreen(active: active, onNavigate: navigated.add),
      ),
    ),
  ),
);

Future<void> _settle(WidgetTester tester) async {
  await tester.pump();
  await tester.pump(const Duration(milliseconds: 100));
  await tester.pump(const Duration(milliseconds: 400));
}

Future<void> _type(WidgetTester tester, String text) async {
  await tester.enterText(find.byKey(const ValueKey('ai-input')), text);
  await tester.pump();
}

Future<void> _send(WidgetTester tester, String text) async {
  await _type(tester, text);
  await tester.tap(find.byKey(const ValueKey('ai-send')));
  await _settle(tester);
}

Future<void> _tapKey(WidgetTester tester, String key) async {
  final finder = find.byKey(ValueKey(key));
  await tester.ensureVisible(finder);
  await tester.pump();
  await tester.tap(finder);
  await _settle(tester);
}

AppStrings get _en => AppStrings.english;
AppStrings get _ar => AppStrings.arabic;

Future<void> _chooseWorkoutFlow(WidgetTester tester) async {
  await _tapKey(tester, 'ai-plan-action');
  await _tapKey(tester, 'ai-confirm');
  await tester.pump(const Duration(milliseconds: 600));
}

void main() {
  setUpAll(() async {
    await initializeDateFormatting('en', null);
    await initializeDateFormatting('ar', null);
  });

  // -------------------------------------------------------------------------
  group('parsing', () {
    test('suggestions carry both languages and availability', () {
      final result = AiSuggestions.fromJson({
        'data': [
          {
            'id': 1,
            'intent': 'workout_plan',
            'text': {'en': 'Plan my week', 'ar': 'خطط أسبوعي'},
          },
          {
            'id': 2,
            'intent': 'nutrition_plan',
            'text': {'en': 'Only english', 'ar': ''},
          },
          {'id': 3, 'intent': 'chat', 'text': {}},
          'junk',
        ],
        'meta': {'available': true},
      });
      expect(result.available, isTrue);
      expect(result.items, hasLength(2));
      expect(result.items.first.intent, AiIntent.workoutPlan);
      expect(result.items.first.textFor('ar'), 'خطط أسبوعي');
      expect(result.items.first.textFor('en'), 'Plan my week');
      expect(result.items.last.textFor('ar'), 'Only english');
      expect(
        AiSuggestions.fromJson({
          'data': [],
          'meta': {'available': false},
        }).available,
        isFalse,
      );
    });

    test('conversation and detail parse messages in order', () {
      final detail = AiConversationDetail.fromJson({
        'data': {
          'id': 5,
          'title': 'Leg day',
          'created_at': '2026-11-05T10:00:00+00:00',
          'updated_at': '2026-11-05T10:05:00+00:00',
          'messages': [
            {'id': 1, 'role': 'user', 'kind': 'text', 'content': 'Hi'},
            {
              'id': 2,
              'role': 'assistant',
              'kind': 'text',
              'content': 'Hello',
              'disclaimer': 'Not medical advice.',
            },
          ],
        },
      });
      expect(detail.conversation.title, 'Leg day');
      expect(detail.conversation.updatedAt, isNotNull);
      expect(detail.messages.map((m) => m.role), [
        AiRole.user,
        AiRole.assistant,
      ]);
      expect(detail.messages.last.disclaimer, 'Not medical advice.');
    });

    test('text, refusal, workout and nutrition kinds', () {
      expect(aiTextReply('x').kind, AiMessageKind.text);
      final refusal = aiRefusalReply();
      expect(refusal.kind, AiMessageKind.refusal);
      expect(refusal.isRefusal, isTrue);
      expect(refusal.disclaimer, isNull);

      final workout = aiPlanReply('workout_plan');
      expect(workout.kind, AiMessageKind.workoutPlan);
      final plan = workout.workout!;
      expect(plan.name, 'Spartan 4-day split');
      expect(plan.split, 'Upper / Lower');
      expect(plan.days, hasLength(2));
      expect(plan.exerciseCount, 3);
      final bench = plan.days.first.exercises.first;
      expect(bench.sets, 4);
      expect(bench.repsLabel, '6-8');
      expect(bench.restSeconds, 120);
      expect(bench.instructions, 'Keep shoulders packed.');
      expect(plan.days.first.exercises.last.repsLabel, '8');

      final nutrition = aiPlanReply('nutrition_plan', id: 904);
      expect(nutrition.kind, AiMessageKind.nutritionPlan);
      final np = nutrition.nutrition!;
      expect(np.dailyKcal, 2200);
      expect(np.targets.proteinG, 180);
      expect(np.days.single.dayOfWeek, isNull);
      final meal = np.days.single.meals.single;
      expect(meal.time, '08:00');
      expect(meal.items.first.unit, FoodUnit.g);
      expect(meal.items.last.unit, FoodUnit.piece);
      expect(meal.totals.kcal, 510);
    });

    test('a plan kind without a usable plan degrades to text', () {
      final broken = AiMessage.fromJson({
        'id': 1,
        'role': 'assistant',
        'kind': 'workout_plan',
        'content': 'fallback text',
        'structured': {'name': 'x', 'days': []},
      });
      expect(broken.kind, AiMessageKind.text);
      expect(broken.hasPlan, isFalse);
      final missing = AiMessage.fromJson({
        'id': 2,
        'role': 'assistant',
        'kind': 'nutrition_plan',
        'content': 'fallback',
        'structured': null,
      });
      expect(missing.kind, AiMessageKind.text);
    });

    test('send result carries the user message id', () {
      final result = AiSendResult.fromJson({
        'data': {
          'id': 9,
          'conversation_id': 5,
          'role': 'assistant',
          'kind': 'text',
          'content': 'Done',
        },
        'meta': {'user_message_id': 8},
      });
      expect(result.userMessageId, 8);
      expect(result.reply.content, 'Done');
    });

    test('context serializes only what is set and round-trips', () {
      expect(AiChatContext.empty.isEmpty, isTrue);
      expect(AiChatContext.empty.toJson(), isEmpty);
      const ctx = AiChatContext(
        goal: AiGoal.buildMuscle,
        experience: AiExperience.advanced,
        daysPerWeek: 4,
        equipment: [AiEquipment.fullGym, AiEquipment.bands],
        units: AiUnits.imperial,
      );
      expect(ctx.toJson(), {
        'goal': 'build_muscle',
        'experience': 'advanced',
        'days_per_week': 4,
        'equipment': ['full_gym', 'bands'],
        'units': 'imperial',
      });
      final back = AiChatContext.fromJson(ctx.toJson());
      expect(back.goal, AiGoal.buildMuscle);
      expect(back.equipment, [AiEquipment.fullGym, AiEquipment.bands]);
      expect(AiChatContext.fromJson({'days_per_week': 99}).daysPerWeek, isNull);
    });

    test('failures map from backend codes', () {
      AiFailureKind kind(ApiException e) => AiFailure.from(e).kind;
      expect(
        kind(_server(429, code: 'too_many_requests')),
        AiFailureKind.rateLimited,
      );
      expect(
        kind(_server(503, code: 'ai_unavailable')),
        AiFailureKind.unavailable,
      );
      expect(
        kind(_server(502, code: 'ai_provider_error')),
        AiFailureKind.providerError,
      );
      expect(
        kind(_server(502, code: 'ai_invalid_output')),
        AiFailureKind.invalidOutput,
      );
      expect(
        kind(_server(403, code: 'subscription_expired')),
        AiFailureKind.subscription,
      );
      expect(
        kind(_server(403, code: 'activation_required')),
        AiFailureKind.activation,
      );
      expect(
        kind(
          _server(
            422,
            fields: {
              'conversation': ['full'],
            },
          ),
        ),
        AiFailureKind.conversationLimit,
      );
      expect(
        kind(
          _server(
            422,
            fields: {
              'name': ['cap'],
            },
          ),
        ),
        AiFailureKind.workoutCap,
      );
      expect(
        kind(
          _server(
            422,
            fields: {
              'plan': ['cap'],
            },
          ),
        ),
        AiFailureKind.nutritionCap,
      );
      expect(
        kind(
          _server(
            422,
            fields: {
              'message': ['gone'],
            },
          ),
        ),
        AiFailureKind.planDeleted,
      );
      expect(kind(_server(404)), AiFailureKind.notFound);
      expect(
        AiFailure.from(ApiException.failure(NetworkFailureKind.noNetwork)).kind,
        AiFailureKind.network,
      );
    });

    test('D11: an uncoded 5xx never shows the raw server text', () {
      final failure = AiFailure.from(
        const ApiException.server(
          message: 'Maximum execution time of 30 seconds exceeded',
          statusCode: 500,
        ),
      );
      expect(failure.kind, AiFailureKind.providerError);
      expect(failure.retryable, isTrue);
      final text = _en.aiFailureText(failure);
      expect(text, isNot(contains('Maximum execution time')));
      expect(
        text,
        _en.aiFailureText(const AiFailure(AiFailureKind.providerError)),
      );
    });
  });

  // -------------------------------------------------------------------------
  group('repository wire format', () {
    late List<http.Request> requests;
    late int adoptStatus;

    ApiAiRepository repo() {
      requests = [];
      final client = ApiClient(
        baseUrl: 'https://x.test/api/v1',
        client: MockClient((request) async {
          requests.add(request);
          final path = request.url.path;
          if (path.endsWith('/suggestions')) {
            return http.Response(
              jsonEncode({
                'data': [],
                'meta': {'available': false},
              }),
              200,
            );
          }
          if (path.endsWith('/messages')) {
            return http.Response(
              jsonEncode({
                'data': {
                  'id': 9,
                  'role': 'assistant',
                  'kind': 'text',
                  'content': 'ok',
                },
                'meta': {'user_message_id': 8},
              }),
              201,
            );
          }
          if (path.endsWith('/adopt-workout')) {
            return http.Response(
              jsonEncode({
                'data': {
                  'id': 55,
                  'name': 'P',
                  'owner_type': 'trainee',
                  'origin': 'ai',
                  'days': [],
                },
              }),
              adoptStatus,
            );
          }
          if (path.endsWith('/adopt-nutrition')) {
            return http.Response(
              jsonEncode({
                'data': {'id': 7, 'source': 'ai', 'title': 'N'},
              }),
              adoptStatus,
            );
          }
          return http.Response(
            jsonEncode({
              'data': {'id': 3, 'title': 'T'},
            }),
            201,
          );
        }),
      )..authToken = 'tok';
      return ApiAiRepository(client);
    }

    test('suggestions GET and availability', () async {
      final result = await repo().suggestions();
      expect(requests.single.method, 'GET');
      expect(requests.single.url.path, '/api/v1/ai/suggestions');
      expect(result.available, isFalse);
    });

    test('create conversation posts the title', () async {
      final c = await repo().createConversation(title: 'Hello');
      expect(c.id, 3);
      expect(jsonDecode(requests.single.body), {'title': 'Hello'});
      expect(requests.single.url.path, '/api/v1/ai/conversations');
    });

    test('send posts content, intent and context', () async {
      final result = await repo().sendMessage(
        3,
        content: 'plan',
        intent: AiIntent.workoutPlan,
        context: const AiChatContext(goal: AiGoal.strength, daysPerWeek: 3),
      );
      expect(result.userMessageId, 8);
      expect(requests.single.url.path, '/api/v1/ai/conversations/3/messages');
      expect(jsonDecode(requests.single.body), {
        'content': 'plan',
        'intent': 'workout_plan',
        'context': {'goal': 'strength', 'days_per_week': 3},
      });
    });

    test('send omits an empty context', () async {
      await repo().sendMessage(3, content: 'hi', context: AiChatContext.empty);
      expect(jsonDecode(requests.single.body), {
        'content': 'hi',
        'intent': 'chat',
      });
    });

    test('adopt: 201 is new, 200 is already saved', () async {
      adoptStatus = 201;
      final created = await repo().adoptWorkout(11);
      expect(created.alreadySaved, isFalse);
      expect(created.plan.isAi, isTrue);
      expect(created.plan.isOwn, isTrue);
      expect(requests.single.url.path, '/api/v1/ai/messages/11/adopt-workout');
      adoptStatus = 200;
      expect((await repo().adoptWorkout(11)).alreadySaved, isTrue);
      final nutrition = await repo().adoptNutrition(12);
      expect(nutrition.alreadySaved, isTrue);
      expect(nutrition.plan.source, NutritionSource.ai);
      expect(
        requests.single.url.path,
        '/api/v1/ai/messages/12/adopt-nutrition',
      );
    });
  });

  // -------------------------------------------------------------------------
  group('chat screen', () {
    testWidgets('shows identity, empty state and suggestions (EN)', (
      tester,
    ) async {
      final h = await _open(tester);
      expect(find.text(_en.navSpartanAi), findsOneWidget);
      expect(find.text(_en.aiEmptyTitle), findsOneWidget);
      expect(find.text('Build me a 4-day split'), findsOneWidget);
      expect(find.text('How much protein do I need?'), findsOneWidget);
      expect(h.ai.suggestionCalls, 1);
      expect(find.byKey(const ValueKey('ai-input')), findsOneWidget);
    });

    testWidgets('suggestions follow the device language (AR)', (tester) async {
      await _open(tester, arabic: true);
      expect(find.text(_ar.aiEmptyTitle), findsOneWidget);
      expect(find.text('ابنِ لي برنامج 4 أيام'), findsOneWidget);
      expect(find.text('Build me a 4-day split'), findsNothing);
    });

    testWidgets('does not call the network until the tab is active', (
      tester,
    ) async {
      final h = await _open(tester, active: false);
      expect(h.ai.suggestionCalls, 0);
      await tester.pumpWidget(_host(h.controller, h.navigated, true, false));
      await _settle(tester);
      expect(h.ai.suggestionCalls, 1);
      expect(find.text(_en.aiEmptyTitle), findsOneWidget);
    });

    testWidgets(
      'send flow: typing indicator, disabled send, reply, disclaimer',
      (tester) async {
        final ai = FakeAiRepository()..sendGate = Completer<void>();
        final h = await _open(tester, ai: ai);
        await _type(tester, 'How much protein?');
        await tester.tap(find.byKey(const ValueKey('ai-send')));
        await tester.pump();
        await tester.pump(const Duration(milliseconds: 50));

        expect(find.text('How much protein?'), findsOneWidget);
        expect(find.byKey(const ValueKey('ai-typing')), findsOneWidget);
        expect(
          tester
              .widget<IconButton>(find.byKey(const ValueKey('ai-send')))
              .onPressed,
          isNull,
        );
        expect(
          tester
              .widget<TextField>(find.byKey(const ValueKey('ai-input')))
              .enabled,
          isFalse,
        );

        ai.sendGate!.complete();
        await _settle(tester);
        expect(find.byKey(const ValueKey('ai-typing')), findsNothing);
        expect(find.text('Eat 1.6 g of protein per kg.'), findsOneWidget);
        expect(find.text('Not medical advice.'), findsOneWidget);
        expect(find.text('How much protein?'), findsOneWidget);
        expect(h.ai.createCalls, 1);
        expect(h.ai.sent.single['intent'], AiIntent.chat);

        // The conversation is reused for the next message.
        await _send(tester, 'And carbs?');
        expect(h.ai.createCalls, 1);
        expect(
          h.ai.sent.last['conversationId'],
          h.ai.sent.first['conversationId'],
        );
      },
    );

    testWidgets('input is limited to 2000 characters with a counter', (
      tester,
    ) async {
      await _open(tester);
      expect(find.text('0 / 2000'), findsOneWidget);
      await _type(tester, 'a' * 2100);
      expect(find.text('2000 / 2000'), findsOneWidget);
      // Empty / whitespace cannot be sent.
      await _type(tester, '   ');
      expect(
        tester
            .widget<IconButton>(find.byKey(const ValueKey('ai-send')))
            .onPressed,
        isNull,
      );
    });

    testWidgets('refusal replies are styled distinctly', (tester) async {
      final ai = FakeAiRepository()..replies.add(aiRefusalReply());
      await _open(tester, ai: ai);
      await _send(tester, 'write me a python script');
      expect(find.text(aiRefusalText), findsOneWidget);
      expect(find.text(_en.aiRefusalLabel), findsOneWidget);
      // A normal answer has no refusal label.
      await _send(tester, 'protein?');
      expect(find.text(_en.aiRefusalLabel), findsOneWidget);
    });

    testWidgets('a suggestion sends its text with its intent', (tester) async {
      final h = await _open(tester);
      await tester.tap(find.text('Build me a 4-day split'));
      await _settle(tester);
      // Plans use the asynchronous plan-request endpoint, not the sync one.
      expect(h.ai.sent, isEmpty);
      expect(h.ai.planCreates.single['content'], 'Build me a 4-day split');
      expect(h.ai.planCreates.single['intent'], AiIntent.workoutPlan);
      expect(find.text('Build me a 4-day split'), findsOneWidget);
    });

    testWidgets('Plan for me selects the intent for one message', (
      tester,
    ) async {
      final h = await _open(tester);
      await _tapKey(tester, 'ai-intent-nutrition_plan');
      await _send(tester, 'cutting meals');
      expect(h.ai.sent, isEmpty);
      expect(h.ai.planCreates.single['intent'], AiIntent.nutritionPlan);
      await tester.tap(find.byKey(const ValueKey('ai-drafting-cancel')));
      await _settle(tester);
      await _send(tester, 'thanks');
      expect(h.ai.sent.last['intent'], AiIntent.chat);
    });

    testWidgets('context is edited, remembered and sent', (tester) async {
      final h = await _open(tester);
      await _tapKey(tester, 'ai-context-chip');
      await tester.tap(
        find.byKey(ValueKey('ai-ctx-${_en.aiGoalLabel(AiGoal.buildMuscle)}')),
      );
      await tester.pump();
      await tester.tap(find.byKey(const ValueKey('ai-days-4')));
      await tester.pump();
      final bands = find.byKey(
        ValueKey('ai-ctx-${_en.aiEquipmentLabel(AiEquipment.bands)}'),
      );
      await tester.ensureVisible(bands);
      await tester.tap(bands);
      await tester.pump();
      await _tapKey(tester, 'ai-context-save');

      expect(h.context.value.goal, AiGoal.buildMuscle);
      expect(h.context.value.daysPerWeek, 4);
      expect(find.text(_en.aiPersonalized), findsOneWidget);

      await _send(tester, 'plan please');
      expect(h.ai.sent.single['context'], {
        'goal': 'build_muscle',
        'days_per_week': 4,
        'equipment': ['bands'],
      });
    });

    testWidgets('a remembered context is loaded and can be cleared', (
      tester,
    ) async {
      final store = MemoryAiContextStore(
        const AiChatContext(goal: AiGoal.strength),
      );
      final h = await _open(tester, contextStore: store);
      expect(find.text(_en.aiPersonalized), findsOneWidget);
      await _send(tester, 'hi');
      expect(h.ai.sent.single['context'], {'goal': 'strength'});
      await _tapKey(tester, 'ai-context-chip');
      await _tapKey(tester, 'ai-context-clear');
      expect(store.value.isEmpty, isTrue);
      expect(find.text(_en.aiPersonalize), findsOneWidget);
    });
  });

  // -------------------------------------------------------------------------
  group('history', () {
    FakeAiRepository seeded() {
      final ai = FakeAiRepository()
        ..conversationList = const [
          AiConversation(id: 1, title: 'Leg day plan'),
          AiConversation(id: 2, title: 'Protein questions'),
        ];
      ai.details['2'] = AiConversationDetail(
        conversation: const AiConversation(id: 2, title: 'Protein questions'),
        messages: [
          AiMessage.fromJson({
            'id': 21,
            'role': 'user',
            'kind': 'text',
            'content': 'How much protein?',
          }),
          aiTextReply('Around 1.6 g per kg.', id: 22),
        ],
      );
      return ai;
    }

    testWidgets('lists, opens and shows a saved conversation', (tester) async {
      final ai = seeded();
      await _open(tester, ai: ai);
      await _tapKey(tester, 'ai-history');
      expect(find.text('Leg day plan'), findsOneWidget);
      expect(find.text('Protein questions'), findsOneWidget);

      await _tapKey(tester, 'ai-conversation-2');
      expect(find.text('Leg day plan'), findsNothing);
      expect(find.text('How much protein?'), findsOneWidget);
      expect(find.text('Around 1.6 g per kg.'), findsOneWidget);

      // Continuing the opened conversation does not create a new one.
      await _send(tester, 'and fats?');
      expect(ai.createCalls, 0);
      expect(ai.sent.single['conversationId'], 2);
    });

    testWidgets('deletes after confirmation only', (tester) async {
      final ai = seeded();
      await _open(tester, ai: ai);
      await _tapKey(tester, 'ai-history');

      await _tapKey(tester, 'ai-delete-1');
      expect(find.text(_en.aiDeleteTitle), findsOneWidget);
      await tester.tap(find.text(_en.cancel));
      await _settle(tester);
      expect(ai.deleted, isEmpty);
      expect(find.text('Leg day plan'), findsOneWidget);

      await _tapKey(tester, 'ai-delete-1');
      await tester.tap(find.text(_en.delete));
      await _settle(tester);
      expect(ai.deleted, ['1']);
      expect(find.text('Leg day plan'), findsNothing);
      expect(find.text('Protein questions'), findsOneWidget);
    });

    testWidgets('New conversation clears the chat', (tester) async {
      final ai = seeded();
      await _open(tester, ai: ai);
      await _send(tester, 'first question');
      expect(find.text('first question'), findsOneWidget);
      await _tapKey(tester, 'ai-history');
      await _tapKey(tester, 'ai-new-conversation');
      expect(find.text('first question'), findsNothing);
      expect(find.text(_en.aiEmptyTitle), findsOneWidget);
      await _send(tester, 'second');
      expect(ai.createCalls, 2);
    });

    testWidgets('open failure is reported and keeps the chat', (tester) async {
      final ai = seeded()..openError = _server(404);
      await _open(tester, ai: ai);
      await _tapKey(tester, 'ai-history');
      await _tapKey(tester, 'ai-conversation-2');
      expect(
        find.text(_en.aiFailureText(const AiFailure(AiFailureKind.notFound))),
        findsOneWidget,
      );
    });

    testWidgets('empty history says so', (tester) async {
      await _open(tester);
      await _tapKey(tester, 'ai-history');
      expect(find.text(_en.aiHistoryEmpty), findsOneWidget);
    });
  });

  // -------------------------------------------------------------------------
  group('unavailable, activation and failures', () {
    testWidgets('available=false shows the honest not-connected state', (
      tester,
    ) async {
      final ai = FakeAiRepository(
        suggestionsResult: const AiSuggestions(available: false),
      );
      await _open(tester, ai: ai);
      expect(find.text(_en.aiNotConnectedTitle), findsOneWidget);
      expect(find.byKey(const ValueKey('ai-input')), findsNothing);
      expect(find.text(_en.aiEmptyTitle), findsNothing);

      // Switching it on later is picked up by "Check again".
      ai.suggestionsResult = const AiSuggestions(available: true);
      await tester.tap(find.text(_en.aiCheckAgain));
      await _settle(tester);
      expect(find.text(_en.aiEmptyTitle), findsOneWidget);
    });

    testWidgets('503 on suggestions is also not-connected', (tester) async {
      final ai = FakeAiRepository()
        ..suggestionsError = _server(503, code: 'ai_unavailable');
      await _open(tester, ai: ai);
      expect(find.text(_en.aiNotConnectedTitle), findsOneWidget);
    });

    testWidgets('503 on send stays honest and retry does not duplicate', (
      tester,
    ) async {
      final ai = FakeAiRepository()
        ..sendErrors.add(_server(503, code: 'ai_unavailable'));
      await _open(tester, ai: ai);
      await _send(tester, 'hello coach');
      expect(find.text('hello coach'), findsOneWidget);
      expect(
        find.text(
          _en.aiFailureText(const AiFailure(AiFailureKind.unavailable)),
        ),
        findsOneWidget,
      );
      expect(find.text('Eat 1.6 g of protein per kg.'), findsNothing);

      await tester.tap(find.text(_en.retry));
      await _settle(tester);
      expect(find.text('hello coach'), findsOneWidget);
      expect(find.text('Eat 1.6 g of protein per kg.'), findsOneWidget);
      expect(find.text(_en.retry), findsNothing);
      expect(ai.sent, hasLength(2));
      expect(ai.createCalls, 1);
    });

    for (final (name, error, expected)
        in <(String, ApiException, AiFailureKind)>[
          (
            '429',
            _server(429, code: 'too_many_requests'),
            AiFailureKind.rateLimited,
          ),
          (
            '502 provider',
            _server(502, code: 'ai_provider_error'),
            AiFailureKind.providerError,
          ),
          (
            '502 invalid output',
            _server(502, code: 'ai_invalid_output'),
            AiFailureKind.invalidOutput,
          ),
          (
            'network',
            ApiException.failure(NetworkFailureKind.noNetwork),
            AiFailureKind.network,
          ),
        ]) {
      testWidgets('$name shows a localized message and retries in place', (
        tester,
      ) async {
        final ai = FakeAiRepository()..sendErrors.add(error);
        await _open(tester, ai: ai);
        await _send(tester, 'question one');
        expect(
          find.text(_en.aiFailureText(AiFailure.from(error))),
          findsOneWidget,
        );
        expect(AiFailure.from(error).kind, expected);
        expect(find.text('question one'), findsOneWidget);

        await tester.tap(find.text(_en.retry));
        await _settle(tester);
        expect(find.text('question one'), findsOneWidget);
        expect(find.text('Eat 1.6 g of protein per kg.'), findsOneWidget);
        expect(ai.sent.map((s) => s['content']), [
          'question one',
          'question one',
        ]);
      });
    }

    testWidgets('subscription_expired shows the subscription panel', (
      tester,
    ) async {
      final ai = FakeAiRepository()
        ..sendErrors.add(_server(403, code: 'subscription_expired'));
      await _open(tester, ai: ai);
      await _send(tester, 'hi');
      expect(find.byType(SubscriptionRequiredPanel), findsOneWidget);
      expect(find.text(_en.retry), findsNothing);
    });

    testWidgets('activation_required routes to the activation panel', (
      tester,
    ) async {
      final ai = FakeAiRepository()
        ..suggestionsError = _server(403, code: 'activation_required');
      await _open(tester, ai: ai);
      expect(find.byType(AiActivationPanel), findsOneWidget);
      expect(find.text(_en.aiActivationTitle), findsOneWidget);
      expect(find.byKey(const ValueKey('ai-input')), findsNothing);
    });

    testWidgets('initial network failure offers retry', (tester) async {
      final ai = FakeAiRepository()
        ..suggestionsError = ApiException.failure(NetworkFailureKind.noNetwork);
      await _open(tester, ai: ai);
      expect(
        find.text(_en.networkTitle(NetworkFailureKind.noNetwork)),
        findsOneWidget,
      );
      ai.suggestionsError = null;
      await tester.tap(find.text(_en.retry));
      await _settle(tester);
      expect(find.text(_en.aiEmptyTitle), findsOneWidget);
    });

    testWidgets('reduced motion leaves no running animation while pending', (
      tester,
    ) async {
      final ai = FakeAiRepository()..sendGate = Completer<void>();
      await _open(tester, ai: ai, reducedMotion: true);
      await _type(tester, 'hello');
      await tester.tap(find.byKey(const ValueKey('ai-send')));
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 100));
      expect(find.byKey(const ValueKey('ai-typing')), findsOneWidget);
      await tester.pump(const Duration(milliseconds: 600));
      expect(tester.hasRunningAnimations, isFalse);
      ai.sendGate!.complete();
      await _settle(tester);
    });
  });

  // -------------------------------------------------------------------------
  group('plan previews and adoption', () {
    testWidgets('workout preview shows overview, days, exercises', (
      tester,
    ) async {
      final ai = FakeAiRepository()..replies.add(aiPlanReply('workout_plan'));
      await _open(tester, ai: ai);
      await _send(tester, 'plan');
      expect(find.text('Here is your workout plan.'), findsOneWidget);
      expect(find.text('Spartan 4-day split'), findsOneWidget);
      expect(find.textContaining('Upper / Lower'), findsOneWidget);
      expect(find.text(_en.aiChooseWorkout), findsOneWidget);
      // Days are collapsed until opened.
      expect(find.text('Bench Press'), findsNothing);
      await _tapKey(tester, 'ai-day-1');
      expect(find.text('Bench Press'), findsOneWidget);
      expect(find.text('4 × 6-8'), findsOneWidget);
      expect(find.text('3 × 8'), findsOneWidget);
      expect(find.textContaining('2m'), findsWidgets);
      expect(find.text('Keep shoulders packed.'), findsOneWidget);
      expect(
        find.text('Consult a professional before starting.'),
        findsOneWidget,
      );
    });

    testWidgets('choose workout: confirm, adopt, success and navigate', (
      tester,
    ) async {
      final ai = FakeAiRepository()..replies.add(aiPlanReply('workout_plan'));
      final h = await _open(tester, ai: ai);
      await _send(tester, 'plan');

      await _tapKey(tester, 'ai-plan-action');
      expect(find.text(_en.aiConfirmWorkoutTitle), findsOneWidget);
      // Cancel does not call the backend.
      await tester.tap(find.text(_en.cancel));
      await _settle(tester);
      expect(ai.adoptedWorkout, isEmpty);

      await _tapKey(tester, 'ai-plan-action');
      await _tapKey(tester, 'ai-confirm');
      await tester.pump(const Duration(milliseconds: 600));

      expect(ai.adoptedWorkout, ['903']);
      expect(find.text(_en.aiWorkoutSaved), findsOneWidget);
      expect(h.navigated, [AppTab.workout.index]);
      expect(await h.controller.workoutPathStore.read(), WorkoutPath.personal);
      expect(h.controller.workoutRevision.value, 1);
      expect(find.byType(ProgramDetailScreen), findsOneWidget);
      expect(find.text('Spartan 4-day split'), findsWidgets);
    });

    testWidgets('already saved (200) says so and still navigates', (
      tester,
    ) async {
      final ai = FakeAiRepository()
        ..adoptAlreadySaved = true
        ..replies.add(aiPlanReply('workout_plan'));
      final h = await _open(tester, ai: ai);
      await _send(tester, 'plan');
      await _chooseWorkoutFlow(tester);
      expect(find.text(_en.aiAlreadySaved), findsOneWidget);
      expect(find.text(_en.aiWorkoutSaved), findsNothing);
      expect(find.byType(ProgramDetailScreen), findsOneWidget);
      expect(h.navigated, [AppTab.workout.index]);
    });

    testWidgets('nutrition preview shows targets, meals and items', (
      tester,
    ) async {
      final ai = FakeAiRepository()..replies.add(aiPlanReply('nutrition_plan'));
      await _open(tester, ai: ai);
      await _send(tester, 'meals');
      expect(find.text('Cutting plan'), findsOneWidget);
      expect(find.text(_en.aiDailyTargets), findsOneWidget);
      expect(find.byType(MacroSummary), findsOneWidget);
      expect(find.text(_en.aiAddNutrition), findsOneWidget);
      // A single "every day" row is expanded.
      expect(find.text('Breakfast'), findsOneWidget);
      expect(find.textContaining('Oats'), findsOneWidget);
      expect(find.textContaining('Eggs'), findsOneWidget);
    });

    testWidgets('add to my nutrition plan: confirm, adopt, navigate', (
      tester,
    ) async {
      final ai = FakeAiRepository()..replies.add(aiPlanReply('nutrition_plan'));
      final h = await _open(tester, ai: ai);
      await _send(tester, 'meals');
      await _tapKey(tester, 'ai-plan-action');
      expect(find.text(_en.aiConfirmNutritionTitle), findsOneWidget);
      await _tapKey(tester, 'ai-confirm');
      await tester.pump(const Duration(milliseconds: 600));

      expect(ai.adoptedNutrition, ['903']);
      expect(find.text(_en.aiNutritionSaved), findsOneWidget);
      expect(h.navigated, [AppTab.nutrition.index]);
      expect(h.controller.nutritionRevision.value, 1);
      expect(find.byType(NutritionPlanDetailScreen), findsOneWidget);
    });

    testWidgets('nutrition already saved (200) says so', (tester) async {
      final ai = FakeAiRepository()
        ..adoptAlreadySaved = true
        ..replies.add(aiPlanReply('nutrition_plan'));
      await _open(tester, ai: ai);
      await _send(tester, 'meals');
      await _tapKey(tester, 'ai-plan-action');
      await _tapKey(tester, 'ai-confirm');
      await tester.pump(const Duration(milliseconds: 600));
      expect(find.text(_en.aiAlreadySaved), findsOneWidget);
      expect(find.byType(NutritionPlanDetailScreen), findsOneWidget);
    });

    testWidgets('workout cap 422 shows a clear message and stays', (
      tester,
    ) async {
      final ai = FakeAiRepository()
        ..adoptError = _server(
          422,
          fields: {
            'name': ['cap'],
          },
        )
        ..replies.add(aiPlanReply('workout_plan'));
      final h = await _open(tester, ai: ai);
      await _send(tester, 'plan');
      await _chooseWorkoutFlow(tester);
      expect(
        find.text(_en.aiFailureText(const AiFailure(AiFailureKind.workoutCap))),
        findsOneWidget,
      );
      expect(find.byType(ProgramDetailScreen), findsNothing);
      expect(h.navigated, isEmpty);
    });

    testWidgets('nutrition cap and deleted-plan 422s are mapped', (
      tester,
    ) async {
      final ai = FakeAiRepository()
        ..adoptError = _server(
          422,
          fields: {
            'plan': ['cap'],
          },
        )
        ..replies.add(aiPlanReply('nutrition_plan'));
      await _open(tester, ai: ai);
      await _send(tester, 'meals');
      await _tapKey(tester, 'ai-plan-action');
      await _tapKey(tester, 'ai-confirm');
      expect(
        find.text(
          _en.aiFailureText(const AiFailure(AiFailureKind.nutritionCap)),
        ),
        findsOneWidget,
      );
      ai.adoptError = _server(
        422,
        fields: {
          'message': ['gone'],
        },
      );
      await _tapKey(tester, 'ai-plan-action');
      await _tapKey(tester, 'ai-confirm');
      expect(
        find.text(
          _en.aiFailureText(const AiFailure(AiFailureKind.planDeleted)),
        ),
        findsOneWidget,
      );
    });

    testWidgets('subscription_expired on adopt shows the panel', (
      tester,
    ) async {
      final ai = FakeAiRepository()
        ..adoptError = _server(403, code: 'subscription_expired')
        ..replies.add(aiPlanReply('workout_plan'));
      await _open(tester, ai: ai);
      await _send(tester, 'plan');
      await _chooseWorkoutFlow(tester);
      expect(find.byType(SubscriptionRequiredPanel), findsOneWidget);
    });
  });

  // -------------------------------------------------------------------------
  group('AI origin badge and Nutrition tab', () {
    testWidgets('workout and nutrition cards show the AI badge', (
      tester,
    ) async {
      final ai = WorkoutProgram(
        summary: ProgramSummary.fromJson({
          'id': 1,
          'name': 'AI plan',
          'owner_type': 'trainee',
          'origin': 'ai',
          'is_active': true,
          'days': const [],
        }),
      );
      final plain = fakeProgram(id: 2, name: 'Plain plan');
      await tester.pumpWidget(
        MaterialApp(
          theme: buildAppTheme(),
          home: Scaffold(
            body: ListView(
              children: [
                ProgramCard(program: ai, onTap: () {}),
                ProgramCard(program: plain, onTap: () {}),
                NutritionPlanCard(plan: _aiNutritionPlan(), onTap: () {}),
              ],
            ),
          ),
        ),
      );
      // One badge per AI card (program + nutrition), none for the plain one.
      expect(find.text('AI'), findsNWidgets(2));
    });

    testWidgets('Nutrition tab reloads and opens My plans after an AI save', (
      tester,
    ) async {
      final controller = AppController(
        initialLanguageCode: 'en',
        tokenStore: MemoryTokenStore(),
        auth: FakeAuthRepository(),
        nutrition: _Nutrition([]),
        ai: FakeAiRepository(),
      );
      controller.api.authToken = 't';
      controller.user = testUser();
      await tester.pumpWidget(
        AppScope(
          controller: controller,
          child: MaterialApp(
            theme: buildAppTheme(),
            home: AppStringsScope(
              strings: AppStrings.english,
              child: const NutritionScreen(),
            ),
          ),
        ),
      );
      await _settle(tester);
      expect(find.text(_en.nutritionEmptyCoachSub), findsOneWidget);
      controller.nutritionPlansChanged();
      await _settle(tester);
      expect(find.text(_en.nutritionEmptyOwnSub), findsOneWidget);
    });
  });
}
