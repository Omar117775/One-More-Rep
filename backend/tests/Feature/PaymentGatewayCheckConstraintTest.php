<?php

namespace Tests\Feature;

use App\Services\Payments\Contracts\PaymentGateway;
use App\Services\Payments\UnavailablePaymentGateway;
use Illuminate\Support\Facades\File;
use ReflectionClass;
use Tests\TestCase;

/**
 * The gateway CHECK constraints exist only on PostgreSQL, so the SQLite suite cannot see a gateway that the schema
 * rejects (this is how the mock gateway shipped while every mock checkout failed on PostgreSQL). This guard reads the
 * migrations instead: the latest migration that defines each gateway CHECK must list every gateway that writes payments.
 */
class PaymentGatewayCheckConstraintTest extends TestCase
{
    private const CONSTRAINTS = ['payments_gateway_check', 'payment_gateway_events_gateway_check', 'payment_refunds_gateway_check'];

    /** @return list<string> */
    private function gatewayNames(): array
    {
        $names = [];
        foreach (File::allFiles(app_path('Services/Payments')) as $file) {
            $class = 'App\\'.str_replace(['/', '.php'], ['\\', ''], str_replace('\\', '/', substr($file->getPathname(), strlen(app_path()) + 1)));
            if (! class_exists($class)) {
                continue;
            }
            $reflection = new ReflectionClass($class);
            // The "none" gateway never creates a payment; it only reports that online payment is unavailable.
            if ($reflection->isAbstract() || ! $reflection->implementsInterface(PaymentGateway::class) || $class === UnavailablePaymentGateway::class) {
                continue;
            }
            $names[] = app()->make($class)->name();
        }

        return $names;
    }

    public function test_every_payment_writing_gateway_is_allowed_by_the_latest_postgres_check(): void
    {
        $names = $this->gatewayNames();
        $this->assertContains('mock', $names);

        $migrations = collect(File::files(database_path('migrations')))->sortBy(fn ($f) => $f->getFilename())->values();
        foreach (self::CONSTRAINTS as $constraint) {
            $latest = $migrations->last(fn ($f) => str_contains($f->getContents(), $constraint));
            $this->assertNotNull($latest, "No migration defines {$constraint}.");
            // The allowed list itself: the "gateway IN (...)" expression nearest after the constraint name, never a comment.
            $this->assertSame(1, preg_match('/'.preg_quote($constraint, '/').'[^;]*?gateway IN \(([^)]*)\)/s', $latest->getContents(), $match), "{$constraint}: no gateway IN (...) list in {$latest->getFilename()}.");
            preg_match_all("/'([a-z_]+)'/", $match[1], $allowed);
            foreach ($names as $name) {
                $this->assertContains($name, $allowed[1], "{$constraint} (latest in {$latest->getFilename()}) does not allow gateway '{$name}'.");
            }
        }
    }
}
