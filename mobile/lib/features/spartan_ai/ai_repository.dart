import 'dart:convert';

import 'package:shared_preferences/shared_preferences.dart';

import '../../core/api_client.dart';
import '../../data/repositories/pagination_helper.dart';
import '../nutrition/nutrition.dart';
import '../programs/workout_program.dart';
import '../../data/models/assignment.dart';
import 'ai_models.dart';

/// Source of truth for Spartan AI (`/api/v1/ai/*`, trainee only). Business
/// rules (domain restriction, limits, subscription, adoption caps) live in the
/// backend; the client only relays and presents the outcome.
abstract class AiRepository {
  Future<AiSuggestions> suggestions();

  /// `POST /ai/conversations`. 503 `ai_unavailable`, 422 `conversation` (cap).
  Future<AiConversation> createConversation({String? title});

  Future<List<AiConversation>> conversations();

  Future<AiConversationDetail> conversation(Object? id);

  /// `DELETE /ai/conversations/{id}`.
  Future<void> deleteConversation(Object? id);

  /// `POST /ai/conversations/{id}/messages`.
  Future<AiSendResult> sendMessage(
    Object? conversationId, {
    required String content,
    AiIntent intent = AiIntent.chat,
    AiChatContext? context,
  });

  /// `POST /ai/plan-requests` (202). The plan is drafted synchronously, so the
  /// response may already be `succeeded` or `failed`. 409 `ai_plan_request_open` carries
  /// `open_request_id`; 429 daily limit; 503 `ai_unavailable`.
  Future<AiPlanRequest> createPlanRequest(
    Object? conversationId, {
    required String content,
    required AiIntent intent,
    AiChatContext? context,
  });

  /// `GET /ai/plan-requests/{id}`.
  Future<AiPlanRequest> getPlanRequest(String id);

  /// `POST /ai/plan-requests/{id}/cancel`. 409 `ai_plan_request_finished`.
  Future<AiPlanRequest> cancelPlanRequest(String id);

  /// `POST /ai/messages/{id}/adopt-workout` (201 saved, 200 already saved).
  Future<AiAdoption<WorkoutProgram>> adoptWorkout(Object? messageId);

  /// `POST /ai/messages/{id}/adopt-nutrition` (201 saved, 200 already saved).
  Future<AiAdoption<NutritionPlan>> adoptNutrition(Object? messageId);

  /// `POST /ai/messages/{id}/report` (200, repeat reports also 200).
  Future<void> reportMessage(
    Object? messageId, {
    required AiReportReason reason,
    String? note,
  });
}

/// A model answer takes two provider calls; allow more than the default 20 s.
const aiSendTimeout = Duration(seconds: 90);

/// Creating a plan request drafts the plan synchronously on the server
/// (10-90 s), so the POST gets a longer budget.
const aiPlanCreateTimeout = Duration(seconds: 120);

class ApiAiRepository implements AiRepository {
  ApiAiRepository(this._client);

  final ApiClient _client;

  @override
  Future<AiSuggestions> suggestions() async =>
      AiSuggestions.fromJson(await _client.get('/ai/suggestions'));

  @override
  Future<AiConversation> createConversation({String? title}) async =>
      AiConversation.fromJson(
        await _client.post(
          '/ai/conversations',
          body: {if (title != null && title.isNotEmpty) 'title': title},
        ),
      );

  @override
  Future<List<AiConversation>> conversations() async =>
      AiConversation.parseList(
        await fetchAllPageEntries(_client, '/ai/conversations'),
      );

  @override
  Future<AiConversationDetail> conversation(Object? id) async =>
      AiConversationDetail.fromJson(await _client.get('/ai/conversations/$id'));

  @override
  Future<void> deleteConversation(Object? id) async {
    await _client.delete('/ai/conversations/$id');
  }

  @override
  Future<AiSendResult> sendMessage(
    Object? conversationId, {
    required String content,
    AiIntent intent = AiIntent.chat,
    AiChatContext? context,
  }) async => AiSendResult.fromJson(
    await _client.post(
      '/ai/conversations/$conversationId/messages',
      body: {
        'content': content,
        'intent': intent.wire,
        if (context != null && !context.isEmpty) 'context': context.toJson(),
      },
      timeout: aiSendTimeout,
    ),
  );

  @override
  Future<AiPlanRequest> createPlanRequest(
    Object? conversationId, {
    required String content,
    required AiIntent intent,
    AiChatContext? context,
  }) async => AiPlanRequest.fromJson(
    await _client.post(
      '/ai/plan-requests',
      body: {
        'conversation_id': conversationId is num
            ? conversationId
            : int.tryParse('$conversationId') ?? conversationId,
        'intent': intent.wire,
        'content': content,
        if (context != null && !context.isEmpty) 'context': context.toJson(),
      },
      timeout: aiPlanCreateTimeout,
    ),
  );

  @override
  Future<AiPlanRequest> getPlanRequest(String id) async =>
      AiPlanRequest.fromJson(await _client.get('/ai/plan-requests/$id'));

  @override
  Future<AiPlanRequest> cancelPlanRequest(String id) async =>
      AiPlanRequest.fromJson(
        await _client.post('/ai/plan-requests/$id/cancel'),
      );

  @override
  Future<AiAdoption<WorkoutProgram>> adoptWorkout(Object? messageId) async {
    final response = await _client.postWithStatus(
      '/ai/messages/$messageId/adopt-workout',
      timeout: aiSendTimeout,
    );
    final body = response.body;
    final data = body is Map && body['data'] is Map ? body['data'] : body;
    return AiAdoption(
      plan: WorkoutProgram(summary: ProgramSummary.fromJson(data)),
      alreadySaved: response.statusCode == 200,
    );
  }

  @override
  Future<AiAdoption<NutritionPlan>> adoptNutrition(Object? messageId) async {
    final response = await _client.postWithStatus(
      '/ai/messages/$messageId/adopt-nutrition',
      timeout: aiSendTimeout,
    );
    return AiAdoption(
      plan: NutritionPlan.fromJson(response.body),
      alreadySaved: response.statusCode == 200,
    );
  }

  @override
  Future<void> reportMessage(
    Object? messageId, {
    required AiReportReason reason,
    String? note,
  }) async {
    final trimmed = note?.trim() ?? '';
    await _client.post(
      '/ai/messages/$messageId/report',
      body: {'reason': reason.wire, if (trimmed.isNotEmpty) 'note': trimmed},
    );
  }
}

/// Remembers the optional chat context on this device (SharedPreferences).
abstract class AiContextStore {
  Future<AiChatContext> read();
  Future<void> write(AiChatContext context);
}

const _contextKey = 'omr_ai_context';

class PrefsAiContextStore implements AiContextStore {
  @override
  Future<AiChatContext> read() async {
    try {
      final prefs = await SharedPreferences.getInstance();
      final raw = prefs.getString(_contextKey);
      if (raw == null) return AiChatContext.empty;
      return AiChatContext.fromJson(jsonDecode(raw));
    } catch (_) {
      return AiChatContext.empty;
    }
  }

  @override
  Future<void> write(AiChatContext context) async {
    try {
      final prefs = await SharedPreferences.getInstance();
      if (context.isEmpty) {
        await prefs.remove(_contextKey);
      } else {
        await prefs.setString(_contextKey, jsonEncode(context.toJson()));
      }
    } catch (_) {
      // Remembering the context is a convenience only.
    }
  }
}

/// Remembers, per conversation, the plan request still being drafted so the
/// chat can resume after an app restart. Failures are swallowed.
abstract class AiPlanRequestStore {
  Future<String?> read(Object? conversationId);
  Future<void> write(Object? conversationId, String requestId);
  Future<void> clear(Object? conversationId);

  /// Forgets every stored request (logout).
  Future<void> clearAll();
}

const _planRequestPrefix = 'omr_ai_plan_request_v1_';

class PrefsAiPlanRequestStore implements AiPlanRequestStore {
  @override
  Future<String?> read(Object? conversationId) async {
    try {
      final prefs = await SharedPreferences.getInstance();
      return prefs.getString('$_planRequestPrefix$conversationId');
    } catch (_) {
      return null;
    }
  }

  @override
  Future<void> write(Object? conversationId, String requestId) async {
    try {
      final prefs = await SharedPreferences.getInstance();
      await prefs.setString('$_planRequestPrefix$conversationId', requestId);
    } catch (_) {}
  }

  @override
  Future<void> clear(Object? conversationId) async {
    try {
      final prefs = await SharedPreferences.getInstance();
      await prefs.remove('$_planRequestPrefix$conversationId');
    } catch (_) {}
  }

  @override
  Future<void> clearAll() async {
    try {
      final prefs = await SharedPreferences.getInstance();
      for (final key in prefs.getKeys().toList()) {
        if (key.startsWith(_planRequestPrefix)) await prefs.remove(key);
      }
    } catch (_) {}
  }
}

class MemoryAiPlanRequestStore implements AiPlanRequestStore {
  final Map<String, String> values = {};

  @override
  Future<String?> read(Object? conversationId) async =>
      values['$conversationId'];

  @override
  Future<void> write(Object? conversationId, String requestId) async =>
      values['$conversationId'] = requestId;

  @override
  Future<void> clear(Object? conversationId) async =>
      values.remove('$conversationId');

  @override
  Future<void> clearAll() async => values.clear();
}

class MemoryAiContextStore implements AiContextStore {
  MemoryAiContextStore([this.value = AiChatContext.empty]);

  AiChatContext value;

  @override
  Future<AiChatContext> read() async => value;

  @override
  Future<void> write(AiChatContext context) async => value = context;
}
