<?php

namespace Tests\Feature;

use App\Support\Localization\Label;
use Tests\Concerns\CreatesUsers;

/** E2E 2026-12-03: the "back" muscle group read "رجوع" (go back) in Arabic because it shared the navigation key. */
class MuscleGroupLabelTest extends FeatureTestCase
{
    use CreatesUsers;

    public function test_the_back_muscle_group_is_the_muscle_in_arabic_and_unchanged_in_english(): void
    {
        app()->setLocale('ar');
        $this->assertSame('الظهر', Label::muscle('back'));
        $this->assertSame('رجوع', __('Back'));
        $this->assertSame('الصدر', Label::muscle('chest'));

        app()->setLocale('en');
        $this->assertSame('Back', Label::muscle('back'));
        $this->assertSame('Full body', Label::muscle('full_body'));
        $this->assertSame('', Label::muscle(null));
    }

    public function test_the_admin_exercise_list_shows_the_arabic_muscle_name(): void
    {
        $html = $this->actingAs($this->createSuperAdmin())->withUnencryptedCookie('omr_locale', 'ar')->get('/admin/exercises')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<option value="back"[^>]*>الظهر<\/option>/u', $html);
        $this->assertDoesNotMatchRegularExpression('/<option value="back"[^>]*>رجوع<\/option>/u', $html);
    }

    public function test_the_admin_and_coach_exercise_forms_offer_the_arabic_muscle_name(): void
    {
        foreach ([[$this->createSuperAdmin(), '/admin/exercises/create'], [$this->createCoach(), '/coach/exercises']] as [$user, $url]) {
            $html = $this->actingAs($user)->withUnencryptedCookie('omr_locale', 'ar')->get($url)->assertOk()->getContent();

            $this->assertMatchesRegularExpression('/<option value="back"[^>]*>\s*الظهر\s*<\/option>/u', $html, $url);
            $this->assertDoesNotMatchRegularExpression('/<option value="back"[^>]*>\s*رجوع\s*<\/option>/u', $html, $url);
        }
    }
}
