import 'package:flutter/gestures.dart';
import 'package:flutter/material.dart';

import '../../components/buttons.dart';
import '../../components/common.dart';
import '../../core/api_exception.dart';
import '../../core/app_config.dart';
import '../../core/legal_links.dart';
import '../../core/app_scope.dart';
import '../../design/app_icons.dart';
import '../../design/tokens.dart';
import '../../localization/activation_strings.dart';
import '../../localization/app_strings.dart';
import '../../localization/connection_strings.dart';
import '../profile/timezones.dart';
import 'auth_frame.dart';
import 'sign_in_validators.dart';

/// Public trainee registration (owner decision G). Validation mirrors the
/// backend (which stays the authority: 422s are mapped per field, 429 shows a
/// rate-limit message). On success the controller stores the token and the
/// root gate routes the new account to the activation screen.
class RegisterScreen extends StatefulWidget {
  const RegisterScreen({required this.onBackToSignIn, super.key});

  final VoidCallback onBackToSignIn;

  @override
  State<RegisterScreen> createState() => _RegisterScreenState();
}

class _RegisterScreenState extends State<RegisterScreen> {
  final _formKey = GlobalKey<FormState>();
  final _name = TextEditingController();
  final _email = TextEditingController();
  final _password = TextEditingController();
  final _confirm = TextEditingController();
  // Null until the device timezone is known; then the field is omitted and
  // the backend default applies.
  String? _timezone;
  bool _timezoneTouched = false;
  bool _obscure = true;
  bool _accepted = false;
  bool _termsError = false;
  bool _loading = false;
  String? _topError;
  Map<String, List<String>> _serverErrors = const {};

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _loadDeviceTimezone());
  }

  Future<void> _loadDeviceTimezone() async {
    if (!mounted) return;
    final id = await AppScope.of(context).deviceTimezone.localTimezone();
    if (!mounted || _timezoneTouched || id == null || id.trim().isEmpty) {
      return;
    }
    setState(() => _timezone = id.trim());
  }

  @override
  void dispose() {
    _name.dispose();
    _email.dispose();
    _password.dispose();
    _confirm.dispose();
    super.dispose();
  }

  String? _fieldError(String field) {
    final errors = _serverErrors[field];
    return errors == null || errors.isEmpty ? null : errors.join(' ');
  }

  Future<void> _submit() async {
    final strings = AppStrings.of(context);
    final controller = AppScope.of(context);
    final valid = _formKey.currentState?.validate() ?? false;
    setState(() => _termsError = !_accepted);
    if (!valid || !_accepted) return;
    setState(() {
      _loading = true;
      _topError = null;
      _serverErrors = const {};
    });
    try {
      await controller.register(
        name: _name.text.trim(),
        email: _email.text.trim(),
        password: _password.text,
        passwordConfirmation: _confirm.text,
        timezone: _timezone,
        acceptTerms: _accepted,
      );
      // Success: the controller notifies and the root gate shows activation.
      if (mounted) setState(() => _loading = false);
    } on ApiException catch (error) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        if (error.isRateLimited) {
          _topError = strings.registerRateLimited;
        } else if (error.isNetwork) {
          _topError = ConnectionStrings.of(context).messageFor(error);
        } else if (error.isValidation) {
          _serverErrors = error.fieldErrors;
          // Errors for fields without an input (e.g. accept_terms) go on top.
          const shown = {'name', 'email', 'password'};
          final extra = error.fieldErrors.entries
              .where((e) => !shown.contains(e.key))
              .expand((e) => e.value)
              .join(' ');
          _topError = error.fieldErrors.isEmpty
              ? strings.registerFailed
              : (extra.isEmpty ? null : extra);
        } else if (error.type == ApiErrorType.unknown) {
          _topError = strings.registerFailed;
        } else {
          _topError = ConnectionStrings.of(context).messageFor(error);
        }
      });
    } catch (_) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        _topError = strings.registerFailed;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    return AuthFrame(
      title: strings.registerTitle,
      subtitle: strings.registerSubtitle,
      leading: IconButton(
        icon: const Icon(AppIcons.arrowBack),
        tooltip: strings.signInButton,
        onPressed: widget.onBackToSignIn,
      ),
      children: [
        OmrCard(
          metal: true,
          child: Form(
            key: _formKey,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                _FieldWithServerError(
                  error: _fieldError('name'),
                  child: OmrTextField(
                    key: const ValueKey('register-name'),
                    label: strings.registerName,
                    controller: _name,
                    textInputAction: TextInputAction.next,
                    validator: (v) {
                      final length = (v ?? '').trim().length;
                      return length < 2 || length > 120
                          ? strings.registerErrName
                          : null;
                    },
                  ),
                ),
                const SizedBox(height: AppSpacing.md),
                _FieldWithServerError(
                  error: _fieldError('email'),
                  child: OmrTextField(
                    key: const ValueKey('register-email'),
                    label: strings.emailLabel,
                    controller: _email,
                    keyboardType: TextInputType.emailAddress,
                    textDirection: TextDirection.ltr,
                    textInputAction: TextInputAction.next,
                    validator: (v) => validateEmailField(v) == null
                        ? null
                        : strings.errInvalidEmail,
                  ),
                ),
                const SizedBox(height: AppSpacing.md),
                _FieldWithServerError(
                  error: _fieldError('password'),
                  child: OmrTextField(
                    key: const ValueKey('register-password'),
                    label: strings.passwordLabel,
                    controller: _password,
                    obscure: _obscure,
                    textInputAction: TextInputAction.next,
                    validator: (v) => validateNewPasswordField(v) == null
                        ? null
                        : strings.registerErrPassword,
                    // Kept out of keyboard traversal so "Next" goes from the
                    // password to the confirmation (QA D5); still tappable
                    // and announced by screen readers.
                    suffixIcon: ExcludeFocusTraversal(
                      child: PasswordVisibilityToggle(
                        obscured: _obscure,
                        onPressed: () => setState(() => _obscure = !_obscure),
                      ),
                    ),
                  ),
                ),
                const SizedBox(height: AppSpacing.md),
                OmrTextField(
                  key: const ValueKey('register-confirm'),
                  label: strings.registerConfirmPassword,
                  controller: _confirm,
                  obscure: _obscure,
                  textInputAction: TextInputAction.done,
                  validator: (v) =>
                      v == _password.text ? null : strings.registerErrMismatch,
                ),
                const SizedBox(height: AppSpacing.md),
                Text(strings.profileFieldTimezone, style: AppText.caption),
                const SizedBox(height: AppSpacing.xs),
                DropdownButtonFormField<String>(
                  // Keyed by value so a late-resolved device timezone shows.
                  key: ValueKey('register-timezone-${_timezone ?? 'none'}'),
                  initialValue: _timezone,
                  hint: const Text('UTC'),
                  isExpanded: true,
                  items: [
                    for (final zone in {...commonTimezones, ?_timezone})
                      DropdownMenuItem(
                        value: zone,
                        child: Text(zone, overflow: TextOverflow.ellipsis),
                      ),
                  ],
                  onChanged: _loading
                      ? null
                      : (value) => setState(() {
                          _timezoneTouched = true;
                          _timezone = value;
                        }),
                ),
                const SizedBox(height: AppSpacing.md),
                _TermsRow(
                  accepted: _accepted,
                  showError: _termsError,
                  onChanged: (value) => setState(() {
                    _accepted = value;
                    _termsError = false;
                  }),
                ),
                if (_topError != null) ...[
                  const SizedBox(height: AppSpacing.md),
                  Semantics(
                    liveRegion: true,
                    child: Text(
                      _topError!,
                      key: const ValueKey('register-error'),
                      style: AppText.secondary.copyWith(
                        color: AppColors.danger,
                      ),
                    ),
                  ),
                ],
                const SizedBox(height: AppSpacing.lg),
                OmrButton(
                  label: strings.registerCreateAccount,
                  icon: AppIcons.arrowForward,
                  loading: _loading,
                  onPressed: _loading ? null : _submit,
                ),
                const SizedBox(height: AppSpacing.xs),
                OmrButton(
                  label: strings.registerHaveAccount,
                  variant: OmrButtonVariant.ghost,
                  onPressed: widget.onBackToSignIn,
                ),
              ],
            ),
          ),
        ),
      ],
    );
  }
}

/// Mirrors the backend password rule: 10+ characters with letters and numbers.
String? validateNewPasswordField(String? value) {
  final password = value ?? '';
  if (password.length < 10 || password.length > 255) return 'length';
  if (!RegExp(r'[A-Za-z؀-ۿ]').hasMatch(password)) return 'letters';
  if (!RegExp(r'\d').hasMatch(password)) return 'numbers';
  return null;
}

class _FieldWithServerError extends StatelessWidget {
  const _FieldWithServerError({required this.error, required this.child});

  final String? error;
  final Widget child;

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        child,
        if (error != null)
          Padding(
            padding: const EdgeInsets.only(top: AppSpacing.xxs),
            child: Semantics(
              liveRegion: true,
              child: Text(
                error!,
                style: AppText.caption.copyWith(color: AppColors.danger),
              ),
            ),
          ),
      ],
    );
  }
}

/// "I accept the Terms of Service and the Privacy Policy". The labels are
/// links only when TERMS_URL / PRIVACY_URL are configured at build time; no
/// legal URL is ever invented.
class _TermsRow extends StatefulWidget {
  const _TermsRow({
    required this.accepted,
    required this.showError,
    required this.onChanged,
  });

  final bool accepted;
  final bool showError;
  final ValueChanged<bool> onChanged;

  @override
  State<_TermsRow> createState() => _TermsRowState();
}

class _TermsRowState extends State<_TermsRow> {
  final _termsTap = TapGestureRecognizer();
  final _privacyTap = TapGestureRecognizer();

  @override
  void dispose() {
    _termsTap.dispose();
    _privacyTap.dispose();
    super.dispose();
  }

  TextSpan _label(String text, String url, TapGestureRecognizer tap) {
    if (url.isEmpty) return TextSpan(text: text);
    // External browser for https; copy-to-clipboard fallback.
    tap.onTap = () => openLegalUrl(context, url);
    return TextSpan(
      text: text,
      recognizer: tap,
      style: AppText.secondary.copyWith(
        color: AppColors.silverHigh,
        decoration: TextDecoration.underline,
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Checkbox(
              key: const ValueKey('register-terms'),
              value: widget.accepted,
              onChanged: (v) => widget.onChanged(v ?? false),
            ),
            Expanded(
              child: Padding(
                padding: const EdgeInsets.only(top: AppSpacing.xs),
                child: Text.rich(
                  TextSpan(
                    style: AppText.secondary,
                    children: [
                      TextSpan(text: strings.registerAcceptPrefix),
                      _label(strings.registerTermsLabel, termsUrl, _termsTap),
                      TextSpan(text: strings.registerAnd),
                      _label(
                        strings.registerPrivacyLabel,
                        privacyUrl,
                        _privacyTap,
                      ),
                    ],
                  ),
                ),
              ),
            ),
          ],
        ),
        if (widget.showError)
          Semantics(
            liveRegion: true,
            child: Text(
              strings.registerErrTerms,
              style: AppText.caption.copyWith(color: AppColors.danger),
            ),
          ),
      ],
    );
  }
}
