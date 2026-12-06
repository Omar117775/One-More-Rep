import 'package:flutter/material.dart';

import '../../components/buttons.dart';
import '../../components/common.dart';
import '../../components/metal_text.dart';
import '../../components/omr_code_field.dart';
import '../../components/otp_widgets.dart';
import '../../components/status_chip.dart';
import '../../core/api_exception.dart';
import '../../core/app_scope.dart';
import '../../core/formatters.dart';
import '../../data/contract/plan_codes_contract.dart';
import '../../design/app_icons.dart';
import '../../design/motion/app_motion.dart';
import '../../design/tokens.dart';
import '../../localization/activation_strings.dart';
import '../../localization/app_strings.dart';
import '../../localization/connection_strings.dart';
import '../../localization/plan_strings.dart';
import '../checkout/checkout_preview.dart';
import '../checkout/checkout_panel.dart';
import 'plan_widgets.dart';

/// Localized text for a failed redeem. The unverified-email case has no inline
/// text: it opens the verify-email prompt instead.
String? redeemFailureText(
  AppStrings strings,
  RedeemFailureKind kind,
  ApiException error,
) => switch (kind) {
  RedeemFailureKind.emailUnverified => null,
  RedeemFailureKind.planMismatch => strings.planMismatch,
  RedeemFailureKind.throttled => strings.actLockout,
  RedeemFailureKind.network => strings.networkBody(
    error.networkKind ?? NetworkFailureKind.noNetwork,
  ),
  RedeemFailureKind.invalid => strings.actCodeInvalid,
};

/// Inline error under a code field.
class CodeErrorLine extends StatelessWidget {
  const CodeErrorLine({required this.text, super.key});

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
              key: const ValueKey('code-error'),
              style: AppText.secondary.copyWith(color: AppColors.danger),
            ),
          ),
        ],
      ),
    );
  }
}

/// Prompt shown while the email is unverified: enter the emailed 6-digit
/// code, resend it (with a cooldown) or re-check after using the old link.
/// Never blocks code entry.
class VerifyEmailCard extends StatefulWidget {
  const VerifyEmailCard({this.onVerified, super.key});

  /// Called once the email is verified (code accepted, or /auth/me reports
  /// it). Parents reload everything that depends on verification here.
  final VoidCallback? onVerified;

  @override
  State<VerifyEmailCard> createState() => _VerifyEmailCardState();
}

enum _Notice { none, sent, still }

class _VerifyEmailCardState extends State<VerifyEmailCard> {
  final _formKey = GlobalKey<FormState>();
  final _code = TextEditingController();
  final _cooldown = ResendCooldown();
  bool _verifying = false;
  bool _resending = false;
  bool _rechecking = false;
  _Notice _notice = _Notice.none;
  String? _error;

  bool get _busy => _verifying || _resending || _rechecking;

  @override
  void dispose() {
    _code.dispose();
    _cooldown.dispose();
    super.dispose();
  }

  /// Server message first (field `code`, then the message), then a fallback.
  String _describe(ApiException error, AppStrings strings) {
    if (error.isNetwork) return ConnectionStrings.of(context).messageFor(error);
    final field = error.fieldErrors['code'];
    if (field != null && field.isNotEmpty) return field.first;
    final hasMessage =
        error.message.isNotEmpty &&
        requestFailedCodeOfMessage(error.message) == null;
    if (hasMessage) return error.message;
    return error.isRateLimited
        ? strings.otpRateLimited
        : strings.otpVerifyFailed;
  }

  Future<void> _verify() async {
    if (!(_formKey.currentState?.validate() ?? false)) return;
    final controller = AppScope.of(context);
    final strings = AppStrings.of(context);
    FocusScope.of(context).unfocus();
    setState(() {
      _verifying = true;
      _error = null;
      _notice = _Notice.none;
    });
    try {
      await controller.auth.verifyEmailCode(_code.text.trim());
    } on ApiException catch (error) {
      if (!mounted) return;
      setState(() {
        _verifying = false;
        _error = _describe(error, strings);
      });
      return;
    } catch (_) {
      if (!mounted) return;
      setState(() {
        _verifying = false;
        _error = strings.otpVerifyFailed;
      });
      return;
    }
    try {
      await controller.refreshUser();
    } catch (_) {
      // The code was accepted; the parent reloads the state below.
    }
    if (!mounted) return;
    setState(() => _verifying = false);
    widget.onVerified?.call();
  }

  Future<void> _resend() async {
    final controller = AppScope.of(context);
    final strings = AppStrings.of(context);
    setState(() {
      _resending = true;
      _error = null;
      _notice = _Notice.none;
    });
    var notice = _Notice.sent;
    String? error;
    try {
      _cooldown.start(await controller.auth.resendVerification());
    } on ApiException catch (e) {
      notice = _Notice.none;
      error = _describe(e, strings);
      if (e.isRateLimited) _cooldown.start(e.retryAfterSeconds ?? 60);
    } catch (_) {
      notice = _Notice.none;
      error = strings.errorGeneric;
    }
    if (!mounted) return;
    setState(() {
      _resending = false;
      _notice = notice;
      _error = error;
    });
  }

  Future<void> _recheck() async {
    final controller = AppScope.of(context);
    setState(() {
      _rechecking = true;
      _error = null;
    });
    var verified = false;
    try {
      verified = (await controller.refreshUser()).emailVerified != false;
    } catch (_) {
      // Keep the prompt.
    }
    if (!mounted) return;
    setState(() {
      _rechecking = false;
      _notice = verified ? _Notice.none : _Notice.still;
    });
    if (verified) widget.onVerified?.call();
  }

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final message = switch (_notice) {
      _Notice.sent => strings.otpResent,
      _Notice.still => strings.actVerifyStill,
      _Notice.none => null,
    };
    return OmrCard(
      key: const ValueKey('verify-email-prompt'),
      child: AutofillGroup(
        child: Form(
          key: _formKey,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  const Icon(
                    AppIcons.verifiedUser,
                    color: AppColors.warning,
                    size: AppIconSizes.md,
                  ),
                  const SizedBox(width: AppSpacing.sm),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(strings.actVerifyTitle, style: AppText.title),
                        const SizedBox(height: AppSpacing.xs),
                        Text(strings.actVerifyBody, style: AppText.secondary),
                      ],
                    ),
                  ),
                ],
              ),
              const SizedBox(height: AppSpacing.md),
              OmrOtpField(
                key: const ValueKey('verify-code-field'),
                controller: _code,
                label: strings.otpCodeLabel,
                emptyMessage: strings.otpCodeInvalidLength,
                enabled: !_verifying,
              ),
              if (_error != null) ...[
                const SizedBox(height: AppSpacing.sm),
                CodeErrorLine(text: _error!),
              ],
              if (message != null) ...[
                const SizedBox(height: AppSpacing.sm),
                Semantics(
                  liveRegion: true,
                  child: Text(message, style: AppText.caption),
                ),
              ],
              const SizedBox(height: AppSpacing.md),
              OmrButton(
                key: const ValueKey('verify-code-submit'),
                label: strings.otpVerify,
                icon: AppIcons.arrowForward,
                loading: _verifying,
                onPressed: _busy ? null : _verify,
              ),
              const SizedBox(height: AppSpacing.xs),
              OmrResendCodeButton(
                key: const ValueKey('verify-code-resend'),
                cooldown: _cooldown,
                busy: _resending,
                onPressed: _resend,
              ),
              const SizedBox(height: AppSpacing.xs),
              OmrButton(
                label: strings.actVerifyRefresh,
                variant: OmrButtonVariant.ghost,
                loading: _rechecking,
                onPressed: _busy ? null : _recheck,
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// Selected plan and its server-priced checkout (voucher, test-mode payment). A collapsed secondary entry still redeems an EXISTING activation
/// code (legacy): the code plus the selected `plan_id` go to the server.
class PlanActivationSection extends StatefulWidget {
  const PlanActivationSection({
    required this.plan,
    required this.onBack,
    this.celebrate = true,
    this.onDone,
    super.key,
  });

  final ActivationPlan plan;
  final VoidCallback onBack;

  /// True while the account is not activated: on success the activation
  /// screen shows the success moment. False when renewing: this section
  /// shows the success state itself and calls [onDone].
  final bool celebrate;
  final VoidCallback? onDone;

  @override
  State<PlanActivationSection> createState() => _PlanActivationSectionState();
}

class _PlanActivationSectionState extends State<PlanActivationSection> {
  final _formKey = GlobalKey<FormState>();
  final _code = TextEditingController();
  bool _busy = false;
  bool _emailUnverifiedFromServer = false;
  String? _error;
  PlanRedeemResult? _success;

  @override
  void dispose() {
    _code.dispose();
    super.dispose();
  }

  Future<void> _redeem() async {
    if (_busy || !(_formKey.currentState?.validate() ?? false)) return;
    final controller = AppScope.of(context);
    final strings = AppStrings.of(context);
    FocusScope.of(context).unfocus();
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await controller.redeemActivationCode(
        _code.text,
        planId: widget.plan.id,
        celebrate: widget.celebrate,
      );
      if (!mounted) return;
      setState(() {
        _busy = false;
        _success =
            controller.lastPlanRedeem ?? PlanRedeemResult(plan: widget.plan);
      });
    } on ApiException catch (error) {
      if (!mounted) return;
      final kind = classifyRedeemError(error);
      setState(() {
        _busy = false;
        if (kind == RedeemFailureKind.emailUnverified) {
          _emailUnverifiedFromServer = true;
        }
        _error = redeemFailureText(strings, kind, error);
      });
    } catch (_) {
      if (!mounted) return;
      setState(() {
        _busy = false;
        _error = strings.actCodeInvalid;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final plan = widget.plan;
    final success = _success;
    if (success != null) {
      return PlanRedeemSuccess(result: success, onDone: widget.onDone);
    }
    final unverified =
        AppScope.of(context).user?.emailVerified == false ||
        _emailUnverifiedFromServer;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Align(
          alignment: AlignmentDirectional.centerStart,
          child: OmrButton(
            key: const ValueKey('plan-back'),
            label: strings.planBack,
            icon: AppIcons.arrowBack,
            variant: OmrButtonVariant.ghost,
            expand: false,
            onPressed: _busy ? null : widget.onBack,
          ),
        ),
        const SizedBox(height: AppSpacing.sm),
        OmrCard(
          key: const ValueKey('plan-summary'),
          metal: true,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(strings.planYourPlan, style: AppText.microLabel),
              const SizedBox(height: AppSpacing.xs),
              Text(plan.name, style: AppText.title),
              const SizedBox(height: AppSpacing.sm),
              Wrap(
                crossAxisAlignment: WrapCrossAlignment.end,
                spacing: AppSpacing.sm,
                children: [
                  OmrMetalText(
                    planPriceLabel(strings, plan),
                    style: AppText.statLarge,
                    gradient: AppGradients.silver,
                    maxLines: 1,
                  ),
                  Text(
                    planDurationLabel(strings, plan),
                    style: AppText.secondary,
                  ),
                ],
              ),
              if (plan.includesWorkout || plan.includesNutrition) ...[
                const SizedBox(height: AppSpacing.sm),
                PlanServiceBadges(
                  workout: plan.includesWorkout,
                  nutrition: plan.includesNutrition,
                ),
              ],
            ],
          ),
        ),
        const SizedBox(height: AppSpacing.md),
        if (unverified) ...[
          VerifyEmailCard(
            onVerified: () =>
                setState(() => _emailUnverifiedFromServer = false),
          ),
          const SizedBox(height: AppSpacing.md),
        ],
        CheckoutPanel(
          key: ValueKey('checkout-plan-${plan.id}'),
          plan: CheckoutPlanPreview.fromActivationPlan(strings, plan),
          celebrate: widget.celebrate,
          onDone: widget.onDone,
        ),
        const SizedBox(height: AppSpacing.md),
        LegacyCodeEntry(
          child: OmrCard(
            child: Form(
              key: _formKey,
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Text(strings.planCodeTitle, style: AppText.title),
                  const SizedBox(height: AppSpacing.xs),
                  Text(
                    strings.planCodeSingleUse,
                    key: const ValueKey('plan-code-single-use'),
                    style: AppText.caption,
                  ),
                  const SizedBox(height: AppSpacing.sm),
                  OmrCodeField(
                    key: const ValueKey('plan-code'),
                    controller: _code,
                    label: strings.actCodeLabel,
                    emptyMessage: strings.actCodeEmpty,
                    clearTooltip: strings.planClearCode,
                    busy: _busy,
                    onSubmitted: _redeem,
                    onChanged: (_) {
                      if (_error != null) setState(() => _error = null);
                    },
                  ),
                  if (_error != null) ...[
                    const SizedBox(height: AppSpacing.sm),
                    CodeErrorLine(text: _error!),
                  ],
                  const SizedBox(height: AppSpacing.md),
                  OmrButton(
                    key: const ValueKey('plan-redeem'),
                    label: strings.planRedeemCta,
                    icon: AppIcons.arrowForward,
                    loading: _busy,
                    onPressed: _busy ? null : _redeem,
                  ),
                  if (unverified) ...[
                    const SizedBox(height: AppSpacing.sm),
                    Text(strings.planVerifyHint, style: AppText.caption),
                  ],
                ],
              ),
            ),
          ),
        ),
      ],
    );
  }
}

/// Success state of a plan-code redemption: the server's `ends_at` and the
/// services the new subscription includes.
class PlanRedeemSuccess extends StatelessWidget {
  const PlanRedeemSuccess({required this.result, this.onDone, super.key});

  final PlanRedeemResult result;
  final VoidCallback? onDone;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final duration = AppMotion.resolve(context, AppMotion.slow);
    final endsAt = result.endsAt;
    return OmrCard(
      key: const ValueKey('plan-success'),
      metal: true,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Center(
            child: TweenAnimationBuilder<double>(
              tween: Tween(begin: duration == Duration.zero ? 1 : 0.6, end: 1),
              duration: duration,
              curve: AppMotion.settle,
              builder: (context, scale, child) =>
                  Transform.scale(scale: scale, child: child),
              child: const Icon(
                AppIcons.checkCircle,
                color: AppColors.success,
                size: AppIconSizes.xl,
              ),
            ),
          ),
          const SizedBox(height: AppSpacing.md),
          Text(
            strings.planSuccessTitle,
            style: AppText.title,
            textAlign: TextAlign.center,
          ),
          if (result.plan != null) ...[
            const SizedBox(height: AppSpacing.xs),
            Text(
              result.plan!.name,
              style: AppText.body,
              textAlign: TextAlign.center,
            ),
          ],
          if (endsAt != null) ...[
            const SizedBox(height: AppSpacing.sm),
            Center(
              child: OmrStatusChip(
                key: const ValueKey('plan-success-ends'),
                label: strings.planActiveUntil(
                  formatDate(endsAt.toLocal(), locale: strings.localeName),
                ),
                color: AppColors.success,
              ),
            ),
          ],
          if (result.workout || result.nutrition) ...[
            const SizedBox(height: AppSpacing.md),
            Center(
              child: PlanServiceBadges(
                workout: result.workout,
                nutrition: result.nutrition,
              ),
            ),
          ],
          if (onDone != null) ...[
            const SizedBox(height: AppSpacing.md),
            OmrButton(
              key: const ValueKey('plan-done'),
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
