import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../design/app_icons.dart';
import '../design/tokens.dart';

/// Keeps what a user can reasonably type or paste into an activation code
/// field: letters, digits, dashes and spaces. Letters are uppercased and any
/// other character is dropped. The server owns the real format (optional
/// `OMR-` prefix, 26-character body) and normalises the value, so nothing
/// here blocks a plausible code from being typed.
class OmrCodeInputFormatter extends TextInputFormatter {
  const OmrCodeInputFormatter();

  /// Longest formatted value: `OMR-` + 26 characters + separators.
  static const int maxLength = 40;

  static bool _keeps(int unit) =>
      (unit >= 0x30 && unit <= 0x39) || // 0-9
      (unit >= 0x41 && unit <= 0x5A) || // A-Z
      (unit >= 0x61 && unit <= 0x7A) || // a-z
      unit == 0x2D || // -
      unit == 0x20; // space

  @override
  TextEditingValue formatEditUpdate(
    TextEditingValue oldValue,
    TextEditingValue newValue,
  ) {
    final text = newValue.text;
    final selection = newValue.selection;
    final out = StringBuffer();
    var base = -1;
    var extent = -1;
    for (var i = 0; i <= text.length; i++) {
      if (i == selection.baseOffset) base = out.length;
      if (i == selection.extentOffset) extent = out.length;
      if (i == text.length) break;
      final unit = text.codeUnitAt(i);
      if (_keeps(unit)) out.writeCharCode(unit);
    }
    var result = out.toString().toUpperCase();
    if (result.length > maxLength) result = result.substring(0, maxLength);
    if (base < 0 || extent < 0) {
      base = extent = result.length;
    }
    return TextEditingValue(
      text: result,
      selection: TextSelection(
        baseOffset: base.clamp(0, result.length),
        extentOffset: extent.clamp(0, result.length),
      ),
    );
  }
}

/// Shared activation / voucher code input. It is ALWAYS editable unless
/// [busy] (a redeem request is in flight): account state such as an
/// unverified email is handled on submit, never by disabling the field.
/// Codes are Latin, so the text is always left-to-right (also in Arabic).
class OmrCodeField extends StatefulWidget {
  const OmrCodeField({
    required this.controller,
    required this.label,
    required this.emptyMessage,
    required this.clearTooltip,
    this.busy = false,
    this.onSubmitted,
    this.onChanged,
    super.key,
  });

  final TextEditingController controller;
  final String label;

  /// Validation text when the field is submitted empty.
  final String emptyMessage;
  final String clearTooltip;

  /// True only while a redeem request is in flight.
  final bool busy;
  final VoidCallback? onSubmitted;
  final ValueChanged<String>? onChanged;

  @override
  State<OmrCodeField> createState() => _OmrCodeFieldState();
}

class _OmrCodeFieldState extends State<OmrCodeField> {
  final _fieldKey = GlobalKey<FormFieldState<String>>();

  void _clear() {
    // reset() empties the controller and drops any validation error.
    _fieldKey.currentState?.reset();
    widget.controller.clear();
    widget.onChanged?.call('');
  }

  @override
  Widget build(BuildContext context) {
    return ValueListenableBuilder<TextEditingValue>(
      valueListenable: widget.controller,
      builder: (context, value, _) {
        final showClear = value.text.isNotEmpty && !widget.busy;
        return TextFormField(
          key: _fieldKey,
          controller: widget.controller,
          enabled: !widget.busy,
          textDirection: TextDirection.ltr,
          textCapitalization: TextCapitalization.characters,
          keyboardType: TextInputType.text,
          textInputAction: TextInputAction.done,
          autocorrect: false,
          enableSuggestions: false,
          autovalidateMode: AutovalidateMode.onUserInteraction,
          inputFormatters: const [OmrCodeInputFormatter()],
          style: AppText.title.copyWith(letterSpacing: 2),
          decoration: InputDecoration(
            labelText: widget.label,
            prefixIcon: const Icon(AppIcons.membership),
            suffixIcon: showClear
                ? IconButton(
                    tooltip: widget.clearTooltip,
                    icon: const Icon(AppIcons.close, size: AppIconSizes.sm),
                    onPressed: _clear,
                  )
                : null,
          ),
          validator: (v) =>
              v == null || v.trim().isEmpty ? widget.emptyMessage : null,
          onChanged: widget.onChanged,
          onFieldSubmitted: (_) => widget.onSubmitted?.call(),
        );
      },
    );
  }
}
