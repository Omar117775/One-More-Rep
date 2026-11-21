import 'package:flutter/material.dart';

import '../../components/buttons.dart';
import '../../components/common.dart';
import '../../components/overlays.dart';
import '../../core/api_exception.dart';
import '../../core/app_scope.dart';
import '../../design/app_icons.dart';
import '../../design/tokens.dart';
import '../../localization/account_strings.dart';
import '../../localization/app_strings.dart';
import '../../localization/connection_strings.dart';

/// Permanent account deletion (store policy). Explains what is deleted and
/// kept, requires the current password and an explicit confirmation, then
/// asks once more. The backend decides everything: every refusal is mapped to
/// localized copy by its error code, never shown as raw server text.
class DeleteAccountScreen extends StatefulWidget {
  const DeleteAccountScreen({super.key});

  static Future<void> push(BuildContext context) => Navigator.of(
    context,
  ).push<void>(MaterialPageRoute(builder: (_) => const DeleteAccountScreen()));

  @override
  State<DeleteAccountScreen> createState() => _DeleteAccountScreenState();
}

class _DeleteAccountScreenState extends State<DeleteAccountScreen> {
  final _password = TextEditingController();
  bool _obscure = true;
  bool _confirmed = false;
  bool _loading = false;
  String? _error;

  @override
  void dispose() {
    _password.dispose();
    super.dispose();
  }

  bool get _ready => _password.text.isNotEmpty && _confirmed && !_loading;

  String _messageFor(ApiException error) {
    final strings = AppStrings.of(context);
    if (error.isNetwork) return ConnectionStrings.of(context).messageFor(error);
    switch (error.statusCode) {
      case 422:
        if (error.fieldErrors.containsKey('password')) {
          return strings.deleteErrPassword;
        }
        if (error.fieldErrors.containsKey('confirm')) {
          return strings.deleteErrConfirm;
        }
        return strings.deleteErrGeneric;
      case 409:
        return switch (error.code) {
          'account_deletion_blocked_relationship' =>
            strings.deleteErrRelationship,
          'account_deletion_blocked_pending_payment' =>
            strings.deleteErrPendingPayment,
          _ => strings.deleteErrGeneric,
        };
      case 403:
        return strings.deleteErrForbidden;
      case 429:
        return strings.deleteErrRateLimited;
      default:
        return strings.deleteErrGeneric;
    }
  }

  Future<void> _submit() async {
    final strings = AppStrings.of(context);
    final controller = AppScope.of(context);
    final confirmed = await showOmrDialog<bool>(
      context: context,
      builder: (dialogContext) => OmrDialog(
        title: strings.deleteAccountDialogTitle,
        message: strings.deleteAccountDialogBody,
        cancelLabel: strings.cancel,
        onCancel: () => Navigator.of(dialogContext).pop(false),
        confirmLabel: strings.deleteAccountButton,
        destructive: true,
        onConfirm: () => Navigator.of(dialogContext).pop(true),
      ),
    );
    if (confirmed != true || !mounted) return;
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      // On success the controller clears the session and the root gate
      // returns to sign-in with the "account deleted" notice.
      await controller.deleteAccount(password: _password.text);
      // D23: when opened from the activation gate the app is already in a
      // blocking state, so the gate does not pop pushed routes; close this
      // screen explicitly (idempotent when the gate already popped it).
      if (mounted) Navigator.of(context).popUntil((route) => route.isFirst);
    } on ApiException catch (error) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        _error = _messageFor(error);
      });
    } catch (_) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        _error = AppStrings.of(context).deleteErrGeneric;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    return Scaffold(
      appBar: AppBar(title: Text(strings.deleteAccountTitle)),
      body: Center(
        child: ConstrainedBox(
          constraints: const BoxConstraints(
            maxWidth: AppBreakpoints.contentMax,
          ),
          child: ListView(
            padding: const EdgeInsets.all(AppSpacing.lg),
            children: [
              OmrCard(
                child: Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    const Icon(
                      AppIcons.error,
                      color: AppColors.danger,
                      size: AppIconSizes.md,
                    ),
                    const SizedBox(width: AppSpacing.sm),
                    Expanded(
                      child: Text(
                        strings.deleteAccountIntro,
                        style: AppText.body,
                      ),
                    ),
                  ],
                ),
              ),
              const SizedBox(height: AppSpacing.lg),
              SectionHeader(title: strings.deleteAccountDeletedHeader),
              Text(strings.deleteAccountDeletedBody, style: AppText.secondary),
              const SizedBox(height: AppSpacing.lg),
              SectionHeader(title: strings.deleteAccountKeptHeader),
              Text(strings.deleteAccountKeptBody, style: AppText.secondary),
              const SizedBox(height: AppSpacing.sm),
              Text(strings.deleteAccountForfeit, style: AppText.secondary),
              const SizedBox(height: AppSpacing.lg),
              OmrTextField(
                key: const ValueKey('delete-password'),
                label: strings.deleteAccountPasswordLabel,
                controller: _password,
                obscure: _obscure,
                enabled: !_loading,
                onChanged: (_) => setState(() {}),
                suffixIcon: PasswordVisibilityToggle(
                  obscured: _obscure,
                  onPressed: () => setState(() => _obscure = !_obscure),
                ),
              ),
              const SizedBox(height: AppSpacing.sm),
              Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Checkbox(
                    key: const ValueKey('delete-confirm'),
                    value: _confirmed,
                    onChanged: _loading
                        ? null
                        : (v) => setState(() => _confirmed = v ?? false),
                  ),
                  Expanded(
                    child: Padding(
                      padding: const EdgeInsets.only(top: AppSpacing.xs),
                      child: Text(
                        strings.deleteAccountConfirmCheck,
                        style: AppText.secondary,
                      ),
                    ),
                  ),
                ],
              ),
              if (_error != null) ...[
                const SizedBox(height: AppSpacing.md),
                Semantics(
                  liveRegion: true,
                  child: Text(
                    _error!,
                    key: const ValueKey('delete-error'),
                    style: AppText.secondary.copyWith(color: AppColors.danger),
                  ),
                ),
              ],
              const SizedBox(height: AppSpacing.lg),
              OmrButton(
                label: strings.deleteAccountButton,
                icon: AppIcons.trash,
                variant: OmrButtonVariant.destructive,
                loading: _loading,
                onPressed: _ready ? _submit : null,
              ),
              const SizedBox(height: AppSpacing.lg),
            ],
          ),
        ),
      ),
    );
  }
}
