import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/core/api_exception.dart';
import 'package:mobile/design/app_theme.dart';
import 'package:mobile/features/spartan_ai/ai_chat_widgets.dart';
import 'package:mobile/features/spartan_ai/ai_failure.dart';
import 'package:mobile/features/spartan_ai/ai_grounding_widgets.dart';
import 'package:mobile/features/spartan_ai/ai_models.dart';
import 'package:mobile/features/spartan_ai/ai_repository.dart';
import 'package:mobile/features/spartan_ai/ai_view_model.dart';
import 'package:mobile/localization/ai_strings.dart';
import 'package:mobile/localization/app_strings.dart';

AiMessage _message({Object? grounding, bool withKey = true}) =>
    AiMessage.fromJson({
      'id': 1,
      'role': 'assistant',
      'kind': 'text',
      'content': 'Do 3 sets of squats.',
      'language': 'en',
      'created_at': '2026-11-05T10:00:00+00:00',
      if (withKey) 'grounding': grounding,
    });

Widget _host(Widget child, {bool arabic = false, bool reduced = false}) =>
    AppStringsScope(
      strings: arabic ? AppStrings.arabic : AppStrings.english,
      child: MaterialApp(
        theme: buildAppTheme(),
        locale: Locale(arabic ? 'ar' : 'en'),
        builder: (context, child) => MediaQuery(
          data: MediaQuery.of(context).copyWith(disableAnimations: reduced),
          child: Directionality(
            textDirection: arabic ? TextDirection.rtl : TextDirection.ltr,
            child: child!,
          ),
        ),
        home: Scaffold(body: SingleChildScrollView(child: child)),
      ),
    );

ChatEntry _entry(AiMessage message) => ChatEntry(
  localId: 1,
  role: AiRole.assistant,
  content: message.content,
  message: message,
);

const _full = {
  'sources': [
    {'type': 'exercise', 'label': 'Barbell Back Squat'},
    {'type': 'food', 'label': 'Koshari'},
    {'type': 'workout_plan', 'label': 'Push Pull Legs'},
    {'type': 'nutrition_plan', 'label': 'Cutting 2000'},
  ],
  'nutrition_estimate': true,
  'has_suggestion': true,
};

void main() {
  final en = AppStrings.english;
  final ar = AppStrings.arabic;

  group('grounding parsing', () {
    test('absent, null and malformed grounding never break a message', () {
      expect(_message(withKey: false).grounding, isNull);
      expect(_message().grounding, isNull);
      expect(_message(grounding: 'oops').grounding, isNull);
      expect(_message(grounding: <String, Object?>{}).grounding, isNull);
      expect(
        _message(
          grounding: {
            'sources': 'nope',
            'nutrition_estimate': null,
            'has_suggestion': null,
          },
        ).grounding,
        isNull,
      );
    });

    test('keeps known source types, skips unknown or empty ones', () {
      final g = _message(
        grounding: {
          'sources': [
            {'type': 'exercise', 'label': 'Squat'},
            {'type': 'alien', 'label': 'x'},
            {'type': 'food', 'label': ''},
            'garbage',
            null,
          ],
          'nutrition_estimate': true,
        },
      ).grounding!;
      expect(g.sources.map((s) => s.label), ['Squat']);
      expect(g.sources.single.type, AiGroundingType.exercise);
      expect(g.nutritionEstimate, isTrue);
      expect(g.hasSuggestion, isFalse);
    });

    test('user messages never carry grounding', () {
      final m = AiMessage.fromJson({
        'id': 2,
        'role': 'user',
        'kind': 'text',
        'content': 'hi',
        'grounding': _full,
      });
      expect(m.grounding, isNull);
    });
  });

  group('grounding UI', () {
    testWidgets('verified chips, suggestion badge+note, estimate warning', (
      tester,
    ) async {
      await tester.pumpWidget(
        _host(AiBubble(entry: _entry(_message(grounding: _full)))),
      );
      expect(find.text(en.aiVerifiedTitle), findsOneWidget);
      for (final label in [
        'Barbell Back Squat',
        'Koshari',
        'Push Pull Legs',
        'Cutting 2000',
      ]) {
        expect(find.text(label), findsOneWidget);
      }
      expect(find.text(en.aiSuggestionBadge), findsOneWidget);
      expect(
        en.aiSuggestionNote,
        'Suggestions are not verified data. Check with your coach.',
      );
      expect(find.text(en.aiSuggestionNote), findsOneWidget);
      expect(find.text(en.aiEstimateNote), findsOneWidget);
      // The AI text itself is still there, separate from the verified part.
      expect(find.text('Do 3 sets of squats.'), findsOneWidget);
    });

    testWidgets('sources only: no suggestion or estimate rows', (tester) async {
      await tester.pumpWidget(
        _host(
          AiBubble(
            entry: _entry(
              _message(
                grounding: {
                  'sources': [
                    {'type': 'exercise', 'label': 'Deadlift'},
                  ],
                },
              ),
            ),
          ),
        ),
      );
      expect(find.text('Deadlift'), findsOneWidget);
      expect(find.byKey(const ValueKey('ai-suggestion-note')), findsNothing);
      expect(find.byKey(const ValueKey('ai-estimate-note')), findsNothing);
    });

    testWidgets('no grounding renders nothing extra', (tester) async {
      await tester.pumpWidget(
        _host(AiBubble(entry: _entry(_message(withKey: false)))),
      );
      expect(find.byKey(const ValueKey('ai-grounding')), findsNothing);
      expect(find.text(en.aiVerifiedTitle), findsNothing);
    });

    testWidgets('Arabic copy, RTL, no overflow at 320dp', (tester) async {
      tester.view.physicalSize = const Size(320, 900);
      tester.view.devicePixelRatio = 1.0;
      addTearDown(tester.view.resetPhysicalSize);
      addTearDown(tester.view.resetDevicePixelRatio);
      await tester.pumpWidget(
        _host(
          AiGroundingSection(grounding: AiGrounding.tryParse(_full)),
          arabic: true,
        ),
      );
      expect(find.text(ar.aiVerifiedTitle), findsOneWidget);
      expect(find.text('اقتراح من الذكاء الاصطناعي'), findsOneWidget);
      expect(find.text(ar.aiSuggestionNote), findsOneWidget);
      expect(find.text(ar.aiEstimateNote), findsOneWidget);
      expect(tester.takeException(), isNull);
    });
  });

  group('quick prompts', () {
    testWidgets('local prompts show when the backend sent none', (
      tester,
    ) async {
      final sent = <AiSuggestion>[];
      await tester.pumpWidget(
        _host(
          SizedBox(
            height: 700,
            child: AiEmptyState(suggestions: const [], onSuggestion: sent.add),
          ),
        ),
      );
      for (final text in [
        "What's my workout today?",
        'Explain my plan',
        'How do I do a squat correctly?',
        'Calories in koshari?',
        'Suggest an alternative to bench press',
        'Suggest a meal for my goal',
      ]) {
        expect(find.text(text), findsOneWidget);
      }
      await tester.tap(find.text('Explain my plan'));
      expect(sent.single.textEn, 'Explain my plan');
      expect(sent.single.intent, AiIntent.chat);
    });

    testWidgets('Arabic local prompts; backend list wins when present', (
      tester,
    ) async {
      await tester.pumpWidget(
        _host(
          SizedBox(
            height: 700,
            child: AiEmptyState(suggestions: const [], onSuggestion: (_) {}),
          ),
          arabic: true,
        ),
      );
      expect(find.text('اشرح لي خطتي'), findsOneWidget);
      expect(find.text('Explain my plan'), findsNothing);

      await tester.pumpWidget(
        _host(
          SizedBox(
            height: 700,
            child: AiEmptyState(
              suggestions: const [
                AiSuggestion(
                  id: 1,
                  intent: AiIntent.chat,
                  textEn: 'From backend',
                  textAr: 'من الخادم',
                ),
              ],
              onSuggestion: (_) {},
            ),
          ),
        ),
      );
      expect(find.text('From backend'), findsOneWidget);
      expect(find.text('Explain my plan'), findsNothing);
    });
  });

  group('thinking indicator', () {
    testWidgets('rotates friendly status lines and stops on the last', (
      tester,
    ) async {
      await tester.pumpWidget(
        _host(
          const AiTypingIndicator(stepInterval: Duration(seconds: 3)),
          reduced: true,
        ),
      );
      final steps = en.aiThinkingSteps;
      expect(steps, [
        'Reading your plan...',
        'Checking our exercise library...',
        'Writing your answer...',
      ]);
      expect(find.text(steps[0]), findsOneWidget);
      await tester.pump(const Duration(seconds: 3));
      await tester.pump();
      expect(find.text(steps[1]), findsOneWidget);
      await tester.pump(const Duration(seconds: 3));
      await tester.pump(const Duration(seconds: 3));
      await tester.pump(const Duration(seconds: 3));
      expect(find.text(steps[2]), findsOneWidget);
    });

    testWidgets('Arabic status lines', (tester) async {
      await tester.pumpWidget(
        _host(const AiTypingIndicator(), arabic: true, reduced: true),
      );
      expect(find.text(ar.aiThinkingSteps.first), findsOneWidget);
      expect(ar.aiThinkingSteps, everyElement(isNotEmpty));
    });

    test('request timeout is at least 60 s', () {
      expect(aiSendTimeout, greaterThanOrEqualTo(const Duration(seconds: 60)));
    });
  });

  group('error mapping', () {
    ApiException err(int status, String code) =>
        ApiException.server(message: 'm', statusCode: status, code: code);

    test('each AI error code maps to a distinct, localized message', () {
      final cases = <String, (ApiException, AiFailureKind)>{
        'ai_unavailable': (
          err(503, 'ai_unavailable'),
          AiFailureKind.unavailable,
        ),
        'provider 502': (
          err(502, 'ai_provider_error'),
          AiFailureKind.providerError,
        ),
        'provider 504': (
          err(504, 'ai_provider_error'),
          AiFailureKind.providerError,
        ),
        'invalid output': (
          err(502, 'ai_invalid_output'),
          AiFailureKind.invalidOutput,
        ),
        'quota 503': (err(503, 'ai_quota_exhausted'), AiFailureKind.dailyLimit),
        'quota 429': (err(429, 'ai_quota_exhausted'), AiFailureKind.dailyLimit),
        'too many': (err(429, 'too_many_requests'), AiFailureKind.rateLimited),
      };
      final texts = <String>{};
      cases.forEach((name, c) {
        final failure = AiFailure.from(c.$1);
        expect(failure.kind, c.$2, reason: name);
        for (final strings in [en, ar]) {
          final text = strings.aiFailureText(failure);
          expect(text, isNotEmpty, reason: name);
          expect(text, isNot(contains('Request failed')), reason: name);
        }
        texts.add(en.aiFailureText(failure));
      });
      // unavailable, provider, invalid, quota, rate limit => five messages.
      expect(texts, hasLength(5));
    });
  });
}
