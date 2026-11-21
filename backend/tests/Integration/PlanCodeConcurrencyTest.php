<?php

namespace Tests\Integration;

use Illuminate\Support\Facades\Config;
use PDO;
use PDOException;

/**
 * Real two-connection race on PostgreSQL for the plan-code claim (docs/architecture/PLAN_CODES.md decision 6).
 *
 * RefreshDatabase wraps every test in an uncommitted transaction, so this test talks to the dedicated test database
 * through its OWN raw connections with COMMITTED rows and deletes exactly those rows afterwards (try/finally). Only the
 * guarded test database (see IntegrationTestCase) is ever touched.
 *
 * Connection A claims the code and keeps its transaction open. Connection B runs the same conditional UPDATE: it must
 * block on A's row lock (lock_timeout proves it waits instead of also winning). After A commits, B's UPDATE changes 0
 * rows, so exactly one claimant wins.
 */
class PlanCodeConcurrencyTest extends FlowTestCase
{
    private function connect(): PDO
    {
        $c = Config::get('database.connections.'.Config::get('database.default'));
        $pdo = new PDO(
            "pgsql:host={$c['host']};port={$c['port']};dbname={$c['database']}",
            $c['username'],
            $c['password'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );

        return $pdo;
    }

    private const CLAIM = "UPDATE activation_codes SET user_id = :u, redeemed_at = now(), code_encrypted = NULL
        WHERE id = :id AND source = 'batch' AND user_id IS NULL AND redeemed_at IS NULL AND revoked_at IS NULL
        AND (expires_at IS NULL OR expires_at > now())";

    public function test_two_real_connections_cannot_both_claim_the_same_code(): void
    {
        $setup = $this->connect();
        $ids = ['users' => [], 'plan' => null, 'batch' => null, 'code' => null];

        try {
            foreach (['a', 'b'] as $n) {
                $stmt = $setup->prepare("INSERT INTO users (name, email, password, is_active, created_at, updated_at) VALUES (:n, :e, 'x', true, now(), now()) RETURNING id");
                $stmt->execute(['n' => "race {$n}", 'e' => "race-{$n}-".bin2hex(random_bytes(4)).'@example.test']);
                $ids['users'][$n] = (int) $stmt->fetchColumn();
            }

            $admin = $ids['users']['a'];
            $ids['plan'] = (int) $setup->query("INSERT INTO subscription_plans (name, name_normalized, account_type, duration_unit, duration_value, price_minor, currency, is_active, created_by, created_at, updated_at) VALUES ('race plan', 'race plan '||floor(random()*1000000), 'trainee', 'days', 30, 100, 'EGP', true, {$admin}, now(), now()) RETURNING id")->fetchColumn();
            $ids['batch'] = (int) $setup->query("INSERT INTO activation_code_batches (plan_id, quantity, created_by, duration_unit, duration_value, includes_workout, includes_nutrition, price_minor, currency, created_at, updated_at) VALUES ({$ids['plan']}, 1, {$admin}, 'days', 30, true, true, 100, 'EGP', now(), now()) RETURNING id")->fetchColumn();
            $ids['code'] = (int) $setup->query("INSERT INTO activation_codes (source, plan_id, batch_id, issued_by, code_hash, prefix, created_at, updated_at) VALUES ('batch', {$ids['plan']}, {$ids['batch']}, {$admin}, '".bin2hex(random_bytes(32))."', 'RACE', now(), now()) RETURNING id")->fetchColumn();

            $a = $this->connect();
            $b = $this->connect();

            $a->beginTransaction();
            $claimA = $a->prepare(self::CLAIM);
            $claimA->execute(['u' => $ids['users']['a'], 'id' => $ids['code']]);
            $this->assertSame(1, $claimA->rowCount(), 'A wins the claim (uncommitted)');

            // B tries while A holds the row lock: it cannot proceed (it waits, here until lock_timeout fires).
            $b->beginTransaction();
            $b->exec("SET LOCAL lock_timeout = '400ms'");
            try {
                $claimB = $b->prepare(self::CLAIM);
                $claimB->execute(['u' => $ids['users']['b'], 'id' => $ids['code']]);
                $this->fail('B must block on the row lock held by A, not run concurrently.');
            } catch (PDOException $e) {
                $this->assertSame('55P03', $e->errorInfo[0] ?? null, 'lock_not_available');
            }
            $b->rollBack();

            $a->commit();

            // After A committed, B's retry matches no row: exactly one claimant won.
            $b->beginTransaction();
            $claimB = $b->prepare(self::CLAIM);
            $claimB->execute(['u' => $ids['users']['b'], 'id' => $ids['code']]);
            $this->assertSame(0, $claimB->rowCount());
            $b->commit();

            $row = $setup->query("SELECT user_id, code_encrypted FROM activation_codes WHERE id = {$ids['code']}")->fetch(PDO::FETCH_ASSOC);
            $this->assertSame($ids['users']['a'], (int) $row['user_id']);
            $this->assertNull($row['code_encrypted']);
        } finally {
            if ($ids['code']) {
                $setup->exec("DELETE FROM activation_codes WHERE id = {$ids['code']}");
            }
            if ($ids['batch']) {
                $setup->exec("DELETE FROM activation_code_batches WHERE id = {$ids['batch']}");
            }
            if ($ids['plan']) {
                $setup->exec("DELETE FROM subscription_plans WHERE id = {$ids['plan']}");
            }
            if ($ids['users'] !== []) {
                $setup->exec('DELETE FROM users WHERE id IN ('.implode(',', $ids['users']).')');
            }
        }
    }
}
