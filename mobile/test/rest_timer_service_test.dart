import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/features/train/rest_timer_controller.dart';
import 'package:shared_preferences/shared_preferences.dart';

/// Wall clock and monotonic clock, advanced together by [advance] and
/// separately by [jumpWall] (a device clock change).
class _Clocks {
  DateTime wall = DateTime(2026, 11, 3, 10);
  Duration mono = Duration.zero;

  DateTime now() => wall;
  Duration elapsed() => mono;

  void advance(Duration d) {
    wall = wall.add(d);
    mono += d;
  }

  void jumpWall(Duration d) => wall = wall.add(d);
}

RestBinding _set(int index, {String exercise = '1', String session = 's1'}) =>
    RestBinding(sessionKey: session, exerciseKey: exercise, setIndex: index);

const _rest = Duration(seconds: 60);

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  late _Clocks clocks;
  late MemoryRestTimerStore store;
  late RestTimerService timer;
  late int completions;
  final created = <RestTimerService>[];

  RestTimerService make() {
    final service = RestTimerService(
      clock: clocks.now,
      monotonic: clocks.elapsed,
      store: store,
    )..onCompleted = () => completions++;
    created.add(service);
    return service;
  }

  setUp(() {
    clocks = _Clocks();
    store = MemoryRestTimerStore();
    completions = 0;
    timer = make();
  });
  tearDown(() {
    for (final s in created) {
      s.dispose();
    }
    created.clear();
  });

  int secs() => timer.value.remainingSeconds;

  group('start, pause, resume, reset, skip', () {
    test('starts running with the bound set and full duration', () {
      expect(timer.start(_set(0), _rest), isTrue);
      expect(timer.status, RestTimerStatus.running);
      expect(timer.binding, _set(0));
      expect(secs(), 60);
      expect(timer.value.total, _rest);
    });

    test('non-positive duration never starts', () {
      expect(timer.start(_set(0), Duration.zero), isFalse);
      expect(timer.status, RestTimerStatus.idle);
    });

    test('remaining is end minus now, rounded up to whole seconds', () {
      timer.start(_set(0), const Duration(seconds: 90));
      clocks.advance(const Duration(milliseconds: 250));
      timer.tick();
      expect(secs(), 90);
      expect(timer.value.remaining, const Duration(milliseconds: 89750));
      clocks.advance(const Duration(seconds: 17));
      timer.tick();
      expect(secs(), 73);
    });

    test('pause freezes; resume recomputes the end from now', () {
      timer.start(_set(0), _rest);
      clocks.advance(const Duration(seconds: 10));
      timer.pause();
      expect(timer.status, RestTimerStatus.paused);
      expect(secs(), 50);

      clocks.advance(const Duration(minutes: 5));
      timer.tick();
      expect(secs(), 50, reason: 'paused time must not elapse');
      expect(completions, 0);

      timer.resume();
      expect(timer.status, RestTimerStatus.running);
      clocks.advance(const Duration(seconds: 20));
      timer.tick();
      expect(secs(), 30);
    });

    test('reset restarts the same interval at its full duration', () {
      timer.start(_set(0), _rest);
      clocks.advance(const Duration(seconds: 40));
      timer.reset();
      expect(timer.status, RestTimerStatus.running);
      expect(secs(), 60);
      expect(timer.binding, _set(0));

      timer.pause();
      clocks.advance(const Duration(seconds: 5));
      timer.reset();
      expect(timer.status, RestTimerStatus.paused);
      expect(timer.value.isReady, isTrue);
    });

    test('skip ends the interval silently; that set can not start again', () {
      timer.start(_set(0), _rest);
      timer.skip();
      expect(timer.status, RestTimerStatus.idle);
      expect(completions, 0);
      expect(timer.start(_set(0), _rest), isFalse);
      expect(timer.status, RestTimerStatus.idle);
      expect(timer.start(_set(1), _rest), isTrue);
    });

    test('adjust moves the end; subtracting to zero completes once', () {
      timer.start(_set(0), const Duration(seconds: 30));
      timer.adjust(kRestAdjustStep);
      expect(secs(), 45);
      expect(timer.value.total, const Duration(seconds: 45));
      timer.adjust(-kRestAdjustStep);
      timer.adjust(-kRestAdjustStep);
      timer.adjust(-kRestAdjustStep);
      expect(timer.status, RestTimerStatus.done);
      expect(completions, 1);
      timer.adjust(kRestAdjustStep);
      expect(timer.status, RestTimerStatus.done, reason: 'done never revives');
      expect(completions, 1);
    });

    test('setDuration restarts the current interval at the new length', () {
      timer.start(_set(0), _rest);
      clocks.advance(const Duration(seconds: 30));
      timer.setDuration(const Duration(seconds: 120));
      expect(timer.status, RestTimerStatus.running);
      expect(secs(), 120);
      timer.pause();
      timer.setDuration(const Duration(seconds: 75));
      expect(timer.status, RestTimerStatus.paused);
      expect(secs(), 75);
    });
  });

  group('completion', () {
    test('fires exactly once at zero and never restarts by itself', () {
      timer.start(_set(0), const Duration(seconds: 5));
      clocks.advance(const Duration(seconds: 4));
      timer.tick();
      expect(completions, 0);
      clocks.advance(const Duration(seconds: 1));
      timer.tick();
      expect(timer.status, RestTimerStatus.done);
      expect(secs(), 0);
      expect(completions, 1);
      expect(timer.binding, _set(0), reason: 'still the same interval');

      clocks.advance(const Duration(seconds: 30));
      timer
        ..tick()
        ..tick()
        ..onAppResumed()
        ..complete()
        ..toggle()
        ..reset();
      expect(timer.status, RestTimerStatus.done);
      expect(timer.binding, _set(0));
      expect(completions, 1);
    });

    test('a completed interval can never be started again', () {
      timer.start(_set(0), const Duration(seconds: 5));
      clocks.advance(const Duration(seconds: 6));
      timer.tick();
      expect(timer.start(_set(0), _rest), isFalse);
      expect(timer.prepare(_set(0), _rest), isFalse);
      expect(timer.status, RestTimerStatus.done);
      expect(completions, 1);
    });

    test('background and resume past the end: done at once, one event', () {
      timer.start(_set(0), const Duration(seconds: 30));
      clocks.advance(const Duration(minutes: 3));
      expect(timer.status, RestTimerStatus.running, reason: 'no tick yet');
      timer.onAppResumed();
      expect(timer.status, RestTimerStatus.done);
      expect(completions, 1);
      timer.onAppResumed();
      expect(completions, 1);
    });

    test('resume before the end keeps counting without firing', () {
      timer.start(_set(0), const Duration(seconds: 30));
      clocks.advance(const Duration(seconds: 12));
      timer.onAppResumed();
      expect(timer.status, RestTimerStatus.running);
      expect(secs(), 18);
      expect(completions, 0);
    });
  });

  group('single timer app-wide', () {
    test('rapid repeated taps on the same set start exactly one timer', () {
      final results = [for (var i = 0; i < 6; i++) timer.start(_set(0), _rest)];
      expect(results, [true, false, false, false, false, false]);
      clocks.advance(const Duration(seconds: 10));
      timer.tick();
      expect(secs(), 50, reason: 'repeat taps did not restart the countdown');
      clocks.advance(const Duration(minutes: 2));
      timer.tick();
      expect(completions, 1);
    });

    test('another set, exercise or session is rejected while running', () {
      timer.start(_set(0), _rest);
      expect(timer.start(_set(1), _rest), isFalse);
      expect(timer.start(_set(0, exercise: '2'), _rest), isFalse);
      expect(timer.start(_set(0, session: 'other'), _rest), isFalse);
      expect(timer.prepare(const RestBinding.manual('s1'), _rest), isFalse);
      expect(timer.binding, _set(0));
      expect(secs(), 60);
    });

    test('a paused timer also blocks every other start', () {
      timer.start(_set(0), _rest);
      timer.pause();
      expect(timer.start(_set(1), _rest), isFalse);
      expect(timer.start(_set(0, session: 'other'), _rest), isFalse);
      expect(timer.binding, _set(0));
      expect(timer.status, RestTimerStatus.paused);
    });

    test('next set: no auto-start at zero; the next set completion starts', () {
      timer.start(_set(0), const Duration(seconds: 30));
      clocks.advance(const Duration(seconds: 31));
      timer.tick();
      expect(timer.status, RestTimerStatus.done);
      clocks.advance(const Duration(minutes: 10));
      timer.tick();
      expect(timer.status, RestTimerStatus.done, reason: 'nothing auto-starts');
      expect(timer.binding, _set(0));

      // Completing set 2 starts the next rest, replacing the finished one.
      expect(timer.start(_set(1), _rest), isTrue);
      expect(timer.status, RestTimerStatus.running);
      expect(timer.binding, _set(1));
      expect(secs(), 60);
      clocks.advance(const Duration(seconds: 61));
      timer.tick();
      expect(completions, 2);
      // ...and set 1 can not come back.
      expect(timer.start(_set(0), _rest), isFalse);
    });

    test('manual timers can be opened again after they finish', () {
      const manual = RestBinding.manual('s1');
      expect(timer.prepare(manual, _rest), isTrue);
      timer.resume();
      clocks.advance(const Duration(seconds: 61));
      timer.tick();
      expect(timer.status, RestTimerStatus.done);
      expect(timer.prepare(manual, _rest), isTrue);
    });

    test('endSession drops only that session timer', () {
      timer.start(_set(0), _rest);
      timer.endSession('another');
      expect(timer.status, RestTimerStatus.running);
      timer.endSession('s1');
      expect(timer.status, RestTimerStatus.idle);
      expect(timer.start(_set(0), _rest), isTrue, reason: 'fresh workout');
    });
  });

  group('navigation and restoration', () {
    test('navigating away and back keeps the single timer; restore is a '
        'no-op while it lives', () async {
      timer.start(_set(0), _rest);
      clocks.advance(const Duration(seconds: 20));
      timer.tick();
      await timer.restore();
      await timer.restore();
      expect(timer.status, RestTimerStatus.running);
      expect(secs(), 40);
      expect(timer.start(_set(0), _rest), isFalse);
    });

    test('app restart restores a running timer from the end instant', () async {
      timer.start(_set(2, exercise: '7'), _rest);
      clocks.advance(const Duration(seconds: 15));
      timer.tick();
      await timer.flush();

      clocks.advance(const Duration(seconds: 10));
      final restored = make();
      await restored.restore();
      expect(restored.status, RestTimerStatus.running);
      expect(restored.binding, _set(2, exercise: '7'));
      expect(restored.value.remainingSeconds, 35);
      expect(restored.value.total, _rest);
      expect(completions, 0);

      clocks.advance(const Duration(seconds: 36));
      restored.tick();
      expect(restored.status, RestTimerStatus.done);
      expect(completions, 1);
    });

    test('app restart restores a paused timer with its frozen time', () async {
      timer.start(_set(0), _rest);
      clocks.advance(const Duration(seconds: 25));
      timer.pause();
      await timer.flush();

      clocks.advance(const Duration(hours: 2));
      final restored = make();
      await restored.restore();
      expect(restored.status, RestTimerStatus.paused);
      expect(restored.value.remainingSeconds, 35);
    });

    test('restart after the end shows completed once, never again', () async {
      timer.start(_set(0), _rest);
      await timer.flush();
      clocks.advance(const Duration(minutes: 20));

      final restored = make();
      await restored.restore();
      expect(restored.status, RestTimerStatus.done);
      expect(completions, 1, reason: 'completion event delivered once');
      await restored.flush();

      // Another restart: still shown as done, but no new completion event.
      final again = make();
      await again.restore();
      expect(again.status, RestTimerStatus.done);
      expect(completions, 1);
      expect(again.start(_set(0), _rest), isFalse);
    });

    test('no duplicate after restoration', () async {
      timer.start(_set(0), _rest);
      await timer.flush();

      final restored = make();
      await restored.restore();
      await restored.restore();
      expect(restored.start(_set(0), _rest), isFalse);
      expect(restored.start(_set(1), _rest), isFalse);
      expect(restored.value.remainingSeconds, 60);
      clocks.advance(const Duration(seconds: 61));
      restored.tick();
      expect(completions, 1);
    });

    test('restoring never overrides a timer started in the meantime', () async {
      timer.start(_set(0), _rest);
      await timer.flush();

      final restored = make();
      final pending = restored.restore();
      restored.start(_set(5), const Duration(seconds: 10));
      await pending;
      expect(restored.binding, _set(5));
      expect(restored.value.total, const Duration(seconds: 10));
    });

    test('a skipped interval stays ended across a restart', () async {
      timer.start(_set(0), _rest);
      timer.skip();
      await timer.flush();

      final restored = make();
      await restored.restore();
      expect(restored.status, RestTimerStatus.idle);
      expect(restored.start(_set(0), _rest), isFalse);
      expect(restored.start(_set(1), _rest), isTrue);
    });

    test('corrupt saved state is ignored', () async {
      store.value = '{not json';
      final restored = make();
      await restored.restore();
      expect(restored.status, RestTimerStatus.idle);
      store.value = '{"v":1,"state":"running"}';
      final other = make();
      await other.restore();
      expect(other.status, RestTimerStatus.idle);
    });

    test('state is saved in SharedPreferences', () async {
      SharedPreferences.setMockInitialValues({});
      final prefsTimer = RestTimerService(
        clock: clocks.now,
        monotonic: clocks.elapsed,
      );
      created.add(prefsTimer);
      prefsTimer.start(_set(3, exercise: '9'), _rest);
      await prefsTimer.flush();
      final prefs = await SharedPreferences.getInstance();
      final saved = prefs.getString(PrefsRestTimerStore.key);
      expect(saved, contains('"exercise":"9"'));
      expect(saved, contains('"set":3'));
      expect(saved, contains('"state":"running"'));
      expect(saved, contains('"end_ms"'));

      final restored = RestTimerService(
        clock: clocks.now,
        monotonic: clocks.elapsed,
      );
      created.add(restored);
      await restored.restore();
      expect(restored.binding, _set(3, exercise: '9'));

      restored.clear();
      await restored.flush();
      expect(prefs.getString(PrefsRestTimerStore.key), isNull);
    });
  });

  group('device clock changes', () {
    test('clock set forward: monotonic elapsed time wins', () {
      timer.start(_set(0), _rest);
      clocks.advance(const Duration(seconds: 10));
      clocks.jumpWall(const Duration(hours: 1));
      timer.onAppResumed();
      expect(timer.status, RestTimerStatus.running);
      expect(secs(), 50, reason: 'only 10 s really elapsed');
      expect(completions, 0);

      clocks.advance(const Duration(seconds: 5));
      timer.tick();
      expect(secs(), 45, reason: 'counting continues after the re-anchor');
    });

    test('clock set back: monotonic elapsed time wins', () {
      timer.start(_set(0), _rest);
      clocks.advance(const Duration(seconds: 20));
      clocks.jumpWall(const Duration(hours: -3));
      timer.onAppResumed();
      expect(secs(), 40);
      clocks.advance(const Duration(seconds: 41));
      timer.tick();
      expect(timer.status, RestTimerStatus.done);
      expect(completions, 1);
    });

    test('a difference within 5 s is not treated as a clock change', () {
      timer.start(_set(0), _rest);
      clocks.advance(const Duration(seconds: 10));
      clocks.jumpWall(const Duration(seconds: 4));
      timer.tick();
      expect(secs(), 46, reason: 'wall clock used inside the tolerance');
    });

    test('the corrected end instant is what gets saved', () async {
      timer.start(_set(0), _rest);
      clocks.advance(const Duration(seconds: 10));
      clocks.jumpWall(const Duration(hours: 1));
      timer.tick();
      await timer.flush();

      final restored = make();
      await restored.restore();
      expect(restored.status, RestTimerStatus.running);
      expect(restored.value.remainingSeconds, 50);
    });
  });

  group('settings and feedback', () {
    test('settings persist in SharedPreferences', () async {
      SharedPreferences.setMockInitialValues({});
      final first = RestTimerSettings();
      expect(first.autoStart && first.sound && first.vibration, isTrue);
      await first.setAutoStart(false);
      await first.setSound(false);
      await first.setVibration(false);

      final second = RestTimerSettings();
      await second.load();
      expect(second.autoStart, isFalse);
      expect(second.sound, isFalse);
      expect(second.vibration, isFalse);
    });

    test('feedback honours the sound and vibration switches', () async {
      final calls = <String>[];
      TestDefaultBinaryMessengerBinding.instance.defaultBinaryMessenger
          .setMockMethodCallHandler(SystemChannels.platform, (call) async {
            calls.add('${call.method}:${call.arguments}');
            return null;
          });
      addTearDown(
        () => TestDefaultBinaryMessengerBinding.instance.defaultBinaryMessenger
            .setMockMethodCallHandler(SystemChannels.platform, null),
      );

      final settings = RestTimerSettings(persist: false);
      final feedback = RestTimerFeedback(settings, hapticGap: Duration.zero);

      await feedback.completed();
      expect(calls, [
        'SystemSound.play:SystemSoundType.alert',
        'HapticFeedback.vibrate:HapticFeedbackType.heavyImpact',
        'HapticFeedback.vibrate:HapticFeedbackType.mediumImpact',
      ]);

      calls.clear();
      settings
        ..sound = false
        ..vibration = true;
      await feedback.completed();
      expect(calls.every((c) => c.startsWith('HapticFeedback')), isTrue);
      expect(calls, hasLength(2));

      calls.clear();
      settings
        ..sound = true
        ..vibration = false;
      await feedback.completed();
      expect(calls, ['SystemSound.play:SystemSoundType.alert']);

      calls.clear();
      settings.sound = false;
      await feedback.completed();
      expect(calls, isEmpty);
    });
  });
}
