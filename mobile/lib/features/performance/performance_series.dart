import '../../core/formatters.dart';
import '../../data/contract/activation_progress_contract.dart';
import '../../localization/app_strings.dart';
import '../../localization/performance_strings.dart';

/// One point of a same-configuration series.
class ConfigPoint {
  const ConfigPoint({this.at, required this.value, this.delta});

  final DateTime? at;

  /// Best reps (rep metrics) or best duration in seconds (duration metrics).
  final double value;

  /// Server-computed change vs the previous session at the same load.
  final int? delta;
}

/// Sessions of ONE comparable configuration: same exercise, metric type and
/// weight / added load / distance. Reps are never compared across loads.
class ConfigSeries {
  const ConfigSeries({
    required this.metricType,
    this.loadKg,
    this.distanceKm,
    required this.points,
  });

  final String metricType;
  final double? loadKg;
  final double? distanceKm;
  final List<ConfigPoint> points;

  bool get isDuration =>
      metricType == 'duration' || metricType == 'distance_duration';
  ConfigPoint get latest => points.last;

  /// Section label, e.g. "Reps at 40 kg" / "Duration at 5 km".
  String title(AppStrings strings) {
    final locale = strings.localeName;
    if (isDuration) {
      final d = distanceKm;
      return d == null
          ? strings.perfDurationTitle
          : strings.perfDurationAt(
              '${formatDecimal(d, locale: locale, maxDigits: 2)} ${strings.sessionKmShort}',
            );
    }
    final load = loadKg;
    if (load == null || load <= 0) {
      return metricType == 'bodyweight_reps'
          ? strings.perfRepsAtWeight(strings.perfBodyweight)
          : strings.perfRepsAtWeightTitle;
    }
    final weight =
        '${formatDecimal(load, locale: locale, maxDigits: 2)} ${strings.targetWeightShort}';
    return metricType == 'bodyweight_reps'
        ? strings.perfRepsAtWeight(strings.perfAddedLoad(weight))
        : strings.perfRepsAtWeight(weight);
  }

  /// "+1 rep at 40 kg", "First time at this weight" or a duration delta.
  String deltaLabel(AppStrings strings) {
    final delta = latest.delta;
    if (delta == null) return strings.perfFirstAtWeight;
    if (isDuration) return strings.perfDurationDelta(delta);
    final load = loadKg;
    final weight = (load == null || load <= 0)
        ? strings.perfBodyweight
        : '${formatDecimal(load, locale: strings.localeName, maxDigits: 2)} ${strings.targetWeightShort}';
    return strings.perfRepsDelta(delta, weight);
  }
}

/// Groups the sessions' configurations by comparable load. Most recently
/// trained configurations come first, capped at [maxSeries].
List<ConfigSeries> buildConfigSeries(
  ExercisePerformance performance, {
  int maxSeries = 4,
}) {
  final groups = <String, List<ConfigPoint>>{};
  final meta = <String, PerformanceConfiguration>{};
  for (final session in performance.sessions) {
    for (final config in session.configurations) {
      final duration =
          config.metricType == 'duration' ||
          config.metricType == 'distance_duration';
      final value = duration ? config.bestDurationSeconds : config.bestReps;
      if (value == null) continue;
      final key =
          '${config.metricType}|${duration ? config.distanceKm : config.loadKg}';
      meta[key] = config;
      groups
          .putIfAbsent(key, () => [])
          .add(
            ConfigPoint(
              at: session.performedAt,
              value: value.toDouble(),
              delta: duration ? config.durationDeltaSeconds : config.repsDelta,
            ),
          );
    }
  }
  final series = [
    for (final entry in groups.entries)
      ConfigSeries(
        metricType: meta[entry.key]!.metricType,
        loadKg: meta[entry.key]!.loadKg,
        distanceKm: meta[entry.key]!.distanceKm,
        points: entry.value,
      ),
  ];
  series.sort((a, b) {
    final x = a.latest.at, y = b.latest.at;
    if (x == null || y == null) return 0;
    return y.compareTo(x);
  });
  return series.take(maxSeries).toList();
}
