import 'package:flutter/foundation.dart';

import '../../core/api_exception.dart';

import 'profile.dart';
import 'profile_repository.dart';

/// Load status — mirrors repo-backed view models so a real repository can
/// replace the mock without changing the UI shell.
enum ProfileStatus { loading, error, ready }

/// Loader and editor over the profile repository. All validation rules live
/// on the backend; 422 field errors are exposed by backend field name.
class ProfileViewModel extends ChangeNotifier {
  ProfileViewModel({required this._repository});

  final ProfileRepository _repository;

  ProfileStatus status = ProfileStatus.loading;
  String? errorMessage;
  TraineeProfile? profile;

  bool saving = false;

  /// Failure of the last [save]: backend field errors (422) and/or a
  /// general message (network, forbidden, server).
  Map<String, List<String>> fieldErrors = const {};
  String? saveError;
  bool saveFailed = false;

  Future<void> load() async {
    status = ProfileStatus.loading;
    notifyListeners();
    try {
      profile = await _repository.profile();
      status = ProfileStatus.ready;
    } catch (error) {
      errorMessage = error is ApiException ? error.message : null;
      status = ProfileStatus.error;
    }
    notifyListeners();
  }

  /// PATCHes [fields] (backend names). Returns true on success; on failure
  /// [fieldErrors]/[saveError] describe what the backend rejected.
  Future<bool> save(Map<String, Object?> fields) async {
    if (saving) return false;
    saving = true;
    fieldErrors = const {};
    saveError = null;
    saveFailed = false;
    notifyListeners();
    var ok = false;
    try {
      profile = await _repository.update(fields);
      ok = true;
    } on ApiException catch (error) {
      if (error.isValidation && error.fieldErrors.isNotEmpty) {
        fieldErrors = error.fieldErrors;
      } else {
        saveError = error.message;
      }
    } catch (_) {
      // Unexpected failure: the UI shows its generic localized message.
    }
    saving = false;
    saveFailed = !ok;
    notifyListeners();
    return ok;
  }
}
