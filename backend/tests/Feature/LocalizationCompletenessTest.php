<?php

namespace Tests\Feature;

use App\Enums\Enums\AuditAction;
use App\Enums\Enums\ExerciseMuscleGroup;
use App\Support\Localization\Label;
use BackedEnum;
use Illuminate\Support\Str;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Static completeness check for the Arabic catalogue: every literal translation key used by the Blade views and
 * by app code exists in lang/ar.json, placeholders match, and nothing in lang/ar.json is dead.
 */
class LocalizationCompletenessTest extends TestCase
{
    /** Terms rendered through App\Support\Localization\Label that are not enum values (lowercase, spaces for underscores). */
    private const DYNAMIC_TERMS = [
        'available', 'band', 'consumed', 'extracting', 'female', 'in progress', 'inactive', 'included', 'male',
        'not included', 'partial', 'full', 'public', 'quadriceps', 'refund', 'requested', 'slice', 'succeeded', 'under review',
        'unpublished', 'void', 'weeks',
    ];

    /** Strings the framework (mail notifications, HTTP status texts) looks up itself. */
    private const FRAMEWORK_KEYS = [
        'Too Many Attempts.', 'Server Error', 'Service Unavailable', 'Page Not Expired', 'Not Found', 'Unauthorized',
        'Too Many Requests', 'Method Not Allowed', 'Internal Server Error', 'Bad Request', 'Conflict',
        'Unprocessable Entity', 'Error', 'Reset Password Notification', 'Hello!', 'Regards,', 'Whoops!',
        'Verify Email Address', 'All rights reserved.',
        // ValidationException::summarize() suffix of the API "message" ("The email field is required. (and 1 more error)").
        '(and :count more error)', '(and :count more errors)',
        'You are receiving this email because we received a password reset request for your account.',
        'This password reset link will expire in :count minutes.',
        'If you did not request a password reset, no further action is required.',
        'Please click the button below to verify your email address.',
        'If you did not create an account, no further action is required.',
        "If you're having trouble clicking the \":actionText\" button, copy and paste the URL below\ninto your web browser:",
    ];

    /** @var array<string, string> */
    private array $catalogue;

    protected function setUp(): void
    {
        parent::setUp();

        $this->catalogue = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/lang/ar.json'), true, 512, JSON_THROW_ON_ERROR);
    }

    /** @return array<string, list<string>> key => files */
    private function usedKeys(): array
    {
        $found = [];
        $pattern = "/(?:\\b__|\\btrans|\\btrans_choice|@lang)\\(\\s*'((?:[^'\\\\]|\\\\.)*)'/";

        foreach (['resources/views', 'app'] as $dir) {
            $base = dirname(__DIR__, 2).'/'.$dir;
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, RecursiveDirectoryIterator::SKIP_DOTS));

            foreach ($iterator as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }

                if (preg_match_all($pattern, (string) file_get_contents($file->getPathname()), $matches)) {
                    foreach ($matches[1] as $raw) {
                        $found[stripcslashes($raw)][] = str_replace(dirname(__DIR__, 2).'/', '', $file->getPathname());
                    }
                }
            }
        }

        return $found;
    }

    private function isGroupKey(string $key): bool
    {
        return (bool) preg_match('/^(validation|auth|passwords|pagination)\.[a-z_.*-]+$/', $key);
    }

    /** @return list<string> */
    private function dynamicKeys(): array
    {
        $terms = self::DYNAMIC_TERMS;

        foreach (glob(dirname(__DIR__, 2).'/app/Enums/Enums/*.php') ?: [] as $file) {
            $class = 'App\\Enums\\Enums\\'.basename($file, '.php');

            if (is_subclass_of($class, BackedEnum::class)) {
                foreach ($class::cases() as $case) {
                    $terms[] = str_replace('_', ' ', (string) $case->value);
                    // Audit action ids ("payment.refund_confirmed") render through Label::action as "Payment refund confirmed".
                    $terms[] = str_replace(['.', '_'], ' ', (string) $case->value);
                }
            }
        }

        // Audit/activity entity labels (Label::entity): every model name, "NutritionPlan" => "nutrition plan".
        array_push($terms, ...$this->modelTerms());

        $keys = [];
        foreach (array_unique($terms) as $term) {
            $keys[] = $term;
            $keys[] = ucfirst($term);
            $keys[] = ucwords($term);
        }

        // Label::muscle tries "Muscle group: X" first (a muscle value can collide with an interface word, e.g. "Back").
        foreach (ExerciseMuscleGroup::cases() as $case) {
            $keys[] = 'Muscle group: '.ucfirst(str_replace('_', ' ', $case->value));
        }

        return $keys;
    }

    public function test_every_literal_translation_key_exists_in_arabic_catalogue(): void
    {
        $missing = [];

        foreach ($this->usedKeys() as $key => $files) {
            if ($this->isGroupKey($key)) {
                continue;
            }

            if (! array_key_exists($key, $this->catalogue)) {
                $missing[] = $key.'  ('.$files[0].')';
            }
        }

        $this->assertSame([], $missing, "Keys missing from lang/ar.json:\n".implode("\n", $missing));
    }

    public function test_arabic_values_are_filled_and_keep_the_same_placeholders(): void
    {
        $problems = [];

        foreach ($this->catalogue as $key => $value) {
            if (! is_string($value) || trim($value) === '') {
                $problems[] = "empty: {$key}";

                continue;
            }

            preg_match_all('/:[A-Za-z_][A-Za-z0-9_]*/', $key, $a);
            preg_match_all('/:[A-Za-z_][A-Za-z0-9_]*/', $value, $b);
            $expected = array_unique($a[0]);
            $actual = array_unique($b[0]);
            sort($expected);
            sort($actual);

            if ($expected !== $actual) {
                $problems[] = "placeholders differ: {$key}";
            }
        }

        $this->assertSame([], $problems, implode("\n", $problems));
    }

    public function test_no_unused_keys_remain_in_arabic_catalogue(): void
    {
        $allowed = array_flip(array_merge(array_keys($this->usedKeys()), $this->dynamicKeys(), self::FRAMEWORK_KEYS, array_keys($this->userFacingMessages())));
        $unused = array_values(array_filter(array_keys($this->catalogue), fn (string $key) => ! isset($allowed[$key])));

        $this->assertSame([], $unused, "Unused keys in lang/ar.json:\n".implode("\n", $unused));
    }

    /**
     * Sentence-like literals that are NOT user-facing (console output, importer messages, log/audit text, provisioning
     * guards, AI prompt text, internal signals that are caught or never rendered). Reviewed by hand; a message that can
     * reach a user must NOT be added here: give it an Arabic key instead.
     *
     * @var list<string>
     */
    private const INTERNAL_MESSAGES = [
        // Internal signal exceptions that are caught or never rendered to a client.
        'The code belongs to a different plan.', // PlanCodeMismatch: thrown inside the redemption transaction and caught.
        'The AI plan request was canceled.', // AiPlanCanceledException: the result is discarded.
        'Users cannot be deleted; deactivate instead.', // UserDeletionNotAllowedException: model guard, no client path.
        // Embedding service internals (knowledge indexing jobs, surfaced only in operator logs and failed-job status).
        'Embeddings are not available.', 'Embeddings are recovering.', 'Embedding timed out.', 'Embedding service returned an invalid answer.',
        // Gateway failures are caught by CheckoutService/RefundService and replaced by their own translated messages.
        'The payment gateway is not configured for this method.', 'The payment gateway could not be reached.',
        'The payment gateway request failed.', 'The payment gateway refused the checkout.',
        'The payment gateway returned an unexpected response.', 'Missing signature or body.',
        'The payment has no gateway transaction to reverse.', 'The payment gateway is not configured for refunds.',
        'The payment gateway failed while processing the request.', 'The payment gateway refused the request.',
        // Dev/provisioning guards, console command output, CLI importer messages, AI system-prompt text.
        'FNDDS import requires owner approval; see docs/architecture/FOOD_DATABASE.md', // UsdaFoodImporter: console importer only.
        'Refusing to run: APP_ENV must be "local".',
    ];

    /** @var list<string> Knowledge dashboard flash messages handed to AdminKnowledgeController::act(), which translates them. */
    private const EXTRA_USER_FACING_MESSAGES = [
        'Source approved.', 'Source retired. Its content is no longer used by Spartan AI.',
        'Approved. Indexing finished or queued; check the status below.', 'Document rejected.',
    ];

    /**
     * Messages that reach clients without a literal __('...') at the throw site: constants, exception constructors and
     * default message parameters. Their text is translated at render time (ApiErrorRenderer / middleware / controllers).
     *
     * @return array<string, string> English text => "file:line"
     */
    private function userFacingMessages(): array
    {
        $root = dirname(__DIR__, 2);
        $found = [];
        $patterns = [
            // const MESSAGE = '...'; const INVALID_MESSAGE = '...';
            "/\bconst\s+[A-Z_]*MESSAGE[A-Z_]*\s*=\s*'((?:[^'\\\\]|\\\\.)*)'/",
            // new ApiException(422, 'text', ...), new ThrottleRequestsException('text', ...), new AiXxxException('text', ...)
            "/new\s+(?:ApiException\(\s*\d+\s*,|ThrottleRequestsException\(|Ai(?:Invalid|Provider|Unavailable|Timeout|Busy)\w*Exception\()\s*'((?:[^'\\\\]|\\\\.)*)'/",
            // parent::__construct(429, 'text', 'code') in ApiException subclasses
            "/parent::__construct\(\s*\d+\s*,\s*'((?:[^'\\\\]|\\\\.)*)'/",
            // public function __construct(string $message = 'text', ...) defaults
            "/string\s+\\\$message\s*=\s*'((?:[^'\\\\]|\\\\.)*)'/",
            // $invalid('text') closures and ValidationException::withMessages(['field' => 'text'])
            "/\\\$invalid\(\s*'((?:[^'\\\\]|\\\\.)*)'/",
            "/ValidationException::withMessages\(\[[^\]]*?=>\s*'((?:[^'\\\\]|\\\\.)*)'/",
            // Middleware flow table: [flag, code, 'message']
            "/\[\s*'legacy_\w+'\s*,\s*'\w+'\s*,\s*'((?:[^'\\\\]|\\\\.)*)'/",
        ];

        // Passed through helpers (controller `act()` flash messages), so no pattern can see them.
        foreach (self::EXTRA_USER_FACING_MESSAGES as $text) {
            $found[$text] = 'AdminKnowledgeController';
        }

        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/app', RecursiveDirectoryIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $source = (string) file_get_contents($file->getPathname());

            foreach ($patterns as $pattern) {
                if (preg_match_all($pattern, $source, $matches)) {
                    foreach ($matches[1] as $raw) {
                        $text = stripcslashes($raw);

                        if (! in_array($text, self::INTERNAL_MESSAGES, true)) {
                            $found[$text] = str_replace($root.'/', '', $file->getPathname());
                        }
                    }
                }
            }
        }

        return $found;
    }

    public function test_every_user_facing_exception_and_middleware_message_has_an_arabic_key(): void
    {
        $messages = $this->userFacingMessages();

        // Guard against the scan silently matching nothing.
        $this->assertArrayHasKey('This voucher cannot be applied.', $messages);
        $this->assertArrayHasKey('Your subscription has expired. Renew your subscription to use this feature.', $messages);

        $missing = [];
        foreach ($messages as $text => $file) {
            if (! array_key_exists($text, $this->catalogue)) {
                $missing[] = $text.'  ('.$file.')';
            }
        }

        $this->assertSame([], $missing, "User-facing messages without an Arabic key in lang/ar.json (or add to INTERNAL_MESSAGES if no user sees them):\n".implode("\n", $missing));
    }

    /** @return list<string> "nutrition plan" for app/Models/NutritionPlan.php, etc. */
    private function modelTerms(): array
    {
        return array_map(
            fn (string $file) => str_replace('_', ' ', Str::snake(basename($file, '.php'))),
            glob(dirname(__DIR__, 2).'/app/Models/*.php') ?: []
        );
    }

    public function test_every_model_has_an_arabic_entity_label(): void
    {
        $missing = array_values(array_filter(
            $this->modelTerms(),
            fn (string $term) => ! array_key_exists(ucfirst($term), $this->catalogue)
        ));

        $this->assertSame([], $missing, "Models without an Arabic entity label (Label::entity):\n".implode("\n", $missing));
    }

    /**
     * Regression (2026-11-22): the coach nutrition builder passed the translated label T['kcal'] as the input's data-f
     * field name, so in Arabic the form posted `[سعرة]` instead of `[kcal]` and every plan with food items failed
     * validation. Translated labels (the inline-JS `T[...]` map) must never become field names or data keys.
     */
    public function test_translated_labels_are_never_used_as_form_field_names(): void
    {
        $offenders = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 2).'/resources/views'));

        foreach ($iterator as $file) {
            if (! $file->isFile() || ! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }
            foreach (file($file->getPathname()) ?: [] as $number => $line) {
                if (preg_match("/input\(\s*T\[|'data-(f|role)'\s*:\s*T\[|\bname\s*:\s*T\[|\.name\s*=\s*T\[/", $line)) {
                    $offenders[] = $file->getFilename().':'.($number + 1).'  '.trim($line);
                }
            }
        }

        $this->assertSame([], $offenders, "Translated labels used as field names:\n".implode("\n", $offenders));
    }

    public function test_label_helper_vocabulary_is_translated(): void
    {
        $missing = [];

        foreach (glob(dirname(__DIR__, 2).'/app/Enums/Enums/*.php') ?: [] as $file) {
            $class = 'App\\Enums\\Enums\\'.basename($file, '.php');

            if (basename($file, '.php') === 'AchievementKey' || ! is_subclass_of($class, BackedEnum::class)) {
                continue;
            }

            foreach ($class::cases() as $case) {
                $value = (string) $case->value;

                // Audit action identifiers and similar dotted technical ids are shown as data, not as labels.
                if (str_contains($value, '.') || ! preg_match('/^[a-z][a-z0-9_ ]*$/', $value)) {
                    continue;
                }

                $text = ucfirst(str_replace('_', ' ', $value));
                if (! array_key_exists($text, $this->catalogue) && ! array_key_exists(strtolower($text), $this->catalogue)) {
                    $missing[] = $class.'::'.$case->name.' => '.$text;
                }
            }
        }

        $this->assertSame([], $missing, "Enum labels without an Arabic entry:\n".implode("\n", $missing));
        $this->assertTrue(class_exists(Label::class));
    }

    public function test_php_group_files_exist_for_arabic(): void
    {
        foreach (['validation', 'auth', 'passwords', 'pagination'] as $group) {
            $this->assertFileExists(dirname(__DIR__, 2)."/lang/ar/{$group}.php");
            $en = require dirname(__DIR__, 2)."/lang/en/{$group}.php";
            $ar = require dirname(__DIR__, 2)."/lang/ar/{$group}.php";
            $this->assertSame([], array_diff(array_keys($en), array_keys($ar)), "lang/ar/{$group}.php lacks keys of lang/en/{$group}.php");
        }
    }

    public function test_every_audit_action_has_an_arabic_label(): void
    {
        $missing = [];

        foreach (AuditAction::cases() as $case) {
            $text = ucfirst(str_replace(['.', '_'], ' ', $case->value));

            if (! array_key_exists($text, $this->catalogue)) {
                $missing[] = $case->value.' => '.$text;
            }
        }

        $this->assertSame([], $missing, "Audit actions without an Arabic label (Label::action):\n".implode("\n", $missing));
    }
}
