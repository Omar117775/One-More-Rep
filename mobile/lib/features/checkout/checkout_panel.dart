import 'package:flutter/material.dart';

import '../../components/buttons.dart';
import '../../components/common.dart';
import '../../components/metal_text.dart';
import '../../components/omr_code_field.dart';
import '../../core/app_scope.dart';
import '../../core/formatters.dart';
import '../../design/app_icons.dart';
import '../../design/tokens.dart';
import '../../localization/app_strings.dart';
import '../../localization/checkout_strings.dart';
import '../../localization/connection_strings.dart';
import '../../localization/plan_strings.dart';
import '../activation/plan_widgets.dart';
import 'checkout_models.dart';
import 'checkout_preview.dart';
import 'checkout_repository.dart';
import 'checkout_view_model.dart';
import 'test_mode_banner.dart';
import '../../components/spartan_loader.dart';

/// Server-priced checkout for one plan: summary, voucher, price lines, and
/// either "Activate for free" (final amount 0, no payment UI at all) or the
/// clearly marked TEST payment step. Every amount, voucher decision and
/// payment status comes from the API; this widget only displays it.
class CheckoutPanel extends StatefulWidget {
  const CheckoutPanel({
    required this.plan,
    this.showVoucher = true,
    this.celebrate = true,
    this.onDone,
    this.repository,
    super.key,
  });

  final CheckoutPlanPreview plan;
  final bool showVoucher;

  /// True while the account is not activated yet: success hands over to the
  /// activation success screen. False when renewing / buying a service.
  final bool celebrate;

  /// Leaves the checkout after the success state ("Done").
  final VoidCallback? onDone;

  /// Injection point for tests; defaults to the controller's repository.
  final CheckoutRepository? repository;

  @override
  State<CheckoutPanel> createState() => _CheckoutPanelState();
}

class _CheckoutPanelState extends State<CheckoutPanel> {
  final _voucher = TextEditingController();
  final _voucherForm = GlobalKey<FormState>();
  CheckoutViewModel? _vm;
  bool _completed = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_vm == null) {
      final plan = widget.plan;
      _vm = CheckoutViewModel(
        repository: widget.repository ?? AppScope.of(context).checkout,
        planId: plan.planId,
        relationshipId: plan.relationshipId,
        service: plan.service,
      )..load();
    }
  }

  @override
  void dispose() {
    _vm?.dispose();
    _voucher.dispose();
    super.dispose();
  }

  Future<void> _apply() async {
    if (!(_voucherForm.currentState?.validate() ?? false)) return;
    FocusScope.of(context).unfocus();
    if (await _vm!.applyVoucher(_voucher.text)) _voucher.clear();
  }

  Future<void> _afterStep() async {
    final vm = _vm!;
    if (vm.phase != CheckoutPhase.succeeded || _completed) return;
    _completed = true;
    final controller = AppScope.of(context);
    await controller.completeCheckout(
      celebrate: widget.celebrate,
      serviceChanged: widget.plan.relationshipId != null,
      result: widget.plan.celebration,
    );
  }

  Future<void> _submit() async {
    await _vm!.submit();
    await _afterStep();
  }

  Future<void> _simulate(MockOutcome outcome) async {
    await _vm!.simulate(outcome);
    await _afterStep();
  }

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final plan = widget.plan;
    return ListenableBuilder(
      listenable: _vm!,
      builder: (context, _) {
        final vm = _vm!;
        if (vm.phase == CheckoutPhase.succeeded) {
          return _Success(
            plan: plan,
            receiptNumber: vm.receiptNumber,
            onDone: widget.onDone,
          );
        }
        final quote = vm.quote;
        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            OmrCard(
              key: const ValueKey('checkout-summary'),
              metal: true,
              child: _PlanDetails(plan: plan, strings: strings),
            ),
            const SizedBox(height: AppSpacing.md),
            if (vm.phase == CheckoutPhase.loading)
              const Center(child: SpartanLoader())
            else if (vm.phase == CheckoutPhase.loadFailed)
              _LoadFailed(vm: vm)
            else if (quote != null) ...[
              if (widget.showVoucher &&
                  vm.phase != CheckoutPhase.awaitingTestPayment &&
                  vm.phase != CheckoutPhase.simulating) ...[
                _VoucherCard(
                  vm: vm,
                  controller: _voucher,
                  formKey: _voucherForm,
                  onApply: _apply,
                ),
                const SizedBox(height: AppSpacing.md),
              ],
              _PriceSummary(quote: quote, strings: strings),
              const SizedBox(height: AppSpacing.md),
              if (vm.actionFailure != null) ...[
                _Message(
                  key: const ValueKey('checkout-error'),
                  text: _failureText(context, vm.actionFailure!),
                  color: AppColors.danger,
                ),
                const SizedBox(height: AppSpacing.sm),
              ],
              if (vm.paymentsUnavailable)
                _Message(
                  key: const ValueKey('checkout-unavailable'),
                  text: strings.checkoutUnavailable,
                  color: AppColors.warning,
                )
              else if (vm.phase == CheckoutPhase.awaitingTestPayment ||
                  vm.phase == CheckoutPhase.simulating)
                _TestPayment(
                  declined: vm.declined,
                  busy: vm.phase == CheckoutPhase.simulating,
                  onSimulate: _simulate,
                )
              else if (quote.isFree)
                OmrButton(
                  key: const ValueKey('checkout-activate-free'),
                  label: strings.checkoutActivateFree,
                  icon: AppIcons.check,
                  loading: vm.phase == CheckoutPhase.submitting,
                  onPressed: vm.busy ? null : _submit,
                )
              else
                OmrButton(
                  key: const ValueKey('checkout-continue'),
                  label: strings.checkoutContinue,
                  icon: AppIcons.arrowForward,
                  loading: vm.phase == CheckoutPhase.submitting,
                  onPressed: vm.busy ? null : _submit,
                ),
            ],
          ],
        );
      },
    );
  }
}

/// Localized text for a failed checkout call (mapping only).
String _failureText(BuildContext context, CheckoutFailure failure) {
  final strings = AppStrings.of(context);
  return switch (failure.kind) {
    CheckoutFailureKind.network =>
      failure.networkError == null
          ? strings.errorGeneric
          : ConnectionStrings.of(context).messageFor(failure.networkError!),
    CheckoutFailureKind.voucherInvalid => strings.checkoutVoucherInvalid,
    CheckoutFailureKind.validation =>
      failure.message?.isNotEmpty == true
          ? failure.message!
          : strings.checkoutFailed,
    CheckoutFailureKind.rateLimited => strings.checkoutRateLimited,
    CheckoutFailureKind.paymentsUnavailable => strings.checkoutUnavailable,
    CheckoutFailureKind.conflict => strings.checkoutConflict,
    CheckoutFailureKind.gatewayError => strings.checkoutGatewayError,
    CheckoutFailureKind.notFound => strings.checkoutNotFound,
    CheckoutFailureKind.other => strings.checkoutFailed,
  };
}

class _Message extends StatelessWidget {
  const _Message({required this.text, required this.color, super.key});

  final String text;
  final Color color;

  @override
  Widget build(BuildContext context) {
    return Semantics(
      liveRegion: true,
      container: true,
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Padding(
            padding: const EdgeInsets.only(top: AppSpacing.hairline),
            child: Icon(AppIcons.warning, size: AppIconSizes.xs, color: color),
          ),
          const SizedBox(width: AppSpacing.xs),
          Expanded(
            child: Text(text, style: AppText.secondary.copyWith(color: color)),
          ),
        ],
      ),
    );
  }
}

class _LoadFailed extends StatelessWidget {
  const _LoadFailed({required this.vm});

  final CheckoutViewModel vm;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final failure = vm.loadFailure;
    if (vm.paymentsUnavailable) {
      return _Message(
        key: const ValueKey('checkout-unavailable'),
        text: strings.checkoutUnavailable,
        color: AppColors.warning,
      );
    }
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        _Message(
          key: const ValueKey('checkout-load-failed'),
          text:
              failure != null &&
                  failure.kind != CheckoutFailureKind.other &&
                  failure.kind != CheckoutFailureKind.validation
              ? _failureText(context, failure)
              : strings.checkoutLoadFailed,
          color: AppColors.danger,
        ),
        const SizedBox(height: AppSpacing.sm),
        OmrButton(
          key: const ValueKey('checkout-retry'),
          label: strings.retry,
          variant: OmrButtonVariant.secondary,
          icon: AppIcons.syncProblem,
          onPressed: vm.load,
        ),
      ],
    );
  }
}

class _VoucherCard extends StatelessWidget {
  const _VoucherCard({
    required this.vm,
    required this.controller,
    required this.formKey,
    required this.onApply,
  });

  final CheckoutViewModel vm;
  final TextEditingController controller;
  final GlobalKey<FormState> formKey;
  final VoidCallback onApply;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final applied = vm.quote?.voucher;
    final failure = vm.voucherFailure;
    return OmrCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Text(strings.checkoutVoucherTitle, style: AppText.title),
          const SizedBox(height: AppSpacing.sm),
          if (applied != null) ...[
            Row(
              children: [
                const Icon(
                  AppIcons.checkCircle,
                  size: AppIconSizes.sm,
                  color: AppColors.success,
                ),
                const SizedBox(width: AppSpacing.xs),
                Expanded(
                  child: Text(
                    strings.checkoutVoucherApplied(applied.code),
                    key: const ValueKey('checkout-voucher-applied'),
                    style: AppText.body.copyWith(color: AppColors.success),
                  ),
                ),
              ],
            ),
            const SizedBox(height: AppSpacing.xs),
            OmrButton(
              key: const ValueKey('checkout-voucher-remove'),
              label: strings.checkoutVoucherRemove,
              variant: OmrButtonVariant.ghost,
              loading: vm.voucherBusy,
              onPressed: vm.busy ? null : vm.removeVoucher,
            ),
          ] else ...[
            Form(
              key: formKey,
              child: OmrCodeField(
                key: const ValueKey('checkout-voucher-field'),
                controller: controller,
                label: strings.checkoutVoucherLabel,
                emptyMessage: strings.checkoutVoucherEmpty,
                clearTooltip: strings.planClearCode,
                busy: vm.voucherBusy,
                onSubmitted: onApply,
              ),
            ),
            if (failure != null) ...[
              const SizedBox(height: AppSpacing.xs),
              _Message(
                key: const ValueKey('checkout-voucher-error'),
                text: _failureText(context, failure),
                color: AppColors.danger,
              ),
            ],
            const SizedBox(height: AppSpacing.sm),
            OmrButton(
              key: const ValueKey('checkout-voucher-apply'),
              label: strings.checkoutVoucherApply,
              variant: OmrButtonVariant.secondary,
              loading: vm.voucherBusy,
              onPressed: vm.busy ? null : onApply,
            ),
          ],
        ],
      ),
    );
  }
}

class _PlanDetails extends StatelessWidget {
  const _PlanDetails({required this.plan, required this.strings});

  final CheckoutPlanPreview plan;
  final AppStrings strings;

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(plan.name, style: AppText.title),
        const SizedBox(height: AppSpacing.xs),
        Text(plan.durationLabel, style: AppText.secondary),
        if (plan.description?.isNotEmpty == true) ...[
          const SizedBox(height: AppSpacing.sm),
          Text(plan.description!, style: AppText.body),
        ],
        if (plan.includesWorkout || plan.includesNutrition) ...[
          const SizedBox(height: AppSpacing.sm),
          Text(strings.planIncludesLabel, style: AppText.microLabel),
          const SizedBox(height: AppSpacing.xs),
          PlanServiceBadges(
            workout: plan.includesWorkout,
            nutrition: plan.includesNutrition,
          ),
        ],
      ],
    );
  }
}

/// Price lines exactly as the server quoted them (minor units formatted by
/// [formatMinorUnits]); the discount is its own negative line.
class _PriceSummary extends StatelessWidget {
  const _PriceSummary({required this.quote, required this.strings});

  final CheckoutQuote quote;
  final AppStrings strings;

  String _money(int minor) => formatMinorUnits(
    minor,
    currency: quote.currency,
    locale: strings.localeName,
  );

  @override
  Widget build(BuildContext context) {
    final voucher = quote.voucher;
    return OmrCard(
      key: const ValueKey('checkout-price-summary'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          _Row(
            key: const ValueKey('checkout-price-row'),
            label: strings.checkoutPrice,
            value: _money(quote.priceMinor),
          ),
          if (voucher != null) ...[
            const SizedBox(height: AppSpacing.xs),
            _Row(
              key: const ValueKey('checkout-discount-row'),
              label: strings.checkoutVoucherLine(
                voucher.code,
                _percent(voucher),
              ),
              value: _money(-quote.discountMinor.abs()),
              valueColor: AppColors.success,
            ),
          ],
          const Divider(height: AppSpacing.lg),
          Row(
            crossAxisAlignment: CrossAxisAlignment.baseline,
            textBaseline: TextBaseline.alphabetic,
            children: [
              Expanded(
                child: Text(strings.checkoutTotalDue, style: AppText.title),
              ),
              const SizedBox(width: AppSpacing.sm),
              Flexible(
                child: OmrMetalText(
                  _money(quote.finalMinor),
                  key: const ValueKey('checkout-final'),
                  style: AppText.stat,
                  gradient: AppGradients.silver,
                  maxLines: 1,
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }

  String _percent(AppliedVoucher voucher) {
    final label = voucher.percentLabel;
    return strings.localeName == 'ar'
        ? label.replaceAllMapped(
            RegExp('[0-9]'),
            (m) => '٠١٢٣٤٥٦٧٨٩'[int.parse(m[0]!)],
          )
        : label;
  }
}

class _Row extends StatelessWidget {
  const _Row({
    required this.label,
    required this.value,
    this.valueColor,
    super.key,
  });

  final String label;
  final String value;
  final Color? valueColor;

  @override
  Widget build(BuildContext context) {
    return Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Expanded(child: Text(label, style: AppText.body)),
        const SizedBox(width: AppSpacing.sm),
        Flexible(
          child: Text(
            value,
            style: AppText.body.copyWith(
              color: valueColor ?? AppColors.white,
              fontFeatures: kTabularFigures,
            ),
          ),
        ),
      ],
    );
  }
}

/// The TEST payment step: no card fields of any kind, just two buttons that
/// ask the server to complete the pending test payment.
class _TestPayment extends StatelessWidget {
  const _TestPayment({
    required this.declined,
    required this.busy,
    required this.onSimulate,
  });

  final bool declined;
  final bool busy;
  final void Function(MockOutcome outcome) onSimulate;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    return OmrCard(
      key: const ValueKey('checkout-test-payment'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Text(strings.checkoutTestTitle, style: AppText.title),
          const SizedBox(height: AppSpacing.sm),
          TestModeBanner(
            key: const ValueKey('checkout-test-banner'),
            text: strings.checkoutTestBanner,
          ),
          if (declined) ...[
            const SizedBox(height: AppSpacing.sm),
            _Message(
              key: const ValueKey('checkout-declined'),
              text: strings.checkoutDeclined,
              color: AppColors.danger,
            ),
          ],
          const SizedBox(height: AppSpacing.md),
          OmrButton(
            key: const ValueKey('checkout-simulate-success'),
            label: strings.checkoutSimulateSuccess,
            icon: AppIcons.checkCircle,
            loading: busy,
            onPressed: busy ? null : () => onSimulate(MockOutcome.success),
          ),
          const SizedBox(height: AppSpacing.xs),
          OmrButton(
            key: const ValueKey('checkout-simulate-decline'),
            label: strings.checkoutSimulateDecline,
            icon: AppIcons.cancelCircle,
            variant: OmrButtonVariant.secondary,
            onPressed: busy ? null : () => onSimulate(MockOutcome.decline),
          ),
        ],
      ),
    );
  }
}

class _Success extends StatelessWidget {
  const _Success({
    required this.plan,
    required this.receiptNumber,
    required this.onDone,
  });

  final CheckoutPlanPreview plan;
  final String? receiptNumber;
  final VoidCallback? onDone;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    return OmrCard(
      key: const ValueKey('checkout-success'),
      metal: true,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          const Center(
            child: Icon(
              AppIcons.checkCircle,
              color: AppColors.success,
              size: AppIconSizes.xl,
            ),
          ),
          const SizedBox(height: AppSpacing.md),
          Text(
            strings.checkoutSuccessTitle,
            style: AppText.title,
            textAlign: TextAlign.center,
          ),
          const SizedBox(height: AppSpacing.xs),
          Text(plan.name, style: AppText.body, textAlign: TextAlign.center),
          const SizedBox(height: AppSpacing.xs),
          Text(
            strings.checkoutSuccessBody,
            style: AppText.secondary,
            textAlign: TextAlign.center,
          ),
          if (receiptNumber?.isNotEmpty == true) ...[
            const SizedBox(height: AppSpacing.xs),
            Text(
              strings.checkoutReceipt(receiptNumber!),
              key: const ValueKey('checkout-receipt'),
              style: AppText.caption,
              textAlign: TextAlign.center,
            ),
          ],
          if (onDone != null) ...[
            const SizedBox(height: AppSpacing.md),
            OmrButton(
              key: const ValueKey('checkout-done'),
              label: strings.planDone,
              icon: AppIcons.check,
              onPressed: onDone,
            ),
          ],
        ],
      ),
    );
  }
}

/// Standalone checkout page (coach service plans).
class CheckoutScreen extends StatelessWidget {
  const CheckoutScreen({required this.plan, required this.title, super.key});

  final CheckoutPlanPreview plan;
  final String title;

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: Text(title)),
      body: Center(
        child: ConstrainedBox(
          constraints: const BoxConstraints(
            maxWidth: AppBreakpoints.contentMax,
          ),
          child: SingleChildScrollView(
            padding: const EdgeInsets.all(AppSpacing.lg),
            child: CheckoutPanel(
              plan: plan,
              celebrate: false,
              onDone: () => Navigator.of(context).pop(),
            ),
          ),
        ),
      ),
    );
  }
}

/// Collapsed secondary entry for the legacy activation-code flow. Only
/// existing, unexpired codes still work; new ones are no longer issued.
class LegacyCodeEntry extends StatefulWidget {
  const LegacyCodeEntry({required this.child, super.key});

  final Widget child;

  @override
  State<LegacyCodeEntry> createState() => _LegacyCodeEntryState();
}

class _LegacyCodeEntryState extends State<LegacyCodeEntry> {
  bool _open = false;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        OmrButton(
          key: const ValueKey('legacy-code-toggle'),
          label: _open ? strings.legacyCodeHide : strings.legacyCodeEntry,
          variant: OmrButtonVariant.ghost,
          onPressed: () => setState(() => _open = !_open),
        ),
        if (_open) ...[
          Text(strings.legacyCodeNote, style: AppText.caption),
          const SizedBox(height: AppSpacing.sm),
          widget.child,
        ],
      ],
    );
  }
}
