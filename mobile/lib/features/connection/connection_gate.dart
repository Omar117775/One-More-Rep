import 'package:flutter/material.dart';

import '../../core/app_scope.dart';
import '../../core/connectivity_service.dart';
import 'connection_lost_screen.dart';

/// Global offline gate, installed above the Navigator (MaterialApp.builder).
///
/// While the backend is unreachable the whole app (shell, pushed routes,
/// sign-in, registration) is replaced by [ConnectionLostScreen]. The app
/// underneath is NOT torn down: it is kept alive in an [Offstage] (state, tabs
/// and navigation preserved, nothing painted, no hit-testing, no focus, no
/// tickers, hidden from accessibility) and reappears on recovery.
class ConnectionGate extends StatelessWidget {
  const ConnectionGate({required this.child, super.key});

  final Widget child;

  static bool blocks(ConnectivityState state, {required bool signedIn}) =>
      switch (state) {
        ConnectivityState.online => false,
        ConnectivityState.noNetwork ||
        ConnectivityState.backendUnreachable ||
        ConnectivityState.recovering => true,
        // First startup check: only protected content must be held back.
        ConnectivityState.checking => signedIn,
      };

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
