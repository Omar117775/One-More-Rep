import '../../../core/api_client.dart';
import 'food_picker_models.dart';

/// Catalogue search used by the nutrition plan builder.
abstract class FoodPickerRepository {
  /// `GET /foods/picker`. A null/short [query] returns recents and popular
  /// foods (the backend decides).
  Future<PickerPage> search({
    String? query,
    required String locale,
    int page = 1,
    int perPage = 15,
  });
}

class ApiFoodPickerRepository implements FoodPickerRepository {
  ApiFoodPickerRepository(this._client);

  final ApiClient _client;

  @override
  Future<PickerPage> search({
    String? query,
    required String locale,
    int page = 1,
    int perPage = 15,
  }) async => PickerPage.fromJson(
    await _client.get(
      '/foods/picker',
      query: {
        if (query != null && query.isNotEmpty) 'q': query,
        'locale': locale,
        'per_page': '$perPage',
        'page': '$page',
      },
    ),
  );
}
