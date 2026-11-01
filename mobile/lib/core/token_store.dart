import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:shared_preferences/shared_preferences.dart';

/// Legacy SharedPreferences key (tokens must no longer live there).
const legacyTokenPrefsKey = 'omr_auth_token';
const _secureTokenKey = 'omr_auth_token';

/// Persistent storage for the bearer token.
abstract class TokenStore {
  Future<String?> read();
  Future<void> write(String token);
  Future<void> clear();
}

/// Keychain / Keystore backed token storage.
class SecureTokenStore implements TokenStore {
  SecureTokenStore([FlutterSecureStorage? storage])
    : _storage =
          storage ??
          const FlutterSecureStorage(
            iOptions: IOSOptions(
              accessibility: KeychainAccessibility.first_unlock_this_device,
            ),
          );

  final FlutterSecureStorage _storage;

  @override
  Future<String?> read() => _storage.read(key: _secureTokenKey);

  @override
  Future<void> write(String token) =>
      _storage.write(key: _secureTokenKey, value: token);

  @override
  Future<void> clear() async {
    try {
      await _storage.delete(key: _secureTokenKey);
    } finally {
      await removeLegacyToken();
    }
  }
}

/// Deletes any plaintext token left in SharedPreferences by older builds.
Future<void> removeLegacyToken() async {
  final prefs = await SharedPreferences.getInstance();
  await prefs.remove(legacyTokenPrefsKey);
}

/// In-memory store (tests / fallback).
class MemoryTokenStore implements TokenStore {
  MemoryTokenStore([this.token]);

  String? token;

  @override
  Future<String?> read() async => token;

  @override
  Future<void> write(String value) async => token = value;

  @override
  Future<void> clear() async => token = null;
}

/// Reads the stored token, first migrating any token left in
/// SharedPreferences into [store] and deleting it from prefs.
Future<String?> readTokenWithMigration(TokenStore store) async {
  final prefs = await SharedPreferences.getInstance();
  final legacy = prefs.getString(legacyTokenPrefsKey);
  if (legacy != null) {
    try {
      if (legacy.isNotEmpty) {
        final existing = await store.read();
        if (existing == null || existing.isEmpty) await store.write(legacy);
      }
    } finally {
      // Never leave a plaintext token behind, even if secure storage failed
      // (the user then simply signs in again).
      await prefs.remove(legacyTokenPrefsKey);
    }
  }
  final token = await store.read();
  return (token == null || token.isEmpty) ? null : token;
}
