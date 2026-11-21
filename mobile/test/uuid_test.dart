import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/core/uuid.dart';

void main() {
  test('generateUuidV4 has the RFC 4122 v4 format, version and variant', () {
    final pattern = RegExp(
      r'^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$',
    );
    final seen = <String>{};
    for (var i = 0; i < 200; i++) {
      final id = generateUuidV4();
      expect(id, matches(pattern));
      expect(id.length, 36);
      expect(id[14], '4');
      expect('89ab'.contains(id[19]), isTrue);
      seen.add(id);
    }
    expect(seen.length, 200);
  });
}
