import 'package:flutter/material.dart';

import '../../components/common.dart';
import '../../core/api_exception.dart';
import '../../core/app_scope.dart';
import '../../design/brand/spartan_emblem.dart';
import '../../design/tokens.dart';
import '../../localization/app_strings.dart';
import 'sign_in_validators.dart';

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
    setState(() => _loading = true);
    String message = strings.resetSentToast;
    try {
      await controller.auth.forgotPassword(email: _emailController.text.trim());
    } on ApiException catch (error) {
      message = error.isValidation ? error.firstFieldError : error.message;
    } catch (_) {
      message = strings.errorGeneric;
    }
    if (!mounted) return;
    setState(() => _loading = false);
    messenger.showSnackBar(
      SnackBar(
        content: Text(message),
        backgroundColor: AppColors.secondaryBlack,
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);

    return Scaffold(
      backgroundColor: AppColors.deepBlack,
      appBar: AppBar(
        backgroundColor: AppColors.transparent,
        elevation: 0,
        leading: IconButton(
          icon: const Icon(Icons.arrow_back),
          onPressed: widget.onBackToSignIn,
        ),
      ),
      body: SafeArea(
        child: Center(
          child: ConstrainedBox(
            constraints: const BoxConstraints(
              maxWidth: AppBreakpoints.contentMax,
            ),
            child: SingleChildScrollView(
              padding: const EdgeInsets.symmetric(horizontal: AppSpacing.lg),
              child: Form(
                key: _formKey,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    Center(
                      child: Container(
                        width: 76,
                        height: 76,
                        alignment: Alignment.center,
                        decoration: BoxDecoration(
                          borderRadius: BorderRadius.circular(AppRadii.lg),
                          boxShadow: [
                            BoxShadow(
                              color: AppColors.metallicGold.withValues(
                                alpha: 0.2,
                              ),
                              blurRadius: 26,
                            ),
                          ],
                        ),
                        child: const SpartanEmblem(size: 72, emphasis: 1.0),
                      ),
                    ),
                    const SizedBox(height: AppSpacing.lg),
                    Text(
                      strings.forgotPasswordTitle,
                      textAlign: TextAlign.center,
                      style: AppText.display.copyWith(
                        fontSize: AppFontSizes.headingLarge,
                        letterSpacing: 1.4,
                      ),
                    ),
                    const SizedBox(height: AppSpacing.xs),
                    Text(
                      strings.forgotPasswordSubtitle,
                      textAlign: TextAlign.center,
                      style: AppText.secondary,
                    ),
                    const SizedBox(height: AppSpacing.xl),

                    // Email input
                    OmrTextField(
                      label: strings.emailLabel,
                      controller: _emailController,
                      keyboardType: TextInputType.emailAddress,
                      validator: (value) {
                        final code = validateEmailField(value);
                        if (code == null) return null;
                        return strings.errInvalidEmail;
                      },
                    ),
                    const SizedBox(height: AppSpacing.md),

                    PrimaryButton(
                      label: strings.sendResetLink,
                      loading: _loading,
                      onPressed: _loading ? null : () => _sendLink(strings),
                    ),

                    const SizedBox(height: AppSpacing.lg),
                    TextButton(
                      onPressed: widget.onBackToSignIn,
                      child: Text(
                        strings.alreadyHaveAccount,
                        style: AppText.secondary.copyWith(
                          color: AppColors.metallicGold,
                          fontWeight: AppFontWeights.semibold,
                        ),
                      ),
                    ),
                  ],
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}
