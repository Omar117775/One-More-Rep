import 'package:flutter/material.dart';

import '../../components/common.dart';
import '../../components/states.dart';
import '../../core/app_scope.dart';
import '../../core/formatters.dart';
import '../../design/tokens.dart';
import '../../localization/app_strings.dart';
import 'payments_screen.dart';
import 'receipts_screen.dart';
import 'redeem_code_card.dart';
import 'subscription.dart';
import 'subscription_labels.dart';
import 'subscription_repository.dart';
import 'subscription_status_card.dart';
import 'subscriptions_view_model.dart';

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
    _viewModel ??= SubscriptionsViewModel(
      repository: widget.repository ?? AppScope.of(context).subscriptions,
    )..load();
  }

  @override
  void dispose() {
    _viewModel?.dispose();
    super.dispose();
  }

  void _openPayments(SubscriptionsViewModel viewModel, {int? planId}) {
    Navigator.of(context).push(
      MaterialPageRoute<void>(
        builder: (_) =>
            PaymentsScreen(viewModel: viewModel, initialPlanId: planId),
      ),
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
              return const OmrSkeletonPage();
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
                        const SizedBox(height: AppSpacing.lg),
                        SectionHeader(title: strings.subscriptionsPlansHeader),
                        if (viewModel.plans.isEmpty)
                          OmrEmptyPanel(
                            icon: Icons.card_membership_outlined,
                            title: strings.plansEmpty,
                            subtitle: strings.plansEmptySub,
                          )
                        else
                          for (final plan in viewModel.plans)
                            Padding(
                              padding: const EdgeInsets.only(
                                bottom: AppSpacing.md,
                              ),
                              child: _PlanCard(
                                plan: plan,
                                onSelect: () =>
                                    _openPayments(viewModel, planId: plan.id),
                              ),
                            ),
                        const SizedBox(height: AppSpacing.sm),
                        _EntryRow(
                          icon: Icons.payments_outlined,
                          title: strings.paymentsTitle,
                          subtitle: strings.paymentsAndReceiptsRow,
                          onTap: () => _openPayments(viewModel),
                        ),
                        const SizedBox(height: AppSpacing.sm),
                        _EntryRow(
                          icon: Icons.receipt_long_outlined,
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
                        const SizedBox(height: AppSpacing.lg),
                        RedeemCodeCard(viewModel: viewModel),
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

class _PlanCard extends StatelessWidget {
  const _PlanCard({required this.plan, required this.onSelect});

  final SubscriptionPlan plan;
  final VoidCallback onSelect;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    return OmrCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Expanded(
                child: Text(
                  plan.name,
                  style: AppText.title.copyWith(fontSize: AppFontSizes.title),
                ),
              ),
              Text(
                formatMinorUnits(
                  plan.price.minor,
                  currency: plan.price.currency,
                  locale: strings.localeName,
                ),
                style: AppText.title.copyWith(color: AppColors.goldLight),
              ),
            ],
          ),
          const SizedBox(height: AppSpacing.xs / 2),
          Text(
            durationLabel(strings, plan.durationUnit, plan.durationValue),
            style: AppText.secondary,
          ),
          if (plan.description?.isNotEmpty == true) ...[
            const SizedBox(height: AppSpacing.sm),
            Text(plan.description!, style: AppText.body),
          ],
          const SizedBox(height: AppSpacing.md),
          SizedBox(
            width: double.infinity,
            child: FilledButton.tonal(
              onPressed: onSelect,
              child: Text(strings.planSelectCta),
            ),
          ),
        ],
      ),
    );
  }
}

class _EntryRow extends StatelessWidget {
  const _EntryRow({
    required this.icon,
    required this.title,
    required this.subtitle,
    required this.onTap,
  });

  final IconData icon;
  final String title;
  final String subtitle;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return OmrCard(
      onTap: onTap,
      child: Row(
        children: [
          Icon(icon, color: AppColors.goldLight, size: 24),
          const SizedBox(width: AppSpacing.md),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  title,
                  style: AppText.title.copyWith(
                    fontSize: AppFontSizes.bodyLarge,
                  ),
                ),
                Text(subtitle, style: AppText.secondary),
              ],
            ),
          ),
          const Icon(Icons.chevron_right, color: AppColors.goldLight),
        ],
      ),
    );
  }
}
