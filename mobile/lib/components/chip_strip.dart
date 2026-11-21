import 'package:flutter/material.dart';

import '../design/tokens.dart';

/// One selectable option of an [OmrChipStrip].
class OmrChipOption<T> {
  const OmrChipOption({required this.value, required this.label});

  final T value;
  final String label;
}

/// Horizontally scrolling single-select filter chips with a leading "all"
/// chip (selection `null`). Chip look comes from the theme (graphite, gold
/// edge when selected); the strip starts at the reading-start edge in both
/// LTR and RTL.
class OmrChipStrip<T> extends StatelessWidget {
  const OmrChipStrip({
    required this.allLabel,
    required this.options,
    required this.selected,
    required this.onSelected,
    super.key,
  });

  final String allLabel;
  final List<OmrChipOption<T>> options;
  final T? selected;
  final ValueChanged<T?> onSelected;

  @override
  Widget build(BuildContext context) {
    return SizedBox(
      height: AppSpacing.touchTarget - AppSpacing.xxs,
      child: ListView(
        scrollDirection: Axis.horizontal,
        padding: const EdgeInsets.symmetric(horizontal: AppSpacing.lg),
        children: [
          _chip(allLabel, selected == null, () => onSelected(null)),
          for (final option in options)
            _chip(
              option.label,
              selected == option.value,
              () => onSelected(option.value),
            ),
        ],
      ),
    );
  }

  Widget _chip(String label, bool isSelected, VoidCallback onTap) => Center(
    child: Padding(
      padding: const EdgeInsetsDirectional.only(end: AppSpacing.xs),
      child: ChoiceChip(
        label: Text(label),
        selected: isSelected,
        onSelected: (_) => onTap(),
      ),
    ),
  );
}
