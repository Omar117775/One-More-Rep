import 'package:flutter/material.dart';

import '../../components/buttons.dart';
import '../../components/common.dart';
import '../../components/otp_widgets.dart';
import '../../core/api_exception.dart';
import '../../core/app_scope.dart';
import '../../design/tokens.dart';
import '../../localization/activation_strings.dart';
import '../../localization/app_strings.dart';
import '../../localization/connection_strings.dart';
import 'auth_frame.dart';
import 'register_screen.dart' show validateNewPasswordField;
import 'sign_in_validators.dart';
import '../../design/app_icons.dart';

/// Forgot password in two steps. Step 1 requests a 6-digit code by email
/// (POST /auth/forgot-password, generic answer). Step 2 sends the code and the
/// new password (POST /auth/reset-password); the backend validates everything.
class ForgotPasswordScreen extends StatefulWidget {
  const ForgotPasswordScreen({required this.onBackToSignIn, super.key});

  final VoidCallback onBackToSignIn;

  @override
  State<ForgotPasswordScreen> createState() => _ForgotPasswordScreenState();
}

class _ForgotPasswordScreenState extends State<ForgotPasswordScreen> {
  /// Client-side cooldown: the server answers generically, so it cannot tell
  /// us when a resend is allowed.
  static const int _resendSeconds = 60;

  final _emailKey = GlobalKey<FormState>();
  final _resetKey = GlobalKey<FormState>();
  final _emailController = TextEditingController();
  final _code = TextEditingController();
  final _password = TextEditingController();
  final _confirm = TextEditingController();
  final _cooldown = ResendCooldown();

  bool _codeStep = false;
  bool _loading = false;
  bool _resending = false;
  bool _obscure = true;
  String? _topError;
  Map<String, List<String>> _serverErrors = const {};

  @override
  void dispose() {
    _emailController.dispose();
    _code.dispose();
    _password.dispose();
    _confirm.dispose();
    _cooldown.dispose();
    super.dispose();
  }

  String? _fieldError(String field) {
    final errors = _serverErrors[field];
    return errors == null || errors.isEmpty ? null : errors.join(' ');
  }

  String _describe(ApiException error, AppStrings strings) {
    if (error.isNetwork) return ConnectionStrings.of(context).messageFor(error);
    if (error.isRateLimited) {
      return requestFailedCodeOfMessage(error.message) == null
          ? error.message
          : strings.otpRateLimited;
    }
    return ConnectionStrings.of(context).messageFor(error);
  }

  /// Sends (or resends) the code. Returns true when the server accepted it.
  Future<bool> _requestCode(AppStrings strings) async {
    final controller = AppScope.of(context);
    final messenger = ScaffoldMessenger.of(context);
    try {
      await controller.auth.forgotPassword(email: _emailController.text.trim());
    } on ApiException catch (error) {
      if (error.isRateLimited) {
        _cooldown.start(error.retryAfterSeconds ?? _resendSeconds);
      }
      if (!mounted) return false;
      setState(() => _topError = _describe(error, strings));
      return false;
    } catch (_) {
      if (!mounted) return false;
      setState(() => _topError = strings.errorGeneric);
      return false;
    }
    if (!mounted) return false;
    _cooldown.start(_resendSeconds);
    messenger.showSnackBar(SnackBar(content: Text(strings.resetCodeSent)));
    return true;
  }

  Future<void> _sendCode(AppStrings strings) async {
    if (!(_emailKey.currentState?.validate() ?? false)) return;
    setState(() {
      _loading = true;
      _topError = null;
    });
    final ok = await _requestCode(strings);
    if (!mounted) return;
    setState(() {
      _loading = false;
      if (ok) _codeStep = true;
    });
  }

  Future<void> _resend(AppStrings strings) async {
    setState(() {
      _resending = true;
      _topError = null;
    });
    await _requestCode(strings);
    if (mounted) setState(() => _resending = false);
  }

  Future<void> _reset(AppStrings strings) async {
    if (!(_resetKey.currentState?.validate() ?? false)) return;
    final controller = AppScope.of(context);
    final messenger = ScaffoldMessenger.of(context);
    FocusScope.of(context).unfocus();
    setState(() {
      _loading = true;
      _topError = null;
      _serverErrors = const {};
    });
    try {
      await controller.auth.resetPassword(
        email: _emailController.text.trim(),
        code: _code.text.trim(),
        password: _password.text,
        passwordConfirmation: _confirm.text,
      );
    } on ApiException catch (error) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        if (error.isValidation && error.fieldErrors.isNotEmpty) {
          final errors = Map<String, List<String>>.of(error.fieldErrors);
          // A rejected password with no server text gets the client fallback.
          final password = errors['password'];
          if (password != null && password.isEmpty ||
              error.code == 'password_breached' ||
              error.code == 'password_compromised') {
            errors['password'] = [strings.passwordBreached];
          }
          _serverErrors = errors;
          const shown = {'code', 'password'};
          final extra = errors.entries
              .where((e) => !shown.contains(e.key))
              .expand((e) => e.value)
              .join(' ');
          _topError = extra.isEmpty ? null : extra;
        } else if (error.isValidation) {
          _topError = strings.resetFailed;
        } else {
          _topError = _describe(error, strings);
        }
      });
      return;
    } catch (_) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        _topError = strings.resetFailed;
      });
      return;
    }
    if (!mounted) return;
    setState(() => _loading = false);
    messenger
      ..hideCurrentSnackBar()
      ..showSnackBar(SnackBar(content: Text(strings.resetSuccess)));
    widget.onBackToSignIn();
  }

  Widget _error() => Padding(
    padding: const EdgeInsets.only(top: AppSpacing.md),
    child: Semantics(
      liveRegion: true,
      child: Text(
        _topError!,
        key: const ValueKey('forgot-error'),
        style: AppText.secondary.copyWith(color: AppColors.danger),
      ),
    ),
  );

  Widget _fieldErrorText(String? text) => text == null
      ? const SizedBox.shrink()
      : Padding(
          padding: const EdgeInsets.only(top: AppSpacing.xxs),
          child: Semantics(
            liveRegion: true,
            child: Text(
              text,
              style: AppText.caption.copyWith(color: AppColors.danger),
            ),
          ),
        );

  Widget _emailStep(AppStrings strings) => Form(
    key: _emailKey,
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
        if (_topError != null) _error(),
        const SizedBox(height: AppSpacing.lg),
        OmrButton(
          label: strings.resetSendCode,
          icon: AppIcons.send,
          loading: _loading,
          onPressed: _loading ? null : () => _sendCode(strings),
        ),
        const SizedBox(height: AppSpacing.xs),
        OmrButton(
          label: strings.alreadyHaveAccount,
          variant: OmrButtonVariant.ghost,
          onPressed: widget.onBackToSignIn,
        ),
      ],
    ),
  );

  Widget _codeStepForm(AppStrings strings) => AutofillGroup(
    child: Form(
      key: _resetKey,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Text(
            _emailController.text.trim(),
            style: AppText.secondary,
            textDirection: TextDirection.ltr,
          ),
          const SizedBox(height: AppSpacing.md),
          OmrOtpField(
            key: const ValueKey('reset-code'),
            controller: _code,
            label: strings.otpCodeLabel,
            emptyMessage: strings.otpCodeInvalidLength,
            enabled: !_loading,
          ),
          _fieldErrorText(_fieldError('code')),
          const SizedBox(height: AppSpacing.md),
          OmrTextField(
            key: const ValueKey('reset-password'),
            label: strings.resetNewPassword,
            controller: _password,
            obscure: _obscure,
            textInputAction: TextInputAction.next,
            autofillHints: const [AutofillHints.newPassword],
            validator: (v) => validateNewPasswordField(v) == null
                ? null
                : strings.registerErrPassword,
            suffixIcon: ExcludeFocusTraversal(
              child: PasswordVisibilityToggle(
                obscured: _obscure,
                onPressed: () => setState(() => _obscure = !_obscure),
              ),
            ),
          ),
          _fieldErrorText(_fieldError('password')),
          const SizedBox(height: AppSpacing.md),
          OmrTextField(
            key: const ValueKey('reset-confirm'),
            label: strings.registerConfirmPassword,
            controller: _confirm,
            obscure: _obscure,
            textInputAction: TextInputAction.done,
            autofillHints: const [AutofillHints.newPassword],
            validator: (v) =>
                v == _password.text ? null : strings.registerErrMismatch,
          ),
          if (_topError != null) _error(),
          const SizedBox(height: AppSpacing.lg),
          OmrButton(
            key: const ValueKey('reset-submit'),
            label: strings.resetSubmit,
            icon: AppIcons.arrowForward,
            loading: _loading,
            onPressed: _loading ? null : () => _reset(strings),
          ),
          const SizedBox(height: AppSpacing.xs),
          OmrResendCodeButton(
            key: const ValueKey('reset-resend'),
            cooldown: _cooldown,
            busy: _resending,
            onPressed: () => _resend(strings),
          ),
          const SizedBox(height: AppSpacing.xs),
          OmrButton(
            label: strings.resetUseOtherEmail,
            variant: OmrButtonVariant.ghost,
            onPressed: _loading
                ? null
                : () => setState(() {
                    _codeStep = false;
                    _topError = null;
                    _serverErrors = const {};
                  }),
          ),
        ],
      ),
    ),
  );

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);

    return AuthFrame(
      title: strings.forgotPasswordTitle,
      subtitle: _codeStep
          ? strings.resetCodeSubtitle
          : strings.forgotPasswordSubtitle,
      leading: IconButton(
        icon: const Icon(AppIcons.arrowBack),
        onPressed: widget.onBackToSignIn,
      ),
      children: [
        OmrCard(
          metal: true,
          child: _codeStep ? _codeStepForm(strings) : _emailStep(strings),
        ),
      ],
    );
  }
}
