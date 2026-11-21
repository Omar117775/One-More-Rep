import '../../core/api_client.dart';
import '../../data/contract/activation_progress_contract.dart';
import '../../data/contract/plan_codes_contract.dart';

/// Activation endpoints open to an unactivated trainee.
abstract class ActivationRepository {
  /// GET /activation.
  Future<ActivationInfo> status();

  /// GET /activation/plans: active plans, available before activation.
  Future<List<ActivationPlan>> plans();

  /// POST /activation-codes/redeem. [planId] is the plan the user chose; the
  /// server rejects a mismatch. Throws `ApiException`: 422 generic
  /// invalid/expired or `code_plan_mismatch`, 429 lockout, 403 unverified
  /// email.
  Future<ActivationRedeemResponse> redeem(String code, {Object? planId});
}

class ApiActivationRepository implements ActivationRepository {
  ApiActivationRepository(this._client);

  final ApiClient _client;

  @override
  Future<ActivationInfo> status() async =>
      parseActivationResponse(await _client.get('/activation'));

  @override
  Future<List<ActivationPlan>> plans() async =>
      parseActivationPlans(await _client.get('/activation/plans'));

  @override
  Future<ActivationRedeemResponse> redeem(String code, {Object? planId}) async {
    final body = await _client.post(
      '/activation-codes/redeem',
      body: {'code': normalizeActivationCodeInput(code), 'plan_id': ?planId},
    );
    return parseRedeemResponse(body);
  }
}
