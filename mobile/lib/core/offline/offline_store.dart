import 'package:shared_preferences/shared_preferences.dart';

/// Tiny string key/value persistence used by the offline layer (read cache and
/// outbox). Every key is namespaced by the signed-in user with [offlineKey].
/// Storage failures never break the caller.
abstract class OfflineStore {
  Future<String?> read(String key);
  Future<void> write(String key, String value);
  Future<void> remove(String key);

  /// Every stored key that starts with [prefix].
  Future<List<String>> keys(String prefix);
}

const _root = 'omr_offline_';

/// Prefix shared by every user's keys.
const offlineAllUsersPrefix = '${_root}u';

/// Key prefix of one user's data, e.g. `omr_offline_u42_`. The trailing
/// separator keeps user 4 and user 42 apart.
String offlineUserPrefix(Object userId) => '${_root}u${userId}_';

/// Key of [name] inside [userId]'s namespace.
String offlineKey(Object userId, String name) =>
    '${offlineUserPrefix(userId)}$name';

/// Global (not per user) pointer to the last signed-in user id, so a cold
/// start without network can find that user's cached profile.
const offlineLastUserKey = '${_root}last_user';

/// Removes every key of [userId] (read cache, outbox, indexes).
Future<void> clearOfflineUser(OfflineStore store, Object userId) async {
  for (final key in await store.keys(offlineUserPrefix(userId))) {
    await store.remove(key);
  }
}

/// [OfflineStore] over SharedPreferences.
class PrefsOfflineStore implements OfflineStore {
  const PrefsOfflineStore();

  @override
  Future<String?> read(String key) async {
    try {
      return (await SharedPreferences.getInstance()).getString(key);
    } catch (_) {
      return null;
    }
  }

  @override
  Future<void> write(String key, String value) async {
    try {
      await (await SharedPreferences.getInstance()).setString(key, value);
    } catch (_) {}
  }

  @override
  Future<void> remove(String key) async {
    try {
      await (await SharedPreferences.getInstance()).remove(key);
    } catch (_) {}
  }

  @override
  Future<List<String>> keys(String prefix) async {
    try {
      final prefs = await SharedPreferences.getInstance();
      return [
        for (final key in prefs.getKeys())
          if (key.startsWith(prefix)) key,
      ];
    } catch (_) {
      return const [];
    }
  }
}

/// In-memory store for tests and previews.
class MemoryOfflineStore implements OfflineStore {
  final Map<String, String> data = {};

  @override
  Future<String?> read(String key) async => data[key];

  @override
  Future<void> write(String key, String value) async => data[key] = value;

  @override
  Future<void> remove(String key) async => data.remove(key);

  @override
  Future<List<String>> keys(String prefix) async => [
    for (final key in data.keys)
      if (key.startsWith(prefix)) key,
  ];
}
