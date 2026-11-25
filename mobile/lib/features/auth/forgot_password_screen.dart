import 'package:flutter/material.dart';

import '../../components/buttons.dart';
import '../../components/common.dart';
import '../../components/states.dart';
import '../../core/api_exception.dart';
import '../../core/app_scope.dart';
import '../../design/tokens.dart';
import '../../localization/app_strings.dart';
import '../../localization/connection_strings.dart';
import 'auth_frame.dart';
import 'sign_in_validators.dart';
import '../../design/app_icons.dart';

/// Forgot password: requests a reset email from the backend
/// (POST /auth/forgot-password). The reset itself happens via the emailed link.
class ForgotPasswordScreen extends StatefulWidget {
  const ForgotPasswordScreen({required this.onBackToSignIn, super.key});

  final VoidCallback onBackToSignIn;

  @override
  State<ForgotPasswordScreen> createState() => _ForgotPasswordScreenState();
}

class _ForgotPasswordScreenState extends State<ForgotPasswordScreen> {
  final _formKey = GlobalKey<FormState>();
  final _emailController = TextEditingController();

  bool _loading = false;

  @override
  void dispose() {
    _emailController.dispose();
    super.dispose();
  }

  Future<void> _sendLink(AppStrings strings) async {
    if (!(_formKey.currentState?.validate() ?? false)) return;
    final controller = AppScope.of(context);
    final messenger = ScaffoldMessenger.of(context);
    final connection = ConnectionStrings.of(context);
    setState(() => _loading = true);
    String message = strings.resetSentToast;
    var failed = false;
    try {
      await controller.auth.forgotPassword(email: _emailController.text.trim());
    } on ApiException catch (error) {
      failed = true;
      message = connection.messageFor(error);
    } catch (_) {
      failed = true;
      message = strings.errorGeneric;
    }
    if (!mounted) return;
    setState(() => _loading = false);
    if (failed) {
      showOmrErrorSnack(messenger, message);
    } else {
      messenger.showSnackBar(SnackBar(content: Text(message)));
    }
  }

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);

    return AuthFrame(
      title: strings.forgotPasswordTitle,
      subtitle: strings.forgotPasswordSubtitle,
      leading: IconButton(
        icon: const Icon(AppIcons.arrowBack),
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
                const SizedBox(height: AppSpacing.lg),
                OmrButton(
                  label: strings.sendResetLink,
                  icon: AppIcons.send,
                  loading: _loading,
                  onPressed: _loading ? null : () => _sendLink(strings),
                ),
                const SizedBox(height: AppSpacing.xs),
                OmrButton(
                  label: strings.alreadyHaveAccount,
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
