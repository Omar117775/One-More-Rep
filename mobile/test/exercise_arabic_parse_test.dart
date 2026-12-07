import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/features/library/api_exercise_repository.dart';

void main() {
  const raw = {
    'id': '7',
    'name': 'Incline Barbell Bench Press',
    'name_ar': 'بنش برس مائل بالبار',
    'muscle_group': 'chest',
    'instructions': 'Lower the bar to the upper chest.',
    'instructions_ar': 'أنزل البار إلى أعلى الصدر.',
    'description': 'Upper chest press.',
    'description_ar': '',
    'common_mistakes': ['Bouncing the bar'],
    'common_mistakes_ar': ['ارتداد البار'],
    'safety_notes': ['Use a spotter'],
    'safety_notes_ar': [],
    'content_status': 'reviewed',
    'content_ar_status': 'draft',
    'categories': [
      {'slug': 'chest', 'name': 'Chest Workouts', 'name_ar': 'تمارين الصدر'},
      {'slug': 'push', 'name': 'Push', 'name_ar': null},
    ],
  };

  test('English keeps the English fields and status', () {
    final e = parseExercise(raw);
    expect(e.name, 'Incline Barbell Bench Press');
    expect(e.instructions, 'Lower the bar to the upper chest.');
    expect(e.categoryNames, ['Chest Workouts', 'Push']);
    expect(e.contentStatus, 'reviewed');
  });

  test('Arabic prefers *_ar fields, falls back per field, keeps draft', () {
    final e = parseExercise(raw, arabic: true);
    expect(e.name, 'بنش برس مائل بالبار');
    expect(e.instructions, 'أنزل البار إلى أعلى الصدر.');
    expect(e.description, 'Upper chest press.');
    expect(e.commonMistakes, ['ارتداد البار']);
    expect(e.safetyNotes, ['Use a spotter']);
    expect(e.categoryNames, ['تمارين الصدر', 'Push']);
    expect(e.contentStatus, 'draft');
  });

  test('Arabic without name_ar shows English with the English status', () {
    final e = parseExercise({...raw, 'name_ar': null}, arabic: true);
    expect(e.name, 'Incline Barbell Bench Press');
    expect(e.contentStatus, 'reviewed');
  });

  test('category parsing localizes the name', () {
    final c = parseExerciseCategory({
      'slug': 'chest',
      'name': 'Chest Workouts',
      'name_ar': 'تمارين الصدر',
    }, arabic: true);
    expect(c.name, 'تمارين الصدر');
    expect(
      parseExerciseCategory({
        'slug': 'x',
        'name': 'X',
        'name_ar': '',
      }, arabic: true).name,
      'X',
    );
  });
}
