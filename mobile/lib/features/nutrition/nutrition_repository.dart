import '../../core/api_client.dart';
import '../../data/repositories/pagination_helper.dart';
import 'nutrition.dart';
import 'nutrition_draft.dart';

/// Trainee nutrition data. Reads cover the trainee's own plans and the plans
/// coaches wrote for them (including history after a coach service lapses).
/// Only own (`source = trainee`) plans are writable; the backend enforces it.
abstract class NutritionRepository {
  /// `GET /trainee/nutrition-plans` (all pages, active first).
  Future<List<NutritionPlan>> plans();

  /// `GET /trainee/nutrition-plans/{id}` with the days/meals/items tree.
  Future<NutritionPlan> plan(Object? id);

  /// `POST /trainee/nutrition-plans`.
  Future<NutritionPlan> create(NutritionPlanDraft draft);

  /// `PATCH /trainee/nutrition-plans/{id}` (the `days` tree is replaced).
  Future<NutritionPlan> update(Object? id, NutritionPlanDraft draft);

  /// `DELETE /trainee/nutrition-plans/{id}` (soft delete, 204).
  Future<void> delete(Object? id);
}

class ApiNutritionRepository implements NutritionRepository {
  ApiNutritionRepository(this._client);

  final ApiClient _client;

  @override
  Future<List<NutritionPlan>> plans() async => NutritionPlan.parseList(
    await fetchAllPageEntries(_client, '/trainee/nutrition-plans'),
  );

  @override
  Future<NutritionPlan> plan(Object? id) async =>
      NutritionPlan.fromJson(await _client.get('/trainee/nutrition-plans/$id'));

  @override
  Future<NutritionPlan> create(NutritionPlanDraft draft) async =>
      NutritionPlan.fromJson(
        await _client.post('/trainee/nutrition-plans', body: draft.toJson()),
      );

  @override
  Future<NutritionPlan> update(Object? id, NutritionPlanDraft draft) async =>
      NutritionPlan.fromJson(
        await _client.patch(
          '/trainee/nutrition-plans/$id',
          body: draft.toJson(),
        ),
      );

  @override
  Future<void> delete(Object? id) async {
    await _client.delete('/trainee/nutrition-plans/$id');
  }
}
