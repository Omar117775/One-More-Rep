import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';
import 'package:mobile/design/app_theme.dart';
import 'package:mobile/features/checkout/checkout_panel.dart';
import 'package:mobile/features/checkout/checkout_preview.dart';
import 'package:mobile/features/checkout/checkout_preview_result_screen.dart';
import 'package:mobile/features/subscriptions/receipts_screen.dart';
import 'package:mobile/features/subscriptions/subscription.dart';
import 'package:mobile/localization/app_strings.dart';
import 'package:mobile/localization/checkout_strings.dart';
import 'package:mobile/localization/plan_strings.dart';

import 'fake_subscription_repository.dart';

const _plan = CheckoutPlanPreview(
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

/// Hosts the preview checkout. The panel has no repository or HTTP client to
/// call; the zero-request guarantee over the full app flow is asserted in
/// plan_codes_test.dart with a counting client.
Future<void> _pump(WidgetTester tester, {bool arabic = false}) async {
  tester.view.physicalSize = const Size(390, 1600);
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
        home: const Scaffold(
          body: SingleChildScrollView(child: CheckoutPanel(plan: _plan)),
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

  group('preview checkout', () {
    testWidgets('plan details render with badge, features and method tiles', (
      tester,
    ) async {
      await _pump(tester);
      expect(_key('preview-badge'), findsOneWidget);
      expect(find.text(en.previewBadge), findsOneWidget);
      expect(find.text('Monthly Pro'), findsOneWidget);
      expect(find.text('500.00 EGP'), findsOneWidget);
      expect(find.text('30 days'), findsOneWidget);
      expect(find.text('Everything you need'), findsOneWidget);
      expect(find.text(en.planBadgeWorkout), findsOneWidget);
      expect(find.text(en.planBadgeNutrition), findsOneWidget);
      expect(_key('checkout-method-card'), findsOneWidget);
      expect(_key('checkout-method-wallet'), findsOneWidget);
    });

    testWidgets('review step summarizes the order; back returns', (
      tester,
    ) async {
      await _pump(tester);
      expect(_key('checkout-pay'), findsNothing);
      await _tapKey(tester, 'checkout-review');
      expect(find.text(en.previewOrderSummary), findsOneWidget);
      expect(_key('checkout-pay'), findsOneWidget);
      expect(_key('checkout-final'), findsOneWidget);
      await _tapKey(tester, 'checkout-back');
      expect(_key('checkout-pay'), findsNothing);
      expect(_key('checkout-review'), findsOneWidget);
    });

    for (final arabic in [false, true]) {
      testWidgets(
        'Pay, method tiles and voucher apply show the exact preview text '
        '(${arabic ? 'AR' : 'EN'})',
        (tester) async {
          await _pump(tester, arabic: arabic);
          final strings = arabic ? ar : en;
          final expected = arabic
              ? 'خاصية الدفع غير متاحة حاليًا. هذه معاينة لشكل نظام الاشتراكات القادم.'
              : 'Payment functionality is not available yet. This is a '
                    'preview of the upcoming subscription experience.';
          expect(strings.previewPaymentMessage, expected);

          for (final key in [
            'checkout-method-card',
            'checkout-method-wallet',
            'checkout-voucher-apply',
          ]) {
            await _tapKey(tester, key);
            expect(
              tester.widget<Text>(_key('preview-dialog-message')).data,
              expected,
            );
            await tester.tap(find.text(strings.previewDialogClose));
            await tester.pumpAndSettle();
            expect(_key('preview-dialog-message'), findsNothing);
          }
          await _tapKey(tester, 'checkout-review');
          await _tapKey(tester, 'checkout-pay');
          expect(
            tester.widget<Text>(_key('preview-dialog-message')).data,
            expected,
          );
        },
      );
    }

    for (final success in [true, false]) {
      testWidgets(
        '${success ? 'success' : 'failure'} preview shows the banner and '
        'returns without changes',
        (tester) async {
          await _pump(tester);
          await _tapKey(tester, 'checkout-review');
          await _tapKey(tester, 'checkout-pay');
          await _tapKey(
            tester,
            success ? 'preview-dialog-success' : 'preview-dialog-failure',
          );
          expect(find.byType(CheckoutPreviewResultScreen), findsOneWidget);
          expect(_key('preview-result-banner'), findsOneWidget);
          expect(find.text(en.previewBanner), findsOneWidget);
          expect(
            _key(success ? 'preview-success-card' : 'preview-failure-card'),
            findsOneWidget,
          );
          await _tapKey(tester, 'preview-result-back');
          expect(find.byType(CheckoutPreviewResultScreen), findsNothing);
          // Back on the same confirmation step, nothing changed.
          expect(_key('checkout-pay'), findsOneWidget);
        },
      );
    }

    testWidgets('Arabic renders right to left with the Arabic banner', (
      tester,
    ) async {
      await _pump(tester, arabic: true);
      expect(tester.takeException(), isNull);
      expect(find.text(ar.checkoutMethodTitle), findsOneWidget);
      expect(find.text(ar.checkoutMethodCard), findsOneWidget);
      expect(find.text('Monthly Pro'), findsOneWidget);
      expect(
        Directionality.of(tester.element(_key('checkout-review'))),
        TextDirection.rtl,
      );
      await _tapKey(tester, 'checkout-review');
      await _tapKey(tester, 'checkout-pay');
      await _tapKey(tester, 'preview-dialog-failure');
      expect(find.text(ar.previewBanner), findsOneWidget);
      expect(
        ar.previewBanner,
        'معاينة فقط — لم يتم أي دفع ولم يتغير أي اشتراك',
      );
      expect(tester.takeException(), isNull);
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
