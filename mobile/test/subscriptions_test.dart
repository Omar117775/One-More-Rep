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
import 'package:mobile/core/formatters.dart';
import 'package:mobile/core/token_store.dart';
import 'package:mobile/data/models/cardio_entry.dart';
import 'package:mobile/design/app_theme.dart';
import 'package:mobile/features/cardio/cardio_form_screen.dart';
import 'package:mobile/features/cardio/cardio_view_model.dart';
import 'package:mobile/features/subscriptions/api_subscription_repository.dart';
import 'package:mobile/features/subscriptions/redeem_code_card.dart';
import 'package:mobile/features/subscriptions/subscription.dart';
import 'package:mobile/features/subscriptions/subscription_status_card.dart';
import 'package:mobile/features/subscriptions/subscriptions_screen.dart';
import 'package:mobile/features/subscriptions/subscriptions_view_model.dart';
import 'package:mobile/localization/app_strings.dart';

import 'fake_auth_repository.dart';
import 'fake_subscription_repository.dart';
import 'fakes.dart';

http.Response _json(Object body, [int status = 200]) => http.Response(
  jsonEncode(body),
  status,
  headers: {'content-type': 'application/json'},
);

ApiClient _client(http.Response Function(http.Request) handler) => ApiClient(
  baseUrl: 'https://example.test/api/v1',
  client: MockClient((request) async => handler(request)),
);

Widget _wrap(Widget child, {FakeSubscriptionRepository? repo}) {
  final controller = AppController(
    initialLanguageCode: 'en',
    tokenStore: MemoryTokenStore(),
    auth: FakeAuthRepository(),
    train: FakeTrainRepository(),
    analytics: FakeAnalyticsRepository(),
    cardio: FakeCardioRepository(),
    progress: FakeProgressRepository(),
    subscriptions: repo ?? FakeSubscriptionRepository(),
  );
  return AppScope(
    controller: controller,
    child: MaterialApp(
      theme: buildAppTheme(),
      home: Scaffold(body: SingleChildScrollView(child: child)),
    ),
  );
}

class _ExpiredCardioRepository extends FakeCardioRepository {
  @override
  Future<CardioEntry> create({
    required String activityType,
    required int durationSeconds,
    double? distanceKm,
    int? averageHeartRate,
    required DateTime performedAt,
  }) async => throw const ApiException.server(
    message: 'Your subscription has expired.',
    statusCode: 403,
    code: 'subscription_expired',
  );
}

class _FeatureCardioRepository extends FakeCardioRepository {
  @override
  Future<CardioEntry> create({
    required String activityType,
    required int durationSeconds,
    double? distanceKm,
    int? averageHeartRate,
    required DateTime performedAt,
  }) async => throw const ApiException.server(
    message: 'Plan lacks feature',
    statusCode: 403,
    code: 'subscription_feature_required',
    feature: 'workout',
  );
}

void main() {
  setUpAll(() async {
    await initializeDateFormatting('en', null);
    await initializeDateFormatting('ar', null);
  });

  group('formatMinorUnits', () {
    test('uses two decimals from integer minor units', () {
      expect(
        formatMinorUnits(65050, currency: 'EGP', locale: 'en'),
        '650.50 EGP',
      );
      expect(formatMinorUnits(5, currency: 'EGP', locale: 'en'), '0.05 EGP');
      expect(
        formatMinorUnits(120000, currency: 'EGP', locale: 'en'),
        '1,200.00 EGP',
      );
      expect(
        formatMinorUnits(-5000, currency: 'EGP', locale: 'en'),
        '-50.00 EGP',
      );
    });
  });

  group('ApiSubscriptionRepository parsing', () {
    test('overview parses access, current plan snapshot and plans', () async {
      final repo = ApiSubscriptionRepository(
        _client((request) {
          expect(request.url.path, '/api/v1/subscription');
          return _json({
            'data': {
              'account_type': 'trainee',
              'has_access': true,
              'current': {
                'id': 3,
                'plan_name': 'Quarterly',
                'duration_unit': 'month',
                'duration_value': 3,
                'status': 'active',
                'starts_at': '2026-10-01T00:00:00+00:00',
                'ends_at': '2027-01-01T00:00:00+00:00',
              },
              'history': [
                {
                  'id': 4,
                  'plan_name': 'Next',
                  'status': 'scheduled',
                  'starts_at': '2027-01-01T00:00:00+00:00',
                  'ends_at': '2027-02-01T00:00:00+00:00',
                },
              ],
              'available_plans': [
                {
                  'id': 7,
                  'name': 'Monthly',
                  'duration_unit': 'month',
                  'duration_value': 1,
                  'price_minor': 65050,
                  'currency': 'EGP',
                },
              ],
            },
          });
        }),
      );
      final overview = await repo.overview();
      expect(overview.hasAccess, isTrue);
      expect(overview.current!.planName, 'Quarterly');
      expect(overview.current!.status, SubscriptionState.active);
      expect(overview.next!.id, 4);
      expect(overview.availablePlans.single.price.minor, 65050);
    });

    test('payments parse status and minor-unit amounts', () async {
      final repo = ApiSubscriptionRepository(
        _client(
          (request) => _json({
            'data': [
              {
                'id': 1,
                'status': 'submitted',
                'plan_name': 'Monthly',
                'currency': 'EGP',
                'price_minor': 65000,
                'discount_minor': 5000,
                'final_minor': 60000,
                'method': 'vodafone_cash',
                'transaction_reference': 'VF123',
                'transaction_date': '2026-10-30',
                'submitted_at': '2026-10-30T10:00:00+00:00',
                'receipt_number': null,
              },
              {
                'id': 2,
                'status': 'approved',
                'plan_name': 'Monthly',
                'currency': 'EGP',
                'price_minor': 65000,
                'discount_minor': 0,
                'final_minor': 65000,
                'method': 'bank_transfer',
                'receipt_number': 'R-1',
              },
              {'broken': true},
            ],
            'meta': {'last_page': 1},
          }),
        ),
      );
      final payments = await repo.payments();
      expect(payments, hasLength(2));
      expect(payments[0].status, PaymentStatus.submitted);
      expect(payments[0].method, PaymentMethod.vodafoneCash);
      expect(payments[0].discount!.minor, 5000);
      expect(payments[0].finalAmount.minor, 60000);
      expect(payments[1].status, PaymentStatus.approved);
      expect(payments[1].receiptNumber, 'R-1');
    });

    test('receipts keep the negative discount line and final total', () async {
      final repo = ApiSubscriptionRepository(
        _client(
          (request) => _json({
            'data': [
              {
                'id': 9,
                'number': 'R-2026-0009',
                'payment_id': 2,
                'issued_at': '2026-10-31T09:00:00+00:00',
                'plan_name': 'Monthly',
                'currency': 'EGP',
                'lines': [
                  {
                    'kind': 'price',
                    'description': 'Monthly',
                    'amount_minor': 65000,
                  },
                  {
                    'kind': 'discount',
                    'description': 'Discount',
                    'amount_minor': -5000,
                  },
                ],
                'total_minor': 60000,
              },
            ],
          }),
        ),
      );
      final receipt = (await repo.receipts()).single;
      expect(receipt.lines, hasLength(2));
      expect(receipt.lines[0].kind, ReceiptLineKind.price);
      expect(receipt.lines[1].kind, ReceiptLineKind.discount);
      expect(receipt.lines[1].amount.minor, -5000);
      expect(receipt.total.minor, 60000);
      expect(receipt.isVoid, isFalse);
      expect(
        formatMinorUnits(
          receipt.lines[1].amount.minor,
          currency: receipt.total.currency,
          locale: 'en',
        ),
        '-50.00 EGP',
      );
    });

    test('discounts parse fixed and percent', () async {
      final repo = ApiSubscriptionRepository(
        _client(
          (request) => _json({
            'data': [
              {
                'id': 1,
                'type': 'fixed',
                'amount_minor': 5000,
                'currency': 'EGP',
                'percent_bp': null,
                'plan_id': null,
              },
              {
                'id': 2,
                'type': 'percent',
                'amount_minor': null,
                'percent_bp': 1500,
                'plan_id': 7,
              },
            ],
          }),
        ),
      );
      final discounts = await repo.discounts();
      expect(discounts[0].amount!.minor, 5000);
      expect(discounts[1].percentBp, 1500);
      expect(discounts[1].planId, 7);
    });

    test(
      'redeemCode posts the trimmed code and parses the subscription',
      () async {
        http.Request? captured;
        final repo = ApiSubscriptionRepository(
          _client((request) {
            captured = request;
            return _json({
              'data': {
                'id': 5,
                'plan_name': 'Monthly',
                'status': 'active',
                'starts_at': '2026-11-01T00:00:00+00:00',
                'ends_at': '2026-12-01T00:00:00+00:00',
              },
            }, 201);
          }),
        );
        final result = await repo.redeemCode('  ABC-123 ');
        expect(captured!.url.path, '/api/v1/activation-codes/redeem');
        expect(jsonDecode(captured!.body), {'code': 'ABC-123'});
        expect((result as PlatformRedeemResult).subscription.id, 5);
      },
    );
  });

  group('ApiException codes', () {
    test('parses subscription_expired from a 403 body', () async {
      final client = _client(
        (request) => _json({
          'message': 'Your subscription has expired.',
          'code': 'subscription_expired',
        }, 403),
      );
      try {
        await client.post('/cardio');
        fail('expected ApiException');
      } on ApiException catch (error) {
        expect(error.code, 'subscription_expired');
        expect(error.isSubscriptionExpired, isTrue);
      }
    });

    test('a plain 403 is not a subscription error', () async {
      final client = _client(
        (request) => _json({'message': 'Forbidden.'}, 403),
      );
      try {
        await client.get('/x');
        fail('expected ApiException');
      } on ApiException catch (error) {
        expect(error.isSubscriptionExpired, isFalse);
        expect(error.isForbidden, isTrue);
      }
    });
  });

  group('redeem flow', () {
    test('success refreshes the status', () async {
      final repo = FakeSubscriptionRepository()
        ..overviewAfterRedeem = sampleOverview(
          hasAccess: true,
          currentStatus: 'active',
        );
      final vm = SubscriptionsViewModel(repository: repo);
      await vm.load();
      expect(vm.overview!.hasAccess, isFalse);

      final outcome = await vm.redeem('CODE');
      // fake needs a current subscription to return; guard via after-state
      expect(outcome, RedeemOutcome.success);
      expect(vm.overview!.hasAccess, isTrue);
    });

    test('422 and 429 map to generic outcomes', () async {
      final repo = FakeSubscriptionRepository()
        ..redeemError = const ApiException.server(
          message: 'Invalid',
          statusCode: 422,
        );
      final vm = SubscriptionsViewModel(repository: repo);
      await vm.load();
      expect(await vm.redeem('BAD'), RedeemOutcome.invalid);

      repo.redeemError = const ApiException.server(
        message: 'Too Many Attempts.',
        statusCode: 429,
      );
      expect(await vm.redeem('BAD'), RedeemOutcome.throttled);
    });

    testWidgets('RedeemCodeCard validates, shows generic error, then success', (
      tester,
    ) async {
      final repo = FakeSubscriptionRepository()
        ..redeemError = const ApiException.server(
          message: 'The selected code is invalid.',
          statusCode: 422,
        );
      final vm = SubscriptionsViewModel(repository: repo);
      await vm.load();
      await tester.pumpWidget(_wrap(RedeemCodeCard(viewModel: vm)));

      await tester.tap(find.text('Redeem code'));
      await tester.pump();
      expect(find.text('Enter your activation code.'), findsOneWidget);
      expect(repo.redeemCalls, 0);

      await tester.enterText(find.byType(TextFormField), 'WRONG');
      await tester.tap(find.text('Redeem code'));
      await tester.pumpAndSettle();
      expect(repo.redeemCalls, 1);
      expect(
        find.text('This code could not be redeemed. Check it and try again.'),
        findsOneWidget,
      );
      // Server detail is never echoed back.
      expect(find.textContaining('selected code'), findsNothing);

      repo
        ..redeemError = null
        ..overviewAfterRedeem = sampleOverview(
          hasAccess: true,
          currentStatus: 'active',
        )
        ..overviewToReturn = sampleOverview(
          hasAccess: true,
          currentStatus: 'active',
        );
      await tester.enterText(find.byType(TextFormField), 'RIGHT');
      await tester.tap(find.text('Redeem code'));
      await tester.pumpAndSettle();
      expect(
        find.text('Code redeemed. Your subscription is updated.'),
        findsOneWidget,
      );
      expect(vm.overview!.hasAccess, isTrue);
    });
  });

  group('SubscriptionStatusCard', () {
    testWidgets('active shows the end date', (tester) async {
      final overview = sampleOverview(
        hasAccess: true,
        currentStatus: 'active',
        endsAt: DateTime.utc(2030, 3, 15, 12),
      );
      await tester.pumpWidget(
        _wrap(SubscriptionStatusCard(overview: overview)),
      );
      expect(find.text('Monthly'), findsOneWidget);
      expect(find.textContaining('Active until'), findsOneWidget);
      expect(find.textContaining('2030'), findsOneWidget);
    });

    testWidgets('expired history shows the expired state', (tester) async {
      final overview = sampleOverview(
        history: [
          {
            'id': 1,
            'plan_name': 'Monthly',
            'status': 'expired',
            'starts_at': '2026-08-01T00:00:00+00:00',
            'ends_at': '2026-09-01T00:00:00+00:00',
          },
        ],
      );
      await tester.pumpWidget(
        _wrap(SubscriptionStatusCard(overview: overview)),
      );
      expect(find.text('Subscription expired'), findsOneWidget);
      expect(find.text('EXPIRED'), findsOneWidget);
    });

    testWidgets('never subscribed shows the empty state', (tester) async {
      await tester.pumpWidget(
        _wrap(SubscriptionStatusCard(overview: sampleOverview())),
      );
      expect(find.text('No active subscription'), findsOneWidget);
      expect(find.text('EXPIRED'), findsNothing);
    });
  });

  group('subscription required state', () {
    testWidgets('panel shows copy and a view-subscription action', (
      tester,
    ) async {
      var tapped = false;
      await tester.pumpWidget(
        _wrap(
          SubscriptionRequiredPanel(onViewSubscription: () => tapped = true),
        ),
      );
      expect(find.text('Subscription required'), findsOneWidget);
      await tester.tap(find.text('View subscription'));
      expect(tapped, isTrue);
    });

    test('cardio save flags subscription_expired', () async {
      final vm = CardioViewModel(repo: _ExpiredCardioRepository());
      final ok = await vm.save(
        isUpdate: false,
        activityType: 'running',
        durationSeconds: 600,
        performedAt: DateTime(2026, 11, 1),
      );
      expect(ok, isFalse);
      expect(vm.subscriptionRequired, isTrue);
    });

    testWidgets(
      'cardio form shows the branded panel on 403 subscription_expired',
      (tester) async {
        final vm = CardioViewModel(repo: _ExpiredCardioRepository());
        await tester.pumpWidget(
          AppScope(
            controller: AppController(
              initialLanguageCode: 'en',
              tokenStore: MemoryTokenStore(),
              auth: FakeAuthRepository(),
              subscriptions: FakeSubscriptionRepository(),
            ),
            child: MaterialApp(
              theme: buildAppTheme(),
              home: CardioFormScreen(viewModel: vm),
            ),
          ),
        );
        await tester.enterText(find.byType(TextFormField).first, '30');
        // The longer form keeps the save button below the first viewport.
        await tester.scrollUntilVisible(
          find.byType(FilledButton),
          200,
          scrollable: find.byType(Scrollable).first,
        );
        await tester.tap(find.byType(FilledButton).first);
        await tester.pumpAndSettle();
        expect(find.text('Subscription required'), findsOneWidget);
        expect(find.text('View subscription'), findsOneWidget);
      },
    );
  });

  testWidgets('SubscriptionsScreen renders status, plans and entries', (
    tester,
  ) async {
    final repo = FakeSubscriptionRepository(
      overview: sampleOverview(hasAccess: true, currentStatus: 'active'),
    );
    await tester.pumpWidget(
      AppScope(
        controller: AppController(
          initialLanguageCode: 'en',
          tokenStore: MemoryTokenStore(),
          auth: FakeAuthRepository(),
          subscriptions: repo,
        ),
        child: MaterialApp(
          theme: buildAppTheme(),
          home: SubscriptionsScreen(repository: repo),
        ),
      ),
    );
    await tester.pumpAndSettle();
    // App plans are paid outside the app: no in-app payment entry point.
    expect(find.text('Pay for this plan'), findsNothing);
    expect(find.text('AVAILABLE PLANS'), findsNothing);
    expect(find.text('650.50 EGP'), findsNothing);
    expect(find.byKey(const ValueKey('renew-plans')), findsOneWidget);
    expect(find.text('Subscriptions'), findsOneWidget);
    // Payment history and receipts stay reachable.
    expect(find.text(AppStrings.english.paymentsTitle), findsOneWidget);
    expect(find.text(AppStrings.english.receiptsHeader), findsOneWidget);
  });

  test('overview features come from data.features (union)', () {
    final overview = SubscriptionOverview.fromJson({
      'data': {
        'account_type': 'trainee',
        'has_access': true,
        'current': null,
        'history': [],
        'available_plans': [],
        'features': {'workout': true, 'nutrition': false},
      },
    });
    expect(overview.includesWorkout, isTrue);
    expect(overview.includesNutrition, isFalse);
  });

  test(
    'cardio save flags subscription_feature_required with feature',
    () async {
      final vm = CardioViewModel(repo: _FeatureCardioRepository());
      final ok = await vm.save(
        isUpdate: false,
        activityType: 'running',
        durationSeconds: 600,
        performedAt: DateTime(2026, 11, 1),
      );
      expect(ok, isFalse);
      expect(vm.featureRequired, isTrue);
      expect(vm.requiredFeature, 'workout');
      expect(vm.subscriptionRequired, isFalse);
    },
  );

  testWidgets('cardio form shows the feature-required panel', (tester) async {
    final vm = CardioViewModel(repo: _FeatureCardioRepository());
    await tester.pumpWidget(
      AppScope(
        controller: AppController(
          initialLanguageCode: 'en',
          tokenStore: MemoryTokenStore(),
          auth: FakeAuthRepository(),
          subscriptions: FakeSubscriptionRepository(),
        ),
        child: MaterialApp(
          theme: buildAppTheme(),
          home: CardioFormScreen(viewModel: vm),
        ),
      ),
    );
    await tester.enterText(find.byType(TextFormField).first, '30');
    await tester.scrollUntilVisible(
      find.byType(FilledButton),
      200,
      scrollable: find.byType(Scrollable).first,
    );
    await tester.tap(find.byType(FilledButton).first);
    await tester.pumpAndSettle();
    expect(find.byType(SubscriptionFeatureRequiredPanel), findsOneWidget);
    expect(find.text('View plans'), findsOneWidget);
  });
}
