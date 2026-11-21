import 'package:flutter/material.dart';

import '../../components/buttons.dart';
import '../../components/common.dart';
import '../../components/states.dart';
import '../../core/api_exception.dart';
import '../../core/app_scope.dart';
import '../../core/formatters.dart';
import '../../core/parsing.dart';
import '../../design/tokens.dart';
import '../../localization/app_strings.dart';
import '../programs/program_ui.dart';
import 'profile.dart';
import 'profile_view_model.dart';
import 'timezones.dart';
import '../../design/app_icons.dart';

/// Edits the signed-in trainee's profile via PATCH /profile. Only changed
/// fields are sent; every rule is enforced by the backend and its 422 field
/// errors are shown under the matching field. The ranges checked here only
/// give faster feedback.
class ProfileEditScreen extends StatefulWidget {
  const ProfileEditScreen({required this.viewModel, super.key});

  final ProfileViewModel viewModel;

  /// Resolves to true when the profile was saved.
  static Future<bool?> push(
    BuildContext context, {
    required ProfileViewModel viewModel,
  }) => Navigator.of(context).push<bool>(
    MaterialPageRoute<bool>(
      builder: (_) => ProfileEditScreen(viewModel: viewModel),
    ),
  );

  @override
  State<ProfileEditScreen> createState() => _ProfileEditScreenState();
}

class _ProfileEditScreenState extends State<ProfileEditScreen> {
  final _formKey = GlobalKey<FormState>();
  late final TraineeProfile _original;
  late final TextEditingController _name;
  late final TextEditingController _height;
  late final TextEditingController _weight;
  String _locale = 'en';
  late final String _baselineLocale;
  late final String? _baselineSex;
  String? _timezone;
  DateTime? _dob;
  String? _sex;
  bool _initialized = false;

  /// Backend 422 messages by field, cleared as the user edits that field.
  Map<String, List<String>> _serverErrors = const {};

  static const _sexValues = ['male', 'female', 'other', 'prefer_not_to_say'];

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_initialized) return;
    _initialized = true;
    final profile = widget.viewModel.profile!;
    _original = profile;
    _name = TextEditingController(text: profile.displayName);
    _height = TextEditingController(text: _plain(profile.heightCmExact));
    _weight = TextEditingController(text: _plain(profile.weightKg));
    final isArabic = AppScope.of(context).isArabic;
    _locale = profile.locale == 'ar' || profile.locale == 'en'
        ? profile.locale!
        : (isArabic ? 'ar' : 'en');
    _baselineLocale = _locale;
    _timezone = profile.timezone;
    _dob = profile.dateOfBirth;
    _sex = _sexValues.contains(profile.sex) ? profile.sex : null;
    _baselineSex = _sex;
  }

  @override
  void dispose() {
    _name.dispose();
    _height.dispose();
    _weight.dispose();
    super.dispose();
  }

  static String _plain(double? value) {
    if (value == null) return '';
    return value == value.roundToDouble()
        ? value.toStringAsFixed(0)
        : value.toString();
  }

  void _clearError(String field) {
    if (!_serverErrors.containsKey(field)) return;
    setState(() {
      _serverErrors = {..._serverErrors}..remove(field);
    });
  }

  String? _validateName(String? value) {
    final length = (value ?? '').trim().length;
    return length < 2 || length > 120
        ? AppStrings.of(context).profileNameInvalid
        : null;
  }

  String? _validateRange(String? value, double min, double max) {
    if ((value ?? '').trim().isEmpty) return null;
    final parsed = parseDecimal(value);
    return parsed == null || parsed < min || parsed > max
        ? AppStrings.of(context).invalidNumber
        : null;
  }

  /// Only the fields that differ from the loaded profile (backend names).
  Map<String, Object?> _changes() {
    final fields = <String, Object?>{};
    final original = _original;
    final name = _name.text.trim();
    if (name != original.displayName.trim()) fields['name'] = name;
    if (_locale != _baselineLocale) fields['locale'] = _locale;
    if (_timezone != null && _timezone != original.timezone) {
      fields['timezone'] = _timezone;
    }
    final dobKey = formatDateYdm(_dob);
    if (dobKey != formatDateYdm(original.dateOfBirth)) {
      fields['date_of_birth'] = dobKey;
    }
    if (_sex != _baselineSex) fields['sex'] = _sex;
    final height = parseDecimal(_height.text);
    if (height != original.heightCmExact) fields['height_cm'] = height;
    final weight = parseDecimal(_weight.text);
    if (weight != original.weightKg) fields['initial_weight_kg'] = weight;
    return fields;
  }

  Future<void> _submit() async {
    if (_formKey.currentState?.validate() != true) return;
    final controller = AppScope.of(context);
    final strings = AppStrings.of(context);
    final messenger = ScaffoldMessenger.of(context);
    final navigator = Navigator.of(context);
    final fields = _changes();
    if (fields.isEmpty) {
      navigator.pop(false);
      return;
    }
    setState(() => _serverErrors = const {});
    final ok = await widget.viewModel.save(fields);
    if (!mounted) return;
    if (!ok) {
      setState(() => _serverErrors = widget.viewModel.fieldErrors);
      return;
    }
    final saved = widget.viewModel.profile!;
    controller.updateUserName(saved.displayName);
    final savedLocale = saved.locale;
    final localeChanged = fields.containsKey('locale');
    final messageStrings = localeChanged && savedLocale == 'ar'
        ? AppStrings.arabic
        : localeChanged && savedLocale == 'en'
        ? AppStrings.english
        : strings;
    showOmrSuccess(messenger, messageStrings.profileSaved);
    if (localeChanged && (savedLocale == 'ar' || savedLocale == 'en')) {
      controller.setLocale(Locale(savedLocale!));
    }
    navigator.pop(true);
  }

  Future<void> _pickDob() async {
    final today = DateUtils.dateOnly(DateTime.now());
    final current = _dob == null
        ? DateTime(today.year - 25, today.month, today.day)
        : DateTime(_dob!.year, _dob!.month, _dob!.day);
    final picked = await showDatePicker(
      context: context,
      initialDate: current.isAfter(today) ? today : current,
      firstDate: DateTime(1900),
      lastDate: today.subtract(const Duration(days: 1)),
    );
    if (picked == null) return;
    _clearError('date_of_birth');
    // Calendar date: keep it as UTC midnight like parsed API dates.
    setState(() => _dob = DateTime.utc(picked.year, picked.month, picked.day));
  }

  String _sexLabel(AppStrings strings, String? value) => switch (value) {
    'male' => strings.sexMale,
    'female' => strings.sexFemale,
    'other' => strings.sexOther,
    'prefer_not_to_say' => strings.sexPreferNot,
    _ => strings.profileNotSet,
  };

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final controller = AppScope.of(context);
    final locale = controller.strings.localeName;
    final viewModel = widget.viewModel;

    return Scaffold(
      appBar: AppBar(title: Text(strings.profileEditCta)),
      body: ListenableBuilder(
        listenable: viewModel,
        builder: (context, _) {
          final saving = viewModel.saving;
          return Center(
            child: ConstrainedBox(
              constraints: const BoxConstraints(
                maxWidth: AppBreakpoints.contentMax,
              ),
              child: Form(
                key: _formKey,
                child: SingleChildScrollView(
                  padding: const EdgeInsets.all(AppSpacing.lg),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      SectionHeader(title: strings.profileTitle),
                      OmrCard(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.stretch,
                          children: [
                            OmrTextField(
                              label: strings.profileFieldName,
                              controller: _name,
                              enabled: !saving,
                              validator: _validateName,
                              onChanged: (_) => _clearError('name'),
                            ),
                            _FieldError(errors: _serverErrors['name']),
                            const SizedBox(height: AppSpacing.md),
                            Text(
                              strings.languageSection,
                              style: AppText.caption,
                            ),
                            const SizedBox(height: AppSpacing.xs),
                            DropdownButtonFormField<String>(
                              key: const ValueKey('profile-locale'),
                              isExpanded: true,
                              initialValue: _locale,
                              items: [
                                DropdownMenuItem(
                                  value: 'en',
                                  child: Text(strings.languageEnglish),
                                ),
                                DropdownMenuItem(
                                  value: 'ar',
                                  child: Text(strings.languageArabic),
                                ),
                              ],
                              onChanged: saving
                                  ? null
                                  : (value) {
                                      if (value == null) return;
                                      _clearError('locale');
                                      setState(() => _locale = value);
                                    },
                            ),
                            _FieldError(errors: _serverErrors['locale']),
                            const SizedBox(height: AppSpacing.md),
                            Text(
                              strings.profileFieldTimezone,
                              style: AppText.caption,
                            ),
                            const SizedBox(height: AppSpacing.xs),
                            DropdownButtonFormField<String>(
                              key: const ValueKey('profile-timezone'),
                              initialValue: _timezone,
                              isExpanded: true,
                              hint: Text(strings.profileNotSet),
                              items: [
                                for (final zone in timezoneOptions(
                                  _original.timezone,
                                ))
                                  DropdownMenuItem(
                                    value: zone,
                                    child: Text(
                                      zone,
                                      overflow: TextOverflow.ellipsis,
                                    ),
                                  ),
                              ],
                              onChanged: saving
                                  ? null
                                  : (value) {
                                      _clearError('timezone');
                                      setState(() => _timezone = value);
                                    },
                            ),
                            _FieldError(errors: _serverErrors['timezone']),
                          ],
                        ),
                      ),
                      const SizedBox(height: AppSpacing.lg),
                      SectionHeader(title: strings.profileBodyHeader),
                      OmrCard(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.stretch,
                          children: [
                            Text(
                              strings.profileFieldDob,
                              style: AppText.caption,
                            ),
                            const SizedBox(height: AppSpacing.xs),
                            Row(
                              children: [
                                Expanded(
                                  child: OutlinedButton.icon(
                                    style: OutlinedButton.styleFrom(
                                      backgroundColor: AppColors.surface,
                                      foregroundColor: AppColors.white,
                                      alignment:
                                          AlignmentDirectional.centerStart,
                                      minimumSize: const Size.fromHeight(
                                        AppSpacing.touchTarget,
                                      ),
                                      padding: const EdgeInsets.symmetric(
                                        horizontal: AppSpacing.md,
                                      ),
                                    ),
                                    onPressed: saving ? null : _pickDob,
                                    icon: const Icon(
                                      AppIcons.calendar,
                                      size: 20,
                                    ),
                                    label: Text(
                                      _dob == null
                                          ? strings.profileNotSet
                                          : formatDate(_dob, locale: locale),
                                      style: AppText.body,
                                    ),
                                  ),
                                ),
                                if (_dob != null)
                                  IconButton(
                                    tooltip: strings.cancel,
                                    icon: const Icon(AppIcons.close),
                                    onPressed: saving
                                        ? null
                                        : () {
                                            _clearError('date_of_birth');
                                            setState(() => _dob = null);
                                          },
                                  ),
                              ],
                            ),
                            _FieldError(errors: _serverErrors['date_of_birth']),
                            const SizedBox(height: AppSpacing.md),
                            Text(
                              strings.profileFieldSex,
                              style: AppText.caption,
                            ),
                            const SizedBox(height: AppSpacing.xs),
                            DropdownButtonFormField<String?>(
                              key: const ValueKey('profile-sex'),
                              isExpanded: true,
                              initialValue: _sex,
                              items: [
                                DropdownMenuItem<String?>(
                                  value: null,
                                  child: Text(_sexLabel(strings, null)),
                                ),
                                for (final value in _sexValues)
                                  DropdownMenuItem<String?>(
                                    value: value,
                                    child: Text(_sexLabel(strings, value)),
                                  ),
                              ],
                              onChanged: saving
                                  ? null
                                  : (value) {
                                      _clearError('sex');
                                      setState(() => _sex = value);
                                    },
                            ),
                            _FieldError(errors: _serverErrors['sex']),
                            const SizedBox(height: AppSpacing.md),
                            OmrTextField(
                              label: strings.profileFieldHeight,
                              controller: _height,
                              enabled: !saving,
                              keyboardType:
                                  const TextInputType.numberWithOptions(
                                    decimal: true,
                                  ),
                              validator: (value) =>
                                  _validateRange(value, 50, 300),
                              onChanged: (_) => _clearError('height_cm'),
                            ),
                            _FieldError(errors: _serverErrors['height_cm']),
                            const SizedBox(height: AppSpacing.md),
                            OmrTextField(
                              label: strings.profileFieldWeight,
                              controller: _weight,
                              enabled: !saving,
                              keyboardType:
                                  const TextInputType.numberWithOptions(
                                    decimal: true,
                                  ),
                              validator: (value) =>
                                  _validateRange(value, 20, 500),
                              onChanged: (_) =>
                                  _clearError('initial_weight_kg'),
                            ),
                            _FieldError(
                              errors: _serverErrors['initial_weight_kg'],
                            ),
                          ],
                        ),
                      ),
                      const SizedBox(height: AppSpacing.lg),
                      if (viewModel.saveFailed &&
                          networkKindOfMessage(viewModel.saveError) !=
                              null) ...[
                        OmrNetworkBanner(busy: saving, onRetry: _submit),
                      ] else if (viewModel.saveFailed) ...[
                        ErrorBanner(
                          text: viewModel.saveError?.isNotEmpty == true
                              ? viewModel.saveError!
                              : strings.profileSaveFailed,
                        ),
                        const SizedBox(height: AppSpacing.md),
                      ],
                      OmrButton(
                        label: strings.profileSaveCta,
                        icon: AppIcons.checkCircle,
                        loading: saving,
                        onPressed: saving ? null : _submit,
                      ),
                      const SizedBox(height: AppSpacing.xl),
                    ],
                  ),
                ),
              ),
            ),
          );
        },
      ),
    );
  }
}

/// Backend validation message(s) for one field.
class _FieldError extends StatelessWidget {
  const _FieldError({required this.errors});

  final List<String>? errors;

  @override
  Widget build(BuildContext context) {
    if (errors == null || errors!.isEmpty) return const SizedBox.shrink();
    return Padding(
      padding: const EdgeInsets.only(top: AppSpacing.xs),
      child: Text(
        errors!.join(' '),
        style: AppText.secondary.copyWith(color: AppColors.danger),
      ),
    );
  }
}
