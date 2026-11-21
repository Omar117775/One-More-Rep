import 'package:flutter/material.dart';

import '../../components/buttons.dart';
import '../../components/common.dart';
import '../../components/omr_code_field.dart';
import '../../design/app_icons.dart';
import '../../design/tokens.dart';
import '../../core/formatters.dart';
import '../../localization/app_strings.dart';
import '../../localization/plan_strings.dart';
import '../coach/coach_models.dart';
import 'subscription.dart';
import 'subscriptions_view_model.dart';

/// Activation-code redemption. The app only forwards the code; every failure
/// (unknown, used, expired, revoked) shows one generic message, and success
/// triggers a status refresh through the view model.
class RedeemCodeCard extends StatefulWidget {
  const RedeemCodeCard({required this.viewModel, super.key});

  final SubscriptionsViewModel viewModel;

  @override
  State<RedeemCodeCard> createState() => _RedeemCodeCardState();
}

class _RedeemCodeCardState extends State<RedeemCodeCard> {
  final _controller = TextEditingController();
  final _formKey = GlobalKey<FormState>();
  String? _message;
  bool _success = false;

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  Future<void> _submit(AppStrings strings) async {
    if (!_formKey.currentState!.validate()) return;
    FocusScope.of(context).unfocus();
    setState(() => _message = null);
    final outcome = await widget.viewModel.redeem(_controller.text);
    if (!mounted) return;
    setState(() {
      _success = outcome == RedeemOutcome.success;
      _message = switch (outcome) {
        RedeemOutcome.success => _successMessage(strings),
        RedeemOutcome.throttled => strings.redeemThrottled,
        RedeemOutcome.network => strings.redeemNetwork,
        RedeemOutcome.invalid || RedeemOutcome.failed => strings.redeemInvalid,
      };
      if (_success) _controller.clear();
    });
  }

  /// A platform code refreshes the subscription; a service code names the
  /// service, coach and end date the server returned.
  String _successMessage(AppStrings strings) {
    final result = widget.viewModel.lastRedeem;
    if (result is! ServiceRedeemResult) return strings.redeemSuccess;
    final endsAt = result.entitlement.endsAt;
    if (endsAt == null) return strings.redeemServiceSuccessGeneric;
    final template = result.entitlement.service == CoachService.workout
        ? strings.redeemServiceWorkoutSuccess
        : strings.redeemServiceNutritionSuccess;
    return template
        .replaceAll(
          '{coach}',
          widget.viewModel.lastRedeemCoachName ??
              strings.redeemServiceCoachFallback,
        )
        .replaceAll(
          '{date}',
          formatDate(endsAt.toLocal(), locale: strings.localeName),
        );
  }

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        SectionHeader(title: strings.voucherSectionHeader),
        OmrCard(
          metal: true,
          child: Form(
            key: _formKey,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                ListenableBuilder(
                  listenable: widget.viewModel,
                  builder: (context, _) => OmrCodeField(
                    key: const ValueKey('voucher-code'),
                    controller: _controller,
                    label: strings.voucherCodeLabel,
                    emptyMessage: strings.redeemEmpty,
                    clearTooltip: strings.planClearCode,
                    busy: widget.viewModel.busy,
                    onSubmitted: () => _submit(strings),
                    onChanged: (_) {
                      if (_message != null) setState(() => _message = null);
                    },
                  ),
                ),
                const SizedBox(height: AppSpacing.sm),
                ListenableBuilder(
                  listenable: widget.viewModel,
                  builder: (context, _) => OmrButton(
                    label: strings.voucherRedeemCta,
                    icon: AppIcons.arrowForward,
                    loading: widget.viewModel.busy,
                    onPressed: () => _submit(strings),
                  ),
                ),
                if (_message != null) ...[
                  const SizedBox(height: AppSpacing.sm),
                  Semantics(
                    liveRegion: true,
                    child: Row(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Icon(
                          _success ? AppIcons.checkCircle : AppIcons.error,
                          size: AppIconSizes.sm,
                          color: _success
                              ? AppColors.success
                              : AppColors.danger,
                        ),
                        const SizedBox(width: AppSpacing.xs),
                        Expanded(
                          child: Text(
                            _message!,
                            style: AppText.secondary.copyWith(
                              color: _success
                                  ? AppColors.success
                                  : AppColors.danger,
                            ),
                          ),
                        ),
                      ],
                    ),
                  ),
                ],
                const SizedBox(height: AppSpacing.sm),
                Text(
                  strings.planCodeSingleUse,
                  key: const ValueKey('redeem-code-single-use'),
                  style: AppText.caption,
                ),
                const SizedBox(height: AppSpacing.xs),
                Text(strings.voucherInfoNote, style: AppText.caption),
              ],
            ),
          ),
        ),
      ],
    );
  }
}
