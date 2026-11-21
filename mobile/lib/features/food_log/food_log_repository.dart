import '../../core/api_client.dart';
import '../../core/parsing.dart';
import 'food_log_models.dart';

/// Slow AI endpoint budget (the model call runs server-side).
const foodParseTimeout = Duration(seconds: 60);

/// Trainee food log, food search and the AI describe flow. Every nutrient
/// value shown after a save comes from the backend response.
abstract class FoodLogRepository {
  /// `GET /foods?q=` (q is at least 2 characters).
  Future<List<Food>> searchFoods(String query, {String locale = 'en'});

  /// `GET /trainee/food-log?date=`.
  Future<FoodLogDay> day(DateTime date);

  /// `GET /trainee/food-log/summary?date=`.
  Future<FoodSummary> summary(DateTime date);

  /// `POST /trainee/food-log` (201 created, 200 replay of [clientEntryId]).
  Future<FoodLogEntry> add({
    required Object? foodId,
    required FoodMeal meal,
    required FoodAmount amount,
    required String clientEntryId,
    DateTime? date,
  });

  /// `PATCH /trainee/food-log/{id}`.
  Future<FoodLogEntry> update(
    Object? id, {
    FoodMeal? meal,
    DateTime? date,
    FoodAmount? amount,
  });

  /// `DELETE /trainee/food-log/{id}` (204).
  Future<void> delete(Object? id);

  /// `POST /trainee/food-log/parse`. Saves nothing.
  Future<FoodParse> parse(String text, {FoodMeal? meal, DateTime? date});

  /// `POST /trainee/food-log/confirm` with `parse_id` in the body. The only AI save.
  Future<FoodLogDay> confirm(
    Object? parseId, {
    required List<ConfirmLine> items,
    FoodMeal? meal,
    DateTime? date,
  });
}

class ApiFoodLogRepository implements FoodLogRepository {
  ApiFoodLogRepository(this._client);

  final ApiClient _client;

  @override
  Future<List<Food>> searchFoods(String query, {String locale = 'en'}) async =>
      Food.parseList(
        await _client.get(
          '/foods',
          query: {'q': query, 'locale': locale, 'per_page': '20'},
        ),
      );

  @override
  Future<FoodLogDay> day(DateTime date) async => FoodLogDay.fromJson(
    await _client.get(
      '/trainee/food-log',
      query: {'date': formatDateYdm(date)!},
    ),
  );

  @override
  Future<FoodSummary> summary(DateTime date) async => FoodSummary.fromJson(
    await _client.get(
      '/trainee/food-log/summary',
      query: {'date': formatDateYdm(date)!},
    ),
  );

  @override
  Future<FoodLogEntry> add({
    required Object? foodId,
    required FoodMeal meal,
    required FoodAmount amount,
    required String clientEntryId,
    DateTime? date,
  }) async {
    final result = await _client.postWithStatus(
      '/trainee/food-log',
      body: {
        'food_id': foodId,
        'meal': meal.name,
        ...amount.toJson(),
        if (date != null) 'date': formatDateYdm(date),
        'client_entry_id': clientEntryId,
      },
    );
    return _entry(result.body);
  }

  @override
  Future<FoodLogEntry> update(
    Object? id, {
    FoodMeal? meal,
    DateTime? date,
    FoodAmount? amount,
  }) async => _entry(
    await _client.patch(
      '/trainee/food-log/$id',
      body: {
        if (meal != null) 'meal': meal.name,
        if (date != null) 'date': formatDateYdm(date),
        if (amount != null) ...amount.toJson(),
      },
    ),
  );

  @override
  Future<void> delete(Object? id) async {
    await _client.delete('/trainee/food-log/$id');
  }

  @override
  Future<FoodParse> parse(
    String text, {
    FoodMeal? meal,
    DateTime? date,
  }) async => FoodParse.fromJson(
    await _client.post(
      '/trainee/food-log/parse',
      body: {
        'text': text,
        if (meal != null) 'meal': meal.name,
        if (date != null) 'date': formatDateYdm(date),
      },
      timeout: foodParseTimeout,
    ),
  );

  @override
  Future<FoodLogDay> confirm(
    Object? parseId, {
    required List<ConfirmLine> items,
    FoodMeal? meal,
    DateTime? date,
  }) async => FoodLogDay.fromJson(
    await _client.post(
      '/trainee/food-log/confirm',
      body: {
        'parse_id': parseId,
        'items': [for (final i in items) i.toJson()],
        if (meal != null) 'meal': meal.name,
        if (date != null) 'date': formatDateYdm(date),
      },
    ),
  );

  FoodLogEntry _entry(dynamic body) => FoodLogEntry.fromJson(
    body is Map && body['data'] != null ? body['data'] : body,
  );
}
