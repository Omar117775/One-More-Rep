<?php

namespace Tests\Feature;

use App\Http\Requests\Admin\StoreExerciseRequest;
use App\Http\Requests\Admin\UpdateExerciseRequest;
use ReflectionClass;
use Tests\Concerns\CreatesUsers;

/** E2E 2026-12-03: an invalid video URL read "الحقل video url" in Arabic: exercise form fields had no Arabic attribute name. */
class ExerciseFormArabicAttributesTest extends FeatureTestCase
{
    use CreatesUsers;

    public function test_every_field_the_admin_exercise_form_accepts_has_an_arabic_name(): void
    {
        $attributes = (require lang_path('ar/validation.php'))['attributes'];
        $missing = [];

        foreach ([StoreExerciseRequest::class, UpdateExerciseRequest::class] as $class) {
            foreach ((new ReflectionClass($class))->newInstanceWithoutConstructor()->rules() as $field => $rules) {
                $rules = is_array($rules) ? $rules : explode('|', (string) $rules);
                // Server-only fields are refused outright and never shown in the form.
                if (str_ends_with($field, '.*') || in_array('prohibited', $rules, true)) {
                    continue;
                }
                if (! isset($attributes[$field])) {
                    $missing[] = $field;
                }
            }
        }

        $this->assertSame([], array_values(array_unique($missing)));
    }

    public function test_an_invalid_video_url_is_explained_in_arabic_under_the_field(): void
    {
        $html = $this->actingAs($this->createSuperAdmin())->withUnencryptedCookie('omr_locale', 'ar')
            ->from('/admin/exercises/create')->followingRedirects()
            ->post('/admin/exercises', ['name' => 'QA Video Check', 'muscle_group' => 'chest', 'metric_type' => 'weight_reps', 'video_url' => 'notaurl'])
            ->assertOk()->getContent();

        $this->assertStringContainsString('id="f-video-url-error"', $html);
        $this->assertStringContainsString('رابط الفيديو', $html);
        $this->assertStringNotContainsString('video url', $html);
    }
}
