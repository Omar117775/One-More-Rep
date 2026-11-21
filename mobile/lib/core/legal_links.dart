import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:url_launcher/url_launcher.dart';

import '../localization/app_strings.dart';
import 'app_config.dart';

/// Opens a URL in the external browser; returns whether it launched.
typedef ExternalUrlLauncher = Future<bool> Function(Uri uri);

Future<bool> _launchExternal(Uri uri) =>
    launchUrl(uri, mode: LaunchMode.externalApplication);

/// Replaceable in tests so no platform channel is touched.
ExternalUrlLauncher externalUrlLauncher = _launchExternal;

/// The two configured legal pages (never any other URL).
enum LegalLink {
  terms,
  privacy;

  /// Build-time URL (`--dart-define`); empty when not configured.
  String get url => this == terms ? termsUrl : privacyUrl;
}

/// True when [url] is a configured, launchable https URL.
bool isLaunchableLegalUrl(String url) {
  final uri = Uri.tryParse(url.trim());
  return uri != null && uri.scheme == 'https' && uri.host.isNotEmpty;
}

/// Opens [url] (a configured legal URL) in the external browser. Non-https
/// values are never launched. When launching is impossible or fails, the URL
/// is copied to the clipboard and a snackbar says so.
Future<void> openLegalUrl(BuildContext context, String url) async {
  final value = url.trim();
  var launched = false;
  if (isLaunchableLegalUrl(value)) {
    try {
      launched = await externalUrlLauncher(Uri.parse(value));
    } catch (_) {
      launched = false;
    }
  }
  if (launched || value.isEmpty) return;
  await Clipboard.setData(ClipboardData(text: value));
  if (!context.mounted) return;
  ScaffoldMessenger.of(context)
      .showSnackBar(SnackBar(content: Text(AppStrings.of(context).linkCopied)));
}
