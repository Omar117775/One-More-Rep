import 'app_strings.dart';

/// Copy for [SpartanLoader] (EN/AR): the semantics label and the cycling
/// captions shown while the hosted backend wakes from a cold start.
extension LoaderStrings on AppStrings {
  bool get _ar => localeName == 'ar';

  String _t(String en, String ar) => _ar ? ar : en;

  String get loaderSemantics => _t('Loading', 'جارٍ التحميل');

  /// Captions for long waits, cycled in order.
  List<String> get loaderWarmUpCaptions => [
    _t('Warming up the server…', 'جاري تجهيز السيرفر…'),
    _t('Sharpening the spear…', 'نجهّز الرمح…'),
    _t('Almost ready…', 'لحظات ونكون جاهزين…'),
  ];
}
