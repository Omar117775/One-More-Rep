import 'package:shared_preferences/shared_preferences.dart';

import 'achievement.dart';

/// Remembers which earned badge keys the user has already been shown, so a
/// celebration fires once per new badge. Local only (SharedPreferences).
abstract class AchievementSeenStore {
  /// Keys seen so far; `null` when nothing was ever stored.
  Future<Set<String>?> read();
  Future<void> write(Set<String> keys);
}

const _seenKey = 'omr_seen_achievements';

class PrefsAchievementSeenStore implements AchievementSeenStore {
  @override
  Future<Set<String>?> read() async {
    final prefs = await SharedPreferences.getInstance();
    final list = prefs.getStringList(_seenKey);
    return list?.toSet();
  }

  @override
  Future<void> write(Set<String> keys) async {
    final prefs = await SharedPreferences.getInstance();
    await prefs.setStringList(_seenKey, keys.toList()..sort());
  }
}

class MemoryAchievementSeenStore implements AchievementSeenStore {
  MemoryAchievementSeenStore([this.keys]);

  Set<String>? keys;

  @override
  Future<Set<String>?> read() async => keys;

  @override
  Future<void> write(Set<String> value) async => keys = {...value};
}

/// Badge keys to celebrate now, then persists everything as seen.
///
/// With stored history: earned keys not yet seen. On a first-ever view
/// (nothing stored) only badges the server reports as earned in the last 24
/// hours count, so a reinstall never replays old badges. Storage failures
/// never break the caller.
Future<List<String>> consumeNewMilestones(
  AchievementOverview overview,
  AchievementSeenStore store,
) async {
  try {
    final seen = await store.read();
    final earned = overview.earnedKeys;
    final fresh = seen == null
        ? [
            for (final k in overview.warrior.milestonesLast24h)
              if (earned.contains(k)) k,
          ]
        : [
            for (final k in earned)
              if (!seen.contains(k)) k,
          ];
    await store.write({...?seen, ...earned});
    return fresh;
  } catch (_) {
    return const [];
  }
}
