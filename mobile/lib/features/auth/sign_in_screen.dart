import 'package:flutter/material.dart';

import '../../components/buttons.dart';
import '../../components/common.dart';
import '../../core/api_exception.dart';
import '../../core/app_scope.dart';
import '../../design/app_icons.dart';
import '../../design/tokens.dart';
import '../../localization/account_strings.dart';
import '../../localization/app_strings.dart';
import '../../localization/connection_strings.dart';
import 'auth_frame.dart';
import '../../localization/activation_strings.dart';
import 'forgot_password_screen.dart';
import 'register_screen.dart';
import 'sign_in_validators.dart';

/// Sign-in gate. Email/password validation, error surfacing and recovery.
/// New trainees register via "Create account"; the "Account access" panel
/// explains how coach/admin accounts are issued.
/// API base URL is resolved automatically from the build environment.
class SignInScreen extends StatefulWidget {
  const SignInScreen({
    this.onSwitchToForgotPassword,
    this.onSwitchToOnboarding,
    this.onCreateAccount,
    super.key,
  });

  final VoidCallback? onSwitchToForgotPassword;
  final VoidCallback? onSwitchToOnboarding;

  /// Opens registration. When null the screen pushes [RegisterScreen] itself.
  final VoidCallback? onCreateAccount;

  @override
  State<SignInScreen> createState() => _SignInScreenState();
}

class _SignInScreenState extends State<SignInScreen> {
  final _formKey = GlobalKey<FormState>();
  final _emailController = TextEditingController();
  final _passwordController = TextEditingController();
  bool _obscurePassword = true;
  bool _loading = false;
  String? _topError;

  @override
  void dispose() {
    _emailController.dispose();
    _passwordController.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    final valid = _formKey.currentState?.validate() ?? false;
    if (!valid) return;
    final controller = AppScope.of(context);
    setState(() {
      _loading = true;
      _topError = null;
    });
    try {
      await controller.signIn(
        email: _emailController.text.trim(),
        password: _passwordController.text,
      );
    } on ApiException catch (error) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        _topError = _describeError(error);
      });
      return;
    } catch (_) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        _topError = AppStrings.of(context).errWrongCredentials;
      });
      return;
    }
    if (mounted) setState(() => _loading = false);
    // Success: AppScope notifies the root gate and AppShell appears.
  }

  String _describeError(ApiException error) =>
      ConnectionStrings.of(context).messageFor(error, login: true);

  void _openForgotPassword() {
    if (widget.onSwitchToForgotPassword != null) {
      widget.onSwitchToForgotPassword!();
    } else {
      Navigator.of(context).push(
        MaterialPageRoute<void>(
          builder: (_) => ForgotPasswordScreen(
            onBackToSignIn: () => Navigator.of(context).pop(),
          ),
        ),
      );
    }
  }

  void _openRegister() {
    if (widget.onCreateAccount != null) {
      widget.onCreateAccount!();
    } else {
      Navigator.of(context).push(
        MaterialPageRoute<void>(
          builder: (_) =>
              RegisterScreen(onBackToSignIn: () => Navigator.of(context).pop()),
        ),
      );
    }
  }

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final topError =
        _topError ??
        (AppScope.of(context).sessionExpired
            ? strings.sessionExpiredMessage
            : null);
    return AuthFrame(
      title: strings.signInTitle,
      subtitle: strings.signInSubtitle,
      children: [
        if (AppScope.of(context).accountDeleted) ...[
          _AccountDeletedNotice(message: strings.accountDeletedNotice),
          const SizedBox(height: AppSpacing.lg),
        ],
        OmrCard(
          metal: true,
          child: Form(
            key: _formKey,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                OmrTextField(
                  label: strings.emailLabel,
                  controller: _emailController,
                  keyboardType: TextInputType.emailAddress,
                  textDirection: TextDirection.ltr,
                  validator: (value) {
                    final code = validateEmailField(value);
                    if (code == null) return null;
                    return strings.errInvalidEmail;
                  },
                ),
                const SizedBox(height: AppSpacing.md),
                OmrTextField(
                  label: strings.passwordLabel,
                  controller: _passwordController,
                  obscure: _obscurePassword,
                  validator: (value) => validatePasswordField(value) == null
                      ? null
                      : strings.errPasswordRequired,
                  suffixIcon: PasswordVisibilityToggle(
                    obscured: _obscurePassword,
                    onPressed: () =>
                        setState(() => _obscurePassword = !_obscurePassword),
                  ),
                ),
                if (topError != null) ...[
                  const SizedBox(height: AppSpacing.md),
                  _AuthError(message: topError),
                ],
                const SizedBox(height: AppSpacing.lg),
                OmrButton(
                  label: strings.signInButton,
                  icon: AppIcons.arrowForward,
                  loading: _loading,
                  onPressed: _loading ? null : _submit,
                ),
                const SizedBox(height: AppSpacing.xs),
                OmrButton(
                  label: strings.forgotPasswordLink,
                  variant: OmrButtonVariant.ghost,
                  onPressed: _openForgotPassword,
                ),
                OmrButton(
                  label: strings.registerCreateAccount,
                  variant: OmrButtonVariant.secondary,
                  onPressed: _loading ? null : _openRegister,
                ),
              ],
            ),
          ),
        ),
        const SizedBox(height: AppSpacing.lg),
        _AccountAccessPanel(
          title: strings.accountAccessTitle,
          body: strings.accountAccessBody,
          note: strings.dontHaveAccount,
        ),
      ],
    );
  }
}

/// Confirmation shown after the account was deleted from the app.
class _AccountDeletedNotice extends StatelessWidget {
  const _AccountDeletedNotice({required this.message});

  final String message;

  @override
  Widget build(BuildContext context) {
    return Semantics(
      liveRegion: true,
      child: Container(
        key: const ValueKey('account-deleted-notice'),
        padding: const EdgeInsets.all(AppSpacing.sm),
        decoration: BoxDecoration(
          color: AppColors.success.withValues(alpha: 0.10),
          borderRadius: BorderRadius.circular(AppRadii.sm),
          border: Border.all(color: AppColors.success.withValues(alpha: 0.5)),
        ),
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            const Icon(
              AppIcons.checkCircle,
              color: AppColors.success,
              size: AppIconSizes.sm,
            ),
            const SizedBox(width: AppSpacing.sm),
            Expanded(child: Text(message, style: AppText.secondary)),
          ],
        ),
      ),
    );
  }
}

class _AuthError extends StatelessWidget {
  const _AuthError({required this.message});

  final String message;

  @override
  Widget build(BuildContext context) {
    return Semantics(
      liveRegion: true,
      child: Container(
        padding: const EdgeInsets.all(AppSpacing.sm),
        decoration: BoxDecoration(
          color: AppColors.danger.withValues(alpha: 0.10),
          borderRadius: BorderRadius.circular(AppRadii.sm),
          border: Border.all(color: AppColors.danger.withValues(alpha: 0.5)),
        ),
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            const Icon(
              AppIcons.error,
              color: AppColors.danger,
              size: AppIconSizes.sm,
            ),
            const SizedBox(width: AppSpacing.sm),
            Expanded(
              child: Text(
                message,
                style: AppText.secondary.copyWith(color: AppColors.danger),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// Explains how accounts are issued and that trainees need activation.
/// Informational only; there is no form here.
class _AccountAccessPanel extends StatelessWidget {
  const _AccountAccessPanel({
    required this.title,
    required this.body,
    required this.note,
  });

  final String title;
  final String body;
  final String note;

  @override
  Widget build(BuildContext context) {
    return DecoratedBox(
      decoration: BoxDecoration(
        borderRadius: BorderRadius.circular(AppRadii.md),
        border: Border.all(color: AppColors.silverDim),
        color: AppColors.surface,
      ),
      child: Padding(
        padding: const EdgeInsets.all(AppSpacing.md),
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
                  Text(
                    title,
                    style: AppText.microLabel.copyWith(color: AppColors.silver),
                  ),
                  const SizedBox(height: AppSpacing.xs),
                  Text(body, style: AppText.secondary),
                  const SizedBox(height: AppSpacing.xs),
                  Text(note, style: AppText.caption),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}
