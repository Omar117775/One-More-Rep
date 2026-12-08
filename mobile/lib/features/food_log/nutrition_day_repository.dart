import '../../core/api_client.dart';
import '../../core/parsing.dart';
import 'nutrition_day_models.dart';

/// Meal checklist and water of the trainee day. Totals, remaining amounts and
/// the water goal always come from the backend.
abstract class NutritionDayRepository {
  /// `GET /trainee/nutrition/day?date=`.
  Future<NutritionDay> day(DateTime date);

  /// `PUT /trainee/nutrition/meals/{meal}/status` (eaten logs the planned
  /// foods on the server).
  Future<void> setMealStatus(
    int mealId, {
    required DateTime date,
    required MealStatus status,
    required String clientEntryId,
  });

  /// `DELETE /trainee/nutrition/meals/{meal}/status?date=` (204).
  Future<void> undoMealStatus(int mealId, {required DateTime date});

  /// `POST /trainee/water`.
  Future<WaterEntry> addWater(
    int amountMl, {
    required DateTime date,
    required String clientEntryId,
  });

  /// `DELETE /trainee/water/{id}` (204).
  Future<void> deleteWater(Object? id);

  /// `PATCH /trainee/water/goal`; returns the stored goal.
  Future<int> setWaterGoal(int goalMl);
}

class ApiNutritionDayRepository implements NutritionDayRepository {
  ApiNutritionDayRepository(this._client);

  final ApiClient _client;

  @override
  Future<NutritionDay> day(DateTime date) async => NutritionDay.fromJson(
    await _client.get(
      '/trainee/nutrition/day',
      query: {'date': formatDateYdm(date)!},
    ),
  );

  @override
  Future<void> setMealStatus(
    int mealId, {
    required DateTime date,
    required MealStatus status,
    required String clientEntryId,
  }) async {
    await _client.put(
      '/trainee/nutrition/meals/$mealId/status',
      body: {
        'date': formatDateYdm(date),
        'status': status.name,
        'client_entry_id': clientEntryId,
      },
    );
  }

  @override
  Future<void> undoMealStatus(int mealId, {required DateTime date}) async {
    await _client.delete(
      '/trainee/nutrition/meals/$mealId/status',
      query: {'date': formatDateYdm(date)!},
    );
  }

  @override
  Future<WaterEntry> addWater(
    int amountMl, {
    required DateTime date,
    required String clientEntryId,
  }) async => WaterEntry.fromJson(
    (await _client.postWithStatus(
      '/trainee/water',
      body: {
        'amount_ml': amountMl,
        'date': formatDateYdm(date),
        'client_entry_id': clientEntryId,
      },
    )).body,
  );

  @override
  Future<void> deleteWater(Object? id) async {
    await _client.delete('/trainee/water/$id');
  }

  @override
  Future<int> setWaterGoal(int goalMl) async {
    final body = await _client.patch(
      '/trainee/water/goal',
      body: {'goal_ml': goalMl},
    );
    final data = body is Map && body['data'] is Map ? body['data'] : body;
    return parseInt(data is Map ? data['goal_ml'] : null) ?? goalMl;
  }
}
