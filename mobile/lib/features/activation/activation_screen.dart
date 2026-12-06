import 'package:flutter/material.dart';

import '../../components/buttons.dart';
import '../../components/common.dart';
import '../../components/omr_code_field.dart';
import '../../core/api_exception.dart';
import '../../core/app_scope.dart';
import '../../core/formatters.dart';
import '../../data/contract/plan_codes_contract.dart';
import '../../design/app_icons.dart';
import '../../design/motion/app_motion.dart';
import '../../design/tokens.dart';
import '../../localization/account_strings.dart';
import '../../localization/activation_strings.dart';
import '../../localization/app_strings.dart';
import '../../localization/plan_strings.dart';
import '../../components/status_chip.dart';
import '../auth/auth_frame.dart';
import '../profile/delete_account_screen.dart';
import '../checkout/checkout_panel.dart';
import 'plan_activation_section.dart';
import 'plan_widgets.dart';

/// Strict activation gate screen (owner decision H). The root gate shows it
/// instead of the shell for every trainee the backend reports as not
/// activated (`none` or `pending`), and after any 403 `activation_required`.
/// The app only displays state and forwards actions: the backend decides.
class ActivationScreen extends StatefulWidget {
  const ActivationScreen({super.key});

  @override
  State<ActivationScreen> createState() => _ActivationScreenState();
}

class _ActivationScreenState extends State<ActivationScreen> {
  final _formKey = GlobalKey<FormState>();
  final _code = TextEditingController();
  bool _started = false;
  bool _redeeming = false;
  bool _emailUnverifiedFromServer = false;
  ActivationPlan? _selected;

  /// Bumped after the email is verified so the plans list reloads.
  int _plansEpoch = 0;

  String? _codeError;

  @override
  void dispose() {
    _code.dispose();
    super.dispose();
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_started) return;
    _started = true;
    _refreshStatus();
  }

  /// Re-reads GET /activation (idempotent) so a request created elsewhere or
  /// an admin activation shows up.
  Future<void> _refreshStatus() async {
    final controller = AppScope.of(context);
    try {
      final info = await controller.activation.status();
      if (!mounted) return;
      controller.updateActivation(info);
    } catch (_) {
      // The cached state from /auth/me stays visible.
    }
  }

  /// Email just verified (code or link): reload /auth/me (done by the card),
  /// /activation and the plans together, without an app restart.
  void _onEmailVerified() {
    setState(() {
      _emailUnverifiedFromServer = false;
      _plansEpoch++;
    });
    _refreshStatus();
  }

  Future<void> _redeem() async {
    if (!(_formKey.currentState?.validate() ?? false)) return;
    final controller = AppScope.of(context);
    final strings = AppStrings.of(context);
    FocusScope.of(context).unfocus();
    setState(() {
      _redeeming = true;
      _codeError = null;
    });
    try {
      await controller.redeemActivationCode(_code.text);
      // The controller now holds the success moment; the screen rebuilds.
    } on ApiException catch (error) {
      if (!mounted) return;
      final kind = classifyRedeemError(error);
      setState(() {
        _redeeming = false;
        if (kind == RedeemFailureKind.emailUnverified) {
          _emailUnverifiedFromServer = true;
        }
        _codeError = redeemFailureText(strings, kind, error);
      });
      return;
    } catch (_) {
      if (!mounted) return;
      setState(() {
        _redeeming = false;
        _codeError = strings.actCodeInvalid;
      });
      return;
    }
    if (mounted) setState(() => _redeeming = false);
  }

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final controller = AppScope.of(context);
    if (controller.activationCelebrating) {
      return _SuccessMoment(
        onContinue: controller.acknowledgeActivation,
        result: controller.lastPlanRedeem,
      );
    }
    final user = controller.user;
    final unverified =
        user?.emailVerified == false || _emailUnverifiedFromServer;
    final selected = _selected;

    return AuthFrame(
      title: strings.actTitle,
      subtitle: strings.actSubtitle,
      children: [
        if (selected == null) ...[
          _WhyCard(strings: strings),
          const SizedBox(height: AppSpacing.md),
          if (unverified) ...[
            VerifyEmailCard(onVerified: _onEmailVerified),
            const SizedBox(height: AppSpacing.md),
          ],
          PlansList(
            key: ValueKey('plans-list-$_plansEpoch'),
            onChoose: (plan) => setState(() => _selected = plan),
          ),
          const SizedBox(height: AppSpacing.lg),
          LegacyCodeEntry(
            child: _CodeCard(
              strings: strings,
              formKey: _formKey,
              controller: _code,
              busy: _redeeming,
              error: _codeError,
              onSubmit: _redeem,
            ),
          ),
        ] else
          PlanActivationSection(
            key: ValueKey('plan-section-${selected.id}'),
            plan: selected,
            onBack: () => setState(() => _selected = null),
          ),
        const SizedBox(height: AppSpacing.md),
        OmrButton(
          label: strings.signOut,
          icon: AppIcons.logout,
          variant: OmrButtonVariant.ghost,
          onPressed: () => controller.signOut(),
        ),
        // D23: accounts that are not activated yet must also be deletable
        // in-app (Google Play account-deletion policy).
        OmrButton(
          key: const ValueKey('activation-delete-account'),
          label: strings.deleteAccountRow,
          icon: AppIcons.trash,
          variant: OmrButtonVariant.ghost,
          onPressed: () => DeleteAccountScreen.push(context),
        ),
      ],
    );
  }
}

class _WhyCard extends StatelessWidget {
  const _WhyCard({required this.strings});

  final AppStrings strings;

  @override
  Widget build(BuildContext context) {
    return OmrCard(
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Icon(
            AppIcons.shield,
            color: AppColors.silver,
            size: AppIconSizes.md,
          ),
          const SizedBox(width: AppSpacing.sm),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(strings.actWhyTitle, style: AppText.title),
                const SizedBox(height: AppSpacing.xs),
                Text(strings.actWhyBody, style: AppText.secondary),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

/// Secondary entry for a code that is not tied to a plan (for example one
/// issued by an admin). The field is ALWAYS editable except while a request
/// is in flight; an unverified email is handled on submit.
class _CodeCard extends StatelessWidget {
  const _CodeCard({
    required this.strings,
    required this.formKey,
    required this.controller,
    required this.busy,
    required this.error,
    required this.onSubmit,
  });

  final AppStrings strings;
  final GlobalKey<FormState> formKey;
  final TextEditingController controller;
  final bool busy;
  final String? error;
  final VoidCallback onSubmit;

  @override
  Widget build(BuildContext context) {
    return OmrCard(
      child: Form(
        key: formKey,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Text(strings.actCodeTitle, style: AppText.title),
            const SizedBox(height: AppSpacing.sm),
            OmrCodeField(
              key: const ValueKey('activation-code'),
              controller: controller,
              label: strings.actCodeLabel,
              emptyMessage: strings.actCodeEmpty,
              clearTooltip: strings.planClearCode,
              busy: busy,
              onSubmitted: onSubmit,
            ),
            if (error != null) ...[
              const SizedBox(height: AppSpacing.sm),
              CodeErrorLine(text: error!),
            ],
            const SizedBox(height: AppSpacing.md),
            OmrButton(
              label: strings.actRedeemCta,
              icon: AppIcons.arrowForward,
              loading: busy,
              onPressed: busy ? null : onSubmit,
            ),
          ],
        ),
      ),
    );
  }
}

/// Success moment after a redemption: a check that settles in (static under
/// reduced motion), then the user enters the app.
class _SuccessMoment extends StatelessWidget {
  const _SuccessMoment({required this.onContinue, this.result});

  final VoidCallback onContinue;

  /// Plan details of the redeemed code, when it was a plan code.
  final PlanRedeemResult? result;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final duration = AppMotion.resolve(context, AppMotion.slow);
    final result = this.result;
    return AuthFrame(
      title: strings.actSuccessTitle,
      subtitle: strings.actSuccessBody,
      children: [
        Center(
          child: TweenAnimationBuilder<double>(
            key: const ValueKey('activation-success'),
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
        if (result != null) ...[
          const SizedBox(height: AppSpacing.md),
          if (result.endsAt != null)
            Center(
              child: OmrStatusChip(
                key: const ValueKey('activation-success-ends'),
                label: strings.planActiveUntil(
                  formatDate(
                    result.endsAt!.toLocal(),
                    locale: strings.localeName,
                  ),
                ),
                color: AppColors.success,
              ),
            ),
          if (result.workout || result.nutrition) ...[
            const SizedBox(height: AppSpacing.sm),
            Center(
              child: PlanServiceBadges(
                workout: result.workout,
                nutrition: result.nutrition,
              ),
            ),
          ],
        ],
        const SizedBox(height: AppSpacing.lg),
        OmrButton(
          label: strings.actEnter,
          icon: AppIcons.arrowForward,
          onPressed: onContinue,
        ),
      ],
    );
  }
}
