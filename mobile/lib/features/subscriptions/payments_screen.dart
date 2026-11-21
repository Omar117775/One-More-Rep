import 'package:flutter/material.dart';

import '../../components/common.dart';
import '../../components/overlays.dart';
import '../../components/states.dart';
import '../../components/status_chip.dart';
import '../../core/formatters.dart';
import '../../design/app_icons.dart';
import '../../design/tokens.dart';
import '../../localization/app_strings.dart';
import '../../localization/checkout_strings.dart';
import 'refunds_section.dart';
import 'subscription.dart';
import 'subscription_labels.dart';
import 'subscriptions_view_model.dart';

/// Payment history (online checkout payments and legacy manual ones). New
/// purchases start from the plans checkout, not from here.
class PaymentsScreen extends StatelessWidget {
  const PaymentsScreen({required this.viewModel, super.key});

  final SubscriptionsViewModel viewModel;

  /// The list payload has no refunds[]; a refunded payment is re-read from
  /// GET /payments/{id} so the dialog can list them.
  Future<void> _open(
    BuildContext context,
    PaymentRecord record,
    AppStrings strings,
  ) async {
    var detail = record;
    if (record.refundStatus != RefundStatus.none && record.refunds.isEmpty) {
      try {
        detail = await viewModel.payment(record.id);
      } catch (_) {
        detail = record;
      }
    }
    if (!context.mounted) return;
    _showDetails(context, detail, strings);
  }

  void _showDetails(
    BuildContext context,
    PaymentRecord record,
    AppStrings strings,
  ) {
    final locale = strings.localeName;
    String money(Money value) =>
        formatMinorUnits(value.minor, currency: value.currency, locale: locale);
    showOmrDialog<void>(
      context: context,
      builder: (context) => OmrDialog(
        title: record.planName,
        cancelLabel: strings.cancel,
        onCancel: () => Navigator.of(context).pop(),
        content: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              if (record.service != null)
                _DetailRow(
                  label: strings.paymentsServiceRow,
                  value: coachServiceLabel(strings, record.service!),
                ),
              if (record.coachName != null)
                _DetailRow(
                  label: strings.paymentsCoachRow,
                  value: record.coachName!,
                ),
              _DetailRow(
                label: strings.paymentsStatusRow,
                value: paymentStatusLabel(strings, record.status),
              ),
              if (record.refundStatus != RefundStatus.none)
                _DetailRow(
                  label: strings.refundedRow,
                  value: record.refundedAmount == null
                      ? '—'
                      : money(record.refundedAmount!),
                ),
              _DetailRow(
                label: strings.paymentsMethodRow,
                value: paymentMethodLabel(strings, record.method),
              ),
              _DetailRow(
                label: strings.paymentsPriceRow,
                value: money(record.price),
              ),
              if (record.voucherCode != null)
                _DetailRow(
                  label: strings.checkoutVoucherLine(
                    record.voucherCode!,
                    formatDecimal(
                      (record.voucherPercentBp ?? 0) / 100,
                      locale: locale,
                      maxDigits: 2,
                    ),
                  ),
                  value: money(
                    Money(
                      minor: -(record.discount?.minor ?? 0),
                      currency: record.price.currency,
                    ),
                  ),
                )
              else if ((record.discount?.minor ?? 0) > 0)
                _DetailRow(
                  label: strings.paymentsDiscountLabel,
                  value: money(
                    Money(
                      minor: -record.discount!.minor,
                      currency: record.discount!.currency,
                    ),
                  ),
                ),
              _DetailRow(
                label: strings.paymentsFinalRow,
                value: money(record.finalAmount),
              ),
              if (record.transactionReference != null)
                _DetailRow(
                  label: strings.paymentsReferenceLabel,
                  value: record.transactionReference!,
                ),
              _DetailRow(
                label: strings.paymentsDateRow,
                value: formatDate(
                  record.submittedAt?.toLocal(),
                  locale: locale,
                ),
              ),
              if (record.paidAt != null)
                _DetailRow(
                  label: strings.receiptPaidAt,
                  value: formatDateTime(
                    record.paidAt!.toLocal(),
                    locale: locale,
                  ),
                ),
              if (record.status == PaymentStatus.rejected &&
                  record.rejectionReason?.isNotEmpty == true)
                _DetailRow(
                  label: strings.paymentsReasonLabel,
                  value: record.rejectionReason!,
                ),
              if (record.receiptNumber != null)
                _DetailRow(
                  label: strings.receiptsTitle,
                  value: record.receiptNumber!,
                ),
              RefundsSection(refunds: record.refunds),
            ],
          ),
        ),
      ),
    );
  }

  Color _statusColor(PaymentStatus status) {
    if (status.isSettled) return AppColors.success;
    if (status.isClosedUnpaid) return AppColors.danger;
    return AppColors.warning;
  }

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final locale = strings.localeName;

    return Scaffold(
      appBar: AppBar(title: Text(strings.paymentsTitle)),
      body: ListenableBuilder(
        listenable: viewModel,
        builder: (context, _) {
          final payments = viewModel.payments;
          return Center(
            child: ConstrainedBox(
              constraints: const BoxConstraints(
                maxWidth: AppBreakpoints.contentMax,
              ),
              child: ListView(
                padding: const EdgeInsets.all(AppSpacing.lg),
                children: [
                  SectionHeader(title: strings.paymentsHistoryHeader),
                  if (payments.isEmpty)
                    OmrEmptyPanel(
                      icon: AppIcons.payments,
                      title: strings.paymentsEmpty,
                      subtitle: strings.paymentsEmptySub,
                    )
                  else
                    for (final record in payments)
                      Padding(
                        padding: const EdgeInsets.only(bottom: AppSpacing.sm),
                        child: OmrCard(
                          onTap: () => _open(context, record, strings),
                          child: Row(
                            children: [
                              Expanded(
                                child: Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                    Text(record.planName, style: AppText.title),
                                    if (serviceSummary(
                                          strings,
                                          record.service,
                                          record.coachName,
                                        )
                                        case final summary?)
                                      Text(summary, style: AppText.microLabel),
                                    Text(
                                      '${formatMinorUnits(record.finalAmount.minor, currency: record.finalAmount.currency, locale: locale)} · '
                                      '${formatDate((record.paidAt ?? record.submittedAt)?.toLocal(), locale: locale)}',
                                      style: AppText.secondary,
                                    ),
                                  ],
                                ),
                              ),
                              Column(
                                crossAxisAlignment: CrossAxisAlignment.end,
                                children: [
                                  OmrStatusChip(
                                    label: paymentStatusLabel(
                                      strings,
                                      record.status,
                                    ),
                                    color: _statusColor(record.status),
                                  ),
                                  if (record.refundStatus !=
                                      RefundStatus.none) ...[
                                    const SizedBox(height: AppSpacing.xs),
                                    RefundBadge(status: record.refundStatus),
                                  ],
                                ],
                              ),
                            ],
                          ),
                        ),
                      ),
                  const SizedBox(height: AppSpacing.xl),
                ],
              ),
            ),
          );
        },
      ),
    );
  }
}

class _DetailRow extends StatelessWidget {
  const _DetailRow({required this.label, required this.value});

  final String label;
  final String value;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(bottom: AppSpacing.xs),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Expanded(child: Text(label, style: AppText.secondary)),
          const SizedBox(width: AppSpacing.sm),
          Flexible(child: Text(value, style: AppText.body)),
        ],
      ),
    );
  }
}
