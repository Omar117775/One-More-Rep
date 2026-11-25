import 'package:flutter/material.dart';

import '../../components/common.dart';
import '../../components/metal_text.dart';
import '../../components/states.dart';
import '../../components/status_chip.dart';
import '../../core/api_exception.dart';
import '../../core/formatters.dart';
import '../../design/brand/spartan_emblem.dart';
import '../../design/tokens.dart';
import '../../localization/app_strings.dart';
import '../../localization/checkout_strings.dart';
import 'refunds_section.dart';
import 'subscription.dart';
import 'subscription_labels.dart';
import 'subscription_repository.dart';
import 'subscriptions_view_model.dart';
import '../../design/app_icons.dart';

/// Receipt list. Receipts are issued by the backend on payment approval and
/// are read-only here.
class ReceiptsScreen extends StatelessWidget {
  const ReceiptsScreen({
    required this.viewModel,
    required this.repository,
    super.key,
  });

  final SubscriptionsViewModel viewModel;
  final SubscriptionRepository repository;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    return Scaffold(
      appBar: AppBar(title: Text(strings.receiptsHeader)),
      body: ListenableBuilder(
        listenable: viewModel,
        builder: (context, _) {
          final receipts = viewModel.receipts;
          if (receipts.isEmpty) {
            return OmrEmptyPanel(
              icon: AppIcons.receipt,
              title: strings.receiptsEmpty,
              subtitle: strings.receiptsEmptySub,
            );
          }
          return Center(
            child: ConstrainedBox(
              constraints: const BoxConstraints(
                maxWidth: AppBreakpoints.contentMax,
              ),
              child: ListView(
                padding: const EdgeInsets.all(AppSpacing.lg),
                children: [
                  for (final receipt in receipts)
                    Padding(
                      padding: const EdgeInsets.only(bottom: AppSpacing.sm),
                      child: OmrCard(
                        onTap: () => Navigator.of(context).push(
                          MaterialPageRoute<void>(
                            builder: (_) => ReceiptDetailScreen(
                              receipt: receipt,
                              repository: repository,
                            ),
                          ),
                        ),
                        child: Row(
                          children: [
                            const Icon(
                              AppIcons.receipt,
                              color: AppColors.silverMid,
                              size: AppIconSizes.md,
                            ),
                            const SizedBox(width: AppSpacing.sm),
                            Expanded(
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Text(
                                    receipt.number,
                                    textDirection: TextDirection.ltr,
                                    style: AppText.title,
                                  ),
                                  if (serviceSummary(
                                        strings,
                                        receipt.service,
                                        receipt.coachName,
                                      )
                                      case final summary?)
                                    Text(summary, style: AppText.microLabel),
                                  Text(
                                    '${receipt.planName} · ${formatDate(receipt.issuedAt?.toLocal(), locale: strings.localeName)}',
                                    style: AppText.secondary,
                                  ),
                                ],
                              ),
                            ),
                            Text(
                              formatMinorUnits(
                                receipt.total.minor,
                                currency: receipt.total.currency,
                                locale: strings.localeName,
                              ),
                              style: AppText.title.copyWith(
                                color: AppColors.silver,
                                fontFeatures: kTabularFigures,
                              ),
                            ),
                          ],
                        ),
                      ),
                    ),
                ],
              ),
            ),
          );
        },
      ),
    );
  }
}

/// One receipt: price line, negative discount line (when present) and total.
/// Re-fetches the receipt so a voided receipt is shown as such.
class ReceiptDetailScreen extends StatefulWidget {
  const ReceiptDetailScreen({
    required this.receipt,
    required this.repository,
    super.key,
  });

  final Receipt receipt;
  final SubscriptionRepository repository;

  @override
  State<ReceiptDetailScreen> createState() => _ReceiptDetailScreenState();
}

class _ReceiptDetailScreenState extends State<ReceiptDetailScreen> {
  late Receipt _receipt = widget.receipt;
  bool _loading = true;
  String? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final fresh = await widget.repository.receipt(widget.receipt.id);
      if (!mounted) return;
      setState(() {
        _receipt = fresh;
        _loading = false;
      });
    } on ApiException catch (error) {
      if (!mounted) return;
      setState(() {
        _error = error.message;
        _loading = false;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final locale = strings.localeName;
    final receipt = _receipt;

    String money(Money value) =>
        formatMinorUnits(value.minor, currency: value.currency, locale: locale);

    return Scaffold(
      appBar: AppBar(title: Text(strings.receiptsTitle)),
      body: _loading
          ? const OmrSkeletonPage(count: 3)
          : _error != null
          ? OmrErrorPanel(message: _error!, onRetry: _load)
          : Center(
              child: ConstrainedBox(
                constraints: const BoxConstraints(
                  maxWidth: AppBreakpoints.contentMax,
                ),
                child: ListView(
                  padding: const EdgeInsets.all(AppSpacing.lg),
                  children: [_ReceiptSheet(receipt: receipt, money: money)],
                ),
              ),
            ),
    );
  }
}

/// Receipt laid out like a printed slip: brand header, issued line, the
/// itemised lines (discount shown as a negative amount), then a ruled total.
/// All amounts come from the backend receipt.
class _ReceiptSheet extends StatelessWidget {
  const _ReceiptSheet({required this.receipt, required this.money});

  final Receipt receipt;
  final String Function(Money value) money;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final locale = strings.localeName;
    final summary = serviceSummary(strings, receipt.service, receipt.coachName);

    return OmrCard(
      metal: true,
      padding: const EdgeInsets.all(AppSpacing.lg),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            children: [
              const SpartanEmblem(size: 40, emphasis: 1.0),
              const SizedBox(width: AppSpacing.sm),
              Expanded(
                child: Text(
                  strings.receiptsTitle.toUpperCase(),
                  style: AppText.microLabel,
                ),
              ),
              if (receipt.isVoid)
                OmrStatusChip(
                  label: strings.receiptVoid,
                  color: AppColors.danger,
                ),
              if (receipt.refundStatus != RefundStatus.none) ...[
                const SizedBox(width: AppSpacing.xs),
                RefundBadge(status: receipt.refundStatus),
              ],
            ],
          ),
          const SizedBox(height: AppSpacing.md),
          OmrMetalText(receipt.number, style: AppText.headline, maxLines: 2),
          const SizedBox(height: AppSpacing.xs),
          Text(receipt.planName, style: AppText.body),
          if (summary != null) Text(summary, style: AppText.secondary),
          Text(
            '${strings.receiptIssued}: '
            '${formatDateTime(receipt.issuedAt?.toLocal(), locale: locale)}',
            style: AppText.secondary,
          ),
          const Divider(height: AppSpacing.lg),
          for (final line in receipt.lines)
            Padding(
              padding: const EdgeInsets.only(bottom: AppSpacing.xs),
              child: _ReceiptLine(
                description: line.description,
                amount: money(line.amount),
                discount: line.kind == ReceiptLineKind.discount,
              ),
            ),
          const Divider(height: AppSpacing.lg),
          Row(
            crossAxisAlignment: CrossAxisAlignment.baseline,
            textBaseline: TextBaseline.alphabetic,
            children: [
              Expanded(child: Text(strings.receiptTotal, style: AppText.title)),
              const SizedBox(width: AppSpacing.sm),
              Flexible(
                child: OmrMetalText(
                  money(receipt.total),
                  style: AppText.stat,
                  gradient: AppGradients.silver,
                  maxLines: 1,
                ),
              ),
            ],
          ),
          if (receipt.paymentStatus != null || receipt.method != null) ...[
            const Divider(height: AppSpacing.lg),
            if (receipt.paymentStatus != null)
              _MetaRow(
                label: strings.receiptStatusRow,
                value: paymentStatusLabel(strings, receipt.paymentStatus!),
              ),
            if (receipt.method != null)
              _MetaRow(
                label: strings.receiptMethodRow,
                value: paymentMethodLabel(strings, receipt.method),
              ),
            if (receipt.gatewayReference != null)
              _MetaRow(
                label: strings.receiptGatewayRef,
                value: receipt.gatewayReference!,
              ),
            if (receipt.paidAt != null)
              _MetaRow(
                label: strings.receiptPaidAt,
                value: formatDateTime(
                  receipt.paidAt!.toLocal(),
                  locale: locale,
                ),
              ),
          ],
          RefundsSection(refunds: receipt.refunds),
        ],
      ),
    );
  }
}

class _ReceiptLine extends StatelessWidget {
  const _ReceiptLine({
    required this.description,
    required this.amount,
    required this.discount,
  });

  final String description;
  final String amount;
  final bool discount;

  @override
  Widget build(BuildContext context) {
    return Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Expanded(child: Text(description, style: AppText.body)),
        const SizedBox(width: AppSpacing.sm),
        Text(
          amount,
          style: AppText.body.copyWith(
            color: discount ? AppColors.success : AppColors.white,
            fontFeatures: kTabularFigures,
          ),
        ),
      ],
    );
  }
}

class _MetaRow extends StatelessWidget {
  const _MetaRow({required this.label, required this.value});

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
