import 'package:flutter/material.dart';

import '../../components/status_chip.dart';
import '../../core/formatters.dart';
import '../../design/tokens.dart';
import '../../localization/app_strings.dart';
import '../../localization/checkout_strings.dart';
import 'subscription.dart';

/// "Refunded" / "Partially refunded" badge; null when nothing was refunded.
class RefundBadge extends StatelessWidget {
  const RefundBadge({required this.status, super.key});

  final RefundStatus status;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    return switch (status) {
      RefundStatus.none => const SizedBox.shrink(),
      RefundStatus.partial => OmrStatusChip(
        key: const ValueKey('refund-badge-partial'),
        label: strings.refundBadgePartial,
        color: AppColors.warning,
      ),
      RefundStatus.full => OmrStatusChip(
        key: const ValueKey('refund-badge-full'),
        label: strings.refundBadgeFull,
        color: AppColors.silverMid,
      ),
    };
  }
}

/// Succeeded and processing refunds of a payment. Amounts and statuses are
/// the backend's; the section is empty (renders nothing) when there are none.
class RefundsSection extends StatelessWidget {
  const RefundsSection({required this.refunds, super.key});

  final List<PaymentRefund> refunds;

  @override
  Widget build(BuildContext context) {
    final visible = [
      for (final refund in refunds)
        if (refund.isVisible) refund,
    ];
    if (visible.isEmpty) return const SizedBox.shrink();
    final strings = AppStrings.of(context);
    final locale = strings.localeName;
    return Column(
      key: const ValueKey('refunds-section'),
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        const SizedBox(height: AppSpacing.sm),
        Text(strings.refundsTitle, style: AppText.microLabel),
        const SizedBox(height: AppSpacing.xs),
        for (final refund in visible)
          Padding(
            padding: const EdgeInsets.only(bottom: AppSpacing.xs),
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Expanded(
                  child: Text(
                    '${refund.kind == RefundKind.voidTx ? strings.refundKindVoid : strings.refundKindRefund} · '
                    '${refund.isProcessing ? strings.refundStatusProcessing : strings.refundStatusDone}'
                    '${(refund.confirmedAt ?? refund.requestedAt) == null ? '' : ' · ${formatDate((refund.confirmedAt ?? refund.requestedAt)!.toLocal(), locale: locale)}'}',
                    style: AppText.secondary,
                  ),
                ),
                const SizedBox(width: AppSpacing.sm),
                Text(
                  formatMinorUnits(
                    refund.amount.minor,
                    currency: refund.amount.currency,
                    locale: locale,
                  ),
                  style: AppText.body.copyWith(fontFeatures: kTabularFigures),
                ),
              ],
            ),
          ),
      ],
    );
  }
}
