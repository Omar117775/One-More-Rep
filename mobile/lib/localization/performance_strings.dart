import '../core/formatters.dart';
import 'app_strings.dart';

/// Copy for performance progress (EN/AR) and the session correction fields.
extension PerformanceStrings on AppStrings {
  bool get _ar => localeName == 'ar';

  String _t(String en, String ar) => _ar ? ar : en;

  // "Last time" hints in the workout session.
  String get lastTimeLabel => _t('Last time: {value}', 'آخر مرة: {value}');
  String get lastTimeRepsUnit => _t('reps', 'عدة');
  String get vsLastTimeSuffix => _t('vs last time', 'عن آخر مرة');

  String get perfTitle => _t('Performance progress', 'تقدم الأداء');
  String get perfSubtitle => _t(
    'Real numbers from your logged sets',
    'أرقام حقيقية من مجموعاتك المسجلة',
  );
  String get perfYourProgress => _t('Your progress', 'تقدمك');
  String get perfPeriodWeek => _t('7 days', '٧ أيام');
  String get perfPeriodMonth => _t('30 days', '٣٠ يومًا');
  String get perfPeriod90d => _t('90 days', '٩٠ يومًا');
  String get perfSets => _t('Sets', 'المجموعات');
  String get perfReps => _t('Reps', 'التكرارات');
  String get perfVolume => _t('Volume', 'الحجم');
  String get perfSessions => _t('Sessions', 'الجلسات');
  String get perfConsistency => _t('Training consistency', 'انتظام التدريب');
  String get perfActiveDays => _t('Active days', 'أيام النشاط');
  String get perfPerWeek => _t('Sessions per week', 'جلسات في الأسبوع');
  String get perfTopExercises => _t('Most trained', 'الأكثر تدريبًا');
  String get perfRecordsTitle => _t('Personal records', 'الأرقام القياسية');
  String get perfNoDataTitle => _t('No data yet', 'لا توجد بيانات بعد');
  String get perfNoDataBody => _t(
    'Complete a workout and your progress will show up here.',
    'أكمل تمرينًا وسيظهر تقدمك هنا.',
  );
  String get perfNoRecords =>
      _t('No records in this period.', 'لا أرقام قياسية في هذه الفترة.');
  String get perfRepsAtWeightTitle =>
      _t('Reps at the same weight', 'التكرارات عند نفس الوزن');
  String perfRepsAtWeight(String weight) =>
      _t('Reps at $weight', 'التكرارات عند $weight');
  String get perfDurationTitle => _t('Duration', 'المدة');
  String perfDurationAt(String distance) =>
      _t('Duration at $distance', 'المدة عند $distance');
  String perfAddedLoad(String weight) => _t('+$weight added', 'إضافة $weight');
  String get perfLatest => _t('Latest', 'الأحدث');
  String perfDurationDelta(int seconds) {
    final n = formatInteger(seconds.abs(), locale: localeName);
    if (seconds == 0) return _t('Same time', 'نفس المدة');
    if (_ar) return seconds > 0 ? 'زيادة $n ث' : 'انخفاض $n ث';
    return '${seconds > 0 ? '+' : '−'}$n s';
  }

  String get perfBodyweight => _t('Bodyweight', 'وزن الجسم');
  String get perfWeightProgress => _t('Weight progression', 'تطور الوزن');
  String get perfVolumeProgress => _t('Volume per session', 'الحجم لكل جلسة');
  String get perfMaxWeight => _t('Max weight', 'أعلى وزن');
  String get perfEstimated1rm => _t('Estimated 1RM', '1RM التقديري');
  String get perfEstimateNote => _t(
    'An estimate calculated from your sets, not a measured max.',
    'تقدير محسوب من مجموعاتك وليس حدًا أقصى مقاسًا.',
  );
  String get perfLatestSession => _t('Latest session', 'آخر جلسة');
  String get perfHistory => _t('History', 'السجل');
  String get perfLoadMore => _t('Load more', 'عرض المزيد');
  String get perfCorrected => _t('Corrected', 'مُصحَّح');
  String get perfFirstAtWeight =>
      _t('First time at this weight', 'أول مرة بهذا الوزن');
  String get perfSnapshotNote =>
      _t('Names are kept as you logged them.', 'تُحفظ الأسماء كما سجلتها.');
  String get perfOpen => _t('View performance', 'عرض الأداء');

  String perfRecordLabel(String type) => switch (type) {
    'max_weight' => _t('Max weight', 'أعلى وزن'),
    'estimated_1rm' => _t('Estimated 1RM', '1RM التقديري'),
    'max_bodyweight_reps' => _t(
      'Max bodyweight reps',
      'أعلى تكرارات بوزن الجسم',
    ),
    _ => _t('Personal record', 'رقم قياسي'),
  };

  /// "+1 rep at 40 kg" (EN) / Arabic words instead of signs.
  String perfRepsDelta(int delta, String weight) {
    final n = formatInteger(delta.abs(), locale: localeName);
    if (delta == 0) {
      return _t('Same reps at $weight', 'نفس التكرارات عند $weight');
    }
    if (_ar) {
      final unit = delta.abs() == 1 ? 'تكرار' : 'تكرارات';
      return delta > 0
          ? 'زيادة $n $unit عند $weight'
          : 'انخفاض $n $unit عند $weight';
    }
    final unit = delta.abs() == 1 ? 'rep' : 'reps';
    return '${delta > 0 ? '+' : '−'}$n $unit at $weight';
  }

  /// "+2.5 kg" style weight delta.
  String perfWeightDelta(double delta, {String unit = ''}) {
    final n = formatDecimal(delta.abs(), locale: localeName, maxDigits: 2);
    final u = unit.isEmpty ? '' : ' $unit';
    if (delta == 0) return _t('No change', 'بلا تغيير');
    if (_ar) return delta > 0 ? 'زيادة $n$u' : 'انخفاض $n$u';
    return '${delta > 0 ? '+' : '−'}$n$u';
  }

  // Session correction.
  String get correctionReasonLabel =>
      _t('Reason for correction (optional)', 'سبب التصحيح (اختياري)');
  String get correctionReasonHint =>
      _t('Why are you changing this session?', 'لماذا تعدّل هذه الجلسة؟');
  String get setNoteHint => _t('Set note', 'ملاحظة المجموعة');
}
