import 'package:flutter/material.dart';

import '../../components/common.dart';
import '../../design/tokens.dart';
import '../../localization/app_strings.dart';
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
        RedeemOutcome.success => strings.redeemSuccess,
        RedeemOutcome.throttled => strings.redeemThrottled,
        RedeemOutcome.network => strings.redeemNetwork,
        RedeemOutcome.invalid || RedeemOutcome.failed => strings.redeemInvalid,
      };
      if (_success) _controller.clear();
    });
  }

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        SectionHeader(title: strings.voucherSectionHeader),
        OmrCard(
          child: Form(
            key: _formKey,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                TextFormField(
                  controller: _controller,
                  textCapitalization: TextCapitalization.characters,
                  autocorrect: false,
                  enableSuggestions: false,
                  maxLength: 64,
                  decoration: InputDecoration(
                    labelText: strings.voucherCodeLabel,
                    counterText: '',
                  ),
                  validator: (value) => value == null || value.trim().isEmpty
                      ? strings.redeemEmpty
                      : null,
                  onFieldSubmitted: (_) => _submit(strings),
                ),
                const SizedBox(height: AppSpacing.sm),
                ListenableBuilder(
                  listenable: widget.viewModel,
                  builder: (context, _) => PrimaryButton(
                    label: strings.voucherRedeemCta,
                    loading: widget.viewModel.busy,
                    onPressed: () => _submit(strings),
                  ),
                ),
                if (_message != null) ...[
                  const SizedBox(height: AppSpacing.sm),
                  Text(
                    _message!,
                    style: AppText.secondary.copyWith(
                      color: _success ? AppColors.success : AppColors.danger,
                    ),
                  ),
                ],
                const SizedBox(height: AppSpacing.sm),
                Text(strings.voucherInfoNote, style: AppText.caption),
              ],
            ),
          ),
        ),
      ],
    );
  }
}
