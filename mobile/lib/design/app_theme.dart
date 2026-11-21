import 'package:flutter/material.dart';

import 'motion/app_page_transitions.dart';
import 'tokens.dart';

/// Builds the canonical dark (primary) theme from centralized tokens.
/// Dark is the brand look; [buildLightAppTheme] stays minimal for a future
/// opt-in.
ThemeData buildAppTheme() => _buildThemeFromTokens(Brightness.dark);

/// Same structure over light neutral surfaces. Opt-in via `themeMode`.
ThemeData buildLightAppTheme() => _buildThemeFromTokens(Brightness.light);

ThemeData _buildThemeFromTokens(Brightness brightness) {
  final isDark = brightness == Brightness.dark;
  final background = isDark ? AppColors.background : AppColorsLight.background;
  final surface = isDark ? AppColors.surface : AppColorsLight.surface;
  final surfaceHigh = isDark
      ? AppColors.surfaceLight
      : AppColorsLight.surfaceLight;
  final textColor = isDark ? AppColors.white : AppColorsLight.text;
  final mutedColor = isDark ? AppColors.muted : AppColorsLight.muted;
  final borderColor = isDark ? AppColors.border : AppColorsLight.border;
  final accentText = isDark ? AppColors.silver : AppColorsLight.accent;

  final base = ThemeData(
    useMaterial3: true,
    brightness: brightness,
    scaffoldBackgroundColor: background,
    fontFamily: AppFonts.body,
    splashFactory: InkSparkle.splashFactory,
  );

  final colorScheme = base.colorScheme.copyWith(
    brightness: brightness,
    primary: AppColors.gold,
    onPrimary: AppColors.onAccent,
    secondary: isDark ? AppColors.silver : AppColors.bronze,
    onSecondary: AppColors.onAccent,
    surface: surface,
    onSurface: textColor,
    error: AppColors.danger,
    onError: AppColors.onAccent,
    outline: borderColor,
    surfaceTint: AppColors.transparent,
  );

  TextStyle tinted(TextStyle style, [Color? color]) =>
      style.copyWith(color: color ?? textColor);

  final textTheme = base.textTheme
      .apply(
        bodyColor: textColor,
        displayColor: textColor,
        fontFamily: AppFonts.body,
      )
      .copyWith(
        displayLarge: tinted(AppText.display),
        displayMedium: tinted(AppText.display),
        headlineLarge: tinted(AppText.headline),
        headlineMedium: tinted(AppText.headline),
        titleLarge: tinted(AppText.title),
        titleMedium: tinted(AppText.title),
        bodyMedium: tinted(AppText.body),
        bodySmall: tinted(AppText.secondary, mutedColor),
        labelSmall: tinted(AppText.caption, mutedColor),
      );

  RoundedRectangleBorder shape(double radius) =>
      RoundedRectangleBorder(borderRadius: BorderRadius.circular(radius));

  OutlineInputBorder inputBorder(Color color, [double width = 1]) =>
      OutlineInputBorder(
        borderRadius: BorderRadius.circular(AppRadii.md),
        borderSide: BorderSide(color: color, width: width),
      );

  return base.copyWith(
    colorScheme: colorScheme,
    textTheme: textTheme,
    inputDecorationTheme: InputDecorationTheme(
      filled: true,
      fillColor: surface,
      hintStyle: tinted(AppText.secondary, mutedColor),
      labelStyle: tinted(AppText.secondary, mutedColor),
      errorStyle: AppText.secondary.copyWith(color: AppColors.danger),
      contentPadding: const EdgeInsets.symmetric(
        horizontal: AppSpacing.md,
        vertical: AppSpacing.sm + AppSpacing.xxs,
      ),
      border: inputBorder(borderColor),
      enabledBorder: inputBorder(borderColor),
      disabledBorder: inputBorder(borderColor.withValues(alpha: 0.5)),
      focusedBorder: inputBorder(AppColors.silver, 1.5),
      errorBorder: inputBorder(AppColors.danger),
      focusedErrorBorder: inputBorder(AppColors.danger, 1.5),
    ),
    dropdownMenuTheme: DropdownMenuThemeData(
      textStyle: tinted(AppText.body),
      menuStyle: MenuStyle(
        backgroundColor: WidgetStatePropertyAll(surfaceHigh),
        shape: WidgetStatePropertyAll(shape(AppRadii.md)),
      ),
    ),
    datePickerTheme: DatePickerThemeData(
      backgroundColor: surfaceHigh,
      surfaceTintColor: AppColors.transparent,
      headerForegroundColor: textColor,
      shape: shape(AppRadii.lg),
    ),
    timePickerTheme: TimePickerThemeData(
      backgroundColor: surface,
      dialBackgroundColor: surfaceHigh,
      hourMinuteColor: surfaceHigh,
    ),
    dialogTheme: DialogThemeData(
      backgroundColor: surfaceHigh,
      surfaceTintColor: AppColors.transparent,
      elevation: 0,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(AppRadii.lg),
        side: BorderSide(color: isDark ? AppColors.borderStrong : borderColor),
      ),
      titleTextStyle: tinted(AppText.title),
      contentTextStyle: tinted(AppText.body),
    ),
    bottomSheetTheme: BottomSheetThemeData(
      backgroundColor: surfaceHigh,
      surfaceTintColor: AppColors.transparent,
      modalBarrierColor: AppColors.barrier,
      showDragHandle: true,
      dragHandleColor: isDark ? AppColors.silverDim : borderColor,
      shape: RoundedRectangleBorder(
        borderRadius: const BorderRadius.vertical(
          top: Radius.circular(AppRadii.lg),
        ),
        side: BorderSide(color: isDark ? AppColors.borderStrong : borderColor),
      ),
    ),
    snackBarTheme: SnackBarThemeData(
      backgroundColor: isDark ? AppColors.surfaceHigh : surfaceHigh,
      contentTextStyle: tinted(AppText.body),
      actionTextColor: AppColors.silver,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(AppRadii.md),
        side: BorderSide(color: borderColor),
      ),
      behavior: SnackBarBehavior.floating,
    ),
    chipTheme: ChipThemeData(
      backgroundColor: surfaceHigh,
      selectedColor: AppColors.silver.withValues(alpha: 0.16),
      disabledColor: surface,
      side: BorderSide(color: borderColor),
      shape: shape(AppRadii.sm),
      labelStyle: tinted(AppText.microLabel.copyWith(fontSize: 12), textColor),
      secondaryLabelStyle: tinted(AppText.microLabel, accentText),
      padding: const EdgeInsets.symmetric(horizontal: AppSpacing.xxs),
      showCheckmark: false,
    ),
    tabBarTheme: TabBarThemeData(
      labelColor: accentText,
      unselectedLabelColor: mutedColor,
      labelStyle: AppText.title.copyWith(fontSize: AppFontSizes.subtitle + 2),
      unselectedLabelStyle: AppText.title.copyWith(
        fontSize: AppFontSizes.subtitle + 2,
      ),
      indicatorColor: AppColors.gold,
      indicatorSize: TabBarIndicatorSize.label,
      dividerColor: borderColor,
      overlayColor: WidgetStatePropertyAll(
        AppColors.silver.withValues(alpha: 0.08),
      ),
    ),
    navigationBarTheme: NavigationBarThemeData(
      backgroundColor: surface,
      surfaceTintColor: AppColors.transparent,
      indicatorColor: AppColors.transparent,
      height: AppNav.barHeight,
      labelTextStyle: WidgetStateProperty.resolveWith(
        (states) => AppText.microLabel.copyWith(
          fontSize: AppFontSizes.caption,
          letterSpacing: 0.3,
          color: states.contains(WidgetState.selected)
              ? accentText
              : mutedColor,
        ),
      ),
    ),
    navigationRailTheme: NavigationRailThemeData(
      backgroundColor: surface,
      indicatorColor: AppColors.transparent,
      selectedIconTheme: IconThemeData(color: accentText),
      unselectedIconTheme: IconThemeData(color: mutedColor),
      selectedLabelTextStyle: AppText.microLabel.copyWith(
        fontSize: AppFontSizes.caption,
        color: accentText,
      ),
      unselectedLabelTextStyle: AppText.microLabel.copyWith(
        fontSize: AppFontSizes.caption,
        color: mutedColor,
      ),
      groupAlignment: -0.9,
    ),
    switchTheme: SwitchThemeData(
      thumbColor: WidgetStateProperty.resolveWith(
        (states) => states.contains(WidgetState.selected)
            ? AppColors.silver
            : (isDark ? AppColors.silverMid : AppColors.muted),
      ),
      trackColor: WidgetStateProperty.resolveWith(
        (states) => states.contains(WidgetState.selected)
            ? AppColors.silver.withValues(alpha: 0.35)
            : borderColor,
      ),
      trackOutlineColor: WidgetStateProperty.resolveWith(
        (states) => states.contains(WidgetState.selected)
            ? AppColors.silver
            : (isDark ? AppColors.borderStrong : borderColor),
      ),
    ),
    sliderTheme: SliderThemeData(
      activeTrackColor: AppColors.silver,
      inactiveTrackColor: borderColor,
      thumbColor: AppColors.silver,
      overlayColor: AppColors.silver.withValues(alpha: 0.16),
      valueIndicatorColor: surfaceHigh,
      trackHeight: 3,
    ),
    listTileTheme: ListTileThemeData(
      iconColor: isDark ? AppColors.silverMid : mutedColor,
      textColor: textColor,
      titleTextStyle: tinted(AppText.body),
      subtitleTextStyle: tinted(AppText.secondary, mutedColor),
      shape: shape(AppRadii.md),
      contentPadding: const EdgeInsets.symmetric(horizontal: AppSpacing.md),
      minVerticalPadding: AppSpacing.xs,
    ),
    checkboxTheme: CheckboxThemeData(
      fillColor: WidgetStateProperty.resolveWith(
        (states) =>
            states.contains(WidgetState.selected) ? AppColors.silver : null,
      ),
      checkColor: const WidgetStatePropertyAll(AppColors.onAccent),
      side: BorderSide(color: isDark ? AppColors.silverDim : mutedColor),
      shape: shape(AppRadii.xs),
    ),
    floatingActionButtonTheme: FloatingActionButtonThemeData(
      backgroundColor: AppColors.gold,
      foregroundColor: AppColors.onAccent,
      elevation: 0,
      focusElevation: 0,
      hoverElevation: 0,
      highlightElevation: 0,
      shape: shape(AppRadii.lg),
      extendedTextStyle: AppText.button.copyWith(fontSize: AppFontSizes.body),
    ),
    // Primary: gold. Ink is near-black for AA contrast.
    filledButtonTheme: FilledButtonThemeData(
      style: FilledButton.styleFrom(
        backgroundColor: AppColors.gold,
        foregroundColor: AppColors.onAccent,
        disabledBackgroundColor: borderColor,
        disabledForegroundColor: mutedColor,
        minimumSize: const Size.fromHeight(AppSpacing.touchTarget + 4),
        shape: shape(AppRadii.md),
        textStyle: AppText.button,
      ),
    ),
    // Secondary: silver outline.
    outlinedButtonTheme: OutlinedButtonThemeData(
      style: OutlinedButton.styleFrom(
        foregroundColor: isDark ? AppColors.silver : textColor,
        disabledForegroundColor: mutedColor,
        minimumSize: const Size.fromHeight(AppSpacing.touchTarget),
        side: BorderSide(color: isDark ? AppColors.silverDim : borderColor),
        shape: shape(AppRadii.md),
        textStyle: AppText.button.copyWith(fontSize: AppFontSizes.subtitle),
      ),
    ),
    // Ghost.
    textButtonTheme: TextButtonThemeData(
      style: TextButton.styleFrom(
        foregroundColor: accentText,
        minimumSize: const Size(AppSpacing.touchTarget, AppSpacing.touchTarget),
        shape: shape(AppRadii.md),
        textStyle: AppText.button.copyWith(fontSize: AppFontSizes.subtitle),
      ),
    ),
    iconButtonTheme: IconButtonThemeData(
      style: IconButton.styleFrom(
        minimumSize: const Size(AppSpacing.touchTarget, AppSpacing.touchTarget),
        shape: shape(AppRadii.md),
      ),
    ),
    cardTheme: CardThemeData(
      color: surface,
      surfaceTintColor: AppColors.transparent,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(AppRadii.md),
        side: BorderSide(color: borderColor),
      ),
      elevation: 0,
      margin: EdgeInsets.zero,
    ),
    dividerTheme: DividerThemeData(color: borderColor, thickness: 1, space: 1),
    progressIndicatorTheme: ProgressIndicatorThemeData(
      color: AppColors.silver,
      linearTrackColor: borderColor,
      circularTrackColor: borderColor,
      linearMinHeight: 4,
    ),
    appBarTheme: AppBarTheme(
      backgroundColor: AppColors.transparent,
      surfaceTintColor: AppColors.transparent,
      elevation: 0,
      scrolledUnderElevation: 0,
      centerTitle: false,
      iconTheme: IconThemeData(color: textColor),
      titleTextStyle: tinted(
        AppText.title.copyWith(fontSize: AppFontSizes.titleLarge),
      ),
    ),
    pageTransitionsTheme: const PageTransitionsTheme(
      builders: {
        TargetPlatform.android: AppPageTransitionsBuilder(),
        TargetPlatform.iOS: AppPageTransitionsBuilder(),
        TargetPlatform.macOS: AppPageTransitionsBuilder(),
        TargetPlatform.windows: AppPageTransitionsBuilder(),
        TargetPlatform.linux: AppPageTransitionsBuilder(),
        TargetPlatform.fuchsia: AppPageTransitionsBuilder(),
      },
    ),
  );
}
