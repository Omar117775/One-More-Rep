import 'dart:async';
import 'dart:convert';

import 'offline_store.dart';

/// A cached 200 response and when it was saved.
class CachedResponse {
  const CachedResponse({required this.body, required this.savedAt});

  final dynamic body;
  final DateTime savedAt;
}

class _IndexEntry {
  _IndexEntry(this.savedAtMs, this.size);

  final int savedAtMs;
  final int size;
}

/// Per-user read cache of successful GET responses, used when the network is
/// unavailable. Only [isCacheable] paths are stored; error responses never
/// are. The total size per user is capped ([maxBytes]); the oldest entries are
/// evicted first. Data of different users never mixes: every key carries the
/// owner's id.
class ResponseCache {
  ResponseCache(
    this.store, {
    this.maxBytes = 3 * 1024 * 1024,
    this.maxAge = const Duration(days: 14),
    DateTime Function()? clock,
  }) : _clock = clock ?? DateTime.now;

  final OfflineStore store;
  final int maxBytes;

  /// Older entries are never served.
  final Duration maxAge;
  final DateTime Function() _clock;

  final Map<String, Map<String, _IndexEntry>> _indexes = {};
  Future<void> _tail = Future.value();

  /// Path segments that are never cached (AI, payments, search).
  static const _neverSegments = {
    'ai',
    'checkout',
    'checkouts',
    'payment',
    'payments',
    'purchase',
    'purchases',
    'voucher',
    'vouchers',
    'discount',
    'discounts',
    'search',
  };
  static const _searchParams = {'q', 'query', 'search', 'term', 'keyword'};

  /// GETs under `/trainee/` plus the current-user endpoint loaded at launch.
  /// Never auth (except `/auth/me`), AI, checkout/payments or free-text search.
  static bool isCacheable(String path, [Map<String, String>? query]) {
    final clean = _cleanPath(path);
    if (clean == '/auth/me') return true;
    if (!clean.startsWith('/trainee/')) return false;
    for (final segment in clean.split('/')) {
      if (_neverSegments.contains(segment)) return false;
    }
    if (query != null) {
      for (final key in query.keys) {
        if (_searchParams.contains(key.toLowerCase())) return false;
      }
    }
    return true;
  }

  static String _cleanPath(String path) {
    var p = path.split('?').first.toLowerCase();
    if (!p.startsWith('/')) p = '/$p';
    return p;
  }

  static String _urlKey(String path, Map<String, String>? query) {
    final keys = (query?.keys.toList() ?? <String>[])..sort();
    final q = [for (final k in keys) '$k=${query![k]}'].join('&');
    return '${_cleanPath(path)}?$q';
  }

  static String _hash(String input) {
    // Two independent 32-bit FNV-1a style hashes (a collision is also caught
    // by the stored url check on read).
    var a = 0x811c9dc5;
    var b = 0x01000193;
    for (final unit in input.codeUnits) {
      a = ((a ^ unit) * 0x01000193) & 0xffffffff;
      b = ((b * 31) + unit) & 0xffffffff;
    }
    return '${a.toRadixString(16)}${b.toRadixString(16)}';
  }

  String _entryKey(Object owner, String url) =>
      offlineKey(owner, 'cache_${_hash(url)}');

  String _indexKey(Object owner) => offlineKey(owner, 'cache_idx');

  Future<T> _locked<T>(Future<T> Function() action) {
    final result = _tail.then((_) => action());
    _tail = result.then<void>((_) {}, onError: (_) {});
    return result;
  }

  Future<Map<String, _IndexEntry>> _index(Object owner) async {
    final id = '$owner';
    final known = _indexes[id];
    if (known != null) return known;
    final index = <String, _IndexEntry>{};
    try {
      final raw = await store.read(_indexKey(owner));
      final json = raw == null ? null : jsonDecode(raw);
      if (json is Map) {
        for (final e in json.entries) {
          final v = e.value;
          if (v is List && v.length == 2 && v[0] is int && v[1] is int) {
            index['${e.key}'] = _IndexEntry(v[0] as int, v[1] as int);
          }
        }
      }
    } catch (_) {}
    return _indexes[id] ??= index;
  }

  Future<void> _saveIndex(Object owner, Map<String, _IndexEntry> index) =>
      store.write(
        _indexKey(owner),
        jsonEncode({
          for (final e in index.entries)
            e.key: [e.value.savedAtMs, e.value.size],
        }),
      );

  /// Total cached bytes of [owner] (tests and diagnostics).
  Future<int> sizeOf(Object owner) async => _locked(() async {
    final index = await _index(owner);
    return index.values.fold<int>(0, (sum, e) => sum + e.size);
  });

  /// Whether a copy is known to exist, from the in-memory index only (never
  /// waits for storage, so the happy path of a GET is never delayed). False
  /// until the index was loaded by a first read or write.
  bool hasLoaded(Object owner, String path, [Map<String, String>? query]) {
    final index = _indexes['$owner'];
    return index != null &&
        index.containsKey(_entryKey(owner, _urlKey(path, query)));
  }

  Future<CachedResponse?> read(
    Object owner,
    String path, [
    Map<String, String>? query,
  ]) => _locked(() async {
    final url = _urlKey(path, query);
    final key = _entryKey(owner, url);
    try {
      final raw = await store.read(key);
      if (raw == null) return null;
      final json = jsonDecode(raw);
      if (json is! Map || json['u'] != url || json['t'] is! int) return null;
      final savedAt = DateTime.fromMillisecondsSinceEpoch(json['t'] as int);
      if (_clock().difference(savedAt) > maxAge) return null;
      return CachedResponse(body: json['b'], savedAt: savedAt);
    } catch (_) {
      return null;
    }
  });

  /// Stores a 200 [body]. Non-cacheable paths and null bodies are ignored.
  Future<void> write(
    Object owner,
    String path,
    Map<String, String>? query,
    dynamic body,
  ) => _locked(() async {
    if (body == null || !isCacheable(path, query)) return;
    final url = _urlKey(path, query);
    final key = _entryKey(owner, url);
    final now = _clock().millisecondsSinceEpoch;
    final String raw;
    try {
      raw = jsonEncode({'u': url, 't': now, 'b': body});
    } catch (_) {
      return;
    }
    final size = raw.length;
    final index = await _index(owner);
    if (size > maxBytes) {
      // Never fits: drop a stale older copy instead of serving it forever.
      if (index.remove(key) != null) {
        await store.remove(key);
        await _saveIndex(owner, index);
      }
      return;
    }
    await store.write(key, raw);
    index[key] = _IndexEntry(now, size);
    var total = index.values.fold<int>(0, (sum, e) => sum + e.size);
    if (total > maxBytes) {
      final oldest = index.entries.where((e) => e.key != key).toList()
        ..sort((a, b) => a.value.savedAtMs.compareTo(b.value.savedAtMs));
      for (final victim in oldest) {
        if (total <= maxBytes) break;
        total -= victim.value.size;
        index.remove(victim.key);
        await store.remove(victim.key);
      }
    }
    await _saveIndex(owner, index);
  });

  /// Deletes the read cache of EVERY user except [owner] (a different account
  /// signed in on this phone). Outboxes are untouched.
  Future<void> clearExcept(Object owner) => _locked(() async {
    final keep = offlineUserPrefix(owner);
    _indexes.removeWhere((id, _) => id != '$owner');
    for (final key in await store.keys(offlineAllUsersPrefix)) {
      if (!key.startsWith(keep) && key.contains('_cache_')) {
        await store.remove(key);
      }
    }
  });

  /// Deletes [owner]'s read cache (sign-out). The outbox is a separate key and
  /// is untouched.
  Future<void> clearUser(Object owner) => _locked(() async {
    _indexes.remove('$owner');
    for (final key in await store.keys(offlineUserPrefix(owner))) {
      if (key.startsWith(offlineKey(owner, 'cache_'))) {
        await store.remove(key);
      }
    }
  });
}
