import 'package:flutter/material.dart';

import '../../components/list_row.dart';
import '../../core/legal_links.dart';
import '../../design/app_icons.dart';
import '../../localization/account_strings.dart';
import '../../localization/app_strings.dart';

/// Privacy Policy and Terms of Service rows. The URLs are the build-time
/// configured legal pages (never invented); a row is disabled with a caption
/// while its URL is empty. Tapping opens the external browser, falling back
/// to copying the link.
class LegalSection extends StatelessWidget {
  const LegalSection({this.privacyUrl, this.termsUrl, super.key});

  /// Optional overrides for tests; default to the configured values.
  final String? privacyUrl;
  final String? termsUrl;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final privacy = privacyUrl ?? LegalLink.privacy.url;
    final terms = termsUrl ?? LegalLink.terms.url;
    return OmrListGroup(
      title: strings.legalSection,
      children: [
        _row(
          context,
          key: const ValueKey('legal-privacy'),
          icon: AppIcons.shield,
          title: strings.legalPrivacyRow,
          url: privacy,
        ),
        _row(
          context,
          key: const ValueKey('legal-terms'),
          icon: AppIcons.book,
          title: strings.legalTermsRow,
          url: terms,
        ),
      ],
    );
  }

  Widget _row(
    BuildContext context, {
    required Key key,
    required IconData icon,
    required String title,
    required String url,
  }) {
    final available = url.trim().isNotEmpty;
    return OmrListRow(
      key: key,
      leadingIcon: icon,
      title: title,
      subtitle: available ? null : AppStrings.of(context).legalUnavailable,
      onTap: available ? () => openLegalUrl(context, url) : null,
    );
  }
}
