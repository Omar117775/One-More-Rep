<?php

namespace App\Support\Logging;

use Illuminate\Database\QueryException;
use Illuminate\Support\Str;

/**
 * Safe log context for a QueryException. The full message embeds the SQL, its bindings and the connection string
 * (payer data, e-mail addresses, hosts, sometimes credentials), so only a sanitised driver message is kept.
 */
class QueryExceptionContext
{
    private const MAX_LENGTH = 300;

    /** @return array{exception: string, sqlstate: ?string, connection: ?string, message: string} */
    public static function from(QueryException $e): array
    {
        $sqlstate = $e->errorInfo[0] ?? $e->getPrevious()?->getCode();

        return [
            'exception' => $e::class,
            'sqlstate' => $sqlstate === null || $sqlstate === '' ? null : (string) $sqlstate,
            'connection' => $e->getConnectionName(),
            'message' => self::sanitize((string) ($e->errorInfo[2] ?? $e->getPrevious()?->getMessage() ?? $e->getMessage())),
        ];
    }

    public static function sanitize(string $message): string
    {
        // First line only: LINE n:/HINT:/CONTEXT:/QUERY: continuation lines can echo statement text.
        $message = preg_replace('/\R.*$/s', '', $message) ?? '';
        // Everything from the SQL / connection suffix on (it holds the statement and the bindings).
        $message = preg_replace('/\s*\((?:Connection|Host|Database)\s*:.*$/si', '', $message) ?? '';
        $message = preg_replace('/\s*SQL\s*:.*$/si', '', $message) ?? '';
        // DETAIL lines carry values ("Key (email)=(x) already exists").
        $message = preg_replace('/\s*DETAIL\s*:.*$/si', '', $message) ?? '';
        $message = preg_replace('/Key\s*\([^)]*\)\s*=\s*\(.*?\)/si', 'Key [redacted]', $message) ?? '';

        $patterns = [
            '~\b[a-z][a-z0-9+.\-]*://\S+~i' => '[url]',                                   // postgresql://user:pass@host/db
            '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i' => '[email]',
            '/\b(?:password|passwd|pwd|secret|token|sslpassword)\s*[=:]\s*\S+/i' => '[credential]',
            "~'(?:[^'\\\\]|\\\\.|'')*'~s" => '[value]', // single-quoted literals
            '~"(?:[^"\\\\]|\\\\.)*"~s' => '[value]', // double-quoted literals
            "~'[^']*$~" => '[value]', // unclosed single-quote tail
            '~"[^"]*$~' => '[value]', // unclosed double-quote tail
            '/\b\d{1,3}(?:\.\d{1,3}){3}\b/' => '[host]',                                   // IPv4
            '/\b[a-z0-9\-]+(?:\.[a-z0-9\-]+){2,}\b/i' => '[host]',                         // a.b.c...
            '/\b[a-z0-9\-]+\.(?:tech|com|net|org|io|cloud|internal|local|app|dev)\b/i' => '[host]',
        ];

        foreach ($patterns as $pattern => $replacement) {
            $message = preg_replace($pattern, $replacement, $message) ?? '';
        }

        return Str::limit(trim($message), self::MAX_LENGTH, '...');
    }
}
