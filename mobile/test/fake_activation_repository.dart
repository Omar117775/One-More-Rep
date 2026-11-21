import 'package:mobile/core/api_exception.dart';
import 'package:mobile/data/contract/activation_progress_contract.dart';
import 'package:mobile/data/contract/plan_codes_contract.dart';
import 'package:mobile/features/activation/activation_repository.dart';

/// In-memory [ActivationRepository] for widget tests only.
class FakeActivationRepository implements ActivationRepository {
  FakeActivationRepository({ActivationInfo? status})
    : current = status ?? ActivationInfo.none;

  ActivationInfo current;
  ApiException? redeemError;
  ApiException? plansError;
  List<ActivationPlan> plansToReturn = [];
  ActivationRedeemResponse redeemResponse = const ActivationRedeemResponse(
    activation: ActivationInfo.active,
  );
  int redeemCalls = 0;
  int plansCalls = 0;
  String? lastCode;
  Object? lastPlanId;

  static ActivationInfo pending() => ActivationInfo(
    status: ActivationStatus.pending,
    pendingRequest: ActivationRequestInfo(
      id: 1,
      reference: 'AR-7K3F9Q',
      createdAt: DateTime.utc(2026, 11, 5, 10, 30),
    ),
  );

  @override
  Future<ActivationInfo> status() async => current;

  @override
  Future<List<ActivationPlan>> plans() async {
    plansCalls++;
    final error = plansError;
    if (error != null) throw error;
    return plansToReturn;
  }

  @override
  Future<ActivationRedeemResponse> redeem(String code, {Object? planId}) async {
    redeemCalls++;
    lastCode = code;
    lastPlanId = planId;
    final error = redeemError;
    if (error != null) throw error;
    return redeemResponse;
  }
}
