import 'package:flutter/material.dart';

import '../../components/buttons.dart';
import '../../components/common.dart';
import '../../components/list_row.dart';
import '../../components/metal_text.dart';
import '../../components/states.dart';
import '../../core/app_scope.dart';
import '../../core/formatters.dart';
import '../../design/tokens.dart';
import '../../localization/app_strings.dart';
import '../../localization/plan_strings.dart';
import '../activation/plan_widgets.dart';
import '../checkout/checkout_panel.dart';
import '../activation/plans_screen.dart';
import 'payments_screen.dart';
import 'receipts_screen.dart';
import 'redeem_code_card.dart';
import 'subscription.dart';
import 'subscription_labels.dart';
import 'subscription_repository.dart';
import 'subscription_status_card.dart';
import 'subscriptions_view_model.dart';
import '../../design/app_icons.dart';

/// Subscription status, purchasable plans, payments, receipts and activation
/// codes, all backed by the API. Prices and entitlement are display-only here;
/// the backend decides.
class SubscriptionsScreen extends StatefulWidget {
  const SubscriptionsScreen({this.repository, super.key});

  /// Optional injection point for tests; defaults to the app's repository.
  final SubscriptionRepository? repository;

  @override
  State<SubscriptionsScreen> createState() => _SubscriptionsScreenState();
}

class _SubscriptionsScreenState extends State<SubscriptionsScreen> {
  SubscriptionsViewModel? _viewModel;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_viewModel == null) {
      final controller = AppScope.of(context);
      _viewModel = SubscriptionsViewModel(
        repository: widget.repository ?? controller.subscriptions,
        coaches: controller.coaches,
        onCoachDataChanged: controller.coachDataChanged,
      )..load();
    }
  }

  @override
  void dispose() {
    _viewModel?.dispose();
    super.dispose();
  }

  /// Payment history (online and legacy). New purchases use the plans checkout.
  void _openPayments(SubscriptionsViewModel viewModel) {
    Navigator.of(context).push(
      MaterialPageRoute<void>(
        builder: (_) => PaymentsScreen(viewModel: viewModel),
      ),
    );
  }

  Future<void> _openPlans(SubscriptionsViewModel viewModel) async {
    await Navigator.of(
      context,
    ).push<bool>(MaterialPageRoute<bool>(builder: (_) => const PlansScreen()));
    if (mounted) await viewModel.load();
  }

  /// Included services of the active subscription, when the server reports
  /// them.
  (bool, bool)? _features(SubscriptionOverview overview) {
    if (!overview.hasAccess) return null;
    if (overview.includesWorkout == null &&
        overview.includesNutrition == null) {
      return null;
    }
    return (
      overview.includesWorkout ?? false,
      overview.includesNutrition ?? false,
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final viewModel = _viewModel!;

    return Scaffold(
      appBar: AppBar(title: Text(strings.subscriptionsTitle)),
      body: ListenableBuilder(
        listenable: viewModel,
        builder: (context, _) {
          switch (viewModel.status) {
            case SubscriptionsStatus.loading:
              return const _SubscriptionsSkeleton();
            case SubscriptionsStatus.error:
              return OmrErrorPanel(
                message: viewModel.errorMessage ?? strings.errorGeneric,
                onRetry: viewModel.load,
              );
            case SubscriptionsStatus.ready:
              return RefreshIndicator(
                onRefresh: viewModel.load,
                child: Center(
                  child: ConstrainedBox(
                    constraints: const BoxConstraints(
                      maxWidth: AppBreakpoints.contentMax,
                    ),
                    child: ListView(
                      physics: const AlwaysScrollableScrollPhysics(),
                      padding: const EdgeInsets.all(AppSpacing.lg),
                      children: [
                        SectionHeader(
                          title: strings.subscriptionsCurrentHeader,
                        ),
                        SubscriptionStatusCard(overview: viewModel.overview!),
                        if (_features(viewModel.overview!) case final f?) ...[
                          const SizedBox(height: AppSpacing.sm),
                          Text(
                            strings.planCurrentIncludes,
                            style: AppText.microLabel,
                          ),
                          const SizedBox(height: AppSpacing.xs),
                          PlanServiceBadges(workout: f.$1, nutrition: f.$2),
                        ],
                        const SizedBox(height: AppSpacing.md),
                        OmrListGroup(
                          children: [
                            OmrListRow(
                              key: const ValueKey('renew-plans'),
                              leadingIcon: AppIcons.premium,
                              title: strings.planRenewTitle,
                              subtitle: strings.planRenewSub,
                              onTap: () => _openPlans(viewModel),
                            ),
                          ],
                        ),
                        const SizedBox(height: AppSpacing.lg),
                        OmrListGroup(
                          children: [
                            OmrListRow(
                              leadingIcon: AppIcons.payments,
                              title: strings.paymentsTitle,
                              subtitle: strings.paymentsAndReceiptsRow,
                              onTap: () => _openPayments(viewModel),
                            ),
                            OmrListRow(
                              leadingIcon: AppIcons.receipt,
                              title: strings.receiptsHeader,
                              subtitle: formatInteger(
                                viewModel.receipts.length,
                                locale: strings.localeName,
                              ),
                              onTap: () => Navigator.of(context).push(
                                MaterialPageRoute<void>(
                                  builder: (_) => ReceiptsScreen(
                                    viewModel: viewModel,
                                    repository:
                                        widget.repository ??
                                        AppScope.of(context).subscriptions,
                                  ),
                                ),
                              ),
                            ),
                          ],
                        ),
                        const SizedBox(height: AppSpacing.lg),
                        LegacyCodeEntry(
                          child: RedeemCodeCard(viewModel: viewModel),
                        ),
                        const SizedBox(height: AppSpacing.xl),
                      ],
                    ),
                  ),
                ),
              );
          }
        },
      ),
    );
  }
}

class PlanCard extends StatelessWidget {
  const PlanCard({required this.plan, required this.onSelect, super.key});

  final SubscriptionPlan plan;
  final VoidCallback onSelect;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    return OmrCard(
      metal: true,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Text(
            plan.name.toUpperCase(),
            style: AppText.title,
            maxLines: 2,
            overflow: TextOverflow.ellipsis,
          ),
          const SizedBox(height: AppSpacing.sm),
          // Price is the focal point: gold metallic tabular figures. The
          // amount is whatever the backend returned.
          Wrap(
            crossAxisAlignment: WrapCrossAlignment.end,
            spacing: AppSpacing.sm,
            children: [
              OmrMetalText(
                formatMinorUnits(
                  plan.price.minor,
                  currency: plan.price.currency,
                  locale: strings.localeName,
                ),
                style: AppText.statLarge,
                gradient: AppGradients.silver,
                maxLines: 1,
              ),
              Text(
                durationLabel(strings, plan.durationUnit, plan.durationValue),
                style: AppText.secondary,
              ),
            ],
          ),
          if (plan.description?.isNotEmpty == true) ...[
            const SizedBox(height: AppSpacing.sm),
            Text(plan.description!, style: AppText.body),
          ],
          const SizedBox(height: AppSpacing.md),
          OmrButton(
            label: strings.planSelectCta,
            icon: AppIcons.arrowForward,
            onPressed: onSelect,
          ),
        ],
      ),
    );
  }
}

class _SubscriptionsSkeleton extends StatelessWidget {
  const _SubscriptionsSkeleton();

  @override
  Widget build(BuildContext context) {
    return Semantics(
      label: AppStrings.of(context).loadingLabel,
      child: SingleChildScrollView(
        physics: const NeverScrollableScrollPhysics(),
        padding: const EdgeInsets.all(AppSpacing.lg),
        child: Center(
          child: ConstrainedBox(
            constraints: const BoxConstraints(
              maxWidth: AppBreakpoints.contentMax,
            ),
            child: const Column(
              children: [
                OmrSkeleton(height: AppSpacing.xxl * 3, radius: AppRadii.md),
                SizedBox(height: AppSpacing.lg),
                OmrSkeleton(height: AppSpacing.xxl * 4, radius: AppRadii.md),
                SizedBox(height: AppSpacing.md),
                OmrSkeleton(height: AppSpacing.xxl * 4, radius: AppRadii.md),
              ],
            ),
          ),
        ),
      ),
    );
  }
}
