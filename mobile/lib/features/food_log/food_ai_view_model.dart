import 'dart:async';

import 'package:flutter/widgets.dart';

import '../../core/uuid.dart';
import 'food_log_failure.dart';
import 'food_log_models.dart';
import 'food_log_repository.dart';
import 'food_log_widgets.dart';

enum FoodAiPhase { input, parsing, preview, saving, saved }

/// One parsed line the user can still change or remove.
class FoodAiLine {
  FoodAiLine(this.item, {required String locale})
    : foodId = item.match?.foodId,
      foodName = item.match?.name(locale),
      portionMode = _initialPortionMode(item),
      amountText = TextEditingController(text: _initialText(item)) {
    _initialAmount = amountText.text;
  }

  final ParsedItem item;
  Object? foodId;
  String? foodName;
  bool portionMode;
  final TextEditingController amountText;
  late final String _initialAmount;

  String _attemptKey = '';
  String _attemptId = generateUuidV4();

  /// The response only names one portion (for the matched food).
  bool get portionAvailable => item.portionId != null;

  bool get foodChanged => foodId != item.match?.foodId;

  /// True once the user changed the food, unit or amount: the engine preview
  /// of the response no longer applies and is hidden (never recomputed here).
  bool get modified =>
      foodChanged ||
      amountText.text != _initialAmount ||
      portionMode != _initialPortionMode(item);

  FoodAmount? get amount {
    final value = parseAmountInput(amountText.text);
    if (value == null) return null;
    if (portionMode) {
      return item.portionId == null
          ? null
          : FoodAmount.portion(item.portionId!, value);
    }
    return FoodAmount.grams(value);
  }

  bool get valid => foodId != null && amount != null;

  static bool _initialPortionMode(ParsedItem item) =>
      item.portionId != null && item.quantity != null && !item.needsQuantity;

  static String _initialText(ParsedItem item) {
    String plain(double v) =>
        v == v.roundToDouble() ? v.toStringAsFixed(0) : '$v';
    if (item.needsQuantity) return '';
    if (_initialPortionMode(item)) return plain(item.quantity!);
    if (item.grams != null) return plain(item.grams!);
    if (item.unit == 'g' && item.quantity != null) {
      return plain(item.quantity!);
    }
    return '';
  }

  /// Idempotency key: stable while the payload is unchanged (safe retry),
  /// fresh when the user edits it.
  ConfirmLine toConfirm() {
    final value = amount!;
    final key = '$foodId|${value.toJson()}';
    if (key != _attemptKey) {
      _attemptKey = key;
      _attemptId = generateUuidV4();
    }
    return ConfirmLine(
      lineId: item.lineId,
      foodId: foodId,
      amount: value,
      clientEntryId: _attemptId,
    );
  }

  void dispose() => amountText.dispose();
}

/// State of the "Describe with Spartan AI" flow. Parsing saves nothing; only
/// [confirm] writes, and only the lines still present.
class FoodAiViewModel extends ChangeNotifier {
  FoodAiViewModel({
    required this.repository,
    required this.date,
    required this.locale,
    this.meal = FoodMeal.breakfast,
  });

  final FoodLogRepository repository;
  final DateTime date;
  final String locale;

  FoodMeal meal;
  FoodAiPhase phase = FoodAiPhase.input;
  FoodLogFailure? failure;
  FoodParse? parse;
  List<FoodAiLine> lines = [];
  String _lastText = '';

  /// Seconds before a retry is offered again after a 429/503 `Retry-After`.
  int retryRemaining = 0;
  Timer? _timer;
  bool _disposed = false;

  bool get canRetry => retryRemaining == 0 && _lastText.isNotEmpty;

  bool get anyModified =>
      lines.any((l) => l.modified) ||
      lines.length != (parse?.items.length ?? 0);

  bool get canConfirm =>
      phase == FoodAiPhase.preview &&
      lines.isNotEmpty &&
      lines.every((l) => l.valid);

  Future<void> describe(String text) async {
    final trimmed = text.trim();
    if (trimmed.length < 2 || phase == FoodAiPhase.parsing) return;
    _lastText = trimmed;
    _disposeLines();
    parse = null;
    failure = null;
    phase = FoodAiPhase.parsing;
    notifyListeners();
    try {
      final result = await repository.parse(trimmed, meal: meal, date: date);
      if (_disposed) return;
      parse = result;
      lines = [for (final i in result.items) FoodAiLine(i, locale: locale)];
      if (result.meal != null) meal = result.meal!;
      phase = FoodAiPhase.preview;
    } catch (error) {
      if (_disposed) return;
      _fail(FoodLogFailure.from(error));
      phase = FoodAiPhase.input;
    }
    notifyListeners();
  }

  /// Re-sends the last description (after a timeout, busy or bad output).
  Future<void> retry() => canRetry ? describe(_lastText) : Future.value();

  void removeLine(FoodAiLine line) {
    lines.remove(line);
    _retired.add(line);
    notifyListeners();
  }

  void chooseFood(FoodAiLine line, ParsedCandidate candidate) {
    line.foodId = candidate.foodId;
    line.foodName = candidate.name(locale);
    // The suggested portion belonged to another food: ask for grams.
    line.portionMode = false;
    notifyListeners();
  }

  void setPortionMode(FoodAiLine line, bool portion) {
    line.portionMode = portion;
    line.amountText.clear();
    notifyListeners();
  }

  void setMeal(FoodMeal value) {
    meal = value;
    notifyListeners();
  }

  /// Amount text edited: re-evaluate validity.
  void touch() => notifyListeners();

  /// Saves the lines still present. Returns true on success.
  Future<bool> confirm() async {
    if (!canConfirm) return false;
    phase = FoodAiPhase.saving;
    failure = null;
    notifyListeners();
    try {
      await repository.confirm(
        parse!.parseId,
        items: [for (final l in lines) l.toConfirm()],
        meal: meal,
        date: date,
      );
      if (_disposed) return true;
      phase = FoodAiPhase.saved;
      notifyListeners();
      return true;
    } catch (error) {
      if (_disposed) return false;
      final f = FoodLogFailure.from(error);
      if (f.kind == FoodLogFailureKind.notFound) {
        // Parse expired: describe again.
        _disposeLines();
        parse = null;
        phase = FoodAiPhase.input;
      } else {
        phase = FoodAiPhase.preview;
      }
      _fail(f);
      notifyListeners();
      return false;
    }
  }

  void _fail(FoodLogFailure f) {
    failure = f;
    _timer?.cancel();
    final wait = f.retryAfter?.inSeconds ?? 0;
    retryRemaining = wait > 0 ? wait : 0;
    if (retryRemaining > 0) {
      _timer = Timer.periodic(const Duration(seconds: 1), (t) {
        retryRemaining = retryRemaining > 0 ? retryRemaining - 1 : 0;
        if (retryRemaining == 0) t.cancel();
        if (!_disposed) notifyListeners();
      });
    }
  }

  /// Removed lines keep their controllers until the view model is disposed:
  /// the widget tree may still reference them for one more frame.
  final List<FoodAiLine> _retired = [];

  void _disposeLines() {
    _retired.addAll(lines);
    lines = [];
  }

  @override
  void dispose() {
    _disposed = true;
    _timer?.cancel();
    _disposeLines();
    for (final l in _retired) {
      l.dispose();
    }
    super.dispose();
  }
}
