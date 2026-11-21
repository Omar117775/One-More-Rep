import 'dart:async';

import 'package:flutter/foundation.dart';

import '../../core/api_exception.dart';

import 'exercise.dart';
import 'exercise_repository.dart';

/// Load status for the library list. Mirrors the repo-backed view models so
/// a real repository can replace the mock without changing the UI shell.
enum LibraryStatus { loading, error, ready }

/// Filters + search over the exercise catalog. Purely presentational — no
/// pricing, permissions or validity decisions live here.
class LibraryViewModel extends ChangeNotifier {
  LibraryViewModel({required this._repository, this.includeCustom = false});

  final ExerciseRepository _repository;

  /// Also list the trainee's own custom exercises (exercise picker).
  final bool includeCustom;

  LibraryStatus status = LibraryStatus.loading;
  String? errorMessage;
  List<Exercise> exercises = const [];
  List<ExerciseCategory> categories = const [];
  String? _category;

  ExerciseDifficulty? _difficulty;
  Timer? _debounce;
  int _ticket = 0;

  /// Delay before a typed search hits the API.
  static const searchDebounce = Duration(milliseconds: 350);

  String _query = '';
  ExerciseGroup? _group;
  bool? _isCardio; // null = both, false = strength, true = cardio

  /// Selected category slug (server-side filter) or null for all.
  String? get categoryFilter => _category;
  ExerciseGroup? get groupFilter => _group;
  bool? get typeFilter => _isCardio;

  /// Selected difficulty (server-side `?difficulty=`) or null for all.
  ExerciseDifficulty? get difficultyFilter => _difficulty;

  /// Search text sent to the server as `?q=`.
  String get query => _query;

  Future<List<Exercise>> _fetch() =>
      includeCustom && _repository is CustomExerciseListing
      ? (_repository as CustomExerciseListing).exercisesWithCustom(
          category: _category,
          difficulty: _difficulty,
          query: _query,
        )
      : _repository.exercises(
          category: _category,
          difficulty: _difficulty,
          query: _query,
        );

  Future<void> load() async {
    status = LibraryStatus.loading;
    notifyListeners();
    final ticket = ++_ticket;
    try {
      final result = await _fetch();
      if (ticket != _ticket) return;
      exercises = result;
      status = LibraryStatus.ready;
      // Categories only enrich the filter; failing to load them must not
      // block the catalog.
      if (categories.isEmpty) {
        try {
          categories = await _repository.categories();
        } catch (_) {
          categories = const [];
        }
      }
    } catch (error) {
      errorMessage = error is ApiException ? error.message : null;
      status = LibraryStatus.error;
    }
    notifyListeners();
  }

  /// Re-queries the backend with `?category=`; null clears the filter.
  Future<void> setCategory(String? slug) {
    if (slug == _category) return Future.value();
    _category = slug;
    return _reloadExercises();
  }

  /// Re-queries the backend with `?difficulty=`; null clears the filter.
  Future<void> setDifficulty(ExerciseDifficulty? difficulty) {
    if (difficulty == _difficulty) return Future.value();
    _difficulty = difficulty;
    return _reloadExercises();
  }

  Future<void> _reloadExercises() async {
    final ticket = ++_ticket;
    try {
      final result = await _fetch();
      if (ticket != _ticket) return;
      exercises = result;
      status = LibraryStatus.ready;
    } catch (error) {
      if (ticket != _ticket) return;
      errorMessage = error is ApiException ? error.message : null;
      status = LibraryStatus.error;
    }
    notifyListeners();
  }

  /// Debounced server-side search (`?q=`).
  void search(String query) {
    final next = query.trim();
    if (next == _query) return;
    _query = next;
    _debounce?.cancel();
    _debounce = Timer(searchDebounce, _reloadExercises);
  }

  @override
  void dispose() {
    _debounce?.cancel();
    super.dispose();
  }

  void setGroup(ExerciseGroup? group) {
    _group = group;
    notifyListeners();
  }

  /// `null` shows both strength and cardio entries.
  void setType(bool? isCardio) {
    _isCardio = isCardio;
    notifyListeners();
  }

  List<Exercise> get filtered {
    return exercises
        .where((exercise) {
          if (_group != null && exercise.group != _group) return false;
          if (_isCardio != null && exercise.isCardio != _isCardio) return false;
          return true;
        })
        .toList(growable: false);
  }
}
