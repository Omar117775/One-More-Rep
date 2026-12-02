import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:intl/date_symbol_data_local.dart';
import 'package:mobile/app.dart';
import 'package:mobile/components/omr_code_field.dart';
import 'package:mobile/components/subscription_required.dart';
import 'package:mobile/core/api_exception.dart';
import 'package:mobile/core/app_controller.dart';
import 'package:mobile/core/app_scope.dart';
import 'package:mobile/core/token_store.dart';
import 'package:mobile/data/contract/activation_progress_contract.dart';
import 'package:mobile/data/contract/plan_codes_contract.dart';
import 'package:mobile/data/models/user.dart';
import 'package:mobile/design/app_theme.dart';
import 'package:mobile/features/activation/activation_screen.dart';
import 'package:mobile/features/activation/plans_screen.dart';
import 'package:mobile/features/nutrition/nutrition_view_model.dart';
import 'package:mobile/features/programs/programs_view_model.dart';
import 'package:mobile/features/spartan_ai/ai_failure.dart';
import 'package:mobile/localization/activation_strings.dart';
import 'package:mobile/localization/checkout_strings.dart';
import 'package:mobile/localization/app_strings.dart';
import 'package:mobile/localization/plan_strings.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'fake_activation_repository.dart';
import 'fake_ai_repository.dart';
import 'fake_auth_repository.dart';
import 'fake_checkout_repository.dart';
import 'fakes.dart';

const _plansJson = {
  'data': [
    {
      'id': 1,
      'name': 'Monthly Pro',
      'description': 'Everything to start.',
      'duration_unit': 'month',
      'duration_value': 1,
      'duration_days': null,
      'price_minor': 50000,
      'currency': 'EGP',
      'price_display': 'EGP 500.00',
      'includes_workout': true,
      'includes_nutrition': true,
      'payment_instructions':
          'Send EGP 500 to the number shown.\nKeep the receipt.',
    },
    {
      'id': 2,
      'name': 'Workout 30',
      'description': null,
      'duration_unit': 'days',
      'duration_value': 30,
      'duration_days': 30,
      'price_minor': 30000,
      'currency': 'EGP',
      'price_display': null,
      'includes_workout': true,
      'includes_nutrition': false,
      'payment_instructions': null,
    },
  ],
};

List<ActivationPlan> _plans() => parseActivationPlans(_plansJson);

ApiException _server(int status, {String? code, String message = 'no'}) =>
    ApiException.server(message: message, statusCode: status, code: code);

User _user({ActivationInfo? activation, bool? verified = true}) => User(
  id: 7,
  name: 'Leonidas',
  email: 'a@b.co',
  roles: const ['trainee'],
  activation: activation,
  emailVerified: verified,
);

AppController _controller({
  required User user,
  FakeActivationRepository? activation,
  FakeAuthRepository? auth,
  http.Client? httpClient,
  FakeCheckoutRepository? checkout,
}) {
  final controller = AppController(
    initialLanguageCode: 'en',
    tokenStore: MemoryTokenStore(),
    auth: auth ?? FakeAuthRepository(),
    checkout: checkout ?? FakeCheckoutRepository(),
    activation: activation ?? FakeActivationRepository(),
    train: FakeTrainRepository(),
    analytics: FakeAnalyticsRepository(),
    cardio: FakeCardioRepository(),
    progress: FakeProgressRepository(),
    ai: FakeAiRepository(),
    httpClient: httpClient,
  );
  controller.api.authToken = 'test-token';
  controller.user = user;
  return controller;
}

Future<void> _pumpApp(
  WidgetTester tester,
  AppController controller, {
  Size size = const Size(390, 844),
  double textScale = 1.0,
}) async {
  tester.view.physicalSize = size;
  tester.view.devicePixelRatio = 1.0;
  tester.platformDispatcher.textScaleFactorTestValue = textScale;
  addTearDown(tester.view.resetPhysicalSize);
  addTearDown(tester.view.resetDevicePixelRatio);
  addTearDown(tester.platformDispatcher.clearTextScaleFactorTestValue);
  await tester.pumpWidget(OneMoreRepApp(controller: controller));
  await tester.pump(const Duration(milliseconds: 120));
  await tester.pump(const Duration(milliseconds: 700));
  await tester.pump(const Duration(milliseconds: 100));
}

/// Hosts a single screen/widget with the app's theme, strings and scope.
Future<void> _pumpHost(
  WidgetTester tester,
  AppController controller,
  Widget child, {
  bool arabic = false,
  Size size = const Size(390, 844),
  double textScale = 1.0,
}) async {
  tester.view.physicalSize = size;
  tester.view.devicePixelRatio = 1.0;
  tester.platformDispatcher.textScaleFactorTestValue = textScale;
  addTearDown(tester.view.resetPhysicalSize);
  addTearDown(tester.view.resetDevicePixelRatio);
  addTearDown(tester.platformDispatcher.clearTextScaleFactorTestValue);
  await tester.pumpWidget(
    AppScope(
      controller: controller,
      child: AppStringsScope(
        strings: arabic ? AppStrings.arabic : AppStrings.english,
        child: MaterialApp(
          locale: Locale(arabic ? 'ar' : 'en'),
          supportedLocales: const [Locale('en'), Locale('ar')],
          localizationsDelegates: const [
            GlobalMaterialLocalizations.delegate,
            GlobalWidgetsLocalizations.delegate,
            GlobalCupertinoLocalizations.delegate,
          ],
          theme: buildAppTheme(),
          home: child,
        ),
      ),
    ),
  );
  await tester.pump(const Duration(milliseconds: 100));
}

final _codeKey = find.byKey(const ValueKey('activation-code'));
Finder _editable(Finder of) =>
    find.descendant(of: of, matching: find.byType(EditableText));

String _text(WidgetTester tester, Finder of) =>
    tester.widget<EditableText>(_editable(of)).controller.text;

Future<void> _tap(WidgetTester tester, Finder finder) async {
  await tester.ensureVisible(finder);
  await tester.tap(finder);
}

/// Expands the collapsed "existing activation code" entry.
Future<void> _openLegacy(WidgetTester tester) async {
  await _tap(tester, find.byKey(const ValueKey('legacy-code-toggle')));
  await tester.pumpAndSettle();
}

void main() {
  setUpAll(() async {
    await initializeDateFormatting('en');
    await initializeDateFormatting('ar');
  });
  setUp(() => SharedPreferences.setMockInitialValues({}));

  final en = AppStrings.english;

  group('contract parsing', () {
    test('plans: month plan has null duration_days, instructions optional', () {
      final plans = _plans();
      expect(plans, hasLength(2));
      final month = plans[0];
      expect(month.durationDays, isNull);
      expect(month.durationUnit, 'month');
      expect(month.priceMinor, 50000);
      expect(month.priceDisplay, 'EGP 500.00');
      expect(month.includesWorkout, isTrue);
      expect(month.includesNutrition, isTrue);
      expect(month.paymentInstructions, contains('Keep the receipt.'));
      final days = plans[1];
      expect(days.durationDays, 30);
      expect(days.includesNutrition, isFalse);
      expect(days.paymentInstructions, isNull);
      expect(days.description, isNull);
    });

    test('plans: malformed entries are dropped, empty body is empty', () {
      expect(parseActivationPlans({'data': 'x'}), isEmpty);
      expect(parseActivationPlans(null), isEmpty);
      expect(
        parseActivationPlans({
          'data': [
            {'name': 'no id'},
            {'id': 3, 'name': 'ok'},
          ],
        }),
        hasLength(1),
      );
    });

    test('redeem response: plan_code carries plan, ends_at and features', () {
      final response = parseRedeemResponse({
        'data': {
          'type': 'plan_code',
          'plan': _plansJson['data']![0],
          'subscription': {
            'starts_at': '2026-11-06T10:00:00+00:00',
            'ends_at': '2026-12-06T10:00:00+00:00',
            'features': {'workout': true, 'nutrition': false},
          },
        },
        'activation': {'status': 'active'},
      });
      expect(response.activation!.status, ActivationStatus.active);
      final plan = response.plan!;
      expect(plan.endsAt!.toUtc(), DateTime.utc(2026, 12, 6, 10));
      expect(plan.workout, isTrue);
      expect(plan.nutrition, isFalse);
      expect(plan.plan!.name, 'Monthly Pro');
    });

    test('redeem response: other code types carry no plan', () {
      final response = parseRedeemResponse({
        'data': {'type': 'payment_code'},
        'activation': {'status': 'active'},
      });
      expect(response.plan, isNull);
      expect(response.activation, isNotNull);
    });

    test('redeem errors are classified', () {
      expect(
        classifyRedeemError(_server(422, code: 'code_plan_mismatch')),
        RedeemFailureKind.planMismatch,
      );
      expect(
        classifyRedeemError(_server(403, code: 'email_unverified')),
        RedeemFailureKind.emailUnverified,
      );
      expect(classifyRedeemError(_server(429)), RedeemFailureKind.throttled);
      expect(classifyRedeemError(_server(422)), RedeemFailureKind.invalid);
      expect(
        classifyRedeemError(ApiException.failure(NetworkFailureKind.noNetwork)),
        RedeemFailureKind.network,
      );
    });

    test('code input is uppercased and whitespace removed for the API', () {
      expect(normalizeActivationCodeInput(' omr-ab12 cd34\n'), 'OMR-AB12CD34');
    });
  });

  group('code input formatter', () {
    const formatter = OmrCodeInputFormatter();
    TextEditingValue run(String text, [int? caret]) =>
        formatter.formatEditUpdate(
          TextEditingValue.empty,
          TextEditingValue(
            text: text,
            selection: TextSelection.collapsed(offset: caret ?? text.length),
          ),
        );

    test('uppercases, keeps dashes and spaces, drops the rest', () {
      expect(run('omr-ab12 cd34').text, 'OMR-AB12 CD34');
      expect(run('ab!c@#1_2.3\n').text, 'ABC123');
    });

    test('caret follows the kept characters', () {
      final value = run('a!b', 3);
      expect(value.text, 'AB');
      expect(value.selection.baseOffset, 2);
    });

    test('length is capped', () {
      expect(run('A' * 80).text.length, OmrCodeInputFormatter.maxLength);
    });

    test('a full backend-format code fits', () {
      final code = 'OMR-${'0123456789ABCDEFGHJKMNPQRS'.substring(0, 26)}';
      expect(run(code).text, code);
      expect(code.length, lessThanOrEqualTo(OmrCodeInputFormatter.maxLength));
    });
  });

  group('repository over HTTP', () {
    AppController api(http.Client client) => AppController(
      initialLanguageCode: 'en',
      httpClient: client,
      baseUrl: 'http://x/api/v1',
      tokenStore: MemoryTokenStore(),
    );

    test('plans() reads GET /activation/plans', () async {
      final controller = api(
        MockClient((request) async {
          expect(request.method, 'GET');
          expect(request.url.path, '/api/v1/activation/plans');
          return http.Response(
            jsonEncode(_plansJson),
            200,
            headers: {'content-type': 'application/json'},
          );
        }),
      );
      final plans = await controller.activation.plans();
      expect(plans.map((p) => p.id), [1, 2]);
    });

    test('redeem sends the normalised code and plan_id', () async {
      Map<String, dynamic>? sent;
      final controller = api(
        MockClient((request) async {
          expect(request.url.path, '/api/v1/activation-codes/redeem');
          sent = jsonDecode(request.body) as Map<String, dynamic>;
          return http.Response(
            jsonEncode({
              'data': {
                'type': 'plan_code',
                'plan': _plansJson['data']![1],
                'subscription': {
                  'ends_at': '2026-12-06T10:00:00+00:00',
                  'features': {'workout': true, 'nutrition': false},
                },
              },
              'activation': {'status': 'active'},
            }),
            201,
            headers: {'content-type': 'application/json'},
          );
        }),
      );
      final response = await controller.activation.redeem(
        'omr-ab12 cd34',
        planId: 2,
      );
      expect(sent, {'code': 'OMR-AB12CD34', 'plan_id': 2});
      expect(response.plan!.endsAt, isNotNull);
    });

    test('403 subscription_feature_required keeps the feature', () async {
      final controller = api(
        MockClient(
          (request) async => http.Response(
            jsonEncode({
              'message': 'Plan lacks nutrition.',
              'code': 'subscription_feature_required',
              'feature': 'nutrition',
            }),
            403,
            headers: {'content-type': 'application/json'},
          ),
        ),
      );
      controller.api.authToken = 'tok';
      await expectLater(
        controller.api.post('/nutrition/plans', body: {}),
        throwsA(
          isA<ApiException>()
              .having((e) => e.isSubscriptionFeatureRequired, 'flag', true)
              .having((e) => e.feature, 'feature', 'nutrition'),
        ),
      );
    });
  });

  group('code field regressions (unverified trainee)', () {
    Future<FakeActivationRepository> openActivation(
      WidgetTester tester, {
      bool? verified = false,
      FakeAuthRepository? auth,
      FakeActivationRepository? repo,
    }) async {
      final fake = repo ?? FakeActivationRepository();
      final controller = _controller(
        user: _user(activation: ActivationInfo.none, verified: verified),
        activation: fake,
        auth: auth,
      );
      await _pumpApp(tester, controller);
      await _openLegacy(tester);
      return fake;
    }

    testWidgets('typing works while the email is unverified', (tester) async {
      await openActivation(tester);
      expect(find.byKey(const ValueKey('verify-email-prompt')), findsOneWidget);
      await tester.ensureVisible(_codeKey);
      await tester.enterText(_codeKey, 'abcd1234');
      await tester.pump();
      expect(_text(tester, _codeKey), 'ABCD1234');
      expect(
        tester
            .widget<TextFormField>(
              find.descendant(
                of: _codeKey,
                matching: find.byType(TextFormField),
              ),
            )
            .enabled,
        isTrue,
      );
    });

    testWidgets('paste with mixed case, spaces and dashes is normalised', (
      tester,
    ) async {
      final repo = await openActivation(tester, verified: true);
      await tester.ensureVisible(_codeKey);
      await tester.enterText(_codeKey, 'omr-ab12 cd34 ef!');
      await tester.pump();
      expect(_text(tester, _codeKey), 'OMR-AB12 CD34 EF');
      await _tap(tester, find.text(en.actRedeemCta));
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 700));
      expect(repo.lastCode, 'OMR-AB12 CD34 EF');
    });

    testWidgets('delete and clear work', (tester) async {
      await openActivation(tester);
      await tester.ensureVisible(_codeKey);
      await tester.enterText(_codeKey, 'ABC123');
      await tester.pump();
      await tester.enterText(_codeKey, 'ABC1');
      await tester.pump();
      expect(_text(tester, _codeKey), 'ABC1');
      final clear = find.byTooltip(en.planClearCode);
      expect(clear, findsOneWidget);
      await tester.tap(clear);
      await tester.pump();
      expect(_text(tester, _codeKey), isEmpty);
      expect(clear, findsNothing);
      expect(find.text(en.actCodeEmpty), findsNothing);
    });

    testWidgets('empty submit shows a validation error, no request', (
      tester,
    ) async {
      final repo = await openActivation(tester);
      await _tap(tester, find.text(en.actRedeemCta));
      await tester.pump();
      expect(find.text(en.actCodeEmpty), findsOneWidget);
      expect(repo.redeemCalls, 0);
    });

    testWidgets('invalid code: generic message and the field stays enabled', (
      tester,
    ) async {
      final repo = await openActivation(
        tester,
        repo: FakeActivationRepository()
          ..redeemError = _server(422, message: 'The code is invalid.'),
      );
      await tester.ensureVisible(_codeKey);
      await tester.enterText(_codeKey, 'WRONG');
      await _tap(tester, find.text(en.actRedeemCta));
      await tester.pumpAndSettle();
      expect(repo.redeemCalls, 1);
      expect(find.text(en.actCodeInvalid), findsOneWidget);
      expect(find.textContaining('The code is invalid.'), findsNothing);
      expect(_text(tester, _codeKey), 'WRONG');
      final field = tester.widget<TextField>(
        find.descendant(of: _codeKey, matching: find.byType(TextField)),
      );
      expect(field.enabled, isTrue);
      // Editing after the error still works.
      await tester.enterText(_codeKey, 'WRONG2');
      await tester.pump();
      expect(_text(tester, _codeKey), 'WRONG2');
    });

    testWidgets('429 shows the lockout message', (tester) async {
      await openActivation(
        tester,
        repo: FakeActivationRepository()..redeemError = _server(429),
      );
      await tester.ensureVisible(_codeKey);
      await tester.enterText(_codeKey, 'WRONG');
      await _tap(tester, find.text(en.actRedeemCta));
      await tester.pumpAndSettle();
      expect(find.text(en.actLockout), findsOneWidget);
    });

    testWidgets('server 403 email_unverified opens the prompt', (tester) async {
      await openActivation(
        tester,
        verified: null,
        repo: FakeActivationRepository()
          ..redeemError = _server(403, code: 'email_unverified'),
      );
      expect(find.byKey(const ValueKey('verify-email-prompt')), findsNothing);
      await tester.ensureVisible(_codeKey);
      await tester.enterText(_codeKey, 'CODE');
      await _tap(tester, find.text(en.actRedeemCta));
      await tester.pumpAndSettle();
      expect(find.byKey(const ValueKey('verify-email-prompt')), findsOneWidget);
      expect(_text(tester, _codeKey), 'CODE');
    });

    testWidgets('a valid code succeeds', (tester) async {
      final repo = await openActivation(
        tester,
        verified: true,
        auth: FakeAuthRepository()
          ..meUser = _user(activation: ActivationInfo.active),
      );
      await tester.ensureVisible(_codeKey);
      await tester.enterText(_codeKey, 'ABCD-1234');
      await _tap(tester, find.text(en.actRedeemCta));
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 700));
      expect(repo.lastCode, 'ABCD-1234');
      expect(repo.lastPlanId, isNull);
      expect(find.text(en.actSuccessTitle), findsOneWidget);
    });
  });

  group('plans on the activation screen', () {
    testWidgets('one card per API plan; nothing is hardcoded', (tester) async {
      final repo = FakeActivationRepository()..plansToReturn = _plans();
      final controller = _controller(
        user: _user(activation: ActivationInfo.none),
        activation: repo,
      );
      await _pumpApp(tester, controller);
      expect(repo.plansCalls, 1);
      expect(find.text('Monthly Pro'), findsOneWidget);
      expect(find.text('Workout 30'), findsOneWidget);
      expect(find.text('EGP 500.00'), findsOneWidget);
      expect(find.text('Everything to start.'), findsOneWidget);
      // month plan: unit and value; days plan: duration_days.
      // Plural-correct durations (QA D14) instead of the old "1 month(s)".
      expect(find.text('1 month'), findsOneWidget);
      expect(find.text('30 days'), findsOneWidget);
      expect(find.text(en.planChoose), findsNWidgets(2));
      // Payment is online now: no code-instruction copy on the plans list.
      expect(find.byKey(const ValueKey('plans-code-single-use')), findsNothing);
      // Badges: Monthly has both, Workout 30 only workout.
      expect(find.text(en.planBadgeWorkout), findsNWidgets(2));
      expect(find.text(en.planBadgeNutrition), findsOneWidget);
    });

    testWidgets('an empty API list shows the empty state, no cards', (
      tester,
    ) async {
      final controller = _controller(
        user: _user(activation: ActivationInfo.none),
      );
      await _pumpApp(tester, controller);
      expect(find.byKey(const ValueKey('plans-empty')), findsOneWidget);
      expect(find.text(en.planChoose), findsNothing);
      expect(find.text('Monthly Pro'), findsNothing);
    });

    testWidgets('a load failure shows a retry that reloads', (tester) async {
      final repo = FakeActivationRepository()
        ..plansError = _server(500, message: 'boom');
      final controller = _controller(
        user: _user(activation: ActivationInfo.none),
        activation: repo,
      );
      await _pumpApp(tester, controller);
      expect(find.byKey(const ValueKey('plans-error')), findsOneWidget);
      repo
        ..plansError = null
        ..plansToReturn = _plans();
      await _tap(tester, find.text(en.retry));
      await tester.pumpAndSettle();
      expect(find.text('Monthly Pro'), findsOneWidget);
    });

    testWidgets(
      'plan detail: server-priced checkout replaces payment instructions',
      (tester) async {
        final repo = FakeActivationRepository()..plansToReturn = _plans();
        final controller = _controller(
          user: _user(activation: ActivationInfo.none),
          activation: repo,
        );
        await _pumpApp(tester, controller);
        await _tap(tester, find.text(en.planChoose).last);
        await tester.pumpAndSettle();
        expect(find.byKey(const ValueKey('plan-summary')), findsOneWidget);
        expect(find.byKey(const ValueKey('checkout-summary')), findsOneWidget);
        expect(
          find.byKey(const ValueKey('checkout-voucher-field')),
          findsOneWidget,
        );
        expect(find.byKey(const ValueKey('checkout-continue')), findsOneWidget);
        expect(find.byKey(const ValueKey('plan-instructions')), findsNothing);
        expect(find.text(en.planPayOutside), findsNothing);
        // The legacy code form is collapsed behind a secondary entry.
        expect(find.byKey(const ValueKey('plan-code')), findsNothing);
        expect(find.text(en.legacyCodeEntry), findsOneWidget);
      },
    );

    testWidgets('redeem sends plan_id and shows ends_at and services', (
      tester,
    ) async {
      final plans = _plans();
      final repo = FakeActivationRepository()
        ..plansToReturn = plans
        ..redeemResponse = ActivationRedeemResponse(
          activation: ActivationInfo.active,
          plan: PlanRedeemResult(
            plan: plans[1],
            endsAt: DateTime.utc(2026, 12, 6, 10),
            includesWorkout: true,
            includesNutrition: false,
          ),
        );
      final auth = FakeAuthRepository()
        ..meUser = _user(activation: ActivationInfo.active);
      final controller = _controller(
        user: _user(activation: ActivationInfo.none, verified: false),
        activation: repo,
        auth: auth,
      );
      await _pumpApp(tester, controller);
      await _tap(tester, find.text(en.planChoose).last);
      await tester.pumpAndSettle();

      // The email is unverified, yet the field accepts input.
      await _openLegacy(tester);
      final field = find.byKey(const ValueKey('plan-code'));
      await tester.ensureVisible(field);
      await tester.enterText(field, 'omr-abcd 1234');
      await tester.pump();
      expect(_text(tester, field), 'OMR-ABCD 1234');
      await _tap(tester, find.byKey(const ValueKey('plan-redeem')));
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 700));

      expect(repo.lastPlanId, 2);
      expect(repo.lastCode, 'OMR-ABCD 1234');
      expect(find.text(en.actSuccessTitle), findsOneWidget);
      expect(find.text(en.planActiveUntil('Dec 6, 2026')), findsOneWidget);
      expect(find.text(en.planBadgeWorkout), findsOneWidget);
      expect(find.text(en.planBadgeNutrition), findsNothing);

      await tester.tap(find.text(en.actEnter));
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 700));
      expect(find.byKey(const ValueKey('shell-bottom-bar')), findsOneWidget);
    });

    testWidgets('code_plan_mismatch names the other plan and keeps the field', (
      tester,
    ) async {
      final repo = FakeActivationRepository()
        ..plansToReturn = _plans()
        ..redeemError = _server(
          422,
          code: 'code_plan_mismatch',
          message: 'This code belongs to a different plan',
        );
      final controller = _controller(
        user: _user(activation: ActivationInfo.none),
        activation: repo,
      );
      await _pumpApp(tester, controller);
      await _tap(tester, find.text(en.planChoose).first);
      await tester.pumpAndSettle();
      await _openLegacy(tester);
      final field = find.byKey(const ValueKey('plan-code'));
      await tester.ensureVisible(field);
      await tester.enterText(field, 'ABCD1234');
      await _tap(tester, find.byKey(const ValueKey('plan-redeem')));
      await tester.pumpAndSettle();

      expect(find.text(en.planMismatch), findsOneWidget);
      expect(find.text(en.actCodeInvalid), findsNothing);
      expect(_text(tester, field), 'ABCD1234');
      expect(
        tester
            .widget<TextField>(
              find.descendant(of: field, matching: find.byType(TextField)),
            )
            .enabled,
        isTrue,
      );
      // Back returns to the list.
      await _tap(tester, find.byKey(const ValueKey('plan-back')));
      await tester.pumpAndSettle();
      expect(find.byKey(const ValueKey('plan-1')), findsOneWidget);
    });

    testWidgets('checkout: a 100% voucher activates through the server and '
        'shows the activation success moment', (tester) async {
      final checkout = FakeCheckoutRepository();
      final controller = _controller(
        user: _user(activation: ActivationInfo.none),
        activation: FakeActivationRepository()..plansToReturn = _plans(),
        checkout: checkout,
      );
      await _pumpApp(tester, controller);
      await _tap(tester, find.text(en.planChoose).first);
      await tester.pumpAndSettle();
      // The quote came from the (fake) server; nothing is priced locally.
      expect(checkout.quoteCalls, [null]);
      expect(find.byKey(const ValueKey('checkout-continue')), findsOneWidget);
      await tester.enterText(
        find.descendant(
          of: find.byKey(const ValueKey('checkout-voucher-field')),
          matching: find.byType(TextField),
        ),
        'FREE100',
      );
      await _tap(tester, find.byKey(const ValueKey('checkout-voucher-apply')));
      await tester.pumpAndSettle();
      await _tap(tester, find.byKey(const ValueKey('checkout-activate-free')));
      await tester.pumpAndSettle();
      expect(checkout.checkoutBodies.single['voucher_code'], 'FREE100');
      expect(checkout.checkoutBodies.single['method'], isNull);
      expect(checkout.mockOutcomes, isEmpty);
      expect(controller.activationCelebrating, isTrue);
    });

    testWidgets('no request-activation action and no external contact', (
      tester,
    ) async {
      final controller = _controller(
        user: _user(activation: ActivationInfo.none),
      );
      await _pumpApp(tester, controller);
      expect(find.text('Request activation'), findsNothing);
      expect(
        find.textContaining(RegExp('whatsapp', caseSensitive: false)),
        findsNothing,
      );
    });
  });

  group('renew / extend flow (activated account)', () {
    testWidgets('PlansScreen redeems with plan_id and shows success inline', (
      tester,
    ) async {
      final plans = _plans();
      final repo = FakeActivationRepository()
        ..plansToReturn = plans
        ..redeemResponse = ActivationRedeemResponse(
          activation: ActivationInfo.active,
          plan: PlanRedeemResult(
            plan: plans[0],
            endsAt: DateTime.utc(2027, 1, 15, 10),
            includesWorkout: true,
            includesNutrition: true,
          ),
        );
      final controller = _controller(
        user: _user(activation: ActivationInfo.active),
        activation: repo,
        auth: FakeAuthRepository()
          ..meUser = _user(activation: ActivationInfo.active),
      );
      await _pumpHost(tester, controller, const PlansScreen());
      await tester.pumpAndSettle();
      await _tap(tester, find.text(en.planChoose).first);
      await tester.pumpAndSettle();
      await _openLegacy(tester);
      final field = find.byKey(const ValueKey('plan-code'));
      await tester.ensureVisible(field);
      await tester.enterText(field, 'ABCD1234');
      await _tap(tester, find.byKey(const ValueKey('plan-redeem')));
      await tester.pumpAndSettle();

      expect(repo.lastPlanId, 1);
      expect(controller.activationCelebrating, isFalse);
      expect(find.byKey(const ValueKey('plan-success')), findsOneWidget);
      expect(find.text(en.planActiveUntil('Jan 15, 2027')), findsOneWidget);
      expect(find.text(en.planBadgeNutrition), findsOneWidget);
    });

    for (final arabic in [false, true]) {
      testWidgets('layout at 320dp x1.3 (${arabic ? 'AR' : 'EN'})', (
        tester,
      ) async {
        final repo = FakeActivationRepository()..plansToReturn = _plans();
        final controller = _controller(
          user: _user(activation: ActivationInfo.active),
          activation: repo,
        );
        final strings = arabic ? AppStrings.arabic : en;
        await _pumpHost(
          tester,
          controller,
          const PlansScreen(),
          arabic: arabic,
          size: const Size(320, 640),
          textScale: 1.3,
        );
        await tester.pumpAndSettle();
        expect(tester.takeException(), isNull);
        expect(
          Directionality.of(tester.element(find.byType(PlansScreen))),
          arabic ? TextDirection.rtl : TextDirection.ltr,
        );
        expect(find.text(strings.planChoose), findsNWidgets(2));
        await _tap(tester, find.text(strings.planChoose).first);
        await tester.pumpAndSettle();
        expect(tester.takeException(), isNull);
        expect(find.byKey(const ValueKey('checkout-continue')), findsOneWidget);
        await _openLegacy(tester);
        await tester.ensureVisible(find.byKey(const ValueKey('plan-code')));
        await tester.enterText(
          find.byKey(const ValueKey('plan-code')),
          'ABCD1234',
        );
        await tester.pump();
        expect(tester.takeException(), isNull);
      });
    }

    testWidgets('activation screen layout at 320dp x1.3 with plans (AR)', (
      tester,
    ) async {
      final repo = FakeActivationRepository()..plansToReturn = _plans();
      final controller = _controller(
        user: _user(activation: ActivationInfo.none, verified: false),
        activation: repo,
      )..setLocale(const Locale('ar'));
      await _pumpApp(
        tester,
        controller,
        size: const Size(320, 640),
        textScale: 1.3,
      );
      expect(tester.takeException(), isNull);
      expect(find.byType(ActivationScreen), findsOneWidget);
      expect(find.text(AppStrings.arabic.planChoose), findsNWidgets(2));
    });
  });

  group('feature gating', () {
    test('failures expose the missing feature', () {
      final error = ApiException.server(
        message: 'x',
        statusCode: 403,
        code: 'subscription_feature_required',
        feature: 'nutrition',
      );
      final program = ProgramWriteFailure.from(error);
      expect(program.featureRequired, isTrue);
      expect(program.feature, 'nutrition');
      expect(program.subscriptionRequired, isFalse);
      final nutrition = NutritionWriteFailure.from(error);
      expect(nutrition.featureRequired, isTrue);
      expect(nutrition.feature, 'nutrition');
      final ai = AiFailure.from(error);
      expect(ai.kind, AiFailureKind.featureRequired);
      expect(ai.feature, 'nutrition');
    });

    testWidgets('panel names the feature and opens plans', (tester) async {
      var opened = 0;
      final controller = _controller(
        user: _user(activation: ActivationInfo.active),
      );
      await _pumpHost(
        tester,
        controller,
        Scaffold(
          body: SubscriptionFeatureRequiredPanel(
            feature: 'nutrition',
            onViewPlans: () => opened++,
          ),
        ),
      );
      expect(find.text("Your plan doesn't include Nutrition"), findsOneWidget);
      await tester.tap(find.text(en.featureViewPlans));
      expect(opened, 1);
    });

    testWidgets('panel default action opens the plans screen (AR)', (
      tester,
    ) async {
      final repo = FakeActivationRepository()..plansToReturn = _plans();
      final controller = _controller(
        user: _user(activation: ActivationInfo.active),
        activation: repo,
      );
      await _pumpHost(
        tester,
        controller,
        const Scaffold(
          body: SubscriptionFeatureRequiredPanel(feature: 'workout'),
        ),
        arabic: true,
        size: const Size(320, 640),
        textScale: 1.3,
      );
      expect(
        find.text(AppStrings.arabic.featureRequiredTitle('workout')),
        findsOneWidget,
      );
      await tester.tap(find.text(AppStrings.arabic.featureViewPlans));
      await tester.pumpAndSettle();
      expect(find.byType(PlansScreen), findsOneWidget);
      expect(find.text('Monthly Pro'), findsOneWidget);
      expect(tester.takeException(), isNull);
    });
  });
}
