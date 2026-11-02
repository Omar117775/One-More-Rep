import 'package:flutter/foundation.dart';

import '../../core/api_exception.dart';
import 'achievement.dart';
import 'achievements_repository.dart';

enum AchievementsStatus { loading, ready, empty, error }

class AchievementsViewModel extends ChangeNotifier {
  AchievementsViewModel(this._repository);

  final AchievementsRepository _repository;

  AchievementsStatus status = AchievementsStatus.loading;
  AchievementOverview? overview;
  String? errorMessage;

  Future<void> load() async {
    if (overview == null) {
      status = AchievementsStatus.loading;
      errorMessage = null;
      notifyListeners();
    }
    try {
      final result = await _repository.overview();
      overview = result;
      status = result.isEmpty
          ? AchievementsStatus.empty
          : AchievementsStatus.ready;
      errorMessage = null;
    } on ApiException catch (error) {
      errorMessage = error.message;
      if (overview == null) status = AchievementsStatus.error;
    } catch (_) {
      errorMessage = null;
      if (overview == null) status = AchievementsStatus.error;
    }
    notifyListeners();
  }
}
