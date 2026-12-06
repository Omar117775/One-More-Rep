/// Spartan AI domain models and ALL JSON parsing for `/api/v1/ai/*`.
/// The backend contract (docs/architecture/SPARTAN_AI.md) is isolated here so
/// a contract change stays local.
library;

import '../../core/parsing.dart';
import '../nutrition/nutrition.dart';

/// What the user wants from the next message (`intent` on send).
enum AiIntent {
  chat('chat'),
  workoutPlan('workout_plan'),
  nutritionPlan('nutrition_plan');

  const AiIntent(this.wire);

  final String wire;

  static AiIntent parse(Object? raw) {
    final value = raw?.toString();
    for (final intent in values) {
      if (intent.wire == value) return intent;
    }
    return chat;
  }
}

enum AiRole { user, assistant }

/// Why a user reports an assistant response (`reason` on report).
enum AiReportReason {
  offensive('offensive'),
  harmful('harmful'),
  inaccurate('inaccurate'),
  other('other');

  const AiReportReason(this.wire);

  final String wire;
}

/// Maximum length of the optional report note (server limit).
const aiMaxReportNoteLength = 500;

enum AiMessageKind {
  text,
  workoutPlan,
  nutritionPlan,
  refusal;

  static AiMessageKind parse(Object? raw) => switch (raw?.toString()) {
    'workout_plan' => workoutPlan,
    'nutrition_plan' => nutritionPlan,
    'refusal' => refusal,
    _ => text,
  };
}

/// Maximum characters of one message (server-validated too).
const aiMaxMessageLength = 2000;

/// One suggested prompt, with both languages.
class AiSuggestion {
  const AiSuggestion({
    required this.id,
    required this.intent,
    required this.textEn,
    required this.textAr,
  });

  final Object? id;
  final AiIntent intent;
  final String textEn;
  final String textAr;

  /// Text in [languageCode] (`ar` or anything else = English), falling back to
  /// the other language when one is missing.
  String textFor(String languageCode) {
    final primary = languageCode == 'ar' ? textAr : textEn;
    final fallback = languageCode == 'ar' ? textEn : textAr;
    return primary.isNotEmpty ? primary : fallback;
  }

  static AiSuggestion? tryParse(dynamic raw) {
    if (raw is! Map) return null;
    final text = raw['text'];
    final en = text is Map ? text['en']?.toString() ?? '' : '';
    final ar = text is Map ? text['ar']?.toString() ?? '' : '';
    if (en.isEmpty && ar.isEmpty) return null;
    return AiSuggestion(
      id: raw['id'],
      intent: AiIntent.parse(raw['intent']),
      textEn: en,
      textAr: ar,
    );
  }
}

/// `GET /ai/suggestions`: prompts plus whether the provider is configured.
class AiSuggestions {
  const AiSuggestions({this.items = const [], this.available = false});

  final List<AiSuggestion> items;
  final bool available;

  factory AiSuggestions.fromJson(dynamic raw) {
    if (raw is! Map) throw const FormatException('ai suggestions');
    final meta = raw['meta'];
    return AiSuggestions(
      items: [
        for (final entry in raw['data'] is List ? raw['data'] as List : [])
          ?AiSuggestion.tryParse(entry),
      ],
      available: meta is Map && parseBool(meta['available']),
    );
  }
}

class AiConversation {
  const AiConversation({
    required this.id,
    this.title = '',
    this.createdAt,
    this.updatedAt,
  });

  final Object? id;
  final String title;
  final DateTime? createdAt;
  final DateTime? updatedAt;

  factory AiConversation.fromJson(dynamic raw) {
    final data = raw is Map && raw['data'] is Map ? raw['data'] : raw;
    if (data is! Map) throw const FormatException('ai conversation');
    return AiConversation(
      id: data['id'],
      title: data['title']?.toString() ?? '',
      createdAt: parseDate(data['created_at']),
      updatedAt: parseDate(data['updated_at']),
    );
  }

  static List<AiConversation> parseList(List<dynamic> entries) =>
      mapList(entries, AiConversation.fromJson);
}

// ---------------------------------------------------------------------------
// Plans (the `structured` payload of plan messages)
// ---------------------------------------------------------------------------

class AiExercise {
  const AiExercise({
    required this.name,
    this.sets,
    this.repsMin,
    this.repsMax,
    this.restSeconds,
    this.instructions = '',
    this.notes = '',
  });

  final String name;
  final int? sets;
  final int? repsMin;
  final int? repsMax;
  final int? restSeconds;
  final String instructions;
  final String notes;

  /// `8`, or `8-12` when the range differs; empty when unknown.
  String get repsLabel {
    final min = repsMin;
    final max = repsMax;
    if (min == null && max == null) return '';
    if (min == null || max == null || min == max) return '${min ?? max}';
    return '$min-$max';
  }

  factory AiExercise.fromJson(dynamic raw) {
    if (raw is! Map) throw const FormatException('ai exercise');
    return AiExercise(
      name: raw['name']?.toString() ?? '',
      sets: parseInt(raw['sets']),
      repsMin: parseInt(raw['reps_min']),
      repsMax: parseInt(raw['reps_max']),
      restSeconds: parseInt(raw['rest_seconds']),
      instructions: raw['instructions']?.toString() ?? '',
      notes: raw['notes']?.toString() ?? '',
    );
  }
}

class AiWorkoutDay {
  const AiWorkoutDay({
    required this.dayNumber,
    required this.name,
    this.exercises = const [],
  });

  final int dayNumber;
  final String name;
  final List<AiExercise> exercises;

  factory AiWorkoutDay.fromJson(dynamic raw) {
    if (raw is! Map) throw const FormatException('ai workout day');
    return AiWorkoutDay(
      dayNumber: parseInt(raw['day_number']) ?? 0,
      name: raw['name']?.toString() ?? '',
      exercises: mapList(raw['exercises'], AiExercise.fromJson),
    );
  }
}

class AiWorkoutPlan {
  const AiWorkoutPlan({
    required this.name,
    this.split = '',
    this.notes = '',
    this.days = const [],
  });

  final String name;
  final String split;
  final String notes;
  final List<AiWorkoutDay> days;

  int get exerciseCount => days.fold(0, (sum, d) => sum + d.exercises.length);

  factory AiWorkoutPlan.fromJson(dynamic raw) {
    if (raw is! Map) throw const FormatException('ai workout plan');
    return AiWorkoutPlan(
      name: raw['name']?.toString() ?? '',
      split: raw['split']?.toString() ?? '',
      notes: raw['notes']?.toString() ?? '',
      days: mapList(raw['days'], AiWorkoutDay.fromJson),
    );
  }
}

class AiFoodItem {
  const AiFoodItem({
    required this.food,
    this.quantity,
    this.unit,
    this.kcal = 0,
    this.proteinG = 0,
    this.carbsG = 0,
    this.fatG = 0,
  });

  final String food;
  final double? quantity;
  final FoodUnit? unit;
  final double kcal;
  final double proteinG;
  final double carbsG;
  final double fatG;

  NutritionTotals get totals => NutritionTotals(
    kcal: kcal,
    proteinG: proteinG,
    carbsG: carbsG,
    fatG: fatG,
    itemCount: 1,
  );

  factory AiFoodItem.fromJson(dynamic raw) {
    if (raw is! Map) throw const FormatException('ai food item');
    return AiFoodItem(
      food: raw['food']?.toString() ?? '',
      quantity: parseDecimal(raw['quantity']),
      unit: FoodUnit.parse(raw['unit']),
      kcal: parseDecimal(raw['kcal']) ?? 0,
      proteinG: parseDecimal(raw['protein_g']) ?? 0,
      carbsG: parseDecimal(raw['carbs_g']) ?? 0,
      fatG: parseDecimal(raw['fat_g']) ?? 0,
    );
  }
}

class AiMeal {
  const AiMeal({required this.name, this.time, this.items = const []});

  final String name;

  /// `HH:MM` or null.
  final String? time;
  final List<AiFoodItem> items;

  NutritionTotals get totals =>
      items.fold(NutritionTotals.zero, (sum, i) => sum + i.totals);

  factory AiMeal.fromJson(dynamic raw) {
    if (raw is! Map) throw const FormatException('ai meal');
    final time = raw['time']?.toString();
    return AiMeal(
      name: raw['name']?.toString() ?? '',
      time: time == null || time.length < 5 ? null : time.substring(0, 5),
      items: mapList(raw['items'], AiFoodItem.fromJson),
    );
  }
}

class AiNutritionDay {
  const AiNutritionDay({this.dayOfWeek, this.meals = const []});

  /// 1..7 (Monday..Sunday) or null = every day.
  final int? dayOfWeek;
  final List<AiMeal> meals;

  factory AiNutritionDay.fromJson(dynamic raw) {
    if (raw is! Map) throw const FormatException('ai nutrition day');
    final dow = parseInt(raw['day_of_week']);
    return AiNutritionDay(
      dayOfWeek: dow != null && dow >= 1 && dow <= 7 ? dow : null,
      meals: mapList(raw['meals'], AiMeal.fromJson),
    );
  }
}

/// A planned food the backend could not match to the food database (D29). It
/// is listed for transparency and is NOT part of the plan or its totals.
class AiUnmatchedItem {
  const AiUnmatchedItem({required this.food, this.quantity, this.unit});

  final String food;
  final double? quantity;
  final FoodUnit? unit;

  factory AiUnmatchedItem.fromJson(dynamic raw) {
    if (raw is String) return AiUnmatchedItem(food: raw);
    if (raw is! Map) throw const FormatException('ai unmatched item');
    return AiUnmatchedItem(
      food: raw['food']?.toString() ?? '',
      quantity: parseDecimal(raw['quantity']),
      unit: FoodUnit.parse(raw['unit']),
    );
  }
}

class AiNutritionPlan {
  const AiNutritionPlan({
    required this.name,
    this.dailyKcal = 0,
    this.proteinG = 0,
    this.carbsG = 0,
    this.fatG = 0,
    this.notes = '',
    this.days = const [],
    this.unmatchedItems = const [],
    this.fromFoodDatabase = false,
  });

  final String name;
  final double dailyKcal;
  final double proteinG;
  final double carbsG;
  final double fatG;
  final String notes;
  final List<AiNutritionDay> days;

  /// Planned foods that are not in the food database (not included).
  final List<AiUnmatchedItem> unmatchedItems;

  /// True when the backend calculated every value from the food database
  /// (`nutrition_source == "food_database"`). Older plans carry AI estimates.
  final bool fromFoodDatabase;

  /// The plan's daily totals, calculated by the backend from the matched
  /// foods (older plans: the values the model stated).
  NutritionTotals get targets => NutritionTotals(
    kcal: dailyKcal,
    proteinG: proteinG,
    carbsG: carbsG,
    fatG: fatG,
  );

  factory AiNutritionPlan.fromJson(dynamic raw) {
    if (raw is! Map) throw const FormatException('ai nutrition plan');
    return AiNutritionPlan(
      name: raw['name']?.toString() ?? '',
      dailyKcal: parseDecimal(raw['daily_kcal']) ?? 0,
      proteinG: parseDecimal(raw['protein_g']) ?? 0,
      carbsG: parseDecimal(raw['carbs_g']) ?? 0,
      fatG: parseDecimal(raw['fat_g']) ?? 0,
      notes: raw['notes']?.toString() ?? '',
      days: mapList(raw['days'], AiNutritionDay.fromJson),
      unmatchedItems: mapList(
        raw['unmatched_items'],
        AiUnmatchedItem.fromJson,
      ).where((item) => item.food.isNotEmpty).toList(),
      fromFoodDatabase: raw['nutrition_source']?.toString() == 'food_database',
    );
  }
}

// ---------------------------------------------------------------------------
// Messages
// ---------------------------------------------------------------------------

/// One knowledge-base source attached to an assistant answer.
class AiSource {
  const AiSource({
    required this.ref,
    required this.title,
    this.publisher = '',
    this.license = '',
    this.url,
    this.pageStart,
    this.pageEnd,
    this.heading,
    this.excerpt = '',
    this.cited = false,
  });

  /// Marker used in the answer text, e.g. `S1`.
  final String ref;
  final String title;
  final String publisher;
  final String license;
  final String? url;
  final int? pageStart;
  final int? pageEnd;
  final String? heading;
  final String excerpt;

  /// True when the answer actually cites this source; false = only retrieved.
  final bool cited;

  /// Last page when it differs from [pageStart]; null otherwise.
  int? get lastPage {
    final start = pageStart;
    final end = pageEnd;
    return start != null && end != null && end > start ? end : null;
  }

  static AiSource? tryParse(dynamic raw) {
    if (raw is! Map) return null;
    String? text(Object? v) {
      final s = v?.toString().trim();
      return s == null || s.isEmpty ? null : s;
    }

    final title = text(raw['source_title']);
    final ref = text(raw['ref']);
    if (title == null || ref == null) return null;
    return AiSource(
      ref: ref,
      title: title,
      publisher: text(raw['publisher']) ?? '',
      license: text(raw['license']) ?? '',
      url: text(raw['url']),
      pageStart: parseInt(raw['page_start']),
      pageEnd: parseInt(raw['page_end']),
      heading: text(raw['heading']),
      excerpt: text(raw['excerpt']) ?? '',
      cited: parseBool(raw['cited']),
    );
  }
}

enum AiKnowledgeReason {
  noApprovedSource,
  noRelevantSource,
  retrievalError;

  static AiKnowledgeReason? parse(Object? raw) => switch (raw?.toString()) {
    'no_approved_source' => noApprovedSource,
    'no_relevant_source' => noRelevantSource,
    'retrieval_error' => retrievalError,
    _ => null,
  };
}

/// Whether the approved knowledge base was consulted for an answer.
class AiKnowledge {
  const AiKnowledge({required this.used, this.reason, this.degraded = false});

  final bool used;
  final AiKnowledgeReason? reason;

  /// Keyword search only (semantic retrieval unavailable).
  final bool degraded;

  static AiKnowledge? tryParse(dynamic raw) {
    if (raw is! Map) return null;
    return AiKnowledge(
      used: parseBool(raw['used']),
      reason: AiKnowledgeReason.parse(raw['reason']),
      degraded: parseBool(raw['degraded']),
    );
  }
}

/// What kind of backend record a grounding source points to.
enum AiGroundingType {
  exercise('exercise'),
  food('food'),
  workoutPlan('workout_plan'),
  nutritionPlan('nutrition_plan');

  const AiGroundingType(this.wire);

  final String wire;

  /// Null for an unknown type (such a source is skipped, never guessed).
  static AiGroundingType? tryParse(Object? raw) {
    final value = raw?.toString();
    for (final type in values) {
      if (type.wire == value) return type;
    }
    return null;
  }
}

/// One record the answer is grounded on (`grounding.sources[]`).
class AiGroundingSource {
  const AiGroundingSource({required this.type, required this.label});

  final AiGroundingType type;
  final String label;

  static AiGroundingSource? tryParse(dynamic raw) {
    if (raw is! Map) return null;
    final type = AiGroundingType.tryParse(raw['type']);
    final label = raw['label']?.toString().trim() ?? '';
    if (type == null || label.isEmpty) return null;
    return AiGroundingSource(type: type, label: label);
  }
}

/// Additive `grounding` object of an assistant message. Absent/null on old
/// messages; every field is parsed defensively.
class AiGrounding {
  const AiGrounding({
    this.sources = const [],
    this.nutritionEstimate = false,
    this.hasSuggestion = false,
  });

  /// Verified records (our library or the user's plan) behind the answer.
  final List<AiGroundingSource> sources;

  /// Some nutrition numbers in the answer are NOT from our library.
  final bool nutritionEstimate;

  /// The answer contains AI suggestions (alternative exercises / meals).
  final bool hasSuggestion;

  bool get isEmpty => sources.isEmpty && !nutritionEstimate && !hasSuggestion;

  static AiGrounding? tryParse(dynamic raw) {
    if (raw is! Map) return null;
    final grounding = AiGrounding(
      sources: [
        for (final s in raw['sources'] is List ? raw['sources'] as List : [])
          ?AiGroundingSource.tryParse(s),
      ],
      nutritionEstimate: parseBool(raw['nutrition_estimate']),
      hasSuggestion: parseBool(raw['has_suggestion']),
    );
    return grounding.isEmpty ? null : grounding;
  }
}

/// Local quick prompts for the empty chat, used when `GET /ai/suggestions`
/// returns none. Plain chat intent; the backend does all the answering.
const defaultAiSuggestions = <AiSuggestion>[
  AiSuggestion(
    id: 'local-workout-today',
    intent: AiIntent.chat,
    textEn: "What's my workout today?",
    textAr: 'إيه تمرين النهارده؟',
  ),
  AiSuggestion(
    id: 'local-explain-plan',
    intent: AiIntent.chat,
    textEn: 'Explain my plan',
    textAr: 'اشرح لي خطتي',
  ),
  AiSuggestion(
    id: 'local-squat-form',
    intent: AiIntent.chat,
    textEn: 'How do I do a squat correctly?',
    textAr: 'إزاي أعمل سكوات بشكل صحيح؟',
  ),
  AiSuggestion(
    id: 'local-koshari',
    intent: AiIntent.chat,
    textEn: 'Calories in koshari?',
    textAr: 'كام سعرة في الكشري؟',
  ),
  AiSuggestion(
    id: 'local-bench-alternative',
    intent: AiIntent.chat,
    textEn: 'Suggest an alternative to bench press',
    textAr: 'اقترح بديل لتمرين البنش برس',
  ),
  AiSuggestion(
    id: 'local-meal-goal',
    intent: AiIntent.chat,
    textEn: 'Suggest a meal for my goal',
    textAr: 'اقترح وجبة تناسب هدفي',
  ),
];

class AiMessage {
  const AiMessage({
    required this.id,
    required this.role,
    required this.kind,
    required this.content,
    this.conversationId,
    this.workout,
    this.nutrition,
    this.language,
    this.disclaimer,
    this.createdAt,
    this.sources = const [],
    this.knowledge,
    this.grounding,
  });

  final Object? id;
  final Object? conversationId;
  final AiRole role;
  final AiMessageKind kind;
  final String content;

  /// Parsed `structured` payload: set only for the matching plan kind and only
  /// when it parsed (a malformed plan degrades to its text [content]).
  final AiWorkoutPlan? workout;
  final AiNutritionPlan? nutrition;
  final String? language;
  final String? disclaimer;
  final DateTime? createdAt;

  /// Knowledge-base sources (empty when not grounded or on old messages).
  final List<AiSource> sources;

  /// Null = the knowledge base was not consulted (nothing to show).
  final AiKnowledge? knowledge;

  /// Null on old messages and when the backend sent nothing usable.
  final AiGrounding? grounding;

  bool get isRefusal => kind == AiMessageKind.refusal;
  bool get hasPlan => workout != null || nutrition != null;

  factory AiMessage.fromJson(dynamic raw) {
    final data = raw is Map && raw['data'] is Map ? raw['data'] : raw;
    if (data is! Map) throw const FormatException('ai message');
    final role = data['role']?.toString() == 'user'
        ? AiRole.user
        : AiRole.assistant;
    var kind = AiMessageKind.parse(data['kind']);
    final structured = data['structured'];
    AiWorkoutPlan? workout;
    AiNutritionPlan? nutrition;
    try {
      if (kind == AiMessageKind.workoutPlan && structured is Map) {
        workout = AiWorkoutPlan.fromJson(structured);
        if (workout.days.isEmpty) workout = null;
      } else if (kind == AiMessageKind.nutritionPlan && structured is Map) {
        nutrition = AiNutritionPlan.fromJson(structured);
        if (nutrition.days.isEmpty) nutrition = null;
      }
    } on FormatException {
      workout = null;
      nutrition = null;
    }
    // A plan kind without a usable plan is shown as plain text.
    if (workout == null && nutrition == null && kind != AiMessageKind.refusal) {
      kind = AiMessageKind.text;
    }
    final disclaimer = data['disclaimer']?.toString();
    return AiMessage(
      id: data['id'],
      conversationId: data['conversation_id'],
      role: role,
      kind: kind,
      content: data['content']?.toString() ?? '',
      workout: workout,
      nutrition: nutrition,
      language: data['language']?.toString(),
      disclaimer: disclaimer == null || disclaimer.isEmpty ? null : disclaimer,
      createdAt: parseDate(data['created_at']),
      sources: [
        for (final s in data['sources'] is List ? data['sources'] as List : [])
          ?AiSource.tryParse(s),
      ],
      knowledge: AiKnowledge.tryParse(data['knowledge']),
      grounding: role == AiRole.user
          ? null
          : AiGrounding.tryParse(data['grounding']),
    );
  }
}

/// `GET /ai/conversations/{id}`: the conversation with its messages in
/// chronological order.
class AiConversationDetail {
  const AiConversationDetail({
    required this.conversation,
    this.messages = const [],
  });

  final AiConversation conversation;
  final List<AiMessage> messages;

  factory AiConversationDetail.fromJson(dynamic raw) {
    final data = raw is Map && raw['data'] is Map ? raw['data'] : raw;
    if (data is! Map) throw const FormatException('ai conversation detail');
    return AiConversationDetail(
      conversation: AiConversation.fromJson(data),
      messages: mapList(data['messages'], AiMessage.fromJson),
    );
  }
}

/// `POST /ai/conversations/{id}/messages`: the assistant reply plus the id the
/// server gave the user's message.
class AiSendResult {
  const AiSendResult({required this.reply, this.userMessageId});

  final AiMessage reply;
  final Object? userMessageId;

  factory AiSendResult.fromJson(dynamic raw) {
    if (raw is! Map) throw const FormatException('ai send result');
    final meta = raw['meta'];
    return AiSendResult(
      reply: AiMessage.fromJson(raw['data']),
      userMessageId: meta is Map ? meta['user_message_id'] : null,
    );
  }
}

enum AiPlanRequestStatus {
  queued,
  running,
  succeeded,
  failed,
  canceled;

  bool get isOpen => this == queued || this == running;

  /// Unknown values are treated as failed so a plan is never shown by mistake.
  static AiPlanRequestStatus parse(Object? raw) {
    for (final v in values) {
      if (v.name == raw?.toString()) return v;
    }
    return failed;
  }
}

/// `/ai/plan-requests`: one asynchronous workout/nutrition plan generation.
class AiPlanRequest {
  const AiPlanRequest({
    required this.id,
    required this.status,
    this.conversationId,
    this.intent = AiIntent.chat,
    this.errorCode,
    this.attempts = 0,
    this.pollAfterSeconds,
    this.resultMessage,
    this.createdAt,
  });

  final String id;
  final Object? conversationId;
  final AiIntent intent;
  final AiPlanRequestStatus status;
  final String? errorCode;
  final int attempts;

  /// Server hint while the request is open; null once finished.
  final int? pollAfterSeconds;

  /// The assistant message, present only when [status] is succeeded.
  final AiMessage? resultMessage;

  /// Server creation time, when sent; used to bound a resumed request's wait.
  final DateTime? createdAt;

  factory AiPlanRequest.fromJson(dynamic raw) {
    final data = raw is Map && raw['data'] is Map ? raw['data'] : raw;
    if (data is! Map || data['id'] == null) {
      throw const FormatException('ai plan request');
    }
    final result = data['result_message'];
    return AiPlanRequest(
      id: data['id'].toString(),
      conversationId: data['conversation_id'],
      intent: AiIntent.parse(data['intent']),
      status: AiPlanRequestStatus.parse(data['status']),
      errorCode: data['error_code']?.toString(),
      attempts: parseInt(data['attempts']) ?? 0,
      pollAfterSeconds: parseInt(data['poll_after_seconds']),
      resultMessage: result is Map ? AiMessage.fromJson(result) : null,
      createdAt: parseDate(data['created_at']),
    );
  }
}

/// Result of adopting a plan: 201 = newly saved, 200 = already saved.
class AiAdoption<T> {
  const AiAdoption({required this.plan, required this.alreadySaved});

  final T plan;
  final bool alreadySaved;
}

// ---------------------------------------------------------------------------
// Optional coarse context
// ---------------------------------------------------------------------------

enum AiGoal {
  loseFat('lose_fat'),
  buildMuscle('build_muscle'),
  strength('strength'),
  endurance('endurance'),
  generalFitness('general_fitness'),
  maintain('maintain');

  const AiGoal(this.wire);
  final String wire;

  static AiGoal? parse(Object? raw) {
    for (final v in values) {
      if (v.wire == raw?.toString()) return v;
    }
    return null;
  }
}

enum AiExperience {
  beginner,
  intermediate,
  advanced;

  String get wire => name;

  static AiExperience? parse(Object? raw) {
    for (final v in values) {
      if (v.name == raw?.toString()) return v;
    }
    return null;
  }
}

enum AiEquipment {
  bodyweight('bodyweight'),
  dumbbells('dumbbells'),
  barbell('barbell'),
  machines('machines'),
  cables('cables'),
  kettlebells('kettlebells'),
  bands('bands'),
  fullGym('full_gym'),
  homeGym('home_gym');

  const AiEquipment(this.wire);
  final String wire;

  static AiEquipment? parse(Object? raw) {
    for (final v in values) {
      if (v.wire == raw?.toString()) return v;
    }
    return null;
  }
}

enum AiUnits {
  metric,
  imperial;

  String get wire => name;

  static AiUnits? parse(Object? raw) {
    for (final v in values) {
      if (v.name == raw?.toString()) return v;
    }
    return null;
  }
}

/// The optional context the user may attach. Every field is optional; only
/// the ones set are sent. Stored locally, never trusted by the server beyond
/// enum validation.
class AiChatContext {
  const AiChatContext({
    this.goal,
    this.experience,
    this.daysPerWeek,
    this.equipment = const [],
    this.units,
  });

  static const empty = AiChatContext();

  final AiGoal? goal;
  final AiExperience? experience;
  final int? daysPerWeek;
  final List<AiEquipment> equipment;
  final AiUnits? units;

  bool get isEmpty =>
      goal == null &&
      experience == null &&
      daysPerWeek == null &&
      equipment.isEmpty &&
      units == null;

  Map<String, Object?> toJson() => {
    if (goal != null) 'goal': goal!.wire,
    if (experience != null) 'experience': experience!.wire,
    if (daysPerWeek != null) 'days_per_week': daysPerWeek,
    if (equipment.isNotEmpty) 'equipment': [for (final e in equipment) e.wire],
    if (units != null) 'units': units!.wire,
  };

  factory AiChatContext.fromJson(dynamic raw) {
    if (raw is! Map) return empty;
    final days = parseInt(raw['days_per_week']);
    return AiChatContext(
      goal: AiGoal.parse(raw['goal']),
      experience: AiExperience.parse(raw['experience']),
      daysPerWeek: days != null && days >= 1 && days <= 7 ? days : null,
      equipment: [
        for (final e
            in raw['equipment'] is List ? raw['equipment'] as List : [])
          ?AiEquipment.parse(e),
      ],
      units: AiUnits.parse(raw['units']),
    );
  }
}
