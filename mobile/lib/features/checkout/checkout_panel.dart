import 'package:flutter/material.dart';

import '../../components/buttons.dart';
import '../../components/common.dart';
import '../../components/overlays.dart';
import '../../components/metal_text.dart';
import '../../components/omr_code_field.dart';
import '../../components/segmented_control.dart';
import '../../components/status_chip.dart';
import '../../core/app_scope.dart';
import '../../core/formatters.dart';
import '../../core/legal_links.dart';
import '../../design/app_icons.dart';
import '../../design/tokens.dart';
import '../../localization/app_strings.dart';
import '../../localization/checkout_strings.dart';
import '../../localization/plan_strings.dart';
import '../subscriptions/subscription.dart';
import '../subscriptions/subscription_labels.dart';
import 'checkout_controller.dart';
import 'checkout_models.dart';
import 'checkout_repository.dart';

/// Online checkout for one plan: price, voucher, method, pay, return and
/// status. Everything shown is the backend's quote or payment status; the
/// panel never decides a price, a voucher or whether a payment succeeded.
class CheckoutPanel extends StatefulWidget {
  const CheckoutPanel({
    required this.target,
    this.onSuccess,
    this.onDone,
    this.showVoucher = true,
    this.repository,
    this.launcher,
    this.delay,
    this.newKey,
    super.key,
  });

  final CheckoutTarget target;

  /// Called once when the backend confirms the purchase (refresh state).
  final VoidCallback? onSuccess;

  /// When set, the success card shows a "Done" action that calls it.
  final VoidCallback? onDone;
  final bool showVoucher;

  /// Injection points for tests.
  final CheckoutRepository? repository;
  final ExternalUrlLauncher? launcher;
  final CheckoutPollDelay? delay;
  final String Function()? newKey;

  @override
  State<CheckoutPanel> createState() => _CheckoutPanelState();
}

class _CheckoutPanelState extends State<CheckoutPanel>
    with WidgetsBindingObserver {
  CheckoutController? _controller;
  final _voucher = TextEditingController();

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_controller != null) return;
    _controller = CheckoutController(
      repository: widget.repository ?? AppScope.of(context).checkout,
      target: widget.target,
      onSuccess: widget.onSuccess,
      launcher: widget.launcher,
      delay: widget.delay,
      newKey: widget.newKey,
    )..load();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed) _controller?.onAppResumed();
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    _controller?.dispose();
    _voucher.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final controller = _controller!;
    final strings = AppStrings.of(context);
    return ListenableBuilder(
      listenable: controller,
      builder: (context, _) {
        final quote = controller.quote;
        switch (controller.phase) {
          case CheckoutPhase.loading:
            return const Center(
              child: Padding(
                padding: EdgeInsets.all(AppSpacing.lg),
                child: CircularProgressIndicator(),
              ),
            );
          case CheckoutPhase.success:
            return _SuccessCard(
              strings: strings,
              receipt: controller.receiptNumber,
              activated: quote?.isFree ?? false,
              onDone: widget.onDone,
            );
          case CheckoutPhase.closed:
            return _ClosedCard(controller: controller, strings: strings);
          case CheckoutPhase.pending:
            return _PendingCard(controller: controller, strings: strings);
          case CheckoutPhase.ready:
          case CheckoutPhase.submitting:
            if (quote == null) {
              return _LoadError(controller: controller, strings: strings);
            }
            return _Summary(
              controller: controller,
              quote: quote,
              strings: strings,
              voucher: _voucher,
              showVoucher: widget.showVoucher,
            );
        }
      },
    );
  }
}

String _percent(AppStrings strings, int bp) =>
    formatDecimal(bp / 100, locale: strings.localeName, maxDigits: 2);

String _issueText(AppStrings strings, CheckoutIssue issue) => switch (issue) {
  CheckoutIssue.none => '',
  CheckoutIssue.voucherInvalid => strings.checkoutVoucherInvalid,
  CheckoutIssue.unavailable => strings.checkoutPaymentsUnavailable,
  CheckoutIssue.gateway => strings.checkoutGatewayError,
  CheckoutIssue.network => strings.checkoutNetworkRetry,
  CheckoutIssue.throttled => strings.checkoutThrottled,
  CheckoutIssue.conflict => strings.checkoutConflict,
  CheckoutIssue.forbidden => strings.checkoutForbidden,
  CheckoutIssue.retired => strings.checkoutRetired,
  CheckoutIssue.generic => strings.checkoutGenericError,
};

class _IssueLine extends StatelessWidget {
  const _IssueLine({required this.text, super.key});

  final String text;

  @override
  Widget build(BuildContext context) {
    return Semantics(
      liveRegion: true,
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Icon(
            AppIcons.error,
            size: AppIconSizes.sm,
            color: AppColors.danger,
          ),
          const SizedBox(width: AppSpacing.xs),
          Expanded(
            child: Text(
              text,
              style: AppText.secondary.copyWith(color: AppColors.danger),
            ),
          ),
        ],
      ),
    );
  }
}

class _LoadError extends StatelessWidget {
  const _LoadError({required this.controller, required this.strings});

  final CheckoutController controller;
  final AppStrings strings;

  @override
  Widget build(BuildContext context) {
    final text =
        controller.issue == CheckoutIssue.none ||
            controller.issue == CheckoutIssue.generic
        ? strings.checkoutLoadFailed
        : _issueText(strings, controller.issue);
    return OmrCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          _IssueLine(key: const ValueKey('checkout-load-error'), text: text),
          const SizedBox(height: AppSpacing.md),
          OmrButton(
            key: const ValueKey('checkout-reload'),
            label: strings.checkoutTryAgain,
            variant: OmrButtonVariant.secondary,
            onPressed: controller.load,
          ),
        ],
      ),
    );
  }
}

class _Summary extends StatelessWidget {
  const _Summary({
    required this.controller,
    required this.quote,
    required this.strings,
    required this.voucher,
    required this.showVoucher,
  });

  final CheckoutController controller;
  final CheckoutQuote quote;
  final AppStrings strings;
  final TextEditingController voucher;
  final bool showVoucher;

  String _money(Money value) => formatMinorUnits(
    value.minor,
    currency: value.currency,
    locale: strings.localeName,
  );

  String _methodLabel(PaymentMethod method) =>
      paymentMethodLabel(strings, method);

  @override
  Widget build(BuildContext context) {
    final submitting = controller.phase == CheckoutPhase.submitting;
    final busy = submitting || controller.applying;
    final free = quote.isFree;
    final applied = quote.voucher;
    final issue = controller.issue;
    final payBlocked =
        !free && (quote.methods.isEmpty || controller.method == null);
    // A voucher error belongs under the voucher field, the rest under Pay.
    final voucherIssue = issue == CheckoutIssue.voucherInvalid;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        OmrCard(
          key: const ValueKey('checkout-summary'),
          metal: true,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              _Row(label: strings.checkoutPrice, value: _money(quote.price)),
              if (applied != null) ...[
                const SizedBox(height: AppSpacing.xs),
                _Row(
                  key: const ValueKey('checkout-voucher-line'),
                  label: strings.checkoutVoucherLine(
                    applied.code,
                    _percent(strings, applied.percentBp),
                  ),
                  value: _money(
                    Money(
                      minor: -quote.discount.minor,
                      currency: quote.discount.currency,
                    ),
                  ),
                  positive: true,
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
                      _money(quote.finalAmount),
                      key: const ValueKey('checkout-final'),
                      style: AppText.stat,
                      gradient: AppGradients.silver,
                      maxLines: 1,
                    ),
                  ),
                ],
              ),
              if (free) ...[
                const SizedBox(height: AppSpacing.sm),
                Text(
                  strings.checkoutNothingDue,
                  key: const ValueKey('checkout-nothing-due'),
                  style: AppText.secondary,
                ),
              ],
              const SizedBox(height: AppSpacing.sm),
              Text(strings.checkoutServerNote, style: AppText.caption),
            ],
          ),
        ),
        if (showVoucher) ...[
          const SizedBox(height: AppSpacing.md),
          OmrCard(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Text(strings.checkoutVoucherTitle, style: AppText.title),
                const SizedBox(height: AppSpacing.sm),
                if (applied != null) ...[
                  Row(
                    children: [
                      Expanded(
                        child: Text(
                          strings.checkoutVoucherApplied(
                            applied.code,
                            _percent(strings, applied.percentBp),
                          ),
                          key: const ValueKey('checkout-voucher-applied'),
                          style: AppText.secondary.copyWith(
                            color: AppColors.success,
                          ),
                        ),
                      ),
                      OmrButton(
                        key: const ValueKey('checkout-voucher-remove'),
                        label: strings.checkoutVoucherRemove,
                        variant: OmrButtonVariant.ghost,
                        expand: false,
                        onPressed: busy
                            ? null
                            : () {
                                voucher.clear();
                                controller.removeVoucher();
                              },
                      ),
                    ],
                  ),
                ] else ...[
                  OmrCodeField(
                    key: const ValueKey('checkout-voucher-field'),
                    controller: voucher,
                    label: strings.checkoutVoucherLabel,
                    emptyMessage: strings.checkoutVoucherEmpty,
                    clearTooltip: strings.planClearCode,
                    busy: busy,
                    onSubmitted: () => controller.applyVoucher(voucher.text),
                  ),
                  const SizedBox(height: AppSpacing.sm),
                  OmrButton(
                    key: const ValueKey('checkout-voucher-apply'),
                    label: strings.checkoutVoucherApply,
                    variant: OmrButtonVariant.secondary,
                    loading: controller.applying,
                    onPressed: busy
                        ? null
                        : () => controller.applyVoucher(voucher.text),
                  ),
                ],
                if (voucherIssue) ...[
                  const SizedBox(height: AppSpacing.sm),
                  _IssueLine(
                    key: const ValueKey('checkout-voucher-error'),
                    text: strings.checkoutVoucherInvalid,
                  ),
                ],
              ],
            ),
          ),
        ],
        if (!free && quote.methods.isNotEmpty) ...[
          const SizedBox(height: AppSpacing.md),
          Text(strings.checkoutMethodTitle, style: AppText.microLabel),
          const SizedBox(height: AppSpacing.xs),
          OmrSegmentedControl<PaymentMethod>(
            key: const ValueKey('checkout-methods'),
            segments: [
              for (final method in quote.methods)
                OmrSegment(
                  value: method,
                  label: _methodLabel(method),
                  icon: AppIcons.payments,
                ),
            ],
            selected: controller.method ?? quote.methods.first,
            onChanged: busy ? (_) {} : controller.selectMethod,
          ),
        ],
        if (!free && quote.methods.isEmpty) ...[
          const SizedBox(height: AppSpacing.md),
          _IssueLine(
            key: const ValueKey('checkout-unavailable'),
            text: strings.checkoutPaymentsUnavailable,
          ),
        ],
        const SizedBox(height: AppSpacing.md),
        if (issue != CheckoutIssue.none && !voucherIssue) ...[
          _IssueLine(
            key: const ValueKey('checkout-issue'),
            text: _issueText(strings, issue),
          ),
          const SizedBox(height: AppSpacing.sm),
        ],
        OmrButton(
          key: const ValueKey('checkout-pay'),
          label: free
              ? strings.checkoutActivate
              : strings.checkoutPay(_money(quote.finalAmount)),
          icon: free ? AppIcons.check : AppIcons.lock,
          loading: submitting,
          onPressed: (busy || payBlocked) ? null : controller.submit,
        ),
        if (!free) ...[
          const SizedBox(height: AppSpacing.sm),
          Text(strings.checkoutSecureNote, style: AppText.caption),
        ],
      ],
    );
  }
}

class _Row extends StatelessWidget {
  const _Row({
    required this.label,
    required this.value,
    this.positive = false,
    super.key,
  });

  final String label;
  final String value;
  final bool positive;

  @override
  Widget build(BuildContext context) {
    return Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Expanded(child: Text(label, style: AppText.body)),
        const SizedBox(width: AppSpacing.sm),
        Text(
          value,
          style: AppText.body.copyWith(
            color: positive ? AppColors.success : AppColors.white,
            fontFeatures: kTabularFigures,
          ),
        ),
      ],
    );
  }
}

class _PendingCard extends StatelessWidget {
  const _PendingCard({required this.controller, required this.strings});

  final CheckoutController controller;
  final AppStrings strings;

  @override
  Widget build(BuildContext context) {
    return OmrCard(
      key: const ValueKey('checkout-pending'),
      metal: true,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          const Center(
            child: Icon(
              AppIcons.timer,
              color: AppColors.warning,
              size: AppIconSizes.xl,
            ),
          ),
          const SizedBox(height: AppSpacing.sm),
          Text(
            strings.checkoutPendingTitle,
            style: AppText.title,
            textAlign: TextAlign.center,
          ),
          const SizedBox(height: AppSpacing.xs),
          Text(strings.checkoutPendingBody, style: AppText.secondary),
          if (controller.launchFailed) ...[
            const SizedBox(height: AppSpacing.sm),
            _IssueLine(
              key: const ValueKey('checkout-launch-failed'),
              text: strings.checkoutLaunchFailed,
            ),
          ],
          if (controller.lastAttemptDeclined) ...[
            const SizedBox(height: AppSpacing.sm),
            Text(
              strings.checkoutAttemptDeclined,
              key: const ValueKey('checkout-declined'),
              style: AppText.secondary.copyWith(color: AppColors.warning),
            ),
          ],
          if (controller.statusUnreachable) ...[
            const SizedBox(height: AppSpacing.sm),
            _IssueLine(
              key: const ValueKey('checkout-status-network'),
              text: strings.checkoutStatusNetwork,
            ),
          ],
          if (controller.pollingPaused) ...[
            const SizedBox(height: AppSpacing.sm),
            Text(
              strings.checkoutStillProcessing,
              key: const ValueKey('checkout-still-processing'),
              style: AppText.secondary,
            ),
          ] else if (controller.checking) ...[
            const SizedBox(height: AppSpacing.sm),
            Text(strings.checkoutChecking, style: AppText.caption),
          ],
          const SizedBox(height: AppSpacing.md),
          OmrButton(
            key: const ValueKey('checkout-check-status'),
            label: strings.checkoutCheckStatus,
            icon: AppIcons.check,
            loading: controller.checking,
            onPressed: controller.checkNow,
          ),
          const SizedBox(height: AppSpacing.xs),
          OmrButton(
            key: const ValueKey('checkout-open-again'),
            label: strings.checkoutOpenAgain,
            variant: OmrButtonVariant.secondary,
            onPressed: controller.openPaymentPage,
          ),
          if (controller.cancelIssue != CheckoutIssue.none) ...[
            const SizedBox(height: AppSpacing.sm),
            _IssueLine(
              key: const ValueKey('checkout-cancel-issue'),
              text: controller.cancelIssue == CheckoutIssue.conflict
                  ? strings.checkoutCancelNotPossible
                  : _issueText(strings, controller.cancelIssue),
            ),
          ],
          const SizedBox(height: AppSpacing.xs),
          OmrButton(
            key: const ValueKey('checkout-cancel'),
            label: strings.checkoutCancel,
            variant: OmrButtonVariant.ghost,
            loading: controller.canceling,
            onPressed: controller.canceling
                ? null
                : () => _confirmCancel(context),
          ),
        ],
      ),
    );
  }

  Future<void> _confirmCancel(BuildContext context) async {
    final confirmed = await showOmrDialog<bool>(
      context: context,
      builder: (dialogContext) => OmrDialog(
        title: strings.checkoutCancelConfirmTitle,
        message: strings.checkoutCancelConfirmBody,
        confirmLabel: strings.checkoutCancelConfirm,
        onConfirm: () => Navigator.of(dialogContext).pop(true),
        cancelLabel: strings.checkoutCancelKeep,
        onCancel: () => Navigator.of(dialogContext).pop(false),
        destructive: true,
      ),
    );
    if (confirmed == true) await controller.cancelCheckout();
  }
}

class _ClosedCard extends StatelessWidget {
  const _ClosedCard({required this.controller, required this.strings});

  final CheckoutController controller;
  final AppStrings strings;

  @override
  Widget build(BuildContext context) {
    final status = controller.closedStatus;
    final (title, body) = switch (status) {
      PaymentStatus.expired => (
        strings.checkoutExpiredTitle,
        strings.checkoutExpiredBody,
      ),
      PaymentStatus.canceled => (
        strings.checkoutCanceledTitle,
        strings.checkoutCanceledBody,
      ),
      _ => (strings.checkoutFailedTitle, strings.checkoutFailedBody),
    };
    return OmrCard(
      key: const ValueKey('checkout-closed'),
      metal: true,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          const Center(
            child: Icon(
              AppIcons.cancelCircle,
              color: AppColors.danger,
              size: AppIconSizes.xl,
            ),
          ),
          const SizedBox(height: AppSpacing.sm),
          Text(title, style: AppText.title, textAlign: TextAlign.center),
          const SizedBox(height: AppSpacing.xs),
          Text(body, style: AppText.secondary, textAlign: TextAlign.center),
          const SizedBox(height: AppSpacing.md),
          OmrButton(
            key: const ValueKey('checkout-retry'),
            label: strings.checkoutTryAgain,
            icon: AppIcons.arrowForward,
            onPressed: controller.retry,
          ),
        ],
      ),
    );
  }
}

class _SuccessCard extends StatelessWidget {
  const _SuccessCard({
    required this.strings,
    required this.receipt,
    required this.activated,
    this.onDone,
  });

  final AppStrings strings;
  final String? receipt;
  final bool activated;
  final VoidCallback? onDone;

  @override
  Widget build(BuildContext context) {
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
          const SizedBox(height: AppSpacing.sm),
          Text(
            activated
                ? strings.checkoutActivatedTitle
                : strings.checkoutSuccessTitle,
            style: AppText.title,
            textAlign: TextAlign.center,
          ),
          if (receipt != null) ...[
            const SizedBox(height: AppSpacing.sm),
            Center(
              child: OmrStatusChip(
                label: strings.checkoutReceiptNumber(receipt!),
                color: AppColors.success,
              ),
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

/// Standalone checkout page (coach service purchase and any other entry that
/// is not embedded in a plan section). Pops with `true` once confirmed.
class CheckoutScreen extends StatelessWidget {
  const CheckoutScreen({
    required this.target,
    required this.title,
    this.subtitle,
    this.onSuccess,
    this.repository,
    super.key,
  });

  final CheckoutTarget target;
  final String title;
  final String? subtitle;
  final VoidCallback? onSuccess;
  final CheckoutRepository? repository;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    return Scaffold(
      appBar: AppBar(title: Text(title)),
      body: Center(
        child: ConstrainedBox(
          constraints: const BoxConstraints(
            maxWidth: AppBreakpoints.contentMax,
          ),
          child: SingleChildScrollView(
            padding: const EdgeInsets.all(AppSpacing.lg),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                if (subtitle != null) ...[
                  Text(subtitle!, style: AppText.title),
                  const SizedBox(height: AppSpacing.md),
                ],
                CheckoutPanel(
                  target: target,
                  repository: repository,
                  onSuccess: onSuccess,
                  onDone: () => Navigator.of(context).pop(true),
                ),
                const SizedBox(height: AppSpacing.md),
                Text(strings.checkoutServerNote, style: AppText.caption),
              ],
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
