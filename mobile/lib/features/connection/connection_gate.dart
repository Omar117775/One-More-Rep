import 'package:flutter/material.dart';

import '../../core/app_scope.dart';
import '../../core/connectivity_service.dart';
import 'connection_lost_screen.dart';

/// Global offline gate, installed above the Navigator (MaterialApp.builder).
///
/// While signed OUT and the backend is unreachable, the whole app (sign-in,
/// registration, password reset) is replaced by [ConnectionLostScreen]. A
/// signed-in user is never blocked: the app keeps working from the phone
/// (offline mode), the shell shows an offline banner, and queued writes sync
/// when the connection returns. The app underneath is NOT torn down: it is
/// kept alive in an [Offstage] (state and navigation preserved, nothing
/// painted, no hit-testing, no focus, no tickers, hidden from accessibility)
/// and reappears on recovery.
class ConnectionGate extends StatelessWidget {
  const ConnectionGate({required this.child, super.key});

  final Widget child;

  static bool blocks(ConnectivityState state, {required bool signedIn}) {
    // Signed in: offline mode, never blocked (startup data that could not come
    // from the network or the cache never produces a signed-in user, so the
    // restore falls back to this screen through the signed-out path).
    if (signedIn) return false;
    return switch (state) {
      ConnectivityState.online => false,
      ConnectivityState.noNetwork ||
      ConnectivityState.backendUnreachable ||
      ConnectivityState.recovering => true,
      // First startup check: nothing protected is shown to a signed-out user.
      ConnectivityState.checking => false,
    };
  }

  @override
  Widget build(BuildContext context) {
    final controller = AppScope.of(context);
    final service = controller.connectivity;
    return ListenableBuilder(
      listenable: service,
      builder: (context, _) {
        final blocked = blocks(service.state, signedIn: controller.isSignedIn);
        return Stack(
          fit: StackFit.expand,
          children: [
            Offstage(
              offstage: blocked,
              child: TickerMode(
                enabled: !blocked,
                child: ExcludeFocus(excluding: blocked, child: child),
              ),
            ),
            if (blocked)
              Positioned.fill(
                child: ConnectionLostScreen(
                  key: const ValueKey('connection-lost'),
                  service: service,
                ),
              ),
          ],
        );
      },
    );
  }
}
