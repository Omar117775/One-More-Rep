import 'app_strings.dart';

/// Copy for the independent workout builder and "My exercises" (EN/AR).
/// Kept beside [AppStrings] so the large constructor table stays untouched.
extension BuilderStrings on AppStrings {
  bool get _ar => localeName == 'ar';

  String _t(String en, String ar) => _ar ? ar : en;

  String get pbAddSheetTitle => _t('Add exercise', 'إضافة تمرين');
  String get pbFromLibrary => _t('Add from library', 'إضافة من المكتبة');
  String get pbFromLibrarySub => _t(
    'Browse the catalog and your own exercises',
    'تصفح الكتالوج وتمارينك الخاصة',
  );
  String get pbCreateManual => _t('Create manual exercise', 'إنشاء تمرين يدوي');
  String get pbCreateManualSub => _t(
    'Type a name and set it up yourself',
    'اكتب الاسم وحدد التفاصيل بنفسك',
  );
  String get pbManualTitle => _t('New exercise', 'تمرين جديد');
  String get pbExerciseName => _t('Exercise name', 'اسم التمرين');
  String get pbRepsPerSet => _t('Reps per set', 'التكرارات في كل مجموعة');
  String get pbRepRange => _t('Rep range', 'نطاق التكرارات');
  String get pbRestBetween =>
      _t('Rest between sets (sec)', 'الراحة بين المجموعات (ثانية)');
  String get pbNotes => _t('Notes (optional)', 'ملاحظات (اختياري)');
  String get pbMetricType => _t('Exercise type', 'نوع التمرين');
  String get pbAddToPlan => _t('Add to plan', 'إضافة إلى الخطة');
  String get pbRetired => _t('Retired', 'متقاعد');
  String get pbCustom => _t('Custom', 'مخصص');
  String get pbUndo => _t('Undo', 'تراجع');
  String get pbExerciseRemoved => _t('Exercise removed', 'تم حذف التمرين');
  String get pbReorder => _t('Drag to reorder', 'اسحب لإعادة الترتيب');
  String get pbExpand => _t('Edit details', 'تعديل التفاصيل');
  String get pbCollapse => _t('Hide details', 'إخفاء التفاصيل');
  String get pbIncrease => _t('Increase', 'زيادة');
  String get pbDecrease => _t('Decrease', 'تقليل');
  String get pbSaveAndStart => _t('Save and start workout', 'حفظ وبدء التمرين');
  String get pbIssueExerciseName => _t(
    'Name must be 2 to 80 characters.',
    'يجب أن يكون الاسم بين ٢ و٨٠ حرفًا.',
  );
  String get pbIssueNotes =>
      _t('Notes can be at most 500 characters.', 'الملاحظات ٥٠٠ حرف كحد أقصى.');
  String get pbMyExercises => _t('My exercises', 'تماريني');
  String get pbMyExercisesSub =>
      _t('Manage the exercises you created', 'إدارة التمارين التي أنشأتها');
  String get pbMyExercisesEmptyTitle =>
      _t('No custom exercises yet', 'لا توجد تمارين مخصصة بعد');
  String get pbMyExercisesEmptySub => _t(
    'Create one from the builder or with the button below.',
    'أنشئ تمرينًا من المنشئ أو بالزر أدناه.',
  );
  String get pbEditExercise => _t('Edit exercise', 'تعديل التمرين');
  String get pbEquipment => _t('Equipment (optional)', 'المعدات (اختياري)');
  String get pbEquipmentNone => _t('None', 'بدون');

  /// Label for a server equipment code (`ExerciseEquipment` enum).
  String pbEquipmentLabel(String code) => switch (code) {
    'barbell' => _t('Barbell', 'بار حديد'),
    'dumbbell' => _t('Dumbbell', 'دمبل'),
    'machine' => _t('Machine', 'جهاز'),
    'cable' => _t('Cable', 'كابل'),
    'bodyweight' => _t('Bodyweight', 'وزن الجسم'),
    'kettlebell' => _t('Kettlebell', 'كيتل بل'),
    'resistance_band' => _t('Resistance band', 'حبل مقاومة'),
    'other' => _t('Other', 'أخرى'),
    _ => _t('Other', 'أخرى'),
  };
  String get pbSave => _t('Save', 'حفظ');
  String get pbDeleteExerciseTitle => _t('Delete exercise?', 'حذف التمرين؟');
  String get pbDeleteExerciseMessage => _t(
    'If it is used in plans or sessions it is retired instead and stays in your history.',
    'إذا كان مستخدمًا في خطط أو جلسات فسيُحال للتقاعد ويبقى في سجلك.',
  );
  String get pbExerciseDeleted => _t('Exercise deleted', 'تم حذف التمرين');
  String get pbExerciseRetired => _t(
    'Exercise retired. It stays in your history.',
    'تم إحالة التمرين للتقاعد. يبقى في سجلك.',
  );
  String get pbReadOnlyPlan =>
      _t('Coach plans cannot be edited.', 'لا يمكن تعديل خطط المدرب.');
  String get pbTooManyRequests => _t(
    'Too many requests. Please try again in a moment.',
    'طلبات كثيرة. حاول مرة أخرى بعد قليل.',
  );
  String get pbSecondsShort => _t('sec', 'ث');
}
