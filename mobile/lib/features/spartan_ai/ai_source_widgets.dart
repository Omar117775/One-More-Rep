import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../../design/app_icons.dart';
import '../../design/tokens.dart';
import '../../localization/ai_strings.dart';
import '../../localization/app_strings.dart';
import 'ai_chat_widgets.dart' show textDirectionFor;
import 'ai_models.dart';

/// Knowledge-base citations under an assistant answer: either the "based on
/// approved sources" indicator with the source list, or a notice that the
/// answer is not grounded. Renders nothing when the knowledge base was not
/// consulted (or on old messages without the keys).
class AiKnowledgeSection extends StatelessWidget {
  const AiKnowledgeSection({required this.message, super.key});

  final AiMessage message;

  @override
  Widget build(BuildContext context) {
    final knowledge = message.knowledge;
    if (knowledge == null) return const SizedBox.shrink();
    final strings = AppStrings.of(context);

    if (!knowledge.used) {
      final text = strings.aiKnowledgeNotice(knowledge.reason);
      return Padding(
        padding: const EdgeInsets.only(top: AppSpacing.xs),
        child: Semantics(
          container: true,
          label: text,
          child: ExcludeSemantics(
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const Padding(
                  padding: EdgeInsets.only(top: AppSpacing.hairline),
                  child: Icon(
                    AppIcons.info,
                    size: AppIconSizes.xs,
                    color: AppColors.warning,
                  ),
                ),
                const SizedBox(width: AppSpacing.xs),
                Expanded(
                  child: Text(
                    text,
                    key: const ValueKey('ai-knowledge-notice'),
                    style: AppText.caption.copyWith(color: AppColors.warning),
                  ),
                ),
              ],
            ),
          ),
        ),
      );
    }

    if (message.sources.isEmpty) return const SizedBox.shrink();
    final indicator = knowledge.degraded
        ? '${strings.aiSourcesBased} ${strings.aiSourcesKeywordOnly}'
        : strings.aiSourcesBased;
    return Padding(
      padding: const EdgeInsets.only(top: AppSpacing.xs),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              const Icon(
                AppIcons.verified,
                size: AppIconSizes.xs,
                color: AppColors.silver,
              ),
              const SizedBox(width: AppSpacing.xs),
              Expanded(
                child: Text(
                  indicator,
                  key: const ValueKey('ai-knowledge-supported'),
                  style: AppText.microLabel,
                ),
              ),
            ],
          ),
          const SizedBox(height: AppSpacing.xs),
          Semantics(
            header: true,
            child: Text(strings.aiSourcesTitle, style: AppText.caption),
          ),
          for (final source in message.sources)
            _AiSourceTile(
              key: ValueKey('ai-source-${source.ref}'),
              source: source,
              language: message.language,
            ),
        ],
      ),
    );
  }
}

class _AiSourceTile extends StatefulWidget {
  const _AiSourceTile({required this.source, this.language, super.key});

  final AiSource source;
  final String? language;

  @override
  State<_AiSourceTile> createState() => _AiSourceTileState();
}

class _AiSourceTileState extends State<_AiSourceTile> {
  bool _open = false;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final source = widget.source;
    final pages = strings.aiSourcePages(source);
    final status = source.cited
        ? strings.aiSourceReferenced
        : strings.aiSourceRelated;
    final subtitle = [
      if (source.publisher.isNotEmpty) source.publisher,
      ?pages,
      status,
    ].join(' · ');
    final direction = textDirectionFor(source.title, language: widget.language);
    final heading = source.heading;
    final url = source.url;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Semantics(
          button: true,
          expanded: _open,
          label: '${source.ref}, ${source.title}, $subtitle',
          child: ExcludeSemantics(
            child: InkWell(
              onTap: () => setState(() => _open = !_open),
              child: ConstrainedBox(
                constraints: const BoxConstraints(
                  minHeight: AppSpacing.touchTarget,
                ),
                child: Row(
                  children: [
                    Text(
                      source.ref,
                      style: AppText.microLabel.copyWith(
                        color: source.cited
                            ? AppColors.silverHigh
                            : AppColors.muted,
                      ),
                    ),
                    const SizedBox(width: AppSpacing.xs),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            source.title,
                            textDirection: direction,
                            maxLines: _open ? null : 2,
                            overflow: _open ? null : TextOverflow.ellipsis,
                            style: AppText.secondary.copyWith(
                              color: source.cited
                                  ? AppColors.silver
                                  : AppColors.muted,
                            ),
                          ),
                          Text(
                            subtitle,
                            textDirection: direction,
                            style: AppText.caption,
                          ),
                        ],
                      ),
                    ),
                    Icon(
                      _open ? AppIcons.chevronBackActive : AppIcons.chevronBack,
                      size: AppIconSizes.xs,
                      color: AppColors.muted,
                    ),
                  ],
                ),
              ),
            ),
          ),
        ),
        if (_open)
          Padding(
            padding: const EdgeInsetsDirectional.only(
              start: AppSpacing.md,
              bottom: AppSpacing.xs,
            ),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                if (heading != null)
                  Text(
                    heading,
                    textDirection: direction,
                    style: AppText.secondary.copyWith(
                      color: AppColors.silverHigh,
                    ),
                  ),
                if (source.excerpt.isNotEmpty)
                  Text(
                    source.excerpt,
                    textDirection: direction,
                    style: AppText.caption,
                  ),
                if (source.license.isNotEmpty)
                  Text(
                    '${strings.aiSourceLicense}: ${source.license}',
                    textDirection: direction,
                    style: AppText.caption,
                  ),
                if (url != null) ...[
                  Text(
                    '${strings.aiSourceLink}: $url',
                    textDirection: TextDirection.ltr,
                    style: AppText.caption,
                  ),
                  TextButton.icon(
                    onPressed: () async {
                      await Clipboard.setData(ClipboardData(text: url));
                      if (!context.mounted) return;
                      ScaffoldMessenger.of(context).showSnackBar(
                        SnackBar(content: Text(strings.linkCopied)),
                      );
                    },
                    icon: const Icon(AppIcons.copy, size: AppIconSizes.sm),
                    label: Text(strings.aiSourceCopyLink),
                  ),
                ],
              ],
            ),
          ),
      ],
    );
  }
}
