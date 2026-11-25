<?php

/*
 * One More Rep — local staging preflight. Boots Laravel with APP_ENV=staging (backend/.env.staging) and prints
 * ONLY pass/fail facts: never a password, key, token or full connection string. Exit code 1 if a required check fails.
 *
 *   cd backend; $env:APP_ENV='staging'; php ..\deploy\local-staging\preflight.php [--db]
 *
 * --db additionally opens a READ-ONLY connection to the configured database (SELECT only).
 */

if (getenv('APP_ENV') !== 'staging') {
    fwrite(STDERR, "Refusing: run with APP_ENV=staging so backend/.env.staging is loaded (not .env).\n");
    exit(1);
}

$backend = getcwd();
if (! is_file($backend.'/artisan')) {
    fwrite(STDERR, "Run from the backend directory.\n");
    exit(1);
}
if (! is_file($backend.'/.env.staging')) {
    fwrite(STDERR, "backend/.env.staging not found (copy deploy/local-staging/env.staging.example and fill it).\n");
    exit(1);
}
if (is_file($backend.'/bootstrap/cache/config.php')) {
    fwrite(STDERR, "Refusing: bootstrap/cache/config.php exists (a cached config would override .env.staging).\n");
    exit(1);
}

require $backend.'/vendor/autoload.php';
$app = require $backend.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$conn = (string) config('database.default');
// Resolve DB_URL exactly as Laravel's DatabaseManager does at connect time (pure parsing, no connection).
$db = (new Illuminate\Support\ConfigurationUrlParser)->parseConfiguration((array) config("database.connections.$conn"));
$host = strtolower((string) ($db['host'] ?? ''));
$maskedHost = preg_replace('/^(ep-)[a-z0-9-]+/', '$1****', $host);
$mailHost = strtolower((string) config('mail.mailers.smtp.host'));
$paymobKeys = array_filter(['secret_key', 'public_key', 'hmac_secret'], fn ($k) => trim((string) config("paymob.$k")) !== '');

$checks = [
    ['Environment file in use is .env.staging', basename($app->environmentFilePath()) === '.env.staging'],
    ['APP_ENV is staging', app()->environment('staging')],
    ['APP_DEBUG is false', config('app.debug') === false],
    ['APP_KEY is set', (string) config('app.key') !== ''],
    ['APP_KEY has a valid format for '.config('app.cipher').' (value not shown)', (function (): bool {
        $key = (string) config('app.key');
        $raw = str_starts_with($key, 'base64:') ? base64_decode(substr($key, 7), true) : $key;

        return is_string($raw) && Illuminate\Encryption\Encrypter::supported($raw, (string) config('app.cipher'));
    })()],
    ['DB driver is pgsql', ($db['driver'] ?? '') === 'pgsql'],
    ["DB host is a Neon host ($maskedHost)", str_ends_with($host, '.neon.tech')],
    ['DB host is not the pooler (direct connection)', ! str_contains($host, '-pooler')],
    ['DB sslmode is require (or stricter)', in_array(($db['sslmode'] ?? ''), ['require', 'verify-ca', 'verify-full'], true)],
    ['DB name is not a local/dev name ('.($db['database'] ?? '?').')', ! in_array(($db['database'] ?? ''), ['one_more_rep', 'one_more_rep_test'], true)],
    ['Mail goes to the Mailtrap sandbox', str_contains($mailHost, 'mailtrap') && config('mail.default') === 'smtp'],
    ['Paymob keys are empty (no payments on staging)', $paymobKeys === []],
    ['AI provider is disabled', trim((string) config('ai.provider')) === ''],
    ['Trusted proxy is only local cloudflared (127.0.0.1)', trim((string) config('security.trusted_proxies')) === '127.0.0.1'],
    ['Session cookie secure', config('session.secure') === true],
    ['Cache store is database', config('cache.default') === 'database'],
    ['CORS allows no wildcard', ! in_array('*', (array) config('cors.allowed_origins', []), true)],
];

if (in_array('--db', $argv, true)) {
    try {
        $pdo = Illuminate\Support\Facades\DB::connection();
        $row = $pdo->selectOne('select current_database() as db, current_setting(\'server_version\') as v, (select count(*) from information_schema.tables where table_schema = \'public\') as t');
        $ssl = $pdo->selectOne("select coalesce((select ssl::text from pg_stat_ssl where pid = pg_backend_pid()), 'unknown') as ssl");
        $migrated = Illuminate\Support\Facades\Schema::hasTable('migrations')
            ? (int) $pdo->table('migrations')->count() : 0;
        $checks[] = ["DB connection OK (database {$row->db}, PostgreSQL {$row->v})", true];
        // Informational only: on Neon, pg_stat_ssl describes the internal proxy->compute hop, not this client's link.
        // The gate is the client-side sslmode=require check above (libpq refuses a non-TLS connection).
        $checks[] = ["DB server-side pg_stat_ssl reports ssl={$ssl->ssl} (informational; Neon proxy terminates TLS)", true];
        $checks[] = ['DB migrations table '.($migrated > 0 ? 'present' : 'absent'), true];
        $checks[] = ["Public tables: {$row->t}; migrations applied: $migrated", true];
    } catch (Throwable $e) {
        $checks[] = ['DB connection OK ('.get_class($e).')', false];
    }
}

$failed = 0;
foreach ($checks as [$label, $ok]) {
    echo ($ok ? 'PASS ' : 'FAIL ').$label.PHP_EOL;
    $failed += $ok ? 0 : 1;
}
echo $failed === 0 ? "Result: all checks passed.\n" : "Result: $failed check(s) failed.\n";
exit($failed === 0 ? 0 : 1);
