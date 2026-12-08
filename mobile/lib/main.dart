import 'dart:async';

import 'package:flutter/material.dart';
import 'package:intl/date_symbol_data_local.dart';

import 'app.dart';
import 'core/app_config.dart';
import 'core/app_controller.dart';
import 'core/locale_store.dart';
import 'design/tokens.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  await initializeDateFormatting('en');
  await initializeDateFormatting('ar');
  try {
    // Resolves (and validates) the API base URL; throws in misconfigured
    // release builds.
    final baseUrl = defaultApiBaseUrl;
    // Apply the saved language before the first frame, so a user who chose
    // English never sees a frame of the Arabic default (AuthGate's
    // loadLocale() then re-applies the same value). Null = Arabic default.
    final savedLanguage = await PrefsLocaleStore().read();
    final controller = AppController(
      baseUrl: baseUrl,
      initialLanguageCode: savedLanguage,
    );
    runApp(OneMoreRepApp(controller: controller));
    controller.sync.start();
    unawaited(controller.connectivity.start());
  } on ApiConfigException catch (error) {
    runApp(_ConfigErrorApp(message: error.message));
  }
}

/// Shown instead of the app when the build configuration is invalid.
class _ConfigErrorApp extends StatelessWidget {
  const _ConfigErrorApp({required this.message});

  final String message;

  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      title: 'One More Rep',
      home: Scaffold(
        body: Center(
          child: Padding(
            padding: const EdgeInsets.all(AppSpacing.lg),
            child: Text(message, textAlign: TextAlign.center),
          ),
        ),
      ),
    );
  }
}
