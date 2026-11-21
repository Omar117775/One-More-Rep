import 'package:flutter/foundation.dart';

import '../../core/api_exception.dart';
import '../coach/coach_repository.dart';
import 'subscription.dart';
import 'subscription_repository.dart';

enum SubscriptionsStatus { loading, error, ready }

/// Outcome of an activation-code redemption. Failures are intentionally
/// coarse: the backend answers every invalid/expired/used code with the same
/// generic 422 so codes cannot be probed.
enum RedeemOutcome { success, invalid, throttled, network, failed }

/// Loads and mutates subscription state. Nothing here decides prices,
/// entitlement or code validity: the backend owns all of it, and the screen
/// simply re-fetches the status after each mutation.
class SubscriptionsViewModel extends ChangeNotifier {
  SubscriptionsViewModel({
    required this._repository,
    this.coaches,
    this.onCoachDataChanged,
  });

  final SubscriptionRepository _repository;

  /// Used only to name the coach after a service code is redeemed.
  final CoachRepository? coaches;

  /// Called after a service code is redeemed so My coaches and the coach
  /// workspaces re-fetch their (server-owned) entitlements.
  final VoidCallback? onCoachDataChanged;

  /// Result of the last successful redeem and, for a service code, the
  /// coach's name when it could be resolved.
  RedeemResult? lastRedeem;
  String? lastRedeemCoachName;

  SubscriptionsStatus status = SubscriptionsStatus.loading;
  String? errorMessage;

  SubscriptionOverview? overview;
  List<PaymentRecord> payments = const [];
  List<Receipt> receipts = const [];
  List<AvailableDiscount> discounts = const [];

  bool _busy = false;
  bool get busy => _busy;

  List<SubscriptionPlan> get plans => overview?.availablePlans ?? const [];

  Future<void> load() async {
    final keepReady = status == SubscriptionsStatus.ready;
    if (!keepReady) {
      status = SubscriptionsStatus.loading;
      notifyListeners();
    }
    try {
      final results = await Future.wait<Object>([
        _repository.overview(),
        _repository.payments(),
        _repository.receipts(),
        _loadDiscounts(),
      ]);
      overview = results[0] as SubscriptionOverview;
      payments = results[1] as List<PaymentRecord>;
      receipts = results[2] as List<Receipt>;
      discounts = results[3] as List<AvailableDiscount>;
      errorMessage = null;
      status = SubscriptionsStatus.ready;
    } on ApiException catch (error) {
      errorMessage = error.message;
      if (!keepReady) status = SubscriptionsStatus.error;
    } catch (_) {
      errorMessage = null;
      if (!keepReady) status = SubscriptionsStatus.error;
    }
    notifyListeners();
  }

  /// Discounts only enrich the payment form; failing to load them must not
  /// block the whole screen.
  Future<List<AvailableDiscount>> _loadDiscounts() async {
    try {
      return await _repository.discounts();
    } on ApiException {
      return const [];
    }
  }

  Future<RedeemOutcome> redeem(String code) async {
    if (_busy) return RedeemOutcome.failed;
    _busy = true;
    notifyListeners();
    try {
      final result = await _repository.redeemCode(code);
      lastRedeem = result;
      lastRedeemCoachName = null;
      if (result is ServiceRedeemResult) {
        lastRedeemCoachName = await _coachNameFor(result.relationshipId);
        onCoachDataChanged?.call();
      }
      _busy = false;
      await load();
      return RedeemOutcome.success;
    } on ApiException catch (error) {
      _busy = false;
      notifyListeners();
      if (error.isNetwork) return RedeemOutcome.network;
      if (error.isRateLimited) return RedeemOutcome.throttled;
      if (error.isValidation) return RedeemOutcome.invalid;
      return RedeemOutcome.failed;
    } catch (_) {
      _busy = false;
      notifyListeners();
      return RedeemOutcome.failed;
    }
  }

  Future<String?> _coachNameFor(Object? relationshipId) async {
    final repository = coaches;
    if (repository == null) return null;
    try {
      for (final relationship in await repository.relationships()) {
        if ('${relationship.id}' == '$relationshipId') {
          final label = relationship.label;
          return label.isEmpty ? null : label;
        }
      }
    } catch (_) {
      // The name only enriches the confirmation.
    }
    return null;
  }

  /// One payment with its refunds.
  Future<PaymentRecord> payment(int id) => _repository.payment(id);

  /// Service plans for one coach (server prices, minor units).
  Future<ServicePlanCatalog> servicePlans(Object? coachId) =>
      _repository.servicePlans(coachId);
}
