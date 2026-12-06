import 'dart:async';

import 'package:flutter/foundation.dart';

import '../../core/api_exception.dart';
import '../nutrition/nutrition.dart';
import '../programs/workout_program.dart';
import 'ai_failure.dart';
import 'ai_models.dart';
import 'ai_repository.dart';

enum ChatEntryStatus { sending, sent, failed }

/// One bubble of the conversation. A failed user entry keeps its place so
/// Retry re-sends it without adding a second copy.
class ChatEntry {
  ChatEntry({
    required this.localId,
    required this.role,
    required this.content,
    this.message,
    this.intent = AiIntent.chat,
    this.status = ChatEntryStatus.sent,
  });

  final int localId;
  final AiRole role;
  final String content;

  /// Server message for assistant entries (and history-loaded user entries).
  final AiMessage? message;
  final AiIntent intent;
  ChatEntryStatus status;
  AiFailure? failure;
}

enum AiLoadStatus { loading, ready, error }

/// State of adopting one plan message.
class AiAdoptionState {
  const AiAdoptionState({this.busy = false, this.saved = false, this.failure});

  final bool busy;
  final bool saved;
  final AiFailure? failure;
}

enum AiPlanType { workout, nutrition }

/// Wait before polling a plan request again: 3 s, 5 s, 8 s, then 10 s. The
/// server's `poll_after_seconds` is a floor.
const aiPollSchedule = [
  Duration(seconds: 3),
  Duration(seconds: 5),
  Duration(seconds: 8),
  Duration(seconds: 10),
];

/// Longest a plan request may stay open, measured from when tracking began.
const aiPlanMaxWait = Duration(minutes: 3);

/// Consecutive transient polling failures before the connection error shows.
const aiMaxPollFailures = 5;

Duration aiPollDelay(int step, {int? serverHintSeconds}) {
  final base = aiPollSchedule[step.clamp(0, aiPollSchedule.length - 1)];
  final hint = Duration(seconds: serverHintSeconds ?? 0);
  return hint > base ? hint : base;
}

class SpartanAiViewModel extends ChangeNotifier {
  SpartanAiViewModel({
    required this.repository,
    required this.contextStore,
    AiPlanRequestStore? planRequestStore,
  }) : planRequestStore = planRequestStore ?? MemoryAiPlanRequestStore();

  final AiRepository repository;
  final AiContextStore contextStore;
  final AiPlanRequestStore planRequestStore;

  AiLoadStatus _status = AiLoadStatus.loading;
  AiFailure? _bootstrapFailure;
  bool _available = true;
  bool _activationRequired = false;
  List<AiSuggestion> _suggestions = const [];
  AiChatContext _context = AiChatContext.empty;

  final List<ChatEntry> _entries = [];
  Object? _conversationId;
  bool _pending = false;
  int _nextLocalId = 0;
  int _epoch = 0;
  bool _disposed = false;

  AiLoadStatus get status => _status;
  AiFailure? get bootstrapFailure => _bootstrapFailure;

  /// False when the backend reported (or a request proved) that the AI
  /// provider is not configured.
  bool get available => _available;
  bool get activationRequired => _activationRequired;
  List<AiSuggestion> get suggestions => _suggestions;
  AiChatContext get context => _context;
  List<ChatEntry> get entries => List.unmodifiable(_entries);
  Object? get conversationId => _conversationId;

  /// A message is being delivered; sending is disabled meanwhile.
  bool get pending => _pending;

  void _notify() {
    if (!_disposed) notifyListeners();
  }

  @override
  void dispose() {
    _disposed = true;
    _stopPolling();
    super.dispose();
  }

  // ---------------------------------------------------------------- bootstrap

  Future<void> bootstrap() async {
    _status = AiLoadStatus.loading;
    _bootstrapFailure = null;
    _notify();
    _context = await contextStore.read();
    try {
      final result = await repository.suggestions();
      _suggestions = result.items;
      _available = result.available;
      _activationRequired = false;
      _status = AiLoadStatus.ready;
    } catch (error) {
      final failure = AiFailure.from(error);
      if (failure.kind == AiFailureKind.activation) {
        _activationRequired = true;
        _status = AiLoadStatus.ready;
      } else if (failure.kind == AiFailureKind.unavailable) {
        _available = false;
        _status = AiLoadStatus.ready;
      } else {
        _bootstrapFailure = failure;
        _status = AiLoadStatus.error;
      }
    }
    _notify();
  }

  Future<void> setContext(AiChatContext value) async {
    _context = value;
    _notify();
    await contextStore.write(value);
  }

  // --------------------------------------------------------------------- chat

  String _titleFrom(String text) {
    final line = text.replaceAll(RegExp(r'\s+'), ' ').trim();
    return line.length <= 60 ? line : line.substring(0, 60).trimRight();
  }

  Future<void> send(String raw, {AiIntent intent = AiIntent.chat}) async {
    final text = raw.trim();
    if (_pending || text.isEmpty || text.length > aiMaxMessageLength) return;
    final entry = ChatEntry(
      localId: _nextLocalId++,
      role: AiRole.user,
      content: text,
      intent: intent,
      status: ChatEntryStatus.sending,
    );
    _entries.add(entry);
    await _deliver(entry);
  }

  /// Re-sends a failed user entry in place (no duplicate bubble).
  Future<void> retry(ChatEntry entry) async {
    if (_pending || entry.status != ChatEntryStatus.failed) return;
    entry.status = ChatEntryStatus.sending;
    entry.failure = null;
    await _deliver(entry);
  }

  Future<void> _deliver(ChatEntry entry) async {
    _pending = true;
    _planFailure = null;
    _notify();
    final epoch = _epoch;
    var keepPending = false;
    try {
      var id = _conversationId;
      if (id == null) {
        final created = await repository.createConversation(
          title: _titleFrom(entry.content),
        );
        if (epoch != _epoch) return;
        id = created.id;
        _conversationId = id;
      }
      if (entry.intent != AiIntent.chat) {
        // Plans are drafted asynchronously: submit, then track by polling.
        final request = await repository.createPlanRequest(
          id,
          content: entry.content,
          intent: entry.intent,
          context: _context.isEmpty ? null : _context,
        );
        if (epoch != _epoch) return;
        entry.status = ChatEntryStatus.sent;
        _available = true;
        keepPending = true;
        _beginTracking(id, request.id, entry: entry, initial: request);
        return;
      }
      final result = await repository.sendMessage(
        id,
        content: entry.content,
        intent: entry.intent,
        context: _context.isEmpty ? null : _context,
      );
      if (epoch != _epoch) return;
      entry.status = ChatEntryStatus.sent;
      _entries.add(
        ChatEntry(
          localId: _nextLocalId++,
          role: AiRole.assistant,
          content: result.reply.content,
          message: result.reply,
        ),
      );
      _available = true;
    } catch (error) {
      if (epoch != _epoch) return;
      final failure = AiFailure.from(error);
      final openId = failure.openRequestId;
      if (entry.intent != AiIntent.chat && openId != null) {
        // A plan is already being drafted: resume tracking that one.
        entry.status = ChatEntryStatus.sent;
        keepPending = true;
        _beginTracking(_conversationId, openId, entry: entry);
        return;
      }
      entry.status = ChatEntryStatus.failed;
      entry.failure = failure;
      if (failure.kind == AiFailureKind.unavailable) _available = false;
      if (failure.kind == AiFailureKind.activation) _activationRequired = true;
    } finally {
      if (epoch == _epoch && !keepPending) {
        _pending = false;
        _notify();
      }
    }
  }

  /// Starts an empty conversation; the server one is created on first send.
  void startNew() {
    if (_pending) return;
    _reset();
    _notify();
  }

  void _reset() {
    _epoch++;
    _stopPolling();
    _trackedEntry = null;
    _planFailure = null;
    _entries.clear();
    _conversationId = null;
    _pending = false;
    _adoptions.clear();
  }

  // ------------------------------------------------------------------ history

  AiLoadStatus _historyStatus = AiLoadStatus.loading;
  AiFailure? _historyFailure;
  List<AiConversation> _conversations = const [];
  Object? _deletingId;
  AiFailure? _actionFailure;

  AiLoadStatus get historyStatus => _historyStatus;
  AiFailure? get historyFailure => _historyFailure;
  List<AiConversation> get conversations => _conversations;
  Object? get deletingId => _deletingId;

  /// Failure of the last open/delete action (cleared by the next one).
  AiFailure? get actionFailure => _actionFailure;

  Future<void> loadHistory() async {
    _historyStatus = AiLoadStatus.loading;
    _historyFailure = null;
    _actionFailure = null;
    _notify();
    try {
      _conversations = await repository.conversations();
      _historyStatus = AiLoadStatus.ready;
    } catch (error) {
      _historyFailure = AiFailure.from(error);
      _historyStatus = AiLoadStatus.error;
    }
    _notify();
  }

  /// Opens a saved conversation. Returns true when it was loaded.
  Future<bool> openConversation(Object? id) async {
    if (_pending) return false;
    _actionFailure = null;
    try {
      final detail = await repository.conversation(id);
      _reset();
      _conversationId = detail.conversation.id ?? id;
      _addHistory(detail);
      _notify();
      final stored = await planRequestStore.read(_conversationId);
      if (stored != null && !_disposed && !_pending) {
        // A plan was still being drafted when the app last closed.
        _pending = true;
        _beginTracking(_conversationId, stored);
      }
      return true;
    } catch (error) {
      _actionFailure = AiFailure.from(error);
      _notify();
      return false;
    }
  }

  void _addHistory(AiConversationDetail detail) {
    for (final m in detail.messages) {
      _entries.add(
        ChatEntry(
          localId: _nextLocalId++,
          role: m.role,
          content: m.content,
          message: m,
        ),
      );
    }
  }

  Future<bool> deleteConversation(Object? id) async {
    if (_deletingId != null) return false;
    _deletingId = id;
    _actionFailure = null;
    _notify();
    try {
      await repository.deleteConversation(id);
      _conversations = [
        for (final c in _conversations)
          if ('${c.id}' != '$id') c,
      ];
      await planRequestStore.clear(id);
      if ('$_conversationId' == '$id') _reset();
      return true;
    } catch (error) {
      _actionFailure = AiFailure.from(error);
      return false;
    } finally {
      _deletingId = null;
      _notify();
    }
  }

  // ------------------------------------------------------------ plan drafting

  String? _trackedId;
  Object? _trackedConversation;
  ChatEntry? _trackedEntry;
  Timer? _timer;
  Timer? _maxWaitTimer;
  bool _maxWaitSynced = false;
  int _token = 0;
  int _pollStep = 0;
  int _pollFailures = 0;
  bool _cancelling = false;
  bool _stalled = false;
  AiFailure? _planFailure;

  /// A plan request is open: the chat shows the drafting state.
  bool get drafting => _trackedId != null;

  /// Cancel is in flight.
  bool get cancelling => _cancelling;

  /// Polling gave up after repeated connection errors; [retryPolling] resumes.
  bool get pollingStalled => _stalled;

  /// Failure to show in the drafting state or, once drafting ended, under the
  /// last message when no user bubble owns it (resumed request).
  AiFailure? get planFailure => _planFailure;

  void _stopPolling() {
    _token++;
    _timer?.cancel();
    _timer = null;
    _maxWaitTimer?.cancel();
    _maxWaitTimer = null;
    _trackedId = null;
    _pollStep = 0;
    _pollFailures = 0;
    _cancelling = false;
    _stalled = false;
  }

  void _beginTracking(
    Object? conversationId,
    String requestId, {
    ChatEntry? entry,
    AiPlanRequest? initial,
  }) {
    _stopPolling();
    _planFailure = null;
    _trackedId = requestId;
    _trackedConversation = conversationId;
    _trackedEntry = entry;
    _pending = true;
    planRequestStore.write(conversationId, requestId);
    _notify();
    _armMaxWait(initial?.createdAt);
    if (initial != null) {
      _handleRequest(initial, _token);
    } else {
      _poll(_token);
    }
  }

  void _armMaxWait(DateTime? created) {
    var remaining = aiPlanMaxWait;
    // A resumed request counts from the server creation time when known.
    if (created != null) {
      final left = aiPlanMaxWait - DateTime.now().difference(created);
      if (left < remaining) remaining = left.isNegative ? Duration.zero : left;
    }
    _maxWaitTimer?.cancel();
    final token = _token;
    _maxWaitTimer = Timer(remaining, () => _onMaxWait(token));
    _maxWaitSynced = created != null;
  }

  /// The request stayed open too long: stop polling, cancel it on a best-effort
  /// basis and show the timeout failure with Retry.
  Future<void> _onMaxWait(int token) async {
    final id = _trackedId;
    if (id == null || token != _token) return;
    unawaited(
      repository.cancelPlanRequest(id).then<void>((_) {}, onError: (_) {}),
    );
    await _finish(failure: const AiFailure(AiFailureKind.planTimeout));
  }

  void _schedule(AiPlanRequest? request) {
    final delay = aiPollDelay(
      _pollStep,
      serverHintSeconds: request?.pollAfterSeconds,
    );
    _pollStep++;
    _timer?.cancel();
    final token = _token;
    _timer = Timer(delay, () => _poll(token));
  }

  Future<void> _poll(int token) async {
    final id = _trackedId;
    if (id == null || token != _token) return;
    try {
      final request = await repository.getPlanRequest(id);
      if (token != _token) return;
      _pollFailures = 0;
      await _handleRequest(request, token);
    } catch (error) {
      if (token != _token) return;
      final failure = AiFailure.from(error);
      if (_isTransient(failure)) {
        _pollFailures++;
        if (_pollFailures >= aiMaxPollFailures) {
          _stalled = true;
          _planFailure = failure;
          _notify();
        } else {
          _schedule(null);
        }
      } else {
        await _finish(failure: failure);
      }
    }
  }

  bool _isTransient(AiFailure failure) => switch (failure.kind) {
    AiFailureKind.network ||
    AiFailureKind.rateLimited ||
    AiFailureKind.providerError ||
    AiFailureKind.unavailable => true,
    _ => false,
  };

  Future<void> _handleRequest(AiPlanRequest request, int token) async {
    if (token != _token) return;
    switch (request.status) {
      case AiPlanRequestStatus.queued:
      case AiPlanRequestStatus.running:
        if (!_maxWaitSynced && request.createdAt != null) {
          _armMaxWait(request.createdAt);
        }
        _schedule(request);
      case AiPlanRequestStatus.canceled:
        await _finish();
      case AiPlanRequestStatus.failed:
        await _finish(failure: AiFailure.fromPlanErrorCode(request.errorCode));
      case AiPlanRequestStatus.succeeded:
        final message = request.resultMessage;
        // A plan is only ever shown from a succeeded request.
        if (message == null) {
          await _finish(failure: AiFailure.fromPlanErrorCode(null));
        } else {
          await _finish(result: message);
        }
    }
  }

  /// Ends tracking. [result] reloads the conversation from the server (the
  /// source of truth); [failure] marks the user bubble failed.
  Future<void> _finish({AiFailure? failure, AiMessage? result}) async {
    final conversation = _trackedConversation;
    final entry = _trackedEntry;
    _stopPolling();
    _trackedEntry = null;
    await planRequestStore.clear(conversation);
    if (_disposed) return;
    if (result != null) {
      await _reloadAfterSuccess(conversation, result);
    }
    if (failure != null) {
      if (failure.kind == AiFailureKind.activation) _activationRequired = true;
      if (entry != null && _entries.contains(entry)) {
        entry.status = ChatEntryStatus.failed;
        entry.failure = failure;
      } else {
        _planFailure = failure;
      }
    }
    _pending = false;
    _notify();
  }

  Future<void> _reloadAfterSuccess(
    Object? conversation,
    AiMessage result,
  ) async {
    final epoch = _epoch;
    try {
      final detail = await repository.conversation(conversation);
      if (epoch != _epoch || _disposed) return;
      _entries.clear();
      _adoptions.clear();
      _addHistory(detail);
      if (detail.messages.every((m) => '${m.id}' != '${result.id}')) {
        _addResult(result);
      }
    } catch (_) {
      if (epoch != _epoch || _disposed) return;
      // Reload failed: still show the answer the request returned.
      _addResult(result);
    }
  }

  void _addResult(AiMessage result) {
    _entries.add(
      ChatEntry(
        localId: _nextLocalId++,
        role: AiRole.assistant,
        content: result.content,
        message: result,
      ),
    );
  }

  /// Resumes polling after it gave up on connection errors.
  void retryPolling() {
    if (!_stalled || _trackedId == null) return;
    _stalled = false;
    _planFailure = null;
    _pollFailures = 0;
    _notify();
    _poll(_token);
  }

  /// Cancels the plan being drafted. Nothing is saved when it succeeds.
  Future<void> cancelPlan() async {
    final id = _trackedId;
    if (id == null || _cancelling) return;
    final token = _token;
    _cancelling = true;
    _planFailure = null;
    _notify();
    try {
      final request = await repository.cancelPlanRequest(id);
      if (token != _token) return;
      _cancelling = false;
      await _handleRequest(request, token);
    } catch (error) {
      if (token != _token) return;
      _cancelling = false;
      final failure = AiFailure.from(error);
      if (error is ApiException && error.code == 'ai_plan_request_finished') {
        // Finished before the cancel landed: show the final state.
        await _poll(token);
      } else if (failure.kind == AiFailureKind.notFound) {
        await _finish(failure: failure);
      } else {
        _planFailure = failure;
        _notify();
      }
    }
  }

  // ------------------------------------------------------------------- report

  final Set<String> _reported = {};
  final Set<String> _reporting = {};
  AiFailure? _reportFailure;

  /// Reporting is only offered for assistant messages the server knows.
  bool canReport(ChatEntry entry) =>
      entry.role == AiRole.assistant && entry.message?.id != null;

  /// The user already reported this message in this session.
  bool isReported(AiMessage message) => _reported.contains('${message.id}');

  bool isReporting(AiMessage message) => _reporting.contains('${message.id}');

  /// Failure of the last report attempt (cleared by the next attempt).
  AiFailure? get reportFailure => _reportFailure;

  /// Sends a report. Returns true when the server accepted it; false on
  /// failure ([reportFailure]) or when one is already in flight.
  Future<bool> reportMessage(
    AiMessage message, {
    required AiReportReason reason,
    String? note,
  }) async {
    final key = '${message.id}';
    if (message.id == null || _reporting.contains(key)) return false;
    _reporting.add(key);
    _reportFailure = null;
    _notify();
    try {
      await repository.reportMessage(message.id, reason: reason, note: note);
      _reported.add(key);
      return true;
    } catch (error) {
      _reportFailure = AiFailure.from(error);
      return false;
    } finally {
      _reporting.remove(key);
      _notify();
    }
  }

  // ----------------------------------------------------------------- adoption

  final Map<String, AiAdoptionState> _adoptions = {};

  String _key(AiMessage message, AiPlanType type) =>
      '${message.id}:${type.name}';

  AiAdoptionState adoptionOf(AiMessage message, AiPlanType type) =>
      _adoptions[_key(message, type)] ?? const AiAdoptionState();

  Future<AiAdoption<WorkoutProgram>?> adoptWorkout(AiMessage message) async {
    final key = _key(message, AiPlanType.workout);
    if (_adoptions[key]?.busy == true) return null;
    _adoptions[key] = const AiAdoptionState(busy: true);
    _notify();
    try {
      final result = await repository.adoptWorkout(message.id);
      _adoptions[key] = const AiAdoptionState(saved: true);
      _notify();
      return result;
    } catch (error) {
      _adoptions[key] = AiAdoptionState(failure: AiFailure.from(error));
      _notify();
      return null;
    }
  }

  Future<AiAdoption<NutritionPlan>?> adoptNutrition(AiMessage message) async {
    final key = _key(message, AiPlanType.nutrition);
    if (_adoptions[key]?.busy == true) return null;
    _adoptions[key] = const AiAdoptionState(busy: true);
    _notify();
    try {
      final result = await repository.adoptNutrition(message.id);
      _adoptions[key] = const AiAdoptionState(saved: true);
      _notify();
      return result;
    } catch (error) {
      _adoptions[key] = AiAdoptionState(failure: AiFailure.from(error));
      _notify();
      return null;
    }
  }
}
