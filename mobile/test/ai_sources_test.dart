import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:mobile/design/app_theme.dart';
import 'package:mobile/features/spartan_ai/ai_chat_widgets.dart';
import 'package:mobile/features/spartan_ai/ai_models.dart';
import 'package:mobile/features/spartan_ai/ai_view_model.dart';
import 'package:mobile/localization/ai_strings.dart';
import 'package:mobile/localization/app_strings.dart';

Map<String, Object?> _source({
  String ref = 'S1',
  bool cited = true,
  Object? pageStart = 4,
  Object? pageEnd = 5,
  String? url = 'https://example.test/guide',
}) => {
  'ref': ref,
  'chunk_id': 12,
  'source_id': 3,
  'source_title': 'Synthetic Protein Guide',
  'publisher': 'Fixture Press',
  'license': 'Test fixture',
  'url': url,
  'document_version': 1,
  'page_start': pageStart,
  'page_end': pageEnd,
  'heading': 'Protein per meal',
  'excerpt': 'Spread protein across meals.',
  'cited': cited,
};

Map<String, Object?> _json({
  List<Map<String, Object?>>? sources,
  Object? knowledge,
  bool withKeys = true,
}) => {
  'id': 101,
  'role': 'assistant',
  'kind': 'text',
  'content': 'Eat protein with each meal [S1].',
  'structured': null,
  if (withKeys) 'sources': sources ?? [],
  if (withKeys) 'knowledge': knowledge,
  'language': 'en',
};

Future<void> _pump(
  WidgetTester tester,
  Map<String, Object?> json, {
  bool arabic = false,
}) async {
  final message = AiMessage.fromJson(json);
  tester.view.physicalSize = const Size(600, 1600);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.reset);
  await tester.pumpWidget(
    AppStringsScope(
      strings: arabic ? AppStrings.arabic : AppStrings.fallback,
      child: MaterialApp(
        theme: buildAppTheme(),
        locale: Locale(arabic ? 'ar' : 'en'),
        localizationsDelegates: const [
          GlobalMaterialLocalizations.delegate,
          GlobalWidgetsLocalizations.delegate,
          GlobalCupertinoLocalizations.delegate,
        ],
        supportedLocales: const [Locale('en'), Locale('ar')],
        home: Scaffold(
          body: SingleChildScrollView(
            child: AiBubble(
              entry: ChatEntry(
                localId: 1,
                role: AiRole.assistant,
                content: message.content,
                message: message,
              ),
            ),
          ),
        ),
      ),
    ),
  );
  await tester.pump();
}

const _grounded = {'used': true, 'reason': null, 'degraded': false};

void main() {
  group('model parsing', () {
    test('old message without keys', () {
      final m = AiMessage.fromJson(_json(withKeys: false));
      expect(m.sources, isEmpty);
      expect(m.knowledge, isNull);
    });

    test('sources and knowledge parse; pages none/single/range', () {
      final m = AiMessage.fromJson(
        _json(
          sources: [
            _source(pageStart: null, pageEnd: null),
            _source(ref: 'S2', pageEnd: null),
            _source(ref: 'S3'),
            _source(ref: 'S4', pageEnd: 4),
          ],
          knowledge: {'used': false, 'reason': 'no_relevant_source'},
        ),
      );
      expect(m.sources, hasLength(4));
      expect(m.knowledge!.used, isFalse);
      expect(m.knowledge!.reason, AiKnowledgeReason.noRelevantSource);
      const en = AppStrings.fallback;
      const ar = AppStrings.arabic;
      expect(en.aiSourcePages(m.sources[0]), isNull);
      expect(en.aiSourcePages(m.sources[1]), 'p. 4');
      expect(en.aiSourcePages(m.sources[2]), 'pp. 4–5');
      expect(en.aiSourcePages(m.sources[3]), 'p. 4');
      expect(ar.aiSourcePages(m.sources[1]), 'ص ٤');
      expect(ar.aiSourcePages(m.sources[2]), 'ص ٤–٥');
    });

    test('malformed source entries are skipped', () {
      final m = AiMessage.fromJson({
        ..._json(knowledge: _grounded),
        'sources': [
          'x',
          {'ref': 'S1'},
          _source(),
        ],
      });
      expect(m.sources, hasLength(1));
    });
  });

  group('widgets', () {
    testWidgets('sources list, cited vs related, supported indicator', (
      tester,
    ) async {
      await _pump(
        tester,
        _json(
          sources: [
            _source(),
            _source(ref: 'S2', cited: false),
          ],
          knowledge: _grounded,
        ),
      );
      expect(find.text('Based on approved sources'), findsOneWidget);
      expect(find.text('Sources'), findsOneWidget);
      expect(find.text('S1'), findsOneWidget);
      expect(find.text('S2'), findsOneWidget);
      expect(
        find.textContaining('Fixture Press · pp. 4–5 · Referenced'),
        findsOneWidget,
      );
      expect(
        find.textContaining('Fixture Press · pp. 4–5 · Related'),
        findsOneWidget,
      );
      expect(find.textContaining('keyword'), findsNothing);
      // Collapsed: details hidden.
      expect(find.text('Protein per meal'), findsNothing);
    });

    testWidgets('page info absent shows no page text', (tester) async {
      await _pump(
        tester,
        _json(
          sources: [_source(pageStart: null, pageEnd: null)],
          knowledge: _grounded,
        ),
      );
      expect(find.textContaining('p. '), findsNothing);
      expect(find.textContaining('pp. '), findsNothing);
      expect(find.text('Fixture Press · Referenced'), findsOneWidget);
    });

    testWidgets('expanding shows details and copies the url', (tester) async {
      String? copied;
      tester.binding.defaultBinaryMessenger.setMockMethodCallHandler(
        SystemChannels.platform,
        (call) async {
          if (call.method == 'Clipboard.setData') {
            copied = (call.arguments as Map)['text'] as String?;
          }
          return null;
        },
      );
      addTearDown(
        () => tester.binding.defaultBinaryMessenger.setMockMethodCallHandler(
          SystemChannels.platform,
          null,
        ),
      );
      await _pump(tester, _json(sources: [_source()], knowledge: _grounded));
      await tester.tap(find.text('Synthetic Protein Guide'));
      await tester.pump();
      expect(find.text('Protein per meal'), findsOneWidget);
      expect(find.text('Spread protein across meals.'), findsOneWidget);
      expect(find.text('License: Test fixture'), findsOneWidget);
      expect(find.textContaining('https://example.test/guide'), findsOneWidget);
      await tester.tap(find.text('Copy link'));
      await tester.pump();
      expect(copied, 'https://example.test/guide');
    });

    testWidgets('degraded label', (tester) async {
      await _pump(
        tester,
        _json(
          sources: [_source()],
          knowledge: {'used': true, 'reason': null, 'degraded': true},
        ),
      );
      expect(
        find.text('Based on approved sources (keyword search only)'),
        findsOneWidget,
      );
    });

    for (final (reason, expected) in [
      ('no_approved_source', 'No approved sources are available yet'),
      ('no_relevant_source', "doesn't cover this question"),
      ('retrieval_error', "Couldn't check the knowledge base right now"),
    ]) {
      testWidgets('unsupported notice: $reason', (tester) async {
        await _pump(
          tester,
          _json(knowledge: {'used': false, 'reason': reason}),
        );
        expect(
          find.byKey(const ValueKey('ai-knowledge-notice')),
          findsOneWidget,
        );
        expect(find.textContaining(expected), findsOneWidget);
        expect(
          find.textContaining('not from verified sources'),
          findsOneWidget,
        );
        expect(find.text('Sources'), findsNothing);
      });
    }

    testWidgets('null knowledge shows nothing new', (tester) async {
      await _pump(tester, _json());
      expect(find.byKey(const ValueKey('ai-knowledge-notice')), findsNothing);
      expect(
        find.byKey(const ValueKey('ai-knowledge-supported')),
        findsNothing,
      );
      expect(find.text('Sources'), findsNothing);
      expect(find.textContaining('Eat protein'), findsOneWidget);
    });

    testWidgets('old message without keys renders', (tester) async {
      await _pump(tester, _json(withKeys: false));
      expect(find.text('Sources'), findsNothing);
      expect(find.textContaining('Eat protein'), findsOneWidget);
    });

    testWidgets('Arabic RTL rendering', (tester) async {
      await _pump(
        tester,
        _json(sources: [_source()], knowledge: _grounded),
        arabic: true,
      );
      expect(find.text('مبنية على مصادر معتمدة'), findsOneWidget);
      expect(find.text('المصادر'), findsOneWidget);
      expect(find.textContaining('ص ٤–٥'), findsOneWidget);
      expect(find.textContaining('مُستشهد به'), findsOneWidget);
      expect(
        Directionality.of(tester.element(find.text('المصادر'))),
        TextDirection.rtl,
      );
    });

    testWidgets('Arabic unsupported notice', (tester) async {
      await _pump(
        tester,
        _json(knowledge: {'used': false, 'reason': 'retrieval_error'}),
        arabic: true,
      );
      expect(find.textContaining('تعذّر فحص قاعدة المعرفة'), findsOneWidget);
    });
  });
}
