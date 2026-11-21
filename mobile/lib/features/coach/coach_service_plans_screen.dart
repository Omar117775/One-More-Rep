import 'package:flutter/material.dart';

import '../../components/common.dart';
import '../../components/states.dart';
import '../../core/api_exception.dart';
import '../../core/app_scope.dart';
import '../../design/tokens.dart';
import '../../localization/app_strings.dart';
import '../checkout/checkout_models.dart';
import '../checkout/checkout_panel.dart';
import '../checkout/checkout_repository.dart';
import '../subscriptions/subscription.dart';
import '../subscriptions/subscription_labels.dart';
import '../subscriptions/subscription_repository.dart';
import '../subscriptions/subscriptions_screen.dart';
import '../subscriptions/subscriptions_view_model.dart';
import 'coach_models.dart';
import 'coach_repository.dart';
import '../../design/app_icons.dart';

/// The service plans one coach's [service] can be bought with. Plans and
/// prices come from the server; choosing one opens the reference-only
/// payment form with the plan and relationship pre-selected.
class CoachServicePlansScreen extends StatefulWidget {
  const CoachServicePlansScreen({
    required this.coachId,
    required this.coachName,
    required this.service,
    this.repository,
    this.coaches,
    this.checkout,
    super.key,
  });

  final Object? coachId;
  final String coachName;
  final CoachService service;

  /// Injection points for tests; default to the controller's repositories.
  final SubscriptionRepository? repository;
  final CoachRepository? coaches;
  final CheckoutRepository? checkout;

  static Future<void> push(
    BuildContext context, {
    required Object? coachId,
    required String coachName,
    required CoachService service,
  }) => Navigator.of(context).push(
    MaterialPageRoute<void>(
      builder: (_) => CoachServicePlansScreen(
        coachId: coachId,
        coachName: coachName,
        service: service,
      ),
    ),
  );

  @override
  State<CoachServicePlansScreen> createState() =>
      _CoachServicePlansScreenState();
}

class _CoachServicePlansScreenState extends State<CoachServicePlansScreen> {
  SubscriptionsViewModel? _viewModel;
  ServicePlanCatalog? _catalog;
  String? _error;
  bool _loading = true;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_viewModel == null) {
      final controller = AppScope.of(context);
      _viewModel = SubscriptionsViewModel(
        repository: widget.repository ?? controller.subscriptions,
        coaches: widget.coaches ?? controller.coaches,
        onCoachDataChanged: controller.coachDataChanged,
      );
      _viewModel!.load();
      _load();
    }
  }

  @override
  void dispose() {
    _viewModel?.dispose();
    super.dispose();
  }

  /// The backend confirmed the purchase: re-read the (server-owned)
  /// subscription and coach entitlements.
  void _onPurchased() {
    _viewModel?.load();
    AppScope.of(context).coachDataChanged();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final catalog = await _viewModel!.servicePlans(widget.coachId);
      if (!mounted) return;
      setState(() {
        _catalog = catalog;
        _loading = false;
      });
    } on ApiException catch (error) {
      if (!mounted) return;
      setState(() {
        _error = error.message;
        _loading = false;
      });
    } catch (_) {
      if (!mounted) return;
      setState(() {
        _error = '';
        _loading = false;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final catalog = _catalog;
    final plans = catalog?.forService(widget.service) ?? const [];
    final title =
        '${strings.servicePlansTitle} · ${coachServiceLabel(strings, widget.service)}';

    return Scaffold(
      appBar: AppBar(title: Text(title)),
      body: _loading
          ? const OmrSkeletonPage()
          : _error != null || catalog == null
          ? OmrErrorPanel(
              message: _error?.isNotEmpty == true
                  ? _error!
                  : strings.errorGeneric,
              onRetry: _load,
            )
          : plans.isEmpty
          ? OmrEmptyPanel(
              icon: AppIcons.membership,
              title: strings.servicePlansEmpty,
              subtitle: strings.servicePlansEmptySub,
            )
          : Center(
              child: ConstrainedBox(
                constraints: const BoxConstraints(
                  maxWidth: AppBreakpoints.contentMax,
                ),
                child: ListView(
                  padding: const EdgeInsets.all(AppSpacing.lg),
                  children: [
                    SectionHeader(
                      title: strings.servicePlansFor.replaceAll(
                        '{coach}',
                        widget.coachName,
                      ),
                    ),
                    for (final plan in plans)
                      Padding(
                        padding: const EdgeInsets.only(bottom: AppSpacing.md),
                        child: PlanCard(
                          plan: plan,
                          onSelect: () => Navigator.of(context).push(
                            MaterialPageRoute<void>(
                              builder: (_) => CheckoutScreen(
                                title: widget.coachName,
                                subtitle: plan.name,
                                target: CheckoutTarget(
                                  planId: plan.id,
                                  relationshipId: catalog.relationshipId,
                                  service: widget.service,
                                ),
                                repository: widget.checkout,
                                onSuccess: _onPurchased,
                              ),
                            ),
                          ),
                        ),
                      ),
                  ],
                ),
              ),
            ),
    );
  }
}
