import '../../core/api_client.dart';
import '../../core/parsing.dart';
import '../../data/repositories/pagination_helper.dart';
import 'personal_record.dart';

/// `GET /trainee/personal-records` (read-only; records are computed by the
/// backend from logged sessions).
abstract class PersonalRecordsRepository {
  Future<List<PersonalRecord>> records();
}

class ApiPersonalRecordsRepository implements PersonalRecordsRepository {
  ApiPersonalRecordsRepository(this._client);

  final ApiClient _client;

  @override
  Future<List<PersonalRecord>> records() async => mapList(
    await fetchAllPageEntries(_client, '/trainee/personal-records'),
    PersonalRecord.fromJson,
  );
}
