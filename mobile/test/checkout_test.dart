import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';
import 'package:mobile/core/api_exception.dart';
import 'package:mobile/core/app_controller.dart';
import 'package:mobile/core/app_scope.dart';
import 'package:mobile/core/token_store.dart';
import 'package:mobile/design/app_theme.dart';
import 'package:mobile/features/checkout/checkout_panel.dart';
import 'package:mobile/features/checkout/checkout_preview.dart';
import 'package:mobile/features/checkout/checkout_models.dart';
import 'package:mobile/features/subscriptions/receipts_screen.dart';
import 'package:mobile/features/subscriptions/subscription.dart';
import 'package:mobile/localization/app_strings.dart';
import 'package:mobile/localization/checkout_strings.dart';
import 'package:mobile/localization/plan_strings.dart';

import 'fake_ai_repository.dart';
import 'fake_auth_repository.dart';
import 'fake_checkout_repository.dart';
import 'fake_subscription_repository.dart';
import 'fakes.dart';

const _plan = CheckoutPlanPreview(
  planId: 1,
  name: 'Monthly Pro',
  priceLabel: '500.00 EGP',
  durationLabel: '30 days',
  description: 'Everything you need',
  includesWorkout: true,
  includesNutrition: true,
);

Finder _key(String k) => find.byKey(ValueKey(k));

Future<void> _tapKey(WidgetTester tester, String k) async {
  await tester.ensureVisible(_key(k));
  await tester.tap(_key(k));
  await tester.pumpAndSettle();
}

AppController _controller() {
  final controller = AppController(
    initialLanguageCode: 'en',
    tokenStore: MemoryTokenStore(),
    auth: FakeAuthRepository(),
    train: FakeTrainRepository(),
    analytics: FakeAnalyticsRepository(),
    cardio: FakeCardioRepository(),
    progress: FakeProgressRepository(),
    ai: FakeAiRepository(),
  );
  controller.api.authToken = 'test-token';
  controller.user = testUser();
  return controller;
}

/// Hosts the checkout panel over a fake backend (see
/// fake_checkout_repository.dart).
Future<void> _pump(
  WidgetTester tester,
  FakeCheckoutRepository repository, {
  bool arabic = false,
  VoidCallback? onDone,
}) async {
  tester.view.physicalSize = const Size(390, 1800);
  tester.view.devicePixelRatio = 1.0;
  addTearDown(tester.view.resetPhysicalSize);
  addTearDown(tester.view.resetDevicePixelRatio);
  await tester.pumpWidget(
    AppScope(
      controller: _controller(),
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
          home: Scaffold(
            body: SingleChildScrollView(
              child: CheckoutPanel(
                plan: _plan,
                celebrate: false,
                onDone: onDone,
                repository: repository,
              ),
            ),
          ),
        ),
      ),
    ),
  );
  await tester.pumpAndSettle();
}

void main() {
  setUpAll(() async {
    await initializeDateFormatting('en');
    await initializeDateFormatting('ar');
  });

  final en = AppStrings.english;
  final ar = AppStrings.arabic;

  group('server-priced checkout', () {
    testWidgets('shows the server quote: plan, price and total', (
      tester,
    ) async {
      final repo = FakeCheckoutRepository();
      await _pump(tester, repo);
      expect(repo.quoteCalls, [null]);
      expect(find.text('Monthly Pro'), findsOneWidget);
      expect(find.text('Everything you need'), findsOneWidget);
      expect(find.text(en.planBadgeWorkout), findsOneWidget);
      expect(find.text('500.00 EGP'), findsNWidgets(2)); // price + total
      expect(_key('checkout-discount-row'), findsNothing);
      expect(_key('checkout-continue'), findsOneWidget);
      expect(_key('checkout-activate-free'), findsNothing);
      // No card number / CVV input anywhere.
      expect(find.byType(TextField), findsOneWidget); // the voucher field
    });

    testWidgets('valid voucher: separate negative discount line and new total; '
        'removing it re-quotes', (tester) async {
      final repo = FakeCheckoutRepository();
      await _pump(tester, repo);
      await tester.enterText(
        find.descendant(
          of: _key('checkout-voucher-field'),
          matching: find.byType(TextField),
        ),
        'SAVE15',
      );
      await _tapKey(tester, 'checkout-voucher-apply');
      expect(repo.quoteCalls, [null, 'SAVE15']);
      expect(_key('checkout-voucher-applied'), findsOneWidget);
      expect(find.text('-75.00 EGP'), findsOneWidget);
      expect(find.text(en.checkoutVoucherLine('SAVE15', '15')), findsOneWidget);
      expect(
        tester
            .widget<Text>(
              find.descendant(
                of: _key('checkout-final'),
                matching: find.byType(Text),
              ),
            )
            .data,
        '425.00 EGP',
      );

      await _tapKey(tester, 'checkout-voucher-remove');
      expect(repo.quoteCalls, [null, 'SAVE15', null]);
      expect(_key('checkout-discount-row'), findsNothing);
      expect(_key('checkout-voucher-field'), findsOneWidget);
    });

    for (final arabic in [false, true]) {
      testWidgets(
        'invalid voucher shows the generic localized error and keeps the '
        'quote (${arabic ? 'AR' : 'EN'})',
        (tester) async {
          final repo = FakeCheckoutRepository();
          await _pump(tester, repo, arabic: arabic);
          await tester.enterText(
            find.descendant(
              of: _key('checkout-voucher-field'),
              matching: find.byType(TextField),
            ),
            'NOPE1234',
          );
          await _tapKey(tester, 'checkout-voucher-apply');
          final strings = arabic ? ar : en;
          expect(find.text(strings.checkoutVoucherInvalid), findsOneWidget);
          expect(_key('checkout-discount-row'), findsNothing);
          expect(_key('checkout-continue'), findsOneWidget);
        },
      );
    }

    testWidgets('100% voucher: Activate for free, no test-payment UI, success '
        'straight away', (tester) async {
      final repo = FakeCheckoutRepository();
      var done = false;
      await _pump(tester, repo, onDone: () => done = true);
      await tester.enterText(
        find.descendant(
          of: _key('checkout-voucher-field'),
          matching: find.byType(TextField),
        ),
        'FREE100',
      );
      await _tapKey(tester, 'checkout-voucher-apply');
      expect(_key('checkout-activate-free'), findsOneWidget);
      expect(_key('checkout-continue'), findsNothing);
      expect(_key('checkout-test-payment'), findsNothing);
      expect(find.text(en.checkoutActivateFree), findsOneWidget);

      await _tapKey(tester, 'checkout-activate-free');
      expect(repo.checkoutBodies.single['method'], isNull);
      expect(repo.checkoutBodies.single['voucher_code'], 'FREE100');
      expect(repo.mockOutcomes, isEmpty);
      expect(_key('checkout-success'), findsOneWidget);
      expect(find.text('Receipt OMR-2026-000070'), findsOneWidget);
      await _tapKey(tester, 'checkout-done');
      expect(done, isTrue);
    });

    testWidgets('paid: marked TEST sheet with both buttons and no card fields; '
        'success is the server verdict', (tester) async {
      final repo = FakeCheckoutRepository();
      await _pump(tester, repo);
      await _tapKey(tester, 'checkout-continue');
      expect(repo.checkoutBodies.single['method'], 'card');
      expect(repo.checkoutKeys, hasLength(1));
      expect(repo.checkoutKeys.single, matches(RegExp(r'^[0-9a-f-]{36}$')));
      expect(_key('checkout-test-payment'), findsOneWidget);
      expect(find.text(en.checkoutTestBanner), findsOneWidget);
      expect(find.text(en.checkoutSimulateSuccess), findsOneWidget);
      expect(find.text(en.checkoutSimulateDecline), findsOneWidget);
      expect(_key('checkout-success'), findsNothing);

      await _tapKey(tester, 'checkout-simulate-success');
      expect(repo.mockOutcomes, [MockOutcome.success]);
      expect(_key('checkout-success'), findsOneWidget);
      expect(find.text('Receipt OMR-2026-000077'), findsOneWidget);
    });

    testWidgets('declined test payment shows a message and can be retried', (
      tester,
    ) async {
      final repo = FakeCheckoutRepository();
      await _pump(tester, repo);
      await _tapKey(tester, 'checkout-continue');
      await _tapKey(tester, 'checkout-simulate-decline');
      expect(repo.mockOutcomes, [MockOutcome.decline]);
      expect(find.text(en.checkoutDeclined), findsOneWidget);
      expect(_key('checkout-success'), findsNothing);
      expect(repo.checkoutKeys, hasLength(1), reason: 'same pending payment');

      await _tapKey(tester, 'checkout-simulate-success');
      expect(repo.mockOutcomes, [MockOutcome.decline, MockOutcome.success]);
      expect(_key('checkout-success'), findsOneWidget);
    });

    testWidgets('failed checkout status shows an error; retry uses a new '
        'idempotency key', (tester) async {
      final repo = FakeCheckoutRepository()..paidCheckoutStatus = 'failed';
      await _pump(tester, repo);
      await _tapKey(tester, 'checkout-continue');
      expect(find.text(en.checkoutFailed), findsOneWidget);
      expect(_key('checkout-test-payment'), findsNothing);
      await _tapKey(tester, 'checkout-continue');
      expect(repo.checkoutKeys, hasLength(2));
      expect(repo.checkoutKeys[0], isNot(repo.checkoutKeys[1]));
    });

    testWidgets('an unchanged retry after a network error reuses the key', (
      tester,
    ) async {
      final repo = FakeCheckoutRepository()
        ..checkoutError = ApiException.failure(
          NetworkFailureKind.receiveTimeout,
        );
      await _pump(tester, repo);
      await _tapKey(tester, 'checkout-continue');
      repo.checkoutError = null;
      await _tapKey(tester, 'checkout-continue');
      expect(repo.checkoutKeys, hasLength(2));
      expect(repo.checkoutKeys[0], repo.checkoutKeys[1]);
    });

    testWidgets('payments unavailable (no methods, not test mode) shows the '
        'unavailable message instead of any payment UI', (tester) async {
      final repo = FakeCheckoutRepository(testMode: false, methods: const []);
      await _pump(tester, repo);
      expect(_key('checkout-unavailable'), findsOneWidget);
      expect(find.text(en.checkoutUnavailable), findsOneWidget);
      expect(_key('checkout-continue'), findsNothing);
      expect(_key('checkout-test-payment'), findsNothing);
    });

    testWidgets('503 payments_unavailable on the quote shows the unavailable '
        'message', (tester) async {
      final repo = FakeCheckoutRepository()
        ..quoteError = const ApiException.server(
          message: 'x',
          statusCode: 503,
          code: 'payments_unavailable',
        );
      await _pump(tester, repo);
      expect(find.text(en.checkoutUnavailable), findsOneWidget);
    });

    testWidgets('a failed first quote offers Retry', (tester) async {
      final repo = FakeCheckoutRepository()
        ..quoteError = ApiException.failure(NetworkFailureKind.noNetwork);
      await _pump(tester, repo);
      expect(_key('checkout-load-failed'), findsOneWidget);
      repo.quoteError = null;
      await _tapKey(tester, 'checkout-retry');
      expect(_key('checkout-continue'), findsOneWidget);
    });

    testWidgets('Arabic renders right to left with Arabic test copy', (
      tester,
    ) async {
      final repo = FakeCheckoutRepository();
      await _pump(tester, repo, arabic: true);
      expect(tester.takeException(), isNull);
      expect(
        Directionality.of(tester.element(_key('checkout-continue'))),
        TextDirection.rtl,
      );
      await _tapKey(tester, 'checkout-continue');
      expect(find.text(ar.checkoutTestBanner), findsOneWidget);
      expect(find.text(ar.checkoutSimulateSuccess), findsOneWidget);
      expect(find.text(ar.checkoutSimulateDecline), findsOneWidget);
      expect(tester.takeException(), isNull);
    });
  });

  group('checkout models', () {
    test('quote parses defensively and never needs optional fields', () {
      final quote = CheckoutQuote.fromJson({
        'data': {
          'plan_id': 3,
          'price_minor': 1000,
          'voucher': {'code': 'ABC', 'percent_bp': 1500},
          'discount_minor': 150,
          'final_minor': 850,
          'currency': 'EGP',
          'methods': ['card'],
          'test_mode': true,
        },
      });
      expect(quote.canPayWithMock, isTrue);
      expect(quote.isFree, isFalse);
      expect(quote.voucher!.percentLabel, '15');
      final free = CheckoutQuote.fromJson({
        'data': {'price_minor': 1000, 'final_minor': 0, 'methods': []},
      });
      expect(free.isFree, isTrue);
      expect(free.canPayWithMock, isFalse);
      expect(() => CheckoutQuote.fromJson({'data': {}}), throwsFormatException);
    });

    test('failure mapping', () {
      CheckoutFailureKind kind(int status, String? code) =>
          CheckoutFailure.from(
            ApiException.server(message: 'm', statusCode: status, code: code),
          ).kind;
      expect(kind(422, 'voucher_invalid'), CheckoutFailureKind.voucherInvalid);
      expect(kind(429, 'too_many_requests'), CheckoutFailureKind.rateLimited);
      expect(
        kind(503, 'payments_unavailable'),
        CheckoutFailureKind.paymentsUnavailable,
      );
      expect(kind(409, 'idempotency_key_reused'), CheckoutFailureKind.conflict);
      expect(kind(409, 'checkout_conflict'), CheckoutFailureKind.conflict);
      expect(kind(502, 'gateway_error'), CheckoutFailureKind.gatewayError);
      expect(kind(404, null), CheckoutFailureKind.notFound);
    });
  });

  group('receipts', () {
    Receipt receipt(Map<String, dynamic> extra) => Receipt.fromJson({
      'id': 5,
      'number': 'OMR-2026-000007',
      'currency': 'EGP',
      'plan_name': 'Monthly',
      'total_minor': 40000,
      'issued_at': '2026-11-19T10:00:00+00:00',
      'lines': [
        {'kind': 'price', 'description': 'Monthly', 'amount_minor': 50000},
        {
          'kind': 'discount',
          'description': 'Voucher SAVE20 (20%)',
          'amount_minor': -10000,
        },
      ],
      ...extra,
    });

    Future<void> pumpReceipt(
      WidgetTester tester,
      Receipt value, {
      bool arabic = false,
    }) async {
      final repo = FakeSubscriptionRepository()..receiptsToReturn = [value];
      tester.view.physicalSize = const Size(390, 1400);
      tester.view.devicePixelRatio = 1.0;
      addTearDown(tester.view.resetPhysicalSize);
      addTearDown(tester.view.resetDevicePixelRatio);
      await tester.pumpWidget(
        AppStringsScope(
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
            home: ReceiptDetailScreen(receipt: value, repository: repo),
          ),
        ),
      );
      await tester.pumpAndSettle();
    }

    testWidgets('card receipt: price, negative voucher line, final, method, '
        'status, gateway reference, paid date', (tester) async {
      await pumpReceipt(
        tester,
        receipt({
          'method': 'card',
          'payment_status': 'paid',
          'gateway_reference': 'TX-998877',
          'paid_at': '2026-11-19T10:00:00+00:00',
        }),
      );
      expect(find.text('500.00 EGP'), findsOneWidget);
      expect(find.text('Voucher SAVE20 (20%)'), findsOneWidget);
      expect(find.text('-100.00 EGP'), findsOneWidget);
      expect(find.text('400.00 EGP'), findsOneWidget);
      expect(find.text(en.checkoutMethodCard), findsOneWidget);
      expect(find.text(en.paymentStatusPaid), findsOneWidget);
      expect(find.text('TX-998877'), findsOneWidget);
      expect(find.text(en.receiptPaidAt), findsOneWidget);
    });

    testWidgets('fully discounted receipt is labelled', (tester) async {
      await pumpReceipt(
        tester,
        receipt({
          'total_minor': 0,
          'method': 'fully_discounted',
          'payment_status': 'fully_discounted',
          'lines': [
            {'kind': 'price', 'description': 'Monthly', 'amount_minor': 50000},
            {
              'kind': 'discount',
              'description': 'Voucher FREE100 (100%)',
              'amount_minor': -50000,
            },
          ],
        }),
      );
      // Method and status share the same label.
      expect(find.text(en.checkoutMethodFullyDiscounted), findsNWidgets(2));
      expect(find.text('-500.00 EGP'), findsOneWidget);
      expect(find.text('0.00 EGP'), findsOneWidget);
    });

    testWidgets('a legacy receipt shows the legacy label', (tester) async {
      await pumpReceipt(
        tester,
        receipt({'method': 'legacy', 'payment_status': 'approved'}),
      );
      expect(find.text(en.checkoutMethodLegacy), findsOneWidget);
    });

    group('refunds', () {
      testWidgets('partial refund: badge, processing and succeeded rows', (
        tester,
      ) async {
        await pumpReceipt(
          tester,
          receipt({
            'method': 'card',
            'payment_status': 'paid',
            'refund_status': 'partial',
            'refunded_minor': 10000,
            'refunds': [
              {
                'id': 1,
                'kind': 'refund',
                'status': 'succeeded',
                'amount_minor': 10000,
                'currency': 'EGP',
                'requested_at': '2026-11-20T10:00:00+00:00',
                'confirmed_at': '2026-11-20T11:00:00+00:00',
              },
              {
                'id': 2,
                'kind': 'refund',
                'status': 'pending',
                'amount_minor': 5000,
                'currency': 'EGP',
                'requested_at': '2026-11-21T10:00:00+00:00',
                'confirmed_at': null,
              },
              {
                'id': 3,
                'kind': 'refund',
                'status': 'failed',
                'amount_minor': 7700,
                'currency': 'EGP',
                'requested_at': '2026-11-21T10:00:00+00:00',
                'confirmed_at': null,
              },
            ],
          }),
        );
        expect(_key('refund-badge-partial'), findsOneWidget);
        expect(find.text(en.refundBadgePartial), findsOneWidget);
        expect(_key('refunds-section'), findsOneWidget);
        expect(find.textContaining(en.refundStatusProcessing), findsOneWidget);
        expect(find.text('100.00 EGP'), findsOneWidget);
        expect(find.text('50.00 EGP'), findsOneWidget);
        expect(find.text('77.00 EGP'), findsNothing);
        // Receipt lines and total are unchanged.
        expect(find.text('500.00 EGP'), findsOneWidget);
        expect(find.text('400.00 EGP'), findsOneWidget);
      });

      testWidgets('no refunds: no badge and no section', (tester) async {
        await pumpReceipt(tester, receipt({'payment_status': 'paid'}));
        expect(_key('refunds-section'), findsNothing);
        expect(_key('refund-badge-partial'), findsNothing);
        expect(_key('refund-badge-full'), findsNothing);
      });

      test('payment resource parses refund fields', () {
        final record = PaymentRecord.fromJson({
          'data': {
            'id': 9,
            'status': 'paid',
            'currency': 'EGP',
            'final_minor': 40000,
            'plan_name': 'Monthly',
            'refund_status': 'full',
            'refunded_minor': 40000,
            'refunded_display': '400.00 EGP',
            'refunds': [
              {
                'id': 1,
                'kind': 'void',
                'status': 'succeeded',
                'amount_minor': 40000,
                'currency': 'EGP',
              },
            ],
          },
        });
        expect(record.refundStatus, RefundStatus.full);
        expect(record.refundedAmount?.minor, 40000);
        expect(record.refunds.single.kind, RefundKind.voidTx);
        expect(record.refunds.single.isSucceeded, isTrue);
      });
    });
  });
}
