import 'dart:async';

import 'package:flutter/material.dart';

import '../../core/app_config.dart';
import '../../design/tokens.dart';
import '../../localization/connection_strings.dart';
import '../../components/spartan_loader.dart';

/// Cold-start status: the helmet loader with "Getting your account ready...", and after
/// [hintAfter] a second line explaining that the server is waking up. Shared by
/// the splash and the connection gate; carries no actions (retries are
/// automatic, see ConnectivityService).
class WakingStatus extends StatefulWidget {
  const WakingStatus({this.hintAfter = apiWakeHintAfter, super.key});

  final Duration hintAfter;

  @override
  State<WakingStatus> createState() => _WakingStatusState();
}

class _WakingStatusState extends State<WakingStatus> {
  Timer? _timer;
  bool _showHint = false;

  @override
  void initState() {
    super.initState();
    _timer = Timer(widget.hintAfter, () {
      if (mounted) setState(() => _showHint = true);
    });
  }

  @override
  void dispose() {
    _timer?.cancel();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final strings = ConnectionStrings.of(context);
    return Semantics(
      liveRegion: true,
      container: true,
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          const SpartanLoader(key: ValueKey('waking-spinner')),
          const SizedBox(height: AppSpacing.md),
          Text(
            strings.wakeTitle,
            key: const ValueKey('waking-title'),
            style: AppText.headline,
            textAlign: TextAlign.center,
          ),
          if (_showHint) ...[
            const SizedBox(height: AppSpacing.xs),
            Text(
              strings.wakeHint,
              key: const ValueKey('waking-hint'),
              style: AppText.secondary,
              textAlign: TextAlign.center,
            ),
          ],
        ],
      ),
    );
  }
}
