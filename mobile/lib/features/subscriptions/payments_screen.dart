import 'package:flutter/material.dart';

import '../../components/common.dart';
import '../../components/states.dart';
import '../../components/status_chip.dart';
import '../../core/formatters.dart';
import '../../design/tokens.dart';
import '../../localization/app_strings.dart';
import 'subscription.dart';
import 'subscription_labels.dart';
import 'subscriptions_view_model.dart';

final _amountPattern = RegExp(r'^\d{1,15}(\.\d{1,2})?$');

/// Manual payment submission and payment history.
///
/// The app only reports what the payer transferred (reference, sender,
/// amount, date). The backend computes the price and discount, and a super
/// admin approves or rejects every payment. Screenshot evidence is optional
/// on the backend and not offered here yet (no file picker dependency).
class PaymentsScreen extends StatefulWidget {
  const PaymentsScreen({
    required this.viewModel,
    this.initialPlanId,
    super.key,
  });

  final SubscriptionsViewModel viewModel;
  final int? initialPlanId;

  @override
  State<PaymentsScreen> createState() => _PaymentsScreenState();
}

class _PaymentsScreenState extends State<PaymentsScreen> {
  final _formKey = GlobalKey<FormState>();
  final _payerController = TextEditingController();
  final _referenceController = TextEditingController();
  final _amountController = TextEditingController();

  int? _planId;
  int? _discountId;
  PaymentMethod _method = PaymentMethod.vodafoneCash;
  DateTime _transactionDate = _today();
  String? _error;

  static DateTime _today() {
    final now = DateTime.now();
    return DateTime(now.year, now.month, now.day);
  }

  @override
  void initState() {
    super.initState();
    final plans = widget.viewModel.plans;
    if (plans.any((p) => p.id == widget.initialPlanId)) {
      _planId = widget.initialPlanId;
    } else if (plans.isNotEmpty) {
      _planId = plans.first.id;
    }
  }

  @override
  void dispose() {
    _payerController.dispose();
    _referenceController.dispose();
    _amountController.dispose();
    super.dispose();
  }

  Future<void> _pickDate() async {
    final today = _today();
    final picked = await showDatePicker(
      context: context,
      initialDate: _transactionDate,
      firstDate: today.subtract(const Duration(days: 90)),
      lastDate: today,
    );
    if (picked != null) setState(() => _transactionDate = picked);
  }

  Future<void> _submit(AppStrings strings) async {
    if (!_formKey.currentState!.validate() || _planId == null) return;
    FocusScope.of(context).unfocus();
    setState(() => _error = null);
    final result = await widget.viewModel.submitPayment(
      planId: _planId!,
      discountId: _discountId,
      method: _method,
      payerIdentifier: _payerController.text,
      transactionReference: _referenceController.text,
      amount: _amountController.text.trim().replaceAll(',', '.'),
      transactionDate: _transactionDate,
    );
    if (!mounted) return;
    if (result.ok) {
      _payerController.clear();
      _referenceController.clear();
      _amountController.clear();
      setState(() => _discountId = null);
      ScaffoldMessenger.of(
        context,
      ).showSnackBar(SnackBar(content: Text(strings.paymentsSubmittedToast)));
    } else {
      setState(() {
        _error = result.throttled
            ? strings.paymentsThrottled
            : (result.errorMessage ?? strings.paymentsFailed);
      });
    }
  }

  void _showDetails(PaymentRecord record, AppStrings strings) {
    final locale = strings.localeName;
    String money(Money value) =>
        formatMinorUnits(value.minor, currency: value.currency, locale: locale);
    showDialog<void>(
      context: context,
      builder: (context) => AlertDialog(
        title: Text(record.planName, style: AppText.title),
        content: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              _DetailRow(
                label: strings.paymentsStatusRow,
                value: paymentStatusLabel(strings, record.status),
              ),
              _DetailRow(
                label: strings.paymentsMethodRow,
                value: paymentMethodLabel(strings, record.method),
              ),
              _DetailRow(
                label: strings.paymentsPriceRow,
                value: money(record.price),
              ),
              if ((record.discount?.minor ?? 0) > 0)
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
            ],
          ),
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.of(context).pop(),
            child: Text(strings.cancel),
          ),
        ],
      ),
    );
  }

  String _discountLabel(AvailableDiscount discount, AppStrings strings) {
    final locale = strings.localeName;
    if (discount.amount != null) {
      return formatMinorUnits(
        discount.amount!.minor,
        currency: discount.amount!.currency,
        locale: locale,
      );
    }
    final percent = (discount.percentBp ?? 0) / 100;
    return '${formatDecimal(percent, locale: locale, maxDigits: 2)}%';
  }

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final locale = strings.localeName;

    return Scaffold(
      appBar: AppBar(title: Text(strings.paymentsTitle)),
      body: ListenableBuilder(
        listenable: widget.viewModel,
        builder: (context, _) {
          final plans = widget.viewModel.plans;
          final payments = widget.viewModel.payments;
          final discounts = widget.viewModel.discounts
              .where((d) => d.planId == null || d.planId == _planId)
              .toList();
          if (_discountId != null &&
              !discounts.any((d) => d.id == _discountId)) {
            _discountId = null;
          }
          return Center(
            child: ConstrainedBox(
              constraints: const BoxConstraints(
                maxWidth: AppBreakpoints.contentMax,
              ),
              child: ListView(
                padding: const EdgeInsets.all(AppSpacing.lg),
                children: [
                  SectionHeader(title: strings.paymentsReferenceLabel),
                  if (plans.isEmpty)
                    OmrEmptyPanel(
                      icon: Icons.card_membership_outlined,
                      title: strings.plansEmpty,
                      subtitle: strings.plansEmptySub,
                    )
                  else
                    OmrCard(
                      child: Form(
                        key: _formKey,
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            DropdownButtonFormField<int>(
                              initialValue: _planId,
                              isExpanded: true,
                              decoration: InputDecoration(
                                labelText: strings.paymentsPlanLabel,
                              ),
                              items: [
                                for (final plan in plans)
                                  DropdownMenuItem(
                                    value: plan.id,
                                    child: Text(
                                      '${plan.name} · ${formatMinorUnits(plan.price.minor, currency: plan.price.currency, locale: locale)}',
                                      overflow: TextOverflow.ellipsis,
                                    ),
                                  ),
                              ],
                              onChanged: (value) =>
                                  setState(() => _planId = value),
                            ),
                            const SizedBox(height: AppSpacing.md),
                            DropdownButtonFormField<PaymentMethod>(
                              initialValue: _method,
                              isExpanded: true,
                              decoration: InputDecoration(
                                labelText: strings.paymentsMethodsHeader,
                              ),
                              items: [
                                for (final method in PaymentMethod.values)
                                  DropdownMenuItem(
                                    value: method,
                                    child: Text(
                                      paymentMethodLabel(strings, method),
                                    ),
                                  ),
                              ],
                              onChanged: (value) {
                                if (value != null) {
                                  setState(() => _method = value);
                                }
                              },
                            ),
                            if (discounts.isNotEmpty) ...[
                              const SizedBox(height: AppSpacing.md),
                              DropdownButtonFormField<int?>(
                                initialValue: _discountId,
                                isExpanded: true,
                                decoration: InputDecoration(
                                  labelText: strings.paymentsDiscountLabel,
                                ),
                                items: [
                                  DropdownMenuItem<int?>(
                                    value: null,
                                    child: Text(strings.paymentsNoDiscount),
                                  ),
                                  for (final discount in discounts)
                                    DropdownMenuItem<int?>(
                                      value: discount.id,
                                      child: Text(
                                        _discountLabel(discount, strings),
                                      ),
                                    ),
                                ],
                                onChanged: (value) =>
                                    setState(() => _discountId = value),
                              ),
                            ],
                            const SizedBox(height: AppSpacing.md),
                            TextFormField(
                              controller: _payerController,
                              keyboardType: TextInputType.text,
                              maxLength: 64,
                              decoration: InputDecoration(
                                labelText: strings.paymentsPayerLabel,
                                counterText: '',
                              ),
                              validator: (v) => (v ?? '').trim().length < 3
                                  ? strings.paymentsShortField
                                  : null,
                            ),
                            const SizedBox(height: AppSpacing.md),
                            TextFormField(
                              controller: _referenceController,
                              maxLength: 100,
                              decoration: InputDecoration(
                                labelText: strings.paymentsReferenceHint,
                                counterText: '',
                              ),
                              validator: (v) => (v ?? '').trim().length < 3
                                  ? strings.paymentsShortField
                                  : null,
                            ),
                            const SizedBox(height: AppSpacing.md),
                            TextFormField(
                              controller: _amountController,
                              keyboardType:
                                  const TextInputType.numberWithOptions(
                                    decimal: true,
                                  ),
                              decoration: InputDecoration(
                                labelText: strings.paymentsAmountLabel,
                              ),
                              validator: (v) =>
                                  _amountPattern.hasMatch(
                                    (v ?? '').trim().replaceAll(',', '.'),
                                  )
                                  ? null
                                  : strings.paymentsAmountInvalid,
                            ),
                            const SizedBox(height: AppSpacing.md),
                            OutlinedButton.icon(
                              onPressed: _pickDate,
                              icon: const Icon(Icons.event_outlined),
                              label: Text(
                                '${strings.paymentsDateLabel}: '
                                '${formatDate(_transactionDate, locale: locale)}',
                              ),
                            ),
                            const SizedBox(height: AppSpacing.md),
                            if (_error != null) ...[
                              Text(
                                _error!,
                                style: AppText.secondary.copyWith(
                                  color: AppColors.danger,
                                ),
                              ),
                              const SizedBox(height: AppSpacing.sm),
                            ],
                            PrimaryButton(
                              label: strings.paymentsSubmitCta,
                              loading: widget.viewModel.busy,
                              onPressed: () => _submit(strings),
                            ),
                            const SizedBox(height: AppSpacing.sm),
                            Text(
                              strings.paymentsPriceNote,
                              style: AppText.caption,
                            ),
                            const SizedBox(height: AppSpacing.xs),
                            Text(
                              strings.paymentsEvidenceNote,
                              style: AppText.caption,
                            ),
                            const SizedBox(height: AppSpacing.xs),
                            Text(
                              strings.paymentsInfoNote,
                              style: AppText.caption,
                            ),
                            const SizedBox(height: AppSpacing.xs),
                            Text(
                              strings.paymentsPrivacyNote,
                              style: AppText.caption.copyWith(
                                color: AppColors.goldDim,
                              ),
                            ),
                          ],
                        ),
                      ),
                    ),
                  const SizedBox(height: AppSpacing.lg),
                  SectionHeader(title: strings.paymentsHistoryHeader),
                  if (payments.isEmpty)
                    OmrEmptyPanel(
                      icon: Icons.payments_outlined,
                      title: strings.paymentsEmpty,
                      subtitle: strings.paymentsEmptySub,
                    )
                  else
                    for (final record in payments)
                      Padding(
                        padding: const EdgeInsets.only(bottom: AppSpacing.sm),
                        child: OmrCard(
                          onTap: () => _showDetails(record, strings),
                          child: Row(
                            children: [
                              Expanded(
                                child: Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                    Text(record.planName, style: AppText.title),
                                    Text(
                                      '${formatMinorUnits(record.finalAmount.minor, currency: record.finalAmount.currency, locale: locale)} · '
                                      '${formatDate(record.submittedAt?.toLocal(), locale: locale)}',
                                      style: AppText.secondary,
                                    ),
                                  ],
                                ),
                              ),
                              OmrStatusChip(
                                label: paymentStatusLabel(
                                  strings,
                                  record.status,
                                ),
                                color: switch (record.status) {
                                  PaymentStatus.approved => AppColors.success,
                                  PaymentStatus.rejected => AppColors.danger,
                                  _ => AppColors.warning,
                                },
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
