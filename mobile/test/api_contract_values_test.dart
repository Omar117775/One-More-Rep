import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/core/api_exception.dart';
import 'package:mobile/features/cardio/cardio_activities.dart';

/// Values the app sends must match the backend enums exactly; a mismatch is a
/// silent 422 for every user.
void main() {
  test('cardio activity options use the backend CardioActivityType values', () {
    const backend = {
      'running',
      'walking',
      'cycling',
      'swimming',
      'rowing',
      'jump_rope',
      'elliptical',
      'hiit',
      'other',
    };
    for (final option in CardioActivityOption.options) {
      expect(backend, contains(option.value));
    }
  });

  test('legacy short activity names resolve to the canonical options', () {
    expect(CardioActivityOption.resolve('run').value, 'running');
    expect(CardioActivityOption.resolve('Walk').value, 'walking');
    expect(CardioActivityOption.resolve('running').value, 'running');
  });

  test('account_type_ambiguous is recognised on both 409 and 403', () {
    for (final status in [403, 409]) {
      final error = ApiException(
        message: 'ambiguous',
        kind: ApiExceptionKind.server,
        statusCode: status,
        code: 'account_type_ambiguous',
      );
      expect(error.isAccountTypeAmbiguous, isTrue);
      expect(error.isSubscriptionExpired, isFalse);
    }
  });
}
