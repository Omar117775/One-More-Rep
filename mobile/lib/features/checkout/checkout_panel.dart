import 'package:flutter/material.dart';

import '../../components/buttons.dart';
import '../../components/common.dart';
import '../../components/metal_text.dart';
import '../../components/omr_code_field.dart';
import '../../components/overlays.dart';
import '../../components/status_chip.dart';
import '../../design/app_icons.dart';
import '../../design/tokens.dart';
import '../../localization/app_strings.dart';
import '../../localization/checkout_strings.dart';
import '../../localization/plan_strings.dart';
import '../activation/plan_widgets.dart';
import 'checkout_preview.dart';
import 'checkout_preview_result_screen.dart';

/// Shows the preview-only notice. Payment is not available: this makes no
/// request, starts no transaction and changes no subscription. The secondary
/// buttons open the visual-only success / failure designs.
Future<void> showPaymentPreviewDialog(BuildContext context) {
  final strings = AppStrings.of(context);
  return showOmrDialog<void>(
    context: context,
    builder: (dialogContext) => OmrDialog(
      title: strings.previewDialogTitle,
      content: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Text(
            strings.previewPaymentMessage,
            key: const ValueKey('preview-dialog-message'),
          ),
          const SizedBox(height: AppSpacing.md),
          OmrButton(
            key: const ValueKey('preview-dialog-success'),
            label: strings.previewSuccessButton,
            variant: OmrButtonVariant.secondary,
            onPressed: () {
              Navigator.of(dialogContext).pop();
              CheckoutPreviewResultScreen.push(context, success: true);
            },
          ),
          const SizedBox(height: AppSpacing.xs),
          OmrButton(
            key: const ValueKey('preview-dialog-failure'),
            label: strings.previewFailureButton,
            variant: OmrButtonVariant.secondary,
            onPressed: () {
              Navigator.of(dialogContext).pop();
              CheckoutPreviewResultScreen.push(context, success: false);
            },
          ),
        ],
      ),
      confirmLabel: strings.previewDialogClose,
      onConfirm: () => Navigator.of(dialogContext).pop(),
    ),
  );
}

/// Preview-only checkout for one plan: plan details, payment method tiles,
/// order confirmation and a Pay button. Demonstration only: every payment
/// action shows the preview notice; there is no repository, no request, no
/// card data and no subscription change.
class CheckoutPanel extends StatefulWidget {
  const CheckoutPanel({required this.plan, this.showVoucher = true, super.key});

  final CheckoutPlanPreview plan;
  final bool showVoucher;

  @override
  State<CheckoutPanel> createState() => _CheckoutPanelState();
}

class _CheckoutPanelState extends State<CheckoutPanel> {
  final _voucher = TextEditingController();
  bool _confirming = false;

  @override
  void dispose() {
    _voucher.dispose();
    super.dispose();
  }

  void _preview() => showPaymentPreviewDialog(context);

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final plan = widget.plan;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Align(
          alignment: AlignmentDirectional.centerStart,
          child: OmrStatusChip(
            key: const ValueKey('preview-badge'),
            label: strings.previewBadge,
            color: AppColors.warning,
          ),
        ),
        const SizedBox(height: AppSpacing.sm),
        OmrCard(
          key: const ValueKey('checkout-summary'),
          metal: true,
          child: _confirming
              ? _OrderSummary(plan: plan, strings: strings)
              : _PlanDetails(plan: plan, strings: strings),
        ),
        if (!_confirming && widget.showVoucher) ...[
          const SizedBox(height: AppSpacing.md),
          OmrCard(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Text(strings.checkoutVoucherTitle, style: AppText.title),
                const SizedBox(height: AppSpacing.sm),
                OmrCodeField(
                  key: const ValueKey('checkout-voucher-field'),
                  controller: _voucher,
                  label: strings.checkoutVoucherLabel,
                  emptyMessage: strings.checkoutVoucherEmpty,
                  clearTooltip: strings.planClearCode,
                  onSubmitted: _preview,
                ),
                const SizedBox(height: AppSpacing.sm),
                OmrButton(
                  key: const ValueKey('checkout-voucher-apply'),
                  label: strings.checkoutVoucherApply,
                  variant: OmrButtonVariant.secondary,
                  onPressed: _preview,
                ),
              ],
            ),
          ),
        ],
        const SizedBox(height: AppSpacing.md),
        Text(strings.checkoutMethodTitle, style: AppText.microLabel),
        const SizedBox(height: AppSpacing.xs),
        // Visual only: tapping a tile shows the preview notice.
        _MethodTile(
          key: const ValueKey('checkout-method-card'),
          label: strings.checkoutMethodCard,
          onTap: _preview,
        ),
        const SizedBox(height: AppSpacing.xs),
        _MethodTile(
          key: const ValueKey('checkout-method-wallet'),
          label: strings.checkoutMethodWallet,
          onTap: _preview,
        ),
        const SizedBox(height: AppSpacing.md),
        if (_confirming) ...[
          OmrButton(
            key: const ValueKey('checkout-pay'),
            label: strings.checkoutPay(plan.priceLabel),
            icon: AppIcons.lock,
            onPressed: _preview,
          ),
          const SizedBox(height: AppSpacing.xs),
          OmrButton(
            key: const ValueKey('checkout-back'),
            label: strings.previewBackToDetails,
            icon: AppIcons.arrowBack,
            variant: OmrButtonVariant.ghost,
            onPressed: () => setState(() => _confirming = false),
          ),
        ] else
          OmrButton(
            key: const ValueKey('checkout-review'),
            label: strings.previewReviewOrder,
            icon: AppIcons.arrowForward,
            onPressed: () => setState(() => _confirming = true),
          ),
        const SizedBox(height: AppSpacing.sm),
        Text(
          strings.previewPaymentMessage,
          key: const ValueKey('checkout-preview-note'),
          style: AppText.caption,
        ),
      ],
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
        const SizedBox(height: AppSpacing.sm),
        Wrap(
          crossAxisAlignment: WrapCrossAlignment.end,
          spacing: AppSpacing.sm,
          children: [
            OmrMetalText(
              plan.priceLabel,
              style: AppText.statLarge,
              gradient: AppGradients.silver,
              maxLines: 1,
            ),
            Text(plan.durationLabel, style: AppText.secondary),
          ],
        ),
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

class _OrderSummary extends StatelessWidget {
  const _OrderSummary({required this.plan, required this.strings});

  final CheckoutPlanPreview plan;
  final AppStrings strings;

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Text(strings.previewOrderSummary, style: AppText.microLabel),
        const SizedBox(height: AppSpacing.sm),
        _Row(label: strings.previewPlanLabel, value: plan.name),
        const SizedBox(height: AppSpacing.xs),
        _Row(label: strings.previewDurationLabel, value: plan.durationLabel),
        const SizedBox(height: AppSpacing.xs),
        _Row(label: strings.checkoutPrice, value: plan.priceLabel),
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
                plan.priceLabel,
                key: const ValueKey('checkout-final'),
                style: AppText.stat,
                gradient: AppGradients.silver,
                maxLines: 1,
              ),
            ),
          ],
        ),
      ],
    );
  }
}

class _MethodTile extends StatelessWidget {
  const _MethodTile({required this.label, required this.onTap, super.key});

  final String label;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return OmrCard(
      onTap: onTap,
      child: Row(
        children: [
          const Icon(AppIcons.payments, size: AppIconSizes.md),
          const SizedBox(width: AppSpacing.sm),
          Expanded(child: Text(label, style: AppText.body)),
        ],
      ),
    );
  }
}

class _Row extends StatelessWidget {
  const _Row({required this.label, required this.value});

  final String label;
  final String value;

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
              color: AppColors.white,
              fontFeatures: kTabularFigures,
            ),
          ),
        ),
      ],
    );
  }
}

/// Standalone preview checkout page (coach service plans).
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
            child: CheckoutPanel(plan: plan),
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
