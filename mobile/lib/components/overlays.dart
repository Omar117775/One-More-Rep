import 'package:flutter/material.dart';

import '../design/tokens.dart';
import 'buttons.dart';

/// Modal bottom sheet in the brand style (graphite surface, 10dp top radius,
/// drag handle come from the theme). Scrolls when content exceeds the
/// viewport and respects the keyboard inset.
Future<T?> showOmrBottomSheet<T>({
  required BuildContext context,
  required Widget Function(BuildContext context) builder,
  String? title,
  bool isScrollControlled = true,
}) {
  return showModalBottomSheet<T>(
    context: context,
    isScrollControlled: isScrollControlled,
    useSafeArea: true,
    builder: (sheetContext) =>
        OmrBottomSheet(title: title, child: builder(sheetContext)),
  );
}

/// Content frame for [showOmrBottomSheet]: optional title, padded, scrollable.
class OmrBottomSheet extends StatelessWidget {
  const OmrBottomSheet({required this.child, this.title, super.key});

  final Widget child;
  final String? title;

  @override
  Widget build(BuildContext context) {
    return SingleChildScrollView(
      padding: EdgeInsetsDirectional.fromSTEB(
        AppSpacing.lg,
        0,
        AppSpacing.lg,
        AppSpacing.lg + MediaQuery.viewInsetsOf(context).bottom,
      ),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (title != null) ...[
            Text(title!, style: AppText.title),
            const SizedBox(height: AppSpacing.md),
          ],
          child,
        ],
      ),
    );
  }
}

/// Brand dialog: title, message/body and up to two actions. Set [destructive]
/// to render the confirm action as a danger button.
class OmrDialog extends StatelessWidget {
  const OmrDialog({
    required this.title,
    this.message,
    this.content,
    this.confirmLabel,
    this.onConfirm,
    this.cancelLabel,
    this.onCancel,
    this.destructive = false,
    super.key,
  });

  final String title;
  final String? message;
  final Widget? content;
  final String? confirmLabel;
  final VoidCallback? onConfirm;
  final String? cancelLabel;
  final VoidCallback? onCancel;
  final bool destructive;

  @override
  Widget build(BuildContext context) {
    return AlertDialog(
      title: Text(title),
      content: SingleChildScrollView(
        child: content ?? (message == null ? null : Text(message!)),
      ),
      actionsOverflowDirection: VerticalDirection.down,
      actions: [
        if (cancelLabel != null)
          OmrButton(
            label: cancelLabel!,
            variant: OmrButtonVariant.ghost,
            expand: false,
            onPressed: onCancel ?? () => Navigator.of(context).maybePop(),
          ),
        if (confirmLabel != null)
          OmrButton(
            label: confirmLabel!,
            variant: destructive
                ? OmrButtonVariant.destructive
                : OmrButtonVariant.primary,
            expand: false,
            onPressed: onConfirm ?? () => Navigator.of(context).maybePop(true),
          ),
      ],
    );
  }
}

Future<T?> showOmrDialog<T>({
  required BuildContext context,
  required Widget Function(BuildContext context) builder,
}) => showDialog<T>(context: context, builder: builder);
