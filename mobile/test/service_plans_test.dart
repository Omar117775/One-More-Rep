import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:intl/date_symbol_data_local.dart';
import 'package:mobile/core/api_client.dart';
import 'package:mobile/core/api_exception.dart';
import 'package:mobile/core/formatters.dart';
import 'package:mobile/design/app_theme.dart';
import 'package:mobile/features/coach/coach_models.dart';
import 'package:mobile/features/coach/coach_repository.dart';
import 'package:mobile/features/checkout/checkout_models.dart';
import 'package:mobile/features/checkout/checkout_repository.dart';
import 'package:mobile/features/coach/coach_service_actions.dart';
import 'package:mobile/features/nutrition/nutrition.dart';
import 'package:mobile/features/nutrition/nutrition_ui.dart';
import 'package:mobile/features/subscriptions/api_subscription_repository.dart';
import 'package:mobile/features/subscriptions/redeem_code_card.dart';
import 'package:mobile/features/subscriptions/subscription.dart';
import 'package:mobile/features/subscriptions/subscriptions_view_model.dart';
import 'package:mobile/localization/app_strings.dart';

import 'fake_subscription_repository.dart';

http.Response _json(Object body, [int status = 200]) => http.Response(
  jsonEncode(body),
  status,
  headers: {'content-type': 'application/json'},
);

ApiClient _client(http.Response Function(http.Request) handler) => ApiClient(
  baseUrl: 'https://example.test/api/v1',
  client: MockClient((request) async => handler(request)),
);

Widget _host(Widget child) => MaterialApp(
  theme: buildAppTheme(),
  home: Scaffold(body: SingleChildScrollView(child: child)),
);

class _Coaches implements CoachRepository {
  @override
  Future<List<CoachRelationship>> relationships() async => [
    CoachRelationship.fromJson({
      'id': 31,
      'coach_id': 9,
      'status': 'active',
      'coach': {'id': 9, 'name': 'Sam Lee', 'display_name': 'Coach Sam'},
    }),
  ];

  @override
  Future<CoachInfo> coach(Object? id) async =>
      throw const ApiException.server(message: 'nf', statusCode: 404);

  @override
  Future<CoachWorkspace> workspace(Object? coachId) async =>
      throw const ApiException.server(message: 'nf', statusCode: 404);
}

Map<String, dynamic> _entitlement(String service, DateTime? endsAt) => {
  'id': 1,
  'service': service,
  'starts_at': '2026-01-01T00:00:00Z',
  'ends_at': endsAt?.toUtc().toIso8601String(),
  'is_active': true,
};

List<ServiceEntitlement> _held(Map<String, DateTime?> byService) =>
    ServiceEntitlement.parseList([
      for (final e in byService.entries) _entitlement(e.key, e.value),
    ]);

Map<String, dynamic> _totals(num kcal) => {
  'kcal': kcal,
  'protein_g': kcal / 10,
  'carbs_g': kcal / 10,
  'fat_g': kcal / 20,
  'item_count': 1,
};

Map<String, dynamic> _day(int? dow, num kcal) => {
  'id': dow ?? 0,
  'day_of_week': dow,
  'totals': _totals(kcal),
  'meals': <dynamic>[],
};

NutritionPlan _plan(List<Map<String, dynamic>> days, {bool tree = true}) {
  final sum = days.fold<num>(0, (s, d) => s + (d['totals']['kcal'] as num));
  return NutritionPlan.fromJson({
    'id': 1,
    'source': 'coach',
    'coach_id': 9,
    'title': 'Plan',
    'is_active': true,
    'totals': _totals(sum),
    if (tree) 'days': days,
  });
}

void main() {
  setUpAll(() async {
    await initializeDateFormatting('en', null);
    await initializeDateFormatting('ar', null);
  });

  group('service plan list', () {
    test('parses plans, relationship and coach from the server', () async {
      http.Request? captured;
      final repo = ApiSubscriptionRepository(
        _client((request) {
          captured = request;
          return _json({
            'data': [
              {
                'id': 21,
                'name': 'Workout monthly',
                'description': null,
                'service': 'workout',
                'duration_unit': 'month',
                'duration_value': 1,
                'price_minor': 150000,
                'currency': 'EGP',
              },
              {
                'id': 22,
                'name': 'Nutrition monthly',
                'service': 'nutrition',
                'duration_unit': 'month',
                'duration_value': 1,
                'price_minor': 90000,
                'currency': 'EGP',
              },
              // A platform plan (no service) is never a service plan.
              {
                'id': 23,
                'name': 'Platform',
                'service': null,
                'duration_unit': 'month',
                'duration_value': 1,
                'price_minor': 65000,
                'currency': 'EGP',
              },
            ],
            'meta': {
              'relationship_id': 31,
              'coach': {'id': 9, 'display_name': 'Coach Sam'},
            },
          });
        }),
      );
      final catalog = await repo.servicePlans(9);
      expect(captured!.url.path, '/api/v1/trainee/coaches/9/service-plans');
      expect(catalog.relationshipId, 31);
      expect(catalog.coachName, 'Coach Sam');
      expect(catalog.plans.map((p) => p.id), [21, 22]);
      expect(
        catalog.forService(CoachService.workout).single.price.minor,
        150000,
      );
      expect(catalog.forService(CoachService.nutrition).single.id, 22);
    });
  });

  group('service purchase payload', () {
    Future<Map<String, dynamic>> checkout(CheckoutTarget target) async {
      http.Request? captured;
      final repo = ApiCheckoutRepository(
        _client((request) {
          captured = request;
          return _json({
            'data': {
              'status': 'pending',
              'payment_id': 1,
              'checkout_url': 'https://pay.example/c/1',
            },
          }, 201);
        }),
      );
      final response = await repo.checkout(
        target,
        method: PaymentMethod.card,
        idempotencyKey: 'key-1',
      );
      expect(response, isA<CheckoutPending>());
      expect(captured!.url.path, '/api/v1/checkout');
      return jsonDecode(captured!.body) as Map<String, dynamic>;
    }

    test(
      'includes relationship_id, service and plan_id, never prices',
      () async {
        final body = await checkout(
          const CheckoutTarget(
            planId: 21,
            relationshipId: 31,
            service: CoachService.workout,
          ),
        );
        expect(body['relationship_id'], 31);
        expect(body['service'], 'workout');
        expect(body['plan_id'], 21);
        expect(body['idempotency_key'], 'key-1');
        expect(body.keys.any((k) => k.contains('minor')), isFalse);
      },
    );

    test('omits relationship_id for a platform purchase', () async {
      final body = await checkout(const CheckoutTarget(planId: 7));
      expect(body.containsKey('relationship_id'), isFalse);
      expect(body.containsKey('service'), isFalse);
    });

    test('receipt parses service and coach when present', () {
      final receipt = Receipt.fromJson({
        'id': 2,
        'number': 'R-1',
        'currency': 'EGP',
        'total_minor': 150000,
        'service': 'nutrition',
        'coach': {'id': 9, 'display_name': 'Coach Sam'},
      });
      expect(receipt.service, CoachService.nutrition);
      expect(receipt.coachName, 'Coach Sam');
    });
  });

  group('redeem response types', () {
    test('platform code parses as a subscription', () {
      final result = RedeemResult.fromJson({
        'data': {
          'id': 5,
          'plan_name': 'Monthly',
          'status': 'active',
          'ends_at': '2026-12-01T00:00:00+00:00',
        },
      });
      expect(result, isA<PlatformRedeemResult>());
      expect((result as PlatformRedeemResult).subscription.id, 5);
    });

    test('service code parses as a service entitlement', () {
      final result = RedeemResult.fromJson({
        'data': {
          'id': 8,
          'relationship_id': 31,
          'service': 'workout',
          'ends_at': '2026-12-01T00:00:00+00:00',
          'is_active': true,
        },
      });
      expect(result, isA<ServiceRedeemResult>());
      final service = result as ServiceRedeemResult;
      expect(service.entitlement.service, CoachService.workout);
      expect(service.relationshipId, 31);
    });

    test('platform redeem refreshes the status, no coach refresh', () async {
      var coachRefreshes = 0;
      final repo = FakeSubscriptionRepository()
        ..overviewAfterRedeem = sampleOverview(
          hasAccess: true,
          currentStatus: 'active',
        );
      final vm = SubscriptionsViewModel(
        repository: repo,
        coaches: _Coaches(),
        onCoachDataChanged: () => coachRefreshes++,
      );
      await vm.load();
      expect(vm.overview!.hasAccess, isFalse);
      expect(await vm.redeem('CODE'), RedeemOutcome.success);
      expect(vm.overview!.hasAccess, isTrue);
      expect(vm.lastRedeem, isA<PlatformRedeemResult>());
      expect(coachRefreshes, 0);
    });

    testWidgets('service redeem refreshes coaches and names the coach', (
      tester,
    ) async {
      var coachRefreshes = 0;
      final repo = FakeSubscriptionRepository()
        ..serviceRedeemResult = RedeemResult.fromJson({
          'data': {
            'id': 8,
            'relationship_id': 31,
            'service': 'workout',
            'ends_at': '2026-12-01T12:00:00+00:00',
            'is_active': true,
          },
        });
      final vm = SubscriptionsViewModel(
        repository: repo,
        coaches: _Coaches(),
        onCoachDataChanged: () => coachRefreshes++,
      );
      await vm.load();
      await tester.pumpWidget(_host(RedeemCodeCard(viewModel: vm)));
      await tester.enterText(find.byType(TextFormField), 'SERVICE-CODE');
      await tester.tap(find.text('Redeem code'));
      await tester.pumpAndSettle();

      final endsAt = DateTime.parse('2026-12-01T12:00:00+00:00').toLocal();
      expect(coachRefreshes, 1);
      expect(
        find.text(
          'Workout coaching with Coach Sam active until '
          '${formatDate(endsAt, locale: 'en')}',
        ),
        findsOneWidget,
      );
      expect(
        find.text('Code redeemed. Your subscription is updated.'),
        findsNothing,
      );
    });

    test('generic 422 and 429 handling is unchanged', () async {
      final repo = FakeSubscriptionRepository()
        ..redeemError = const ApiException.server(
          message: 'invalid',
          statusCode: 422,
        );
      final vm = SubscriptionsViewModel(repository: repo);
      expect(await vm.redeem('X'), RedeemOutcome.invalid);
      repo.redeemError = const ApiException.server(
        message: 'slow down',
        statusCode: 429,
      );
      expect(await vm.redeem('X'), RedeemOutcome.throttled);
    });
  });

  group('workspace service actions', () {
    final now = DateTime.utc(2026, 11, 3);
    final far = now.add(const Duration(days: 60));
    final soon = now.add(const Duration(days: 3));

    List<CoachService> visible(Map<String, DateTime?> held) =>
        purchasableServices(_held(held), now: now);

    test('both offered when none is held', () {
      expect(visible({}), [CoachService.workout, CoachService.nutrition]);
    });

    test('only the missing service is offered', () {
      expect(visible({'workout': far}), [CoachService.nutrition]);
      expect(visible({'nutrition': far}), [CoachService.workout]);
    });

    test('nothing is offered when both are held for a long time', () {
      expect(visible({'workout': far, 'nutrition': null}), isEmpty);
    });

    test('an expiring service is offered again', () {
      expect(visible({'workout': soon, 'nutrition': far}), [
        CoachService.workout,
      ]);
    });

    test('a revoked or inactive entitlement does not count as held', () {
      final services = ServiceEntitlement.parseList([
        _entitlement('workout', far)..['is_active'] = false,
      ]);
      expect(
        purchasableServices(services, now: now),
        contains(CoachService.workout),
      );
    });

    testWidgets('renders one labelled button per offered service', (
      tester,
    ) async {
      CoachService? tapped;
      await tester.pumpWidget(
        _host(
          CoachServiceActions(
            services: _held({'nutrition': far}),
            now: now,
            onGet: (s) => tapped = s,
          ),
        ),
      );
      expect(find.text('Get Workout coaching'), findsOneWidget);
      expect(find.text('Get Nutrition coaching'), findsNothing);
      await tester.tap(find.text('Get Workout coaching'));
      expect(tapped, CoachService.workout);
    });
  });

  group('nutrition per-day figure', () {
    test('an every-day plan uses the day total', () {
      final figure = _plan([_day(null, 2000)]).dailyFigure;
      expect(figure.kind, DailyFigureKind.perDay);
      expect(figure.totals.kcal, 2000);
    });

    test('a specific-days plan averages the planned days', () {
      final figure = _plan([_day(1, 2000), _day(3, 2400)]).dailyFigure;
      expect(figure.kind, DailyFigureKind.averagePerDay);
      expect(figure.totals.kcal, 2200);
      expect(figure.totals.proteinG, 220);
    });

    test('without the detail only the plan total is known', () {
      final figure = _plan([
        _day(1, 2000),
        _day(3, 2400),
      ], tree: false).dailyFigure;
      expect(figure.kind, DailyFigureKind.planTotal);
      expect(figure.totals.kcal, 4400);
    });

    testWidgets('a weekly sum is never labelled per day', (tester) async {
      final weekly = _plan([_day(1, 2000), _day(3, 2400)], tree: false);
      await tester.pumpWidget(
        _host(NutritionPlanCard(plan: weekly, onTap: () {})),
      );
      expect(find.text('Plan total'), findsOneWidget);
      expect(find.text('Per day'), findsNothing);
      expect(find.text('Avg / day'), findsNothing);
    });

    testWidgets('card labels the average and the every-day figure', (
      tester,
    ) async {
      await tester.pumpWidget(
        _host(
          NutritionPlanCard(
            plan: _plan([_day(1, 2000), _day(3, 2400)]),
            onTap: () {},
          ),
        ),
      );
      expect(find.text('Avg / day'), findsOneWidget);
      // The kcal figure is the ring's center numeral with the unit beneath.
      String center(double kcal) =>
          formatDecimal(kcal, locale: 'en', maxDigits: 0);
      expect(find.text(center(2200)), findsOneWidget);
      expect(find.text(AppStrings.english.unitKcal), findsOneWidget);
      expect(find.text(center(4400)), findsNothing);

      await tester.pumpWidget(
        _host(NutritionPlanCard(plan: _plan([_day(null, 2000)]), onTap: () {})),
      );
      expect(find.text('Per day'), findsOneWidget);
    });
  });
}
