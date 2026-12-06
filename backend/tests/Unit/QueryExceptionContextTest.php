<?php

namespace Tests\Unit;

use App\Support\Logging\QueryExceptionContext;
use Illuminate\Database\QueryException;
use PDOException;
use PHPUnit\Framework\TestCase;

class QueryExceptionContextTest extends TestCase
{
    public function test_secrets_addresses_and_hosts_never_reach_the_log_context(): void
    {
        $url = 'postgresql://user:S3cr3tP@ss@host-pooler.neon.tech/db';
        $pdo = new PDOException('SQLSTATE[08006]: connection failed');
        $pdo->errorInfo = ['08006', 7, 'connection to server at "ep-cool-1.eu-central-1.aws.neon.tech" (10.1.2.3) failed: password=S3cr3tP@ss url '.$url.' user victim@example.com DETAIL: Key (email)=(victim@example.com) already exists.'];
        $e = new QueryException('pgsql', "insert into users (email) values ('victim@example.com')", ['victim@example.com', $url], $pdo);

        $context = QueryExceptionContext::from($e);
        $dump = json_encode($context);

        foreach (['S3cr3tP', 'victim@example.com', 'neon.tech', 'host-pooler', 'insert into', '10.1.2.3'] as $leak) {
            $this->assertStringNotContainsString($leak, $dump);
        }
        $this->assertSame(QueryException::class, $context['exception']);
        $this->assertSame('08006', $context['sqlstate']);
        $this->assertSame('pgsql', $context['connection']);
        $this->assertLessThanOrEqual(303, strlen($context['message']));
    }

    public function test_continuation_lines_and_unclosed_quote_tails_are_dropped(): void
    {
        $message = QueryExceptionContext::sanitize("ERROR: syntax error at or near \"x\"\nLINE 1: select * from users where email = 'victim@ex\nHINT: try something\nCONTEXT: SQL statement secretvalue");

        $this->assertSame('ERROR: syntax error at or near [value]', $message);

        $tail = QueryExceptionContext::sanitize("ERROR: bad input near 'unterminated secret tail");
        $this->assertStringNotContainsString('secret', $tail);
        $this->assertStringContainsString('[value]', $tail);
    }

    public function test_the_connection_and_sql_suffix_is_stripped_from_a_plain_message(): void
    {
        $pdo = new PDOException('SQLSTATE[23505]: duplicate key value violates unique constraint "u_idx" (Connection: pgsql, SQL: select 1)');
        $e = new QueryException('pgsql', 'select * from t where a = ?', ['x'], $pdo);

        $message = QueryExceptionContext::from($e)['message'];

        $this->assertStringNotContainsString('select', $message);
        $this->assertStringNotContainsString('u_idx', $message);
        $this->assertStringContainsString('duplicate key', $message);
    }
}
