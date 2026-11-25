import 'package:shared_preferences/shared_preferences.dart';

/// Device-local record of the language the user picked (QA D19, 2026-11-12:
/// the choice was held in memory only, so every app restart lost it).
/// Failures are swallowed: the app then simply starts in the default
/// language (Arabic, see `defaultLocale`).
abstract class LocaleStore {
  Future<String?> read();
  Future<void> write(String languageCode);
}

class PrefsLocaleStore implements LocaleStore {
  static const key = 'omr_locale_v1';

  @override
  Future<String?> read() async {
    try {
      return (await SharedPreferences.getInstance()).getString(key);
    } catch (_) {
      return null;
    }
  }

  @override
  Future<void> write(String languageCode) async {
    try {
      await (await SharedPreferences.getInstance()).setString(
        key,
        languageCode,
      );
    } catch (_) {}
  }
}

class MemoryLocaleStore implements LocaleStore {
  MemoryLocaleStore([this.value]);

  String? value;

  @override
  Future<String?> read() async => value;

  @override
  Future<void> write(String languageCode) async => value = languageCode;
}
