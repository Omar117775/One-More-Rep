import 'package:shared_preferences/shared_preferences.dart';

/// Local record of "the user has seen the onboarding". Completing onboarding
/// is NOT activation: access is decided by the backend after sign-in.
abstract class OnboardingStore {
  Future<bool> isComplete();
  Future<void> markComplete();
}

class PrefsOnboardingStore implements OnboardingStore {
  static const key = 'omr_onboarding_complete_v1';

  /// When storage is unavailable the onboarding is treated as seen, so it can
  /// never block or loop the app.
  @override
  Future<bool> isComplete() async {
    try {
      return (await SharedPreferences.getInstance()).getBool(key) ?? false;
    } catch (_) {
      return true;
    }
  }

  @override
  Future<void> markComplete() async {
    try {
      await (await SharedPreferences.getInstance()).setBool(key, true);
    } catch (_) {}
  }
}

class MemoryOnboardingStore implements OnboardingStore {
  MemoryOnboardingStore({this.complete = false});

  bool complete;

  @override
  Future<bool> isComplete() async => complete;

  @override
  Future<void> markComplete() async => complete = true;
}
