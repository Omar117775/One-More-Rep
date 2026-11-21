import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/localization/app_strings.dart';
import 'package:mobile/localization/food_log_strings.dart';

/// The badge must translate every data_quality value the API sends
/// (backend FoodDataQuality: measured, estimate, calculated) and never show a
/// raw API token.
void main() {
  test('English labels for every API data quality', () {
    const s = AppStrings.fallback;
    expect(s.foodQualityLabel('measured'), 'Measured');
    expect(s.foodQualityLabel('estimate'), 'Estimate');
    expect(s.foodQualityLabel('calculated'), 'Calculated');
    expect(s.foodQualityLabel(null), 'Unknown quality');
    expect(s.foodQualityLabel('something_new'), 'Unknown quality');
  });

  test('Arabic labels for every API data quality', () {
    const s = AppStrings.arabic;
    expect(s.foodQualityLabel('measured'), 'مُقاس');
    expect(s.foodQualityLabel('estimate'), 'تقديري');
    expect(s.foodQualityLabel('calculated'), 'محسوب');
    expect(s.foodQualityLabel('something_new'), 'جودة غير معروفة');
  });
}
