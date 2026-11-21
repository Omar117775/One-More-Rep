import 'package:flutter/material.dart';

import '../../components/common.dart';
import '../../design/tokens.dart';
import '../../localization/app_strings.dart';
import '../../design/app_icons.dart';

enum NotificationType { training, subscription, achievement, announcement }

class AppNotification {
  AppNotification({
    required this.id,
    required this.title,
    required this.body,
    required this.timestamp,
    required this.type,
    this.read = false,
  });

  final String id;
  final String title;
  final String body;
  final DateTime timestamp;
  final NotificationType type;
  bool read;
}

/// Notifications Center with read/unread state management.
///
/// There is no backend notifications feed yet, so the screen starts EMPTY and
/// shows its localized empty state. It used to ship four hard-coded demo items
/// ("Spartan Pro … 26 days remaining", an unscheduled workout) that contradicted
/// the user's real data and were English-only (QA D16, 2026-11-11). A real feed
/// can pass [notifications].
class NotificationsScreen extends StatefulWidget {
  const NotificationsScreen({this.notifications = const [], super.key});

  final List<AppNotification> notifications;

  @override
  State<NotificationsScreen> createState() => _NotificationsScreenState();
}

class _NotificationsScreenState extends State<NotificationsScreen> {
  late final List<AppNotification> _notifications = [...widget.notifications];

  void _markAllRead() {
    setState(() {
      for (final n in _notifications) {
        n.read = true;
      }
    });
  }

  void _toggleRead(AppNotification item) {
    setState(() {
      item.read = !item.read;
    });
  }

  IconData _iconForType(NotificationType type) {
    return switch (type) {
      NotificationType.training => AppIcons.workout,
      NotificationType.achievement => AppIcons.trophyActive,
      NotificationType.subscription => AppIcons.verifiedUser,
      NotificationType.announcement => AppIcons.announce,
    };
  }

  Color _colorForType(NotificationType type) {
    return switch (type) {
      NotificationType.training => AppColors.silver,
      NotificationType.achievement => AppColors.success,
      NotificationType.subscription => AppColors.silverMid,
      NotificationType.announcement => AppColors.neutralGray,
    };
  }

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final unreadCount = _notifications.where((n) => !n.read).length;

    return Scaffold(
      backgroundColor: AppColors.deepBlack,
      appBar: AppBar(
        title: Text(strings.notificationsTitle),
        actions: [
          if (unreadCount > 0)
            TextButton(
              onPressed: _markAllRead,
              child: Text(
                strings.notificationsMarkAllRead,
                style: AppText.secondary.copyWith(
                  color: AppColors.silver,
                  fontSize: AppFontSizes.label,
                ),
              ),
            ),
        ],
      ),
      body: SafeArea(
        child: Center(
          child: ConstrainedBox(
            constraints: const BoxConstraints(
              maxWidth: AppBreakpoints.contentMax,
            ),
            child: _notifications.isEmpty
                ? Center(
                    child: Column(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        const Icon(
                          AppIcons.notifications,
                          size: 48,
                          color: AppColors.neutralGray,
                        ),
                        const SizedBox(height: AppSpacing.sm),
                        Text(
                          strings.notificationsEmpty,
                          style: AppText.secondary,
                        ),
                      ],
                    ),
                  )
                : ListView.builder(
                    padding: const EdgeInsets.all(AppSpacing.md),
                    itemCount: _notifications.length,
                    itemBuilder: (context, index) {
                      final item = _notifications[index];
                      final color = _colorForType(item.type);

                      return Padding(
                        padding: const EdgeInsets.only(bottom: AppSpacing.sm),
                        child: OmrCard(
                          onTap: () => _toggleRead(item),
                          child: Row(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Container(
                                padding: const EdgeInsets.all(AppSpacing.sm),
                                decoration: BoxDecoration(
                                  shape: BoxShape.circle,
                                  color: color.withValues(alpha: 0.16),
                                  border: Border.all(
                                    color: color.withValues(alpha: 0.4),
                                  ),
                                ),
                                child: Icon(
                                  _iconForType(item.type),
                                  color: color,
                                  size: 20,
                                ),
                              ),
                              const SizedBox(width: AppSpacing.md),
                              Expanded(
                                child: Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                    Row(
                                      children: [
                                        Expanded(
                                          child: Text(
                                            item.title,
                                            style: AppText.title.copyWith(
                                              fontSize: AppFontSizes.body,
                                              fontWeight: item.read
                                                  ? AppFontWeights.medium
                                                  : AppFontWeights.bold,
                                            ),
                                          ),
                                        ),
                                        if (!item.read)
                                          Container(
                                            width: 8,
                                            height: 8,
                                            decoration: const BoxDecoration(
                                              color: AppColors.silver,
                                              shape: BoxShape.circle,
                                            ),
                                          ),
                                      ],
                                    ),
                                    const SizedBox(height: AppSpacing.xxs),
                                    Text(
                                      item.body,
                                      style: AppText.body.copyWith(
                                        color: item.read
                                            ? AppColors.neutralGray
                                            : AppColors.warmWhite,
                                        fontSize: AppFontSizes.label,
                                        height: 1.35,
                                      ),
                                    ),
                                  ],
                                ),
                              ),
                            ],
                          ),
                        ),
                      );
                    },
                  ),
          ),
        ),
      ),
    );
  }
}
