import 'package:flutter/material.dart';

import '../../components/common.dart';
import '../../components/states.dart';
import '../../components/status_chip.dart';
import '../../core/api_exception.dart';
import '../../core/formatters.dart';
import '../../design/tokens.dart';
import '../../localization/app_strings.dart';
import 'subscription.dart';
import 'subscription_repository.dart';
import 'subscriptions_view_model.dart';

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
              icon: Icons.receipt_long_outlined,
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
                            Expanded(
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Text(receipt.number, style: AppText.title),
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
                                color: AppColors.goldLight,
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
          ? const OmrLoading()
          : _error != null
          ? OmrErrorPanel(message: _error!, onRetry: _load)
          : Center(
              child: ConstrainedBox(
                constraints: const BoxConstraints(
                  maxWidth: AppBreakpoints.contentMax,
                ),
                child: ListView(
                  padding: const EdgeInsets.all(AppSpacing.lg),
                  children: [
                    OmrCard(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Row(
                            children: [
                              Expanded(
                                child: Text(
                                  receipt.number,
                                  style: AppText.headline,
                                ),
                              ),
                              if (receipt.isVoid)
                                OmrStatusChip(
                                  label: strings.receiptVoid,
                                  color: AppColors.danger,
                                ),
                            ],
                          ),
                          const SizedBox(height: AppSpacing.xs),
                          Text(receipt.planName, style: AppText.body),
                          Text(
                            '${strings.receiptIssued}: '
                            '${formatDateTime(receipt.issuedAt?.toLocal(), locale: locale)}',
                            style: AppText.secondary,
                          ),
                          const Divider(height: AppSpacing.lg),
                          for (final line in receipt.lines)
                            Padding(
                              padding: const EdgeInsets.only(
                                bottom: AppSpacing.xs,
                              ),
                              child: Row(
                                children: [
                                  Expanded(
                                    child: Text(
                                      line.description,
                                      style: AppText.body,
                                    ),
                                  ),
                                  Text(
                                    money(line.amount),
                                    style: AppText.body.copyWith(
                                      color:
                                          line.kind == ReceiptLineKind.discount
                                          ? AppColors.success
                                          : null,
                                    ),
                                  ),
                                ],
                              ),
                            ),
                          const Divider(height: AppSpacing.lg),
                          Row(
                            children: [
                              Expanded(
                                child: Text(
                                  strings.receiptTotal,
                                  style: AppText.title,
                                ),
                              ),
                              Text(
                                money(receipt.total),
                                style: AppText.title.copyWith(
                                  color: AppColors.goldLight,
                                ),
                              ),
                            ],
                          ),
                        ],
                      ),
                    ),
                  ],
                ),
              ),
            ),
    );
  }
}
