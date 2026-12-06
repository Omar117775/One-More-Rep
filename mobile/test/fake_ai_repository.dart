import 'dart:async';

import 'package:mobile/data/models/assignment.dart';
import 'package:mobile/features/nutrition/nutrition.dart';
import 'package:mobile/features/programs/workout_program.dart';
import 'package:mobile/features/spartan_ai/ai_models.dart';
import 'package:mobile/features/spartan_ai/ai_repository.dart';

/// In-memory [AiRepository] with scripted answers and failures.
class FakeAiRepository implements AiRepository {
  FakeAiRepository({
    this.suggestionsResult = const AiSuggestions(
      available: true,
      items: [
        AiSuggestion(
          id: 1,
          intent: AiIntent.workoutPlan,
          textEn: 'Build me a 4-day split',
          textAr: 'ابنِ لي برنامج 4 أيام',
        ),
        AiSuggestion(
          id: 2,
          intent: AiIntent.chat,
          textEn: 'How much protein do I need?',
          textAr: 'كم أحتاج من البروتين؟',
        ),
      ],
    ),
  });

  AiSuggestions suggestionsResult;
  Object? suggestionsError;
  Object? createError;
  List<AiConversation> conversationList = [];
  final Map<String, AiConversationDetail> details = {};
  Object? listError;
  Object? openError;
  Object? deleteError;

  /// Errors thrown by the next sends (consumed in order).
  final List<Object> sendErrors = [];

  /// Replies returned by the next sends (consumed in order); a default text
  /// reply is used when empty.
  final List<AiMessage> replies = [];

  /// When set, sends wait for it (typing indicator tests).
  Completer<void>? sendGate;

  Object? adoptError;
  bool adoptAlreadySaved = false;
  int createCalls = 0;
  int suggestionCalls = 0;
  final List<Map<String, Object?>> sent = [];
  final List<String> deleted = [];
  final List<String> adoptedWorkout = [];
  final List<String> adoptedNutrition = [];

  @override
  Future<AiSuggestions> suggestions() async {
    suggestionCalls++;
    if (suggestionsError != null) throw suggestionsError!;
    return suggestionsResult;
  }

  @override
  Future<AiConversation> createConversation({String? title}) async {
    createCalls++;
    if (createError != null) throw createError!;
    return AiConversation(id: 100 + createCalls, title: title ?? '');
  }

  @override
  Future<List<AiConversation>> conversations() async {
    if (listError != null) throw listError!;
    return conversationList;
  }

  @override
  Future<AiConversationDetail> conversation(Object? id) async {
    if (openError != null) throw openError!;
    return details['$id']!;
  }

  @override
  Future<void> deleteConversation(Object? id) async {
    if (deleteError != null) throw deleteError!;
    deleted.add('$id');
  }

  @override
  Future<AiSendResult> sendMessage(
    Object? conversationId, {
    required String content,
    AiIntent intent = AiIntent.chat,
    AiChatContext? context,
  }) async {
    sent.add({
      'conversationId': conversationId,
      'content': content,
      'intent': intent,
      'context': context?.toJson(),
    });
    if (sendGate != null) await sendGate!.future;
    if (sendErrors.isNotEmpty) throw sendErrors.removeAt(0);
    final reply = replies.isNotEmpty
        ? replies.removeAt(0)
        : aiTextReply('Eat 1.6 g of protein per kg.', id: 900 + sent.length);
    return AiSendResult(reply: reply, userMessageId: 800 + sent.length);
  }

  // ---- asynchronous plan requests

  /// Error thrown by the next createPlanRequest.
  Object? planCreateError;

  /// Response of createPlanRequest (default: queued).
  AiPlanRequest? planCreateResult;

  /// Scripted responses of getPlanRequest, consumed in order; the last one
  /// repeats. An entry that is an Exception is thrown.
  final List<Object> planPolls = [];
  Object? cancelResult;
  int planGets = 0;
  final List<String> planGetIds = [];
  final List<String> planCancels = [];
  final List<Map<String, Object?>> planCreates = [];

  @override
  Future<AiPlanRequest> createPlanRequest(
    Object? conversationId, {
    required String content,
    required AiIntent intent,
    AiChatContext? context,
  }) async {
    planCreates.add({
      'conversationId': conversationId,
      'content': content,
      'intent': intent,
      'context': context?.toJson(),
    });
    if (planCreateError != null) throw planCreateError!;
    return planCreateResult ??
        aiPlanRequest('req-1', 'queued', intent: intent.wire);
  }

  @override
  Future<AiPlanRequest> getPlanRequest(String id) async {
    planGets++;
    planGetIds.add(id);
    if (planPolls.isEmpty) return aiPlanRequest(id, 'running');
    final next = planPolls.length > 1 ? planPolls.removeAt(0) : planPolls.first;
    if (next is AiPlanRequest) return next;
    throw next;
  }

  @override
  Future<AiPlanRequest> cancelPlanRequest(String id) async {
    planCancels.add(id);
    final result = cancelResult;
    if (result is AiPlanRequest) return result;
    if (result != null) throw result;
    return aiPlanRequest(id, 'canceled', errorCode: 'canceled');
  }

  /// Errors thrown by the next reports (consumed in order).
  final List<Object> reportErrors = [];

  /// When set, reports wait for it (double-tap tests).
  Completer<void>? reportGate;
  final List<Map<String, Object?>> reports = [];

  @override
  Future<void> reportMessage(
    Object? messageId, {
    required AiReportReason reason,
    String? note,
  }) async {
    reports.add({'id': messageId, 'reason': reason, 'note': note});
    if (reportGate != null) await reportGate!.future;
    if (reportErrors.isNotEmpty) throw reportErrors.removeAt(0);
  }

  @override
  Future<AiAdoption<WorkoutProgram>> adoptWorkout(Object? messageId) async {
    if (adoptError != null) throw adoptError!;
    adoptedWorkout.add('$messageId');
    return AiAdoption(
      plan: WorkoutProgram(
        summary: ProgramSummary.fromJson({
          'id': 55,
          'name': 'Spartan 4-day split',
          'owner_type': 'trainee',
          'origin': 'ai',
          'is_active': true,
          'days': const [],
        }),
      ),
      alreadySaved: adoptAlreadySaved,
    );
  }

  @override
  Future<AiAdoption<NutritionPlan>> adoptNutrition(Object? messageId) async {
    if (adoptError != null) throw adoptError!;
    adoptedNutrition.add('$messageId');
    return AiAdoption(
      plan: NutritionPlan.fromJson({
        'id': 77,
        'source': 'ai',
        'title': 'Cutting plan',
        'is_active': true,
        'totals': {'kcal': 2200, 'protein_g': 180, 'carbs_g': 200, 'fat_g': 70},
      }),
      alreadySaved: adoptAlreadySaved,
    );
  }
}

AiPlanRequest aiPlanRequest(
  String id,
  String status, {
  String intent = 'workout_plan',
  String? errorCode,
  AiMessage? result,
  Map<String, Object?>? resultJson,
}) => AiPlanRequest.fromJson({
  'data': {
    'id': id,
    'conversation_id': 101,
    'intent': intent,
    'status': status,
    'error_code': errorCode,
    'attempts': 0,
    'poll_after_seconds': status == 'queued' || status == 'running' ? 3 : null,
    'result_message': resultJson,
  },
});

/// JSON of a plan result message, as inside `result_message`.
Map<String, Object?> aiPlanResultJson(String kind, {Object? id = 903}) => {
  'id': id,
  'conversation_id': 101,
  'role': 'assistant',
  'kind': kind,
  'content': kind == 'workout_plan'
      ? 'Here is your workout plan.'
      : 'Here is your nutrition plan.',
  'structured': kind == 'workout_plan'
      ? workoutStructured()
      : nutritionStructured(),
  'language': 'en',
  'disclaimer': 'Consult a professional before starting.',
};

AiMessage aiTextReply(String text, {Object? id = 901, String? disclaimer}) =>
    AiMessage.fromJson({
      'id': id,
      'conversation_id': 101,
      'role': 'assistant',
      'kind': 'text',
      'content': text,
      'language': 'en',
      'disclaimer': disclaimer ?? 'Not medical advice.',
      'created_at': '2026-11-05T10:00:00+00:00',
    });

const aiRefusalText =
    'This is outside what Spartan AI covers: workouts, training and nutrition.';

AiMessage aiRefusalReply({Object? id = 902}) => AiMessage.fromJson({
  'id': id,
  'role': 'assistant',
  'kind': 'refusal',
  'content': aiRefusalText,
  'language': 'en',
  'disclaimer': null,
});

Map<String, Object?> workoutStructured() => {
  'name': 'Spartan 4-day split',
  'split': 'Upper / Lower',
  'notes': 'Progress weekly.',
  'days': [
    {
      'day_number': 1,
      'name': 'Upper A',
      'exercises': [
        {
          'name': 'Bench Press',
          'sets': 4,
          'reps_min': 6,
          'reps_max': 8,
          'rest_seconds': 120,
          'instructions': 'Keep shoulders packed.',
          'notes': null,
        },
        {
          'name': 'Pull-up',
          'sets': 3,
          'reps_min': 8,
          'reps_max': 8,
          'rest_seconds': 90,
          'instructions': '',
          'notes': 'Full range.',
        },
      ],
    },
    {
      'day_number': 2,
      'name': 'Lower A',
      'exercises': [
        {
          'name': 'Back Squat',
          'sets': 5,
          'reps_min': 5,
          'reps_max': 5,
          'rest_seconds': 150,
          'instructions': 'Brace your core.',
          'notes': '',
        },
      ],
    },
  ],
};

Map<String, Object?> nutritionStructured() => {
  'name': 'Cutting plan',
  'daily_kcal': 2200,
  'protein_g': 180,
  'carbs_g': 200,
  'fat_g': 70,
  'notes': 'Hydrate well.',
  'days': [
    {
      'day_of_week': null,
      'meals': [
        {
          'name': 'Breakfast',
          'time': '08:00',
          'items': [
            {
              'food': 'Oats',
              'quantity': 80,
              'unit': 'g',
              'kcal': 300,
              'protein_g': 10,
              'carbs_g': 54,
              'fat_g': 6,
            },
            {
              'food': 'Eggs',
              'quantity': 3,
              'unit': 'piece',
              'kcal': 210,
              'protein_g': 18,
              'carbs_g': 1,
              'fat_g': 15,
            },
          ],
        },
      ],
    },
  ],
};

AiMessage aiPlanReply(String kind, {Object? id = 903}) => AiMessage.fromJson({
  'id': id,
  'conversation_id': 101,
  'role': 'assistant',
  'kind': kind,
  'content': kind == 'workout_plan'
      ? 'Here is your workout plan.'
      : 'Here is your nutrition plan.',
  'structured': kind == 'workout_plan'
      ? workoutStructured()
      : nutritionStructured(),
  'language': 'en',
  'disclaimer': 'Consult a professional before starting.',
});
