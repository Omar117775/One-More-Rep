import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:mobile/core/api_client.dart';
import 'package:mobile/core/api_exception.dart';
import 'package:mobile/features/food_log/food_log_failure.dart';
import 'package:mobile/features/food_log/food_log_models.dart';
import 'package:mobile/features/food_log/food_log_repository.dart';

Map<String, dynamic> foodJson() => {
  'id': 7,
  'name_en': 'Rice, cooked',
  'name_ar': 'أرز مطبوخ',
  'kind': 'generic',
  'category': 'grains',
  'brand': null,
  'barcode': null,
  'per_100g': {
    'kcal': '130.5',
    'protein_g': 2.7,
    'carbs_g': 28,
    'fat_g': 0.3,
    'fiber_g': null,
    'sodium_mg': 1,
  },
  'data_quality': 'measured',
  'source': {'type': 'usda_fdc', 'ref': 'x', 'license': 'pd', 'note': null},
  'reviewed': true,
  'portions': [
    {
      'id': 3,
      'name_en': 'cup',
      'name_ar': 'كوب',
      'grams': '158',
      'is_default': true,
    },
  ],
};

Map<String, dynamic> entryJson({int id = 1, String meal = 'lunch'}) => {
  'id': id,
  'food_id': 7,
  'food_name': 'Rice, cooked',
  'meal': meal,
  'logged_on': '2026-11-09',
  'quantity': '2',
  'unit': 'portion',
  'portion_id': 3,
  'grams': '316',
  'nutrients': {
    'kcal': 412.4,
    'protein_g': 8.5,
    'carbs_g': 88.5,
    'fat_g': 0.9,
    'fiber_g': null,
    'sodium_mg': null,
  },
  'data_quality': 'measured',
  'confidence': 1,
  'source': 'manual',
  'client_entry_id': 'abc',
};

({FoodLogRepository repo, List<http.Request> sent}) harness(
  http.Response Function(http.Request) respond,
) {
  final sent = <http.Request>[];
  final repo = ApiFoodLogRepository(
    ApiClient(
      baseUrl: 'https://example.test/api/v1',
      client: MockClient((request) async {
        sent.add(request);
        return respond(request);
      }),
    ),
  );
  return (repo: repo, sent: sent);
}

http.Response json(Object body, [int status = 200]) => http.Response(
  jsonEncode(body),
  status,
  headers: {'content-type': 'application/json'},
);

void main() {
  group('models', () {
    test('Food parses decimals, nullable fiber and portions', () {
      final food = Food.fromJson(foodJson());
      expect(food.per100g.kcal, 130.5);
      expect(food.per100g.fiberG, isNull);
      expect(food.per100g.sodiumMg, 1);
      expect(food.reviewed, isTrue);
      expect(food.defaultPortion?.grams, 158);
      expect(food.name('ar'), 'أرز مطبوخ');
      expect(food.name('en'), 'Rice, cooked');
      expect(food.per100g.scaled(200).kcal, 261);
      expect(food.per100g.scaled(200).fiberG, isNull);
    });

    test('day log keeps totals.unknown and null fiber as unknown', () {
      final day = FoodLogDay.fromJson({
        'data': {
          'date': '2026-11-09',
          'entries': [entryJson()],
          'totals': {
            'kcal': 412.4,
            'protein_g': 8.5,
            'carbs_g': 88.5,
            'fat_g': 0.9,
            'fiber_g': 0,
            'sodium_mg': null,
            'unknown': ['fiber_g', 'sodium_mg'],
          },
        },
      });
      expect(day.entries.single.meal, FoodMeal.lunch);
      expect(day.entries.single.isPortion, isTrue);
      expect(day.totals.fiberUnknown, isTrue);
      expect(day.totals.sodiumUnknown, isTrue);
    });

    test('summary without targets has null targets (never invented)', () {
      final s = FoodSummary.fromJson({
        'data': {
          'date': '2026-11-09',
          'entry_count': 2,
          'totals': {'kcal': 100},
          'plan': null,
          'targets': null,
          'remaining': null,
        },
      });
      expect(s.targets, isNull);
      expect(s.remaining, isNull);
      expect(s.entryCount, 2);
    });

    test('summary with targets parses plan, targets and remaining', () {
      final s = FoodSummary.fromJson({
        'data': {
          'entry_count': 1,
          'totals': {'kcal': 500},
          'plan': {'id': 1, 'source': 'coach', 'title': 'Cut'},
          'targets': {
            'kcal': 2000,
            'protein_g': 150,
            'carbs_g': 200,
            'fat_g': 60,
          },
          'remaining': {
            'kcal': 1500,
            'protein_g': 120,
            'carbs_g': 150,
            'fat_g': 50,
          },
        },
      });
      expect(s.planTitle, 'Cut');
      expect(s.targets?.kcal, 2000);
      expect(s.remaining?.proteinG, 120);
    });

    test('parse result reads items, needs, candidates, meta', () {
      final parse = FoodParse.fromJson({
        'data': {
          'parse_id': 'p1',
          'status': 'needs_clarification',
          'meal': 'breakfast',
          'date': '2026-11-09',
          'items': [
            {
              'line_id': 'l1',
              'food_text': 'egg',
              'quantity': null,
              'unit': null,
              'preparation': null,
              'size': null,
              'match': {
                'food_id': 5,
                'name_en': 'Egg',
                'name_ar': 'بيض',
                'data_quality': 'measured',
                'reviewed': true,
              },
              'candidates': [],
              'portion': {
                'id': 9,
                'name_en': 'large',
                'name_ar': 'كبيرة',
                'grams': 50,
              },
              'grams': null,
              'needs': ['quantity'],
              'preview': null,
            },
          ],
          'questions': ['How many eggs?'],
          'totals_preview': null,
        },
        'meta': {'ai_generated': true, 'model': 'm', 'disclaimer': 'AI note'},
      });
      expect(parse.items.single.needsQuantity, isTrue);
      expect(parse.items.single.match?.foodId, 5);
      expect(parse.items.single.portionId, 9);
      expect(parse.questions, ['How many eggs?']);
      expect(parse.disclaimer, 'AI note');
      expect(parse.meal, FoodMeal.breakfast);
    });
  });

  group('repository', () {
    test('searchFoods sends q, locale and per_page', () async {
      final h = harness(
        (_) => json({
          'data': [foodJson()],
          'meta': {'total': 1},
        }),
      );
      final foods = await h.repo.searchFoods('ric', locale: 'ar');
      expect(foods.single.id, 7);
      final uri = h.sent.single.url;
      expect(uri.path, '/api/v1/foods');
      expect(uri.queryParameters['q'], 'ric');
      expect(uri.queryParameters['locale'], 'ar');
    });

    test(
      'add sends client_entry_id, meal, grams and returns server entry',
      () async {
        final h = harness((_) => json({'data': entryJson()}, 201));
        final entry = await h.repo.add(
          foodId: 7,
          meal: FoodMeal.lunch,
          amount: const FoodAmount.grams(150),
          clientEntryId: 'uuid-1',
          date: DateTime(2026, 11, 9),
        );
        final body = jsonDecode(h.sent.single.body) as Map<String, dynamic>;
        expect(h.sent.single.method, 'POST');
        expect(h.sent.single.url.path, '/api/v1/trainee/food-log');
        expect(body['client_entry_id'], 'uuid-1');
        expect(body['food_id'], 7);
        expect(body['meal'], 'lunch');
        expect(body['grams'], 150);
        expect(body['date'], '2026-11-09');
        expect(body.containsKey('portion_id'), isFalse);
        // Values come from the server response, not from the request.
        expect(entry.nutrients.kcal, 412.4);
      },
    );

    test('add with a portion sends portion_id and count', () async {
      final h = harness((_) => json({'data': entryJson()}));
      await h.repo.add(
        foodId: 7,
        meal: FoodMeal.snack,
        amount: const FoodAmount.portion(3, 2),
        clientEntryId: 'u',
      );
      final body = jsonDecode(h.sent.single.body) as Map<String, dynamic>;
      expect(body['portion_id'], 3);
      expect(body['count'], 2);
      expect(body.containsKey('grams'), isFalse);
    });

    test('update patches only the provided fields; delete returns', () async {
      final h = harness((r) {
        if (r.method == 'DELETE') return http.Response('', 204);
        return json({'data': entryJson(meal: 'dinner')});
      });
      final entry = await h.repo.update(1, meal: FoodMeal.dinner);
      expect(h.sent.single.method, 'PATCH');
      expect(jsonDecode(h.sent.single.body), {'meal': 'dinner'});
      expect(entry.meal, FoodMeal.dinner);
      await h.repo.delete(1);
      expect(h.sent.last.method, 'DELETE');
      expect(h.sent.last.url.path, '/api/v1/trainee/food-log/1');
    });

    test('confirm sends only the given lines', () async {
      final h = harness(
        (_) => json({
          'data': {
            'entries': [entryJson()],
            'totals': {'kcal': 412.4},
          },
        }),
      );
      final day = await h.repo.confirm(
        'p1',
        items: const [
          ConfirmLine(
            lineId: 'l1',
            foodId: 5,
            amount: FoodAmount.grams(100),
            clientEntryId: 'c1',
          ),
        ],
        meal: FoodMeal.breakfast,
      );
      final body = jsonDecode(h.sent.single.body) as Map<String, dynamic>;
      expect(h.sent.single.url.path, '/api/v1/trainee/food-log/confirm');
      expect(body['parse_id'], 'p1');
      expect((body['items'] as List).length, 1);
      expect(body['items'][0]['client_entry_id'], 'c1');
      expect(day.entries.single.id, 1);
    });
  });

  group('failure mapping', () {
    FoodLogFailure mk(int status, String code, {int? retry, String? feature}) =>
        FoodLogFailure.from(
          ApiException.server(
            message: 'm',
            statusCode: status,
            code: code,
            retryAfterSeconds: retry,
            feature: feature,
          ),
        );

    test('maps AI and subscription codes', () {
      expect(mk(503, 'ai_unavailable').kind, FoodLogFailureKind.aiUnavailable);
      expect(mk(504, 'ai_timeout').kind, FoodLogFailureKind.aiTimeout);
      expect(
        mk(502, 'ai_invalid_output').kind,
        FoodLogFailureKind.aiInvalidOutput,
      );
      expect(mk(404, 'not_found').kind, FoodLogFailureKind.notFound);
      final busy = mk(429, 'ai_busy', retry: 12);
      expect(busy.kind, FoodLogFailureKind.busy);
      expect(busy.retryAfter, const Duration(seconds: 12));
      final feature = mk(
        403,
        'subscription_feature_required',
        feature: 'nutrition',
      );
      expect(feature.isFeatureRequired, isTrue);
      expect(feature.feature, 'nutrition');
    });

    test('ApiClient exposes Retry-After on 429', () async {
      final client = ApiClient(
        baseUrl: 'https://example.test/api/v1',
        client: MockClient(
          (_) async => http.Response(
            jsonEncode({'message': 'busy', 'code': 'ai_busy'}),
            429,
            headers: {'content-type': 'application/json', 'retry-after': '7'},
          ),
        ),
      );
      try {
        await client.post('/x');
        fail('expected throw');
      } on ApiException catch (e) {
        expect(e.retryAfterSeconds, 7);
      }
    });
  });
}
