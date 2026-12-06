import '../core/api_exception.dart';
import '../features/spartan_ai/ai_failure.dart';
import '../features/spartan_ai/ai_models.dart';
import 'app_strings.dart';
import 'plan_strings.dart';

/// Copy for the Spartan AI chat (EN/AR). Kept beside [AppStrings] so the large
/// constructor table stays untouched.
extension AiStrings on AppStrings {
  bool get _ar => localeName == 'ar';

  String _t(String en, String ar) => _ar ? ar : en;

  // Identity and chrome.
  String get aiSubtitle => _t('Your fitness assistant', 'مساعدك في اللياقة');
  String get aiHistoryTooltip => _t('Conversation history', 'سجل المحادثات');
  String get aiNewConversation => _t('New conversation', 'محادثة جديدة');
  String get aiEmptyTitle => _t('Ask Spartan AI', 'اسأل سبارتان AI');
  String get aiEmptyBody => _t(
    'Training, workout plans, meals and macros. I focus on fitness only.',
    'التمارين وخطط التدريب والوجبات والماكرو. أركّز على اللياقة فقط.',
  );
  String get aiSuggestionsLabel => _t('Try asking', 'جرّب أن تسأل');
  String get aiTyping => _t('Spartan AI is typing', 'سبارتان AI يكتب');
  String get aiYou => _t('You', 'أنت');
  String get aiRefusalLabel =>
      _t("Spartan AI can't help with this", 'لا يمكن لسبارتان AI المساعدة هنا');

  // Grounding of an answer (verified records vs AI suggestions/estimates).
  String get aiVerifiedTitle =>
      _t('Verified from your plan / our library', 'موثّق من خطتك / مكتبتنا');
  String get aiSuggestionBadge =>
      _t('AI suggestion', 'اقتراح من الذكاء الاصطناعي');
  String get aiSuggestionNote => _t(
    'Suggestions are not verified data. Check with your coach.',
    'الاقتراحات ليست بيانات موثّقة. راجع مدربك.',
  );
  String get aiEstimateNote => _t(
    'Some values are estimates (not in our nutrition library)',
    'بعض القيم تقديرية (غير موجودة في مكتبة التغذية لدينا)',
  );

  // Thinking status while waiting for an answer (rotates).
  List<String> get aiThinkingSteps => [
    _t('Reading your plan...', 'بنقرا خطتك...'),
    _t('Checking our exercise library...', 'بنراجع مكتبة التمارين...'),
    _t('Writing your answer...', 'بنكتب إجابتك...'),
  ];

  // Knowledge-base citations.
  String get aiSourcesTitle => _t('Sources', 'المصادر');
  String get aiSourcesBased =>
      _t('Based on approved sources', 'مبنية على مصادر معتمدة');
  String get aiSourcesKeywordOnly =>
      _t('(keyword search only)', '(بحث بالكلمات المفتاحية فقط)');
  String get aiSourceReferenced => _t('Referenced', 'مُستشهد به');
  String get aiSourceRelated => _t('Related', 'ذو صلة');
  String get aiSourceLicense => _t('License', 'الترخيص');
  String get aiSourceLink => _t('Link', 'الرابط');
  String get aiSourceCopyLink => _t('Copy link', 'نسخ الرابط');

  /// `p. 4` / `pp. 4–5`; null when the source has no page information.
  String? aiSourcePages(AiSource source) {
    final start = source.pageStart;
    if (start == null) return null;
    final end = source.lastPage;
    String n(int v) => _ar ? _arabicDigits('$v') : '$v';
    if (end == null) return _t('p. ${n(start)}', 'ص ${n(start)}');
    return _t('pp. ${n(start)}–${n(end)}', 'ص ${n(start)}–${n(end)}');
  }

  static String _arabicDigits(String input) {
    const digits = '٠١٢٣٤٥٦٧٨٩';
    return input.replaceAllMapped(
      RegExp('[0-9]'),
      (m) => digits[int.parse(m[0]!)],
    );
  }

  /// Notice for an answer the knowledge base did not ground.
  String aiKnowledgeNotice(AiKnowledgeReason? reason) => switch (reason) {
    AiKnowledgeReason.retrievalError => _t(
      "Couldn't check the knowledge base right now — this answer is general guidance, not from verified sources.",
      'تعذّر فحص قاعدة المعرفة الآن — هذه الإجابة إرشادات عامة وليست من مصادر موثّقة.',
    ),
    AiKnowledgeReason.noApprovedSource => _t(
      "No approved sources are available yet — this answer is general guidance, not from verified sources.",
      'لا توجد مصادر معتمدة بعد — هذه الإجابة إرشادات عامة وليست من مصادر موثّقة.',
    ),
    _ => _t(
      "The approved knowledge base doesn't cover this question — this answer is general guidance, not from verified sources.",
      'قاعدة المعرفة المعتمدة لا تغطي هذا السؤال — هذه الإجابة إرشادات عامة وليست من مصادر موثّقة.',
    ),
  };

  // Composer.
  String get aiInputHint =>
      _t('Ask about training or nutrition', 'اسأل عن التمارين أو التغذية');
  String get aiSend => _t('Send message', 'إرسال الرسالة');
  String aiCounter(String current, String max) => '$current / $max';
  String get aiPlanForMe => _t('Plan for me', 'خطة لي');
  String get aiIntentChat => _t('Chat', 'محادثة');
  String get aiIntentWorkout => _t('Workout plan', 'خطة تمرين');
  String get aiIntentNutrition => _t('Nutrition plan', 'خطة تغذية');
  String get aiPersonalize => _t('Personalize', 'تخصيص');
  String get aiPersonalized => _t('Personalized', 'مخصص');

  // Context sheet.
  String get aiContextTitle => _t('About your training', 'عن تدريبك');
  String get aiContextBody => _t(
    'Optional. Shared with Spartan AI to tailor answers. Saved on this device only.',
    'اختياري. تتم مشاركته مع سبارتان AI لتخصيص الإجابات. يُحفظ على هذا الجهاز فقط.',
  );
  String get aiContextGoal => _t('Goal', 'الهدف');
  String get aiContextExperience => _t('Experience', 'الخبرة');
  String get aiContextDays => _t('Days per week', 'أيام في الأسبوع');
  String get aiContextEquipment => _t('Equipment', 'المعدات');
  String get aiContextUnits => _t('Units', 'الوحدات');
  String get aiContextSave => _t('Save', 'حفظ');
  String get aiContextClear => _t('Clear', 'مسح');

  String aiGoalLabel(AiGoal goal) => switch (goal) {
    AiGoal.loseFat => _t('Lose fat', 'خسارة الدهون'),
    AiGoal.buildMuscle => _t('Build muscle', 'بناء العضلات'),
    AiGoal.strength => _t('Strength', 'القوة'),
    AiGoal.endurance => _t('Endurance', 'التحمل'),
    AiGoal.generalFitness => _t('General fitness', 'لياقة عامة'),
    AiGoal.maintain => _t('Maintain', 'الحفاظ على الوزن'),
  };

  String aiExperienceLabel(AiExperience value) => switch (value) {
    AiExperience.beginner => _t('Beginner', 'مبتدئ'),
    AiExperience.intermediate => _t('Intermediate', 'متوسط'),
    AiExperience.advanced => _t('Advanced', 'متقدم'),
  };

  String aiEquipmentLabel(AiEquipment value) => switch (value) {
    AiEquipment.bodyweight => _t('Bodyweight', 'وزن الجسم'),
    AiEquipment.dumbbells => _t('Dumbbells', 'دمبل'),
    AiEquipment.barbell => _t('Barbell', 'بار'),
    AiEquipment.machines => _t('Machines', 'أجهزة'),
    AiEquipment.cables => _t('Cables', 'كابلات'),
    AiEquipment.kettlebells => _t('Kettlebells', 'كيتل بل'),
    AiEquipment.bands => _t('Bands', 'أحزمة مطاطية'),
    AiEquipment.fullGym => _t('Full gym', 'نادٍ كامل'),
    AiEquipment.homeGym => _t('Home gym', 'نادٍ منزلي'),
  };

  String aiUnitsLabel(AiUnits value) => switch (value) {
    AiUnits.metric => _t('Metric (kg, cm)', 'متري (كجم، سم)'),
    AiUnits.imperial => _t('Imperial (lb, in)', 'إمبراطوري (رطل، بوصة)'),
  };

  // History.
  String get aiHistoryTitle => _t('Conversations', 'المحادثات');
  String get aiHistoryEmpty =>
      _t('No saved conversations yet.', 'لا توجد محادثات محفوظة بعد.');
  String get aiUntitled => _t('Conversation', 'محادثة');
  String get aiDeleteTooltip => _t('Delete conversation', 'حذف المحادثة');
  String get aiDeleteTitle =>
      _t('Delete this conversation?', 'حذف هذه المحادثة؟');
  String get aiDeleteBody => _t(
    'The messages are removed. Plans you already saved stay in your plans.',
    'تُحذف الرسائل. الخطط التي حفظتها تبقى في خططك.',
  );
  String get aiOpenFailed =>
      _t("Couldn't open the conversation.", 'تعذر فتح المحادثة.');

  // Not connected / activation.
  String get aiNotConnectedTitle =>
      _t("Spartan AI isn't connected yet", 'سبارتان AI غير متصل بعد');
  String get aiNotConnectedBody => _t(
    "The assistant isn't switched on for this app yet, so there are no answers to show. Check back soon.",
    'لم يتم تشغيل المساعد لهذا التطبيق بعد، لذلك لا توجد إجابات لعرضها. عد قريبًا.',
  );
  String get aiCheckAgain => _t('Check again', 'تحقق مرة أخرى');
  String get aiActivationTitle => _t('Activate your account', 'فعّل حسابك');
  String get aiActivationBody => _t(
    'Spartan AI is available once your account is activated.',
    'يتوفر سبارتان AI بعد تفعيل حسابك.',
  );
  String get aiActivationCta => _t('Activate', 'تفعيل');

  // Plan drafting (asynchronous plan requests).
  String get aiDrafting =>
      _t('Spartan is drafting your plan…', 'سبارتان يُعدّ خطتك…');
  String get aiDraftingCancel => _t('Cancel', 'إلغاء');

  // Reporting a response (Google Play AI-generated content policy).
  String get aiReportAction => _t('Report response', 'الإبلاغ عن الرد');
  String get aiReportedLabel => _t('Response reported', 'تم الإبلاغ عن الرد');
  String get aiReportTitle => _t('Report this response', 'الإبلاغ عن هذا الرد');
  String get aiReportBody => _t(
    'Tell us what is wrong with this answer. Our team will review it.',
    'أخبرنا بما يزعجك في هذه الإجابة. سيراجعها فريقنا.',
  );
  String aiReportReasonLabel(AiReportReason reason) => switch (reason) {
    AiReportReason.offensive => _t(
      'Offensive or inappropriate',
      'مسيء أو غير لائق',
    ),
    AiReportReason.harmful => _t('Harmful or unsafe', 'ضار أو غير آمن'),
    AiReportReason.inaccurate => _t(
      'Inaccurate or misleading',
      'غير دقيق أو مضلل',
    ),
    AiReportReason.other => _t('Other', 'سبب آخر'),
  };
  String get aiReportNoteHint =>
      _t('Add details (optional)', 'أضف تفاصيل (اختياري)');
  String get aiReportSubmit => _t('Submit report', 'إرسال البلاغ');
  String get aiReportThanks =>
      _t("Thanks — we'll review this response", 'شكرًا لك — سنراجع هذا الرد');

  // Failures.
  String aiFailureText(AiFailure failure) => switch (failure.kind) {
    AiFailureKind.network => networkBody(
      failure.networkKind ?? NetworkFailureKind.noNetwork,
    ),
    AiFailureKind.rateLimited => _t(
      'You are sending messages too fast. Wait a moment, then try again.',
      'ترسل الرسائل بسرعة كبيرة. انتظر قليلًا ثم حاول مرة أخرى.',
    ),
    AiFailureKind.unavailable => _t(
      'Spartan AI is temporarily unavailable. Please try again in a few minutes.',
      'سبارتان AI غير متاح مؤقتًا. حاول مرة أخرى بعد دقائق.',
    ),
    AiFailureKind.providerError => _t(
      'Spartan AI could not answer right now. Nothing was saved. Try again.',
      'تعذر على سبارتان AI الرد الآن. لم يتم حفظ شيء. حاول مرة أخرى.',
    ),
    AiFailureKind.invalidOutput => _t(
      'The answer was not usable. Nothing was saved. Try again.',
      'لم تكن الإجابة صالحة. لم يتم حفظ شيء. حاول مرة أخرى.',
    ),
    AiFailureKind.subscription => subRequiredTitle,
    AiFailureKind.featureRequired => featureRequiredTitle(failure.feature),
    AiFailureKind.activation => aiActivationTitle,
    AiFailureKind.conversationLimit => _t(
      'This conversation is full or you have too many conversations. Start a new one or delete an old one.',
      'هذه المحادثة ممتلئة أو لديك محادثات كثيرة. ابدأ محادثة جديدة أو احذف قديمة.',
    ),
    AiFailureKind.workoutCap => _t(
      'You have reached the limit of active workout plans. Deactivate one, then try again.',
      'وصلت إلى حد خطط التمرين النشطة. أوقف خطة ثم حاول مرة أخرى.',
    ),
    AiFailureKind.nutritionCap => _t(
      'You have reached the limit of nutrition plans. Delete one, then try again.',
      'وصلت إلى حد خطط التغذية. احذف خطة ثم حاول مرة أخرى.',
    ),
    AiFailureKind.planDeleted => _t(
      'This plan was saved before and then deleted, so it cannot be saved again.',
      'تم حفظ هذه الخطة سابقًا ثم حذفها، لذلك لا يمكن حفظها مجددًا.',
    ),
    AiFailureKind.planOutdated => _t(
      'This plan was made by an older version of Spartan AI. Ask for a new nutrition plan.',
      'أُنشئت هذه الخطة بإصدار أقدم من سبارتان AI. اطلب خطة تغذية جديدة.',
    ),
    AiFailureKind.notFound => _t(
      'This item no longer exists.',
      'هذا العنصر لم يعد موجودًا.',
    ),
    AiFailureKind.dailyLimit => _t(
      "You've reached today's Spartan AI limit. Nothing was saved. Try again tomorrow.",
      'وصلت إلى حد سبارتان AI اليوم. لم يتم حفظ شيء. حاول مرة أخرى غدًا.',
    ),
    AiFailureKind.planTimeout => _t(
      'Spartan is taking too long to build this plan. Please try again.',
      'سبارتان أخد وقت طويل في تجهيز الخطة. حاول تاني.',
    ),
    AiFailureKind.other => localizedError(failure.message ?? errorGeneric),
  };

  // Plan previews.
  String get aiWorkoutPlanLabel => _t('Workout plan', 'خطة تمرين');
  String get aiNutritionPlanLabel => _t('Nutrition plan', 'خطة تغذية');
  String get aiChooseWorkout => _t('Choose This Workout', 'اختر هذا التمرين');
  String get aiAddNutrition =>
      _t('Add to My Nutrition Plan', 'أضف إلى خطتي الغذائية');
  String get aiSplit => _t('Split', 'التقسيم');
  String aiDayLabel(int number) =>
      _t('Day $number', 'اليوم ${_arabicDigits('$number')}');
  String get aiRestShort => _t('Rest', 'راحة');
  String get aiDailyTargets => _t('Daily targets', 'الأهداف اليومية');
  String get aiNutritionFromDatabase => _t(
    'Nutrition values are calculated from the food database.',
    'القيم الغذائية محسوبة من قاعدة بيانات الأطعمة.',
  );
  String get aiUnmatchedTitle => _t(
    'Not in the food database (not included)',
    'غير موجود في قاعدة بيانات الأطعمة (غير مضمّن)',
  );
  String get aiLegacyNutritionPlan => _t(
    'Made by an older version: these values were estimated by AI. Ask for a new plan.',
    'أُنشئت بإصدار أقدم: هذه القيم قدّرها الذكاء الاصطناعي. اطلب خطة جديدة.',
  );
  String get aiSavedBadge => _t('Saved', 'تم الحفظ');
  String get aiAlreadySaved => _t('Already saved', 'محفوظة بالفعل');
  String get aiAiBadge => 'AI';
  String get aiConfirm => _t('Save plan', 'حفظ الخطة');
  String get aiConfirmWorkoutTitle =>
      _t('Save this workout plan?', 'حفظ خطة التمرين هذه؟');
  String get aiConfirmWorkoutBody => _t(
    'It will be added to your Independent workout plans. You can edit it afterwards.',
    'ستُضاف إلى خطط التمرين المستقلة الخاصة بك. يمكنك تعديلها لاحقًا.',
  );
  String get aiConfirmNutritionTitle =>
      _t('Add to your nutrition plans?', 'إضافة إلى خطط التغذية؟');
  String get aiConfirmNutritionBody => _t(
    'It will be added to My plans in Nutrition. You can edit it afterwards.',
    'ستُضاف إلى خططي في التغذية. يمكنك تعديلها لاحقًا.',
  );
  String get aiWorkoutSaved =>
      _t('Saved to your workout plans', 'تم الحفظ في خطط التمرين');
  String get aiNutritionSaved =>
      _t('Saved to My nutrition plans', 'تم الحفظ في خططي الغذائية');

  String aiDaysCount(String n) => _t('$n days', '$n أيام');
  String aiExercisesCount(String n) => _t('$n exercises', '$n تمارين');
  String aiMealsCount(String n) => _t('$n meals', '$n وجبات');
}
