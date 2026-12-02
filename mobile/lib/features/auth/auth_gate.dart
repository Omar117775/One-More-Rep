import 'package:flutter/material.dart';

import '../../core/app_scope.dart';
import '../../design/motion/app_motion.dart';
import '../../design/tokens.dart';
import '../activation/activation_screen.dart';
import '../shell/app_shell.dart';
import '../splash/splash_screen.dart';
import 'onboarding_screen.dart';
import 'register_screen.dart';
import 'sign_in_screen.dart';

/// Single root gate for the session and route switching.
///
/// On launch, displays the SplashScreen while attempting background
/// session restoration. If a valid token is found, automatically transitions
/// to the AppShell. If the user taps "ENTER THE ARENA" before/without restoration,
/// transitions to the SignInScreen.
class AuthGate extends StatefulWidget {
  const AuthGate({super.key});

  @override
  State<AuthGate> createState() => _AuthGateState();
}

class _AuthGateState extends State<AuthGate> {
  bool _showSignIn = false;
  bool _showOnboarding = false;
  bool _showRegister = false;
  bool _restoreAttempted = false;
  bool? _wasBlocking;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (!_restoreAttempted) {
      _restoreAttempted = true;
      _tryRestore();
    }
  }

  Future<void> _tryRestore() async {
    final controller = AppScope.of(context);
    // QA D19: start in the language chosen on this device.
    await controller.loadLocale();
    if (!controller.isSignedIn) {
      try {
        await controller.tryRestoreSession();
        // A restored account is not a first launch: never show onboarding.
        if (controller.isSignedIn) await controller.completeOnboarding();
      } catch (_) {
        // Best-effort session restoration.
      }
    }
  }

  /// "Enter the arena": the first launch goes through the onboarding, later
  /// launches go straight to sign-in.
  Future<void> _enterArena() async {
    final done = await AppScope.of(context).loadOnboarding();
    if (!mounted) return;
    setState(() {
      if (done) {
        _showSignIn = true;
      } else {
        _showOnboarding = true;
      }
    });
  }

  /// Onboarding ended (Skip or Get Started). Completion is stored locally but
  /// is NOT activation.
  ///
  /// ACTIVATION GATE HOOK: the flow continues to registration (which links
  /// back to sign-in). After authentication the backend alone decides access;
  /// a trainee that is not activated is routed to the activation screen below
  /// and never reaches the shell.
  void _finishOnboarding() {
    AppScope.of(context).completeOnboarding();
    setState(() {
      _showOnboarding = false;
      _showRegister = true;
      _showSignIn = false;
    });
  }

  void _openRegister() {
    // D24: the "account deleted" notice has been seen; registering again is
    // an explicit new choice.
    AppScope.of(context).accountDeleted = false;
    setState(() {
      _showRegister = true;
      _showSignIn = false;
    });
  }

  void _openSignIn() => setState(() {
    _showRegister = false;
    _showSignIn = true;
  });

  @override
  Widget build(BuildContext context) {
    final controller = AppScope.of(context);

    final Widget screen;
    final blocking = !controller.isSignedIn || controller.showsActivation;
    // Only on the transition into a blocking state (e.g. a 401 expiry or a
    // 403 activation_required): drop routes pushed over the gate so the
    // sign-in / activation screen is visible. Doing this on every rebuild
    // closed screens the signed-out user opened themselves, e.g. Reset
    // password as soon as the keyboard appeared (D21).
    final enteredBlocking = blocking && _wasBlocking != true;
    _wasBlocking = blocking;
    if (enteredBlocking) {
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (!mounted) return;
        final navigator = Navigator.of(context);
        if (navigator.canPop()) navigator.popUntil((route) => route.isFirst);
      });
    }
    if (controller.showsActivation) {
      screen = const ActivationScreen(key: ValueKey('activation'));
    } else if (controller.isSignedIn) {
      screen = const AppShell(key: ValueKey('shell'));
    } else if (_showOnboarding &&
        !controller.sessionExpired &&
        !controller.accountDeleted) {
      screen = OnboardingScreen(
        key: const ValueKey('onboarding'),
        onFinish: _finishOnboarding,
      );
    } else if (_showRegister &&
        !controller.sessionExpired &&
        !controller.accountDeleted) {
      // D24: after a deletion started from the post-registration activation
      // screen, the deleted notice (sign-in) wins over the stale register
      // flag.
      screen = RegisterScreen(
        key: const ValueKey('register'),
        onBackToSignIn: _openSignIn,
      );
    } else if (_showSignIn ||
        controller.sessionExpired ||
        controller.accountDeleted) {
      screen = SignInScreen(
        key: const ValueKey('sign-in'),
        onCreateAccount: _openRegister,
      );
    } else {
      screen = SplashScreen(
        key: const ValueKey('splash'),
        onEnterArena: _enterArena,
        connectivity: controller.connectivity,
      );
    }

    return AnimatedSwitcher(
      duration: MediaQuery.disableAnimationsOf(context)
          ? Duration.zero
          : AppDurations.page,
      switchInCurve: AppMotion.easeOutCubic,
      switchOutCurve: AppMotion.easeInCubic,
      child: screen,
    );
  }
}
