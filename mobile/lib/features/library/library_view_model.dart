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
  LibraryViewModel({required this._repository});

  final ExerciseRepository _repository;

  LibraryStatus status = LibraryStatus.loading;
  String? errorMessage;
  List<Exercise> exercises = const [];
  List<ExerciseCategory> categories = const [];
  String? _category;

  String _query = '';
  ExerciseGroup? _group;
  bool? _isCardio; // null = both, false = strength, true = cardio

  /// Selected category slug (server-side filter) or null for all.
  String? get categoryFilter => _category;
  ExerciseGroup? get groupFilter => _group;
  bool? get typeFilter => _isCardio;

  Future<void> load() async {
    status = LibraryStatus.loading;
    notifyListeners();
    try {
      exercises = await _repository.exercises(category: _category);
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

  Future<void> _reloadExercises() async {
    try {
      exercises = await _repository.exercises(category: _category);
      status = LibraryStatus.ready;
    } catch (error) {
      errorMessage = error is ApiException ? error.message : null;
      status = LibraryStatus.error;
    }
    notifyListeners();
  }

  void search(String query) {
    _query = query.trim().toLowerCase();
    notifyListeners();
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
          if (_query.isEmpty) return true;
          return exercise.name.toLowerCase().contains(_query) ||
              exercise.equipment.toLowerCase().contains(_query);
        })
        .toList(growable: false);
  }
}
