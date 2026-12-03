<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\View;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;

/** Reusable dashboard form fields (resources/views/components/form/*): label, help, per-field error, a11y wiring. */
class FormComponentsTest extends FeatureTestCase
{
    private function render(string $template, array $errors = []): string
    {
        // ShareErrorsFromSession shares $errors with every view (components included); do the same here.
        View::share('errors', (new ViewErrorBag)->put('default', new MessageBag($errors)));

        return Blade::render($template);
    }

    public function test_input_links_label_help_and_error_and_marks_the_field_invalid(): void
    {
        $html = $this->render('<x-form.input name="days[0][name]" label="Day name" help="Shown to the trainee" required maxlength="20" />', ['days.0.name' => ['Too long.']]);

        $this->assertStringContainsString('<label for="f-days-0-name" class="form-label">Day name<span class="form-required" aria-hidden="true">*</span></label>', $html);
        $this->assertStringContainsString('name="days[0][name]"', $html);
        $this->assertStringContainsString('aria-invalid="true"', $html);
        $this->assertStringContainsString('aria-describedby="f-days-0-name-help f-days-0-name-error"', $html);
        $this->assertStringContainsString('<p id="f-days-0-name-error" class="form-error">Too long.</p>', $html);
        $this->assertStringContainsString('maxlength="20"', $html);
        $this->assertMatchesRegularExpression('/<input[^>]*\srequired/', $html);
    }

    public function test_valid_field_has_no_error_markup_and_password_never_echoes_a_value(): void
    {
        $html = $this->render('<x-form.input name="password" type="password" label="Password" value="secret" />');

        $this->assertStringNotContainsString('aria-invalid', $html);
        $this->assertStringNotContainsString('form-error', $html);
        $this->assertStringNotContainsString('secret', $html);
    }

    public function test_select_marks_the_selected_option_and_supports_a_placeholder(): void
    {
        $html = $this->render('<x-form.select name="kind" label="Kind" placeholder="Pick" :options="[\'a\' => \'A\', \'calculated\' => \'C\']" selected="calculated" />');

        $this->assertStringContainsString('<option value="">Pick</option>', $html);
        $this->assertStringContainsString('<option value="calculated" selected>C</option>', $html);
        $this->assertStringNotContainsString('<option value="a" selected', $html);
    }

    public function test_checkbox_sends_the_unchecked_value_and_group_posts_an_array(): void
    {
        $single = $this->render('<x-form.checkbox name="is_active" label="Active" unchecked="0" :checked="true" />');
        $this->assertStringContainsString('<input type="hidden" name="is_active" value="0">', $single);
        $this->assertMatchesRegularExpression('/type="checkbox"[^>]*name="is_active"[^>]*value="1"[^>]*checked/', $single);

        $group = $this->render('<x-form.checkbox-group name="muscles" legend="Muscles" :options="[\'chest\' => \'Chest\', \'back\' => \'Back\']" :selected="[\'back\']" empty />', ['muscles.1' => ['Invalid muscle.']]);
        $this->assertStringContainsString('<legend class="form-label">Muscles</legend>', $group);
        $this->assertStringContainsString('<input type="hidden" name="muscles[]" value="">', $group);
        $this->assertMatchesRegularExpression('/value="back" checked/', $group);
        $this->assertDoesNotMatchRegularExpression('/value="chest" checked/', $group);
        $this->assertStringContainsString('Invalid muscle.', $group);
    }
}
