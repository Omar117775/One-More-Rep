<?php

namespace Tests\Feature;

use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;
use PDOException;

class QueryExceptionLoggingTest extends FeatureTestCase
{
    public function test_the_log_record_has_class_and_sqlstate_but_no_connection_string_or_address(): void
    {
        $url = 'postgresql://user:S3cr3tP@ss@host-pooler.neon.tech/db';
        $pdo = new PDOException('x');
        $pdo->errorInfo = ['08006', 7, 'could not connect using '.$url.' for victim@example.com'];

        Log::spy();
        app(ExceptionHandler::class)->report(new QueryException('pgsql', 'select * from users where email = ?', ['victim@example.com', $url], $pdo));

        Log::shouldHaveReceived('error')->withArgs(function (string $message, array $context): bool {
            $dump = json_encode($context);

            return $message === 'Database query failed.'
                && $context['exception'] === QueryException::class
                && $context['sqlstate'] === '08006'
                && ! str_contains($dump, 'S3cr3tP')
                && ! str_contains($dump, 'victim@example.com')
                && ! str_contains($dump, 'neon.tech');
        })->once();
    }
}
