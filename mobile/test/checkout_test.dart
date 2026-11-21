import 'dart:async';
import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:intl/date_symbol_data_local.dart';
import 'package:mobile/components/buttons.dart';
import 'package:mobile/components/metal_text.dart';
import 'package:mobile/core/api_client.dart';
import 'package:mobile/core/api_exception.dart';
import 'package:mobile/design/app_theme.dart';
import 'package:mobile/features/checkout/checkout_controller.dart';
import 'package:mobile/features/checkout/checkout_models.dart';
import 'package:mobile/features/checkout/checkout_panel.dart';
import 'package:mobile/features/checkout/checkout_repository.dart';
import 'package:mobile/features/coach/coach_models.dart';
import 'package:mobile/features/subscriptions/receipts_screen.dart';
import 'package:mobile/features/subscriptions/subscription.dart';
import 'package:mobile/localization/app_strings.dart';
import 'package:mobile/localization/checkout_strings.dart';

import 'fake_checkout_repository.dart';
import 'fake_subscription_repository.dart';

const _target = CheckoutTarget(planId: 3);

ApiException _server(int status, String code) =>
    ApiException.server(message: 'x', statusCode: status, code: code);

/// Poll delays never elapse on their own: the tests drive checks through
/// [CheckoutController.checkNow] or let this complete immediately.
Future<void> _instant(Duration _) async {}
Future<void> _never(Duration _) => Completer<void>().future;

class _Host {
  _Host({
    FakeCheckoutRepository? repo,
    this.delay = _never,
    this.arabic = false,
  }) : repo = repo ?? FakeCheckoutRepository();

  final FakeCheckoutRepository repo;
  final CheckoutPollDelay delay;
  final bool arabic;
  final launched = <Uri>[];
  var successes = 0;
  var _n = 0;

  AppStrings get strings => arabic ? AppStrings.arabic : AppStrings.english;

  Future<void> pump(WidgetTester tester) async {
    tester.view.physicalSize = const Size(390, 1400);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);
    await tester.pumpWidget(
      AppStringsScope(
        strings: strings,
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
                target: _target,
                repository: repo,
                delay: delay,
                newKey: () => 'key-${++_n}',
                launcher: (uri) async {
                  launched.add(uri);
                  return true;
                },
                onSuccess: () => successes++,
              ),
            ),
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();
  }
}

Finder _key(String k) => find.byKey(ValueKey(k));

Future<void> _tapKey(WidgetTester tester, String k) async {
  await tester.ensureVisible(_key(k));
  await tester.tap(_key(k));
  await tester.pumpAndSettle();
}

Future<void> _applyVoucher(WidgetTester tester, String code) async {
  await tester.ensureVisible(_key('checkout-voucher-field'));
  await tester.enterText(_key('checkout-voucher-field'), code);
  await _tapKey(tester, 'checkout-voucher-apply');
}

void main() {
  setUpAll(() async {
    await initializeDateFormatting('en');
    await initializeDateFormatting('ar');
  });

  final en = AppStrings.english;

  group('quote', () {
    testWidgets('without a voucher: original price, methods, Pay', (
      tester,
    ) async {
      final host = _Host();
      await host.pump(tester);
      expect(host.repo.quoteVouchers, [null]);
      expect(find.text('500.00 EGP'), findsWidgets);
      expect(_key('checkout-voucher-line'), findsNothing);
      expect(_key('checkout-methods'), findsOneWidget);
      expect(find.text(en.checkoutMethodCard), findsOneWidget);
      expect(find.text(en.checkoutMethodWallet), findsOneWidget);
      expect(find.text(en.checkoutPay('500.00 EGP')), findsOneWidget);
    });

    testWidgets('with a voucher: percent, discount and final from the server', (
      tester,
    ) async {
      final host = _Host();
      await host.pump(tester);
      await _applyVoucher(tester, 'save20');
      expect(host.repo.quoteVouchers.last, 'SAVE20');
      expect(
        find.text(en.checkoutVoucherApplied('SAVE20', '20')),
        findsOneWidget,
      );
      expect(find.text(en.checkoutVoucherLine('SAVE20', '20')), findsOneWidget);
      // Negative discount line and the 400.00 final amount.
      expect(find.text('-100.00 EGP'), findsOneWidget);
      expect(
        tester.widget<OmrMetalText>(_key('checkout-final')).text,
        '400.00 EGP',
      );
      expect(find.text(en.checkoutPay('400.00 EGP')), findsOneWidget);
    });

    testWidgets('an invalid voucher shows the generic message only', (
      tester,
    ) async {
      final host = _Host();
      await host.pump(tester);
      await _applyVoucher(tester, 'NOPE');
      expect(find.text(en.checkoutVoucherInvalid), findsOneWidget);
      expect(find.text('This voucher is not valid.'), findsNothing);
      // The base quote is untouched and Pay still works for it.
      expect(
        tester.widget<OmrMetalText>(_key('checkout-final')).text,
        '500.00 EGP',
      );
      expect(_key('checkout-voucher-line'), findsNothing);
    });

    testWidgets('a voucher can be removed', (tester) async {
      final host = _Host();
      await host.pump(tester);
      await _applyVoucher(tester, 'SAVE20');
      await _tapKey(tester, 'checkout-voucher-remove');
      expect(host.repo.quoteVouchers.last, isNull);
      expect(
        tester.widget<OmrMetalText>(_key('checkout-final')).text,
        '500.00 EGP',
      );
      expect(_key('checkout-voucher-field'), findsOneWidget);
    });
  });

  group('100% voucher', () {
    testWidgets('no method selection; success only after the backend says '
        'activated', (tester) async {
      final host = _Host();
      host.repo.checkoutScript.add(FakeCheckoutRepository.activatedBody());
      await host.pump(tester);
      await _applyVoucher(tester, 'FREE100');

      expect(find.text(en.checkoutNothingDue), findsOneWidget);
      expect(_key('checkout-methods'), findsNothing);
      expect(find.text(en.checkoutActivate), findsOneWidget);
      expect(find.text(en.checkoutMethodTitle), findsNothing);
      expect(
        tester.widget<OmrMetalText>(_key('checkout-final')).text,
        '0.00 EGP',
      );
      // Nothing is claimed before the backend answers.
      expect(_key('checkout-success'), findsNothing);
      expect(host.successes, 0);
      expect(host.repo.keys, isEmpty);

      await _tapKey(tester, 'checkout-pay');
      expect(host.repo.checkoutMethods, [null]);
      expect(host.repo.checkoutVouchers, ['FREE100']);
      expect(_key('checkout-success'), findsOneWidget);
      expect(find.text(en.checkoutActivatedTitle), findsOneWidget);
      expect(
        find.text(en.checkoutReceiptNumber('OMR-2026-000007')),
        findsOneWidget,
      );
      expect(host.successes, 1);
      expect(host.launched, isEmpty);
    });
  });

  group('partial payment', () {
    testWidgets('opens the checkout URL externally and polls to paid', (
      tester,
    ) async {
      final host = _Host(delay: _instant);
      host.repo
        ..checkoutScript.add(FakeCheckoutRepository.pendingBody())
        ..paymentScript.addAll([
          FakeCheckoutRepository.paymentBody('pending'),
          FakeCheckoutRepository.paymentBody('pending'),
          FakeCheckoutRepository.paymentBody('paid'),
        ]);
      await host.pump(tester);
      await _tapKey(tester, 'checkout-pay');
      await tester.pumpAndSettle();

      expect(
        host.launched.single.toString(),
        'https://pay.example/checkout/41',
      );
      expect(host.repo.checkoutMethods, [PaymentMethod.card]);
      expect(host.repo.keys, ['key-1']);
      expect(host.repo.paymentCalls, 3);
      expect(_key('checkout-success'), findsOneWidget);
      expect(find.text(en.checkoutSuccessTitle), findsOneWidget);
      expect(host.successes, 1);
    });

    testWidgets('the selected method is sent', (tester) async {
      final host = _Host();
      host.repo.checkoutScript.add(FakeCheckoutRepository.pendingBody());
      await host.pump(tester);
      await tester.tap(find.text(en.checkoutMethodWallet));
      await tester.pumpAndSettle();
      await _tapKey(tester, 'checkout-pay');
      expect(host.repo.checkoutMethods, [PaymentMethod.wallet]);
    });

    testWidgets('returning to the app alone is never success; resume checks '
        'the backend', (tester) async {
      final host = _Host();
      host.repo
        ..checkoutScript.add(FakeCheckoutRepository.pendingBody())
        ..paymentScript.addAll([
          FakeCheckoutRepository.paymentBody('pending'),
          FakeCheckoutRepository.paymentBody('paid'),
        ]);
      await host.pump(tester);
      await _tapKey(tester, 'checkout-pay');
      expect(_key('checkout-pending'), findsOneWidget);

      tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.resumed);
      await tester.pumpAndSettle();
      expect(host.repo.paymentCalls, 1);
      expect(_key('checkout-pending'), findsOneWidget);
      expect(_key('checkout-success'), findsNothing);
      expect(host.successes, 0);

      // The manual action checks again and now the backend says paid.
      await _tapKey(tester, 'checkout-check-status');
      expect(host.repo.paymentCalls, 2);
      expect(_key('checkout-success'), findsOneWidget);
      expect(host.successes, 1);
    });

    testWidgets('a declined attempt stays pending with a non-final message', (
      tester,
    ) async {
      final host = _Host();
      final declined = FakeCheckoutRepository.paymentBody('pending');
      (declined['data'] as Map)['failure_reason'] = 'last_attempt_declined';
      host.repo
        ..checkoutScript.add(FakeCheckoutRepository.pendingBody())
        ..paymentScript.add(declined);
      await host.pump(tester);
      await _tapKey(tester, 'checkout-pay');
      await _tapKey(tester, 'checkout-check-status');
      expect(_key('checkout-declined'), findsOneWidget);
      expect(_key('checkout-closed'), findsNothing);
      await _tapKey(tester, 'checkout-open-again');
      expect(host.launched.length, 2);
    });

    testWidgets('polling stops after the limit and asks for a manual check', (
      tester,
    ) async {
      final repo = FakeCheckoutRepository()
        ..checkoutScript.add(FakeCheckoutRepository.pendingBody())
        ..paymentScript.add(FakeCheckoutRepository.paymentBody('pending'));
      final controller = CheckoutController(
        repository: repo,
        target: _target,
        delay: _instant,
        launcher: (_) async => true,
        maxPolls: 4,
      );
      addTearDown(controller.dispose);
      await controller.load();
      await controller.submit();
      await tester.pump();
      await tester.pump();
      expect(repo.paymentCalls, 4);
      expect(controller.pollingPaused, isTrue);
      expect(controller.phase, CheckoutPhase.pending);
    });

    testWidgets('a pending payment keeps the same idempotency key on replay', (
      tester,
    ) async {
      final host = _Host();
      host.repo.checkoutScript.add(FakeCheckoutRepository.pendingBody());
      await host.pump(tester);
      await _tapKey(tester, 'checkout-pay');
      expect(host.repo.keys.length, 1);
      await _tapKey(tester, 'checkout-open-again');
      expect(host.launched.length, 2);
      expect(host.repo.keys.length, 1);
    });
  });

  group('cancel checkout', () {
    Future<_Host> pending(WidgetTester tester) async {
      final host = _Host();
      host.repo.checkoutScript
        ..add(FakeCheckoutRepository.pendingBody())
        ..add(FakeCheckoutRepository.pendingBody(id: 43));
      await host.pump(tester);
      await _tapKey(tester, 'checkout-pay');
      return host;
    }

    testWidgets('confirm, canceled state, new attempt uses a NEW key', (
      tester,
    ) async {
      final host = await pending(tester);
      host.repo.cancelScript.add({
        'data': {
          'id': 41,
          'status': 'canceled',
          'currency': 'EGP',
          'final_minor': 40000,
          'plan_name': 'Monthly',
          'checkout_url': null,
        },
      });
      await _tapKey(tester, 'checkout-cancel');
      expect(find.text(en.checkoutCancelConfirmTitle), findsOneWidget);
      expect(host.repo.canceled, isEmpty);
      await tester.tap(find.text(en.checkoutCancelConfirm).last);
      await tester.pumpAndSettle();

      expect(host.repo.canceled, [41]);
      expect(_key('checkout-closed'), findsOneWidget);
      expect(find.text(en.checkoutCanceledTitle), findsOneWidget);

      await _tapKey(tester, 'checkout-retry');
      await _tapKey(tester, 'checkout-pay');
      expect(host.repo.keys, ['key-1', 'key-2']);
    });

    testWidgets('keep waiting does not cancel', (tester) async {
      final host = await pending(tester);
      await _tapKey(tester, 'checkout-cancel');
      await tester.tap(find.text(en.checkoutCancelKeep));
      await tester.pumpAndSettle();
      expect(host.repo.canceled, isEmpty);
      expect(_key('checkout-pending'), findsOneWidget);
    });

    testWidgets('409 payment_not_cancelable refreshes the status', (
      tester,
    ) async {
      final host = await pending(tester);
      host.repo
        ..cancelScript.add(_server(409, 'payment_not_cancelable'))
        ..paymentScript.add(FakeCheckoutRepository.paymentBody('paid'));
      await _tapKey(tester, 'checkout-cancel');
      await tester.tap(find.text(en.checkoutCancelConfirm).last);
      await tester.pumpAndSettle();

      expect(host.repo.paymentCalls, 1);
      expect(_key('checkout-success'), findsOneWidget);
      expect(host.successes, 1);
    });

    testWidgets('409 while still pending explains and stays pending', (
      tester,
    ) async {
      final host = await pending(tester);
      host.repo
        ..cancelScript.add(_server(409, 'payment_not_cancelable'))
        ..paymentScript.add(FakeCheckoutRepository.paymentBody('pending'));
      await _tapKey(tester, 'checkout-cancel');
      await tester.tap(find.text(en.checkoutCancelConfirm).last);
      await tester.pumpAndSettle();

      expect(_key('checkout-pending'), findsOneWidget);
      expect(_key('checkout-cancel-issue'), findsOneWidget);
      expect(find.text(en.checkoutCancelNotPossible), findsOneWidget);
    });
  });

  group('failed, expired and canceled', () {
    for (final status in ['failed', 'expired', 'canceled']) {
      testWidgets('$status while polling offers a retry with a NEW key', (
        tester,
      ) async {
        final host = _Host(delay: _instant);
        host.repo
          ..checkoutScript.addAll([
            FakeCheckoutRepository.pendingBody(),
            FakeCheckoutRepository.pendingBody(id: 55),
          ])
          ..paymentScript.add(FakeCheckoutRepository.paymentBody(status));
        await host.pump(tester);
        await _tapKey(tester, 'checkout-pay');
        await tester.pumpAndSettle();
        expect(_key('checkout-closed'), findsOneWidget);
        expect(_key('checkout-success'), findsNothing);
        expect(host.successes, 0);

        await _tapKey(tester, 'checkout-retry');
        expect(_key('checkout-pay'), findsOneWidget);
        host.repo.paymentScript
          ..clear()
          ..add(FakeCheckoutRepository.paymentBody('pending'));
        await _tapKey(tester, 'checkout-pay');
        expect(host.repo.keys, ['key-1', 'key-2']);
      });
    }

    testWidgets('a replay answering expired also needs a new key', (
      tester,
    ) async {
      final host = _Host();
      host.repo.checkoutScript.addAll([
        FakeCheckoutRepository.closedBody('expired'),
        FakeCheckoutRepository.pendingBody(id: 60),
      ]);
      await host.pump(tester);
      await _tapKey(tester, 'checkout-pay');
      expect(find.text(en.checkoutExpiredTitle), findsOneWidget);
      await _tapKey(tester, 'checkout-retry');
      await _tapKey(tester, 'checkout-pay');
      expect(host.repo.keys, ['key-1', 'key-2']);
      expect(_key('checkout-pending'), findsOneWidget);
    });
  });

  group('errors', () {
    testWidgets('network error: retry reuses the SAME idempotency key', (
      tester,
    ) async {
      final host = _Host();
      host.repo.checkoutScript.addAll([
        ApiException.failure(NetworkFailureKind.noNetwork),
        FakeCheckoutRepository.pendingBody(),
      ]);
      await host.pump(tester);
      await _tapKey(tester, 'checkout-pay');
      expect(find.text(en.checkoutNetworkRetry), findsOneWidget);
      expect(_key('checkout-pending'), findsNothing);

      await _tapKey(tester, 'checkout-pay');
      expect(host.repo.keys, ['key-1', 'key-1']);
      expect(_key('checkout-pending'), findsOneWidget);
    });

    testWidgets('503 payments_unavailable shows the unavailable state', (
      tester,
    ) async {
      final host = _Host();
      host.repo.checkoutScript.add(_server(503, 'payments_unavailable'));
      await host.pump(tester);
      await _tapKey(tester, 'checkout-pay');
      expect(find.text(en.checkoutPaymentsUnavailable), findsOneWidget);
      expect(host.launched, isEmpty);
      expect(_key('checkout-success'), findsNothing);
    });

    testWidgets('a quote without methods says payments are unavailable and '
        'blocks Pay', (tester) async {
      final host = _Host();
      host.repo.methods = [];
      await host.pump(tester);
      expect(_key('checkout-unavailable'), findsOneWidget);
      final pay = tester.widget<OmrButton>(_key('checkout-pay'));
      expect(pay.onPressed, isNull);
    });

    testWidgets('502 gateway_error asks to try again with a fresh key', (
      tester,
    ) async {
      final host = _Host();
      host.repo.checkoutScript.addAll([
        _server(502, 'gateway_error'),
        FakeCheckoutRepository.pendingBody(),
      ]);
      await host.pump(tester);
      await _tapKey(tester, 'checkout-pay');
      expect(find.text(en.checkoutGatewayError), findsOneWidget);
      await _tapKey(tester, 'checkout-pay');
      expect(host.repo.keys, ['key-1', 'key-2']);
    });

    testWidgets('410 from a retired endpoint is handled gracefully', (
      tester,
    ) async {
      final host = _Host();
      host.repo.checkoutScript.add(_server(410, 'manual_payments_retired'));
      await host.pump(tester);
      await _tapKey(tester, 'checkout-pay');
      expect(find.text(en.checkoutRetired), findsOneWidget);
    });

    testWidgets('a failing quote shows a retry', (tester) async {
      final host = _Host();
      host.repo.quoteError = ApiException.failure(NetworkFailureKind.noNetwork);
      await host.pump(tester);
      expect(_key('checkout-load-error'), findsOneWidget);
      host.repo.quoteError = null;
      await _tapKey(tester, 'checkout-reload');
      expect(_key('checkout-pay'), findsOneWidget);
    });
  });

  group('repository over HTTP', () {
    test(
      'quote and checkout bodies carry no price and no client status',
      () async {
        final bodies = <String, Map<String, dynamic>>{};
        final repo = ApiCheckoutRepository(
          ApiClient(
            baseUrl: 'https://example.test/api/v1',
            client: MockClient((request) async {
              bodies[request.url.path] =
                  jsonDecode(request.body) as Map<String, dynamic>;
              final quote = request.url.path.endsWith('/quote');
              return http.Response(
                jsonEncode(
                  quote
                      ? {
                          'data': {
                            'plan_id': 3,
                            'price_minor': 50000,
                            'voucher': {'code': 'SAVE20', 'percent_bp': 2000},
                            'discount_minor': 10000,
                            'final_minor': 40000,
                            'currency': 'EGP',
                            'payment_required': true,
                            'methods': ['card', 'wallet', 'bogus'],
                          },
                        }
                      : FakeCheckoutRepository.pendingBody(),
                ),
                quote ? 200 : 201,
                headers: {'content-type': 'application/json'},
              );
            }),
          ),
        );
        const target = CheckoutTarget(
          planId: 3,
          relationshipId: 12,
          service: CoachService.workout,
        );
        final quote = await repo.quote(target, voucherCode: ' SAVE20 ');
        expect(quote.methods, [PaymentMethod.card, PaymentMethod.wallet]);
        expect(quote.voucher!.percentBp, 2000);
        expect(quote.finalAmount.minor, 40000);
        final response = await repo.checkout(
          target,
          voucherCode: 'SAVE20',
          method: PaymentMethod.wallet,
          idempotencyKey: 'abc',
        );
        expect(response, isA<CheckoutPending>());
        expect(bodies['/api/v1/checkout/quote'], {
          'plan_id': 3,
          'relationship_id': 12,
          'service': 'workout',
          'voucher_code': 'SAVE20',
        });
        expect(bodies['/api/v1/checkout'], {
          'plan_id': 3,
          'relationship_id': 12,
          'service': 'workout',
          'voucher_code': 'SAVE20',
          'method': 'wallet',
          'idempotency_key': 'abc',
        });
      },
    );

    test('payment parses the new status and voucher fields', () {
      final record = PaymentRecord.fromJson({
        'data': {
          'id': 41,
          'status': 'fully_discounted',
          'currency': 'EGP',
          'final_minor': 0,
          'method': 'fully_discounted',
          'voucher': {'code': 'FREE100', 'percent_bp': 10000},
          'paid_at': '2026-11-19T10:00:00+00:00',
          'receipt_number': 'OMR-2026-000001',
        },
      });
      expect(record.status, PaymentStatus.fullyDiscounted);
      expect(record.status.isSettled, isTrue);
      expect(record.voucherCode, 'FREE100');
      expect(record.method, PaymentMethod.fullyDiscounted);
      expect(record.paidAt, isNotNull);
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

  group('RTL', () {
    testWidgets('Arabic checkout renders right to left', (tester) async {
      final host = _Host(arabic: true);
      await host.pump(tester);
      expect(tester.takeException(), isNull);
      final ar = AppStrings.arabic;
      expect(find.text(ar.checkoutMethodTitle), findsOneWidget);
      expect(find.text(ar.checkoutMethodCard), findsOneWidget);
      final direction = Directionality.of(tester.element(_key('checkout-pay')));
      expect(direction, TextDirection.rtl);
    });

    testWidgets('Arabic receipt renders without overflow', (tester) async {
      final host = _Host(arabic: true);
      host.repo.checkoutScript.add(FakeCheckoutRepository.activatedBody());
      host.repo.vouchers = {'FREE100': 10000};
      await host.pump(tester);
      await _applyVoucher(tester, 'FREE100');
      await _tapKey(tester, 'checkout-pay');
      expect(tester.takeException(), isNull);
      expect(
        find.text(AppStrings.arabic.checkoutActivatedTitle),
        findsOneWidget,
      );
    });
  });
}
