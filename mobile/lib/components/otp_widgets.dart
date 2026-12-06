import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../design/app_icons.dart';
import '../localization/activation_strings.dart';
import '../localization/app_strings.dart';
import 'buttons.dart';
import 'common.dart';

/// Length of the emailed one-time codes.
const int otpCodeLength = 6;

/// Counts down whole seconds for a "resend code" cooldown. The server decides
/// the real limit; this only mirrors it so the button is not tappable early.
class ResendCooldown extends ChangeNotifier {
  Timer? _timer;
  int _seconds = 0;

  int get seconds => _seconds;
  bool get active => _seconds > 0;

  void start(int seconds) {
    _timer?.cancel();
    _seconds = seconds < 0 ? 0 : seconds;
    notifyListeners();
    if (_seconds == 0) return;
    _timer = Timer.periodic(const Duration(seconds: 1), (timer) {
      _seconds--;
      if (_seconds <= 0) {
        _seconds = 0;
        timer.cancel();
      }
      notifyListeners();
    });
  }

  @override
  void dispose() {
    _timer?.cancel();
    super.dispose();
  }
}

/// "0:42" style remaining time.
String formatCooldown(int seconds) =>
    '${seconds ~/ 60}:${(seconds % 60).toString().padLeft(2, '0')}';

/// Six-digit code field: digits only, one-time-code autofill. Place it inside
/// an [AutofillGroup].
class OmrOtpField extends StatelessWidget {
  const OmrOtpField({
    required this.controller,
    required this.label,
    required this.emptyMessage,
    this.enabled = true,
    this.onChanged,
    super.key,
  });

  final TextEditingController controller;
  final String label;
  final String emptyMessage;
  final bool enabled;
  final ValueChanged<String>? onChanged;

  @override
  Widget build(BuildContext context) {
    return OmrTextField(
      label: label,
      controller: controller,
      enabled: enabled,
      keyboardType: TextInputType.number,
      textDirection: TextDirection.ltr,
      maxLength: otpCodeLength,
      inputFormatters: [FilteringTextInputFormatter.digitsOnly],
      autofillHints: const [AutofillHints.oneTimeCode],
      onChanged: onChanged,
      validator: (value) =>
          (value ?? '').trim().length == otpCodeLength ? null : emptyMessage,
    );
  }
}

/// Resend button that shows "Resend code in 0:42" and is disabled while the
/// [cooldown] runs or while [busy].
class OmrResendCodeButton extends StatelessWidget {
  const OmrResendCodeButton({
    required this.cooldown,
    required this.onPressed,
    this.busy = false,
    super.key,
  });

  final ResendCooldown cooldown;
  final VoidCallback onPressed;
  final bool busy;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    return ListenableBuilder(
      listenable: cooldown,
      builder: (context, _) {
        final waiting = cooldown.active;
        return OmrButton(
          label: waiting
              ? strings.otpResendIn(formatCooldown(cooldown.seconds))
              : strings.otpResend,
          icon: AppIcons.send,
          variant: OmrButtonVariant.secondary,
          loading: busy,
          onPressed: (busy || waiting) ? null : onPressed,
        );
      },
    );
  }
}
