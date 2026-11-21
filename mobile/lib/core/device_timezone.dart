import 'package:flutter_timezone/flutter_timezone.dart';

/// Source of the device's IANA timezone id (e.g. `Africa/Cairo`). Injectable
/// so tests never touch the platform channel.
abstract class DeviceTimezoneProvider {
  /// The IANA id, or null when it is empty or cannot be read. Never throws;
  /// the backend validates the value and keeps its default when it is omitted.
  Future<String?> localTimezone();
}

/// Reads the id through the `flutter_timezone` plugin.
class PlatformDeviceTimezoneProvider implements DeviceTimezoneProvider {
  const PlatformDeviceTimezoneProvider();

  @override
  Future<String?> localTimezone() async {
    try {
      final id = (await FlutterTimezone.getLocalTimezone()).identifier.trim();
      return id.isEmpty ? null : id;
    } catch (_) {
      return null;
    }
  }
}
