<?php

namespace Tests\Integration;

use Illuminate\Support\Facades\Config;
use PDO;
use PDOException;

/**
 * Real two-connection race on PostgreSQL for discount reservation (same approach and safety rules as
 * PlanCodeConcurrencyTest: own committed rows, removed in finally, only the guarded test database).
 *
 * DiscountService::lockEligible() takes `SELECT ... FOR UPDATE` on the discount row, checks that no submitted or
 * approved payment holds it, and the payment insert then reserves it (partial unique index
 * payments_discount_reserved_unique). Connection A reserves and keeps its transaction open; B must block on the row
 * lock; after A commits, B sees the reservation, and a forced insert also hits the unique index.
 */
class DiscountConcurrencyTest extends FlowTestCase
{
    private function connect(): PDO
    {
        $c = Config::get('database.connections.'.Config::get('database.default'));

        return new PDO(
            "pgsql:host={$c['host']};port={$c['port']};dbname={$c['database']}",
            $c['username'],
            $c['password'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );
    }

    private const LOCK = 'SELECT id FROM discounts WHERE id = :id AND consumed_at IS NULL AND revoked_at IS NULL FOR UPDATE';

    private const RESERVED = "SELECT count(*) FROM payments WHERE discount_id = :id AND status IN ('submitted', 'approved')";

    private const INSERT_PAYMENT = "INSERT INTO payments (user_id, account_type, plan_id, plan_name, duration_unit, duration_value, price_minor, discount_minor, final_minor, currency,
        discount_id, discount_type, discount_amount_minor, method, payer_identifier, transaction_reference, transaction_reference_normalized, reported_amount_minor, transaction_date, status, submitted_at, created_at, updated_at)
        VALUES (:u, 'trainee', :plan, 'P', 'months', 1, 65000, 1000, 64000, 'EGP', :d, 'fixed', 1000, 'vodafone_cash', '0100', :ref, :ref, 64000, '2026-11-01', 'submitted', now(), now(), now())";

    public function test_two_real_connections_cannot_both_reserve_the_same_discount(): void
    {
        $setup = $this->connect();
        $ids = ['users' => [], 'plan' => null, 'discount' => null, 'payments' => []];

        try {
            foreach (['a', 'b'] as $n) {
                $stmt = $setup->prepare("INSERT INTO users (name, email, password, is_active, created_at, updated_at) VALUES (:n, :e, 'x', true, now(), now()) RETURNING id");
                $stmt->execute(['n' => "dr {$n}", 'e' => "dr-{$n}-".bin2hex(random_bytes(4)).'@example.test']);
                $ids['users'][$n] = (int) $stmt->fetchColumn();
            }

            $owner = $ids['users']['a'];
            $ids['plan'] = (int) $setup->query("INSERT INTO subscription_plans (name, name_normalized, account_type, duration_unit, duration_value, price_minor, currency, is_active, created_by, created_at, updated_at) VALUES ('dr plan', 'dr plan '||floor(random()*1000000), 'trainee', 'months', 1, 65000, 'EGP', true, {$owner}, now(), now()) RETURNING id")->fetchColumn();
            $ids['discount'] = (int) $setup->query("INSERT INTO discounts (trainee_id, type, amount_minor, currency, created_by, created_at, updated_at) VALUES ({$owner}, 'fixed', 1000, 'EGP', {$owner}, now(), now()) RETURNING id")->fetchColumn();

            $a = $this->connect();
            $b = $this->connect();

            // A: lock the discount, verify it is free, reserve it (uncommitted).
            $a->beginTransaction();
            $lockA = $a->prepare(self::LOCK);
            $lockA->execute(['id' => $ids['discount']]);
            $this->assertNotFalse($lockA->fetchColumn(), 'A locks the discount');
            $resA = $a->prepare(self::RESERVED);
            $resA->execute(['id' => $ids['discount']]);
            $this->assertSame(0, (int) $resA->fetchColumn());
            $insA = $a->prepare(self::INSERT_PAYMENT);
            $insA->execute(['u' => $owner, 'plan' => $ids['plan'], 'd' => $ids['discount'], 'ref' => 'DRACE-A-'.bin2hex(random_bytes(3))]);

            // B cannot take the lock while A holds it.
            $b->beginTransaction();
            $b->exec("SET LOCAL lock_timeout = '400ms'");
            try {
                $lockB = $b->prepare(self::LOCK);
                $lockB->execute(['id' => $ids['discount']]);
                $this->fail('B must block on the discount row lock held by A.');
            } catch (PDOException $e) {
                $this->assertSame('55P03', $e->errorInfo[0] ?? null, 'lock_not_available');
            }
            $b->rollBack();

            $a->commit();

            // After A committed, B gets the lock but sees the reservation: it must not reserve again.
            $b->beginTransaction();
            $lockB = $b->prepare(self::LOCK);
            $lockB->execute(['id' => $ids['discount']]);
            $this->assertNotFalse($lockB->fetchColumn());
            $resB = $b->prepare(self::RESERVED);
            $resB->execute(['id' => $ids['discount']]);
            $this->assertSame(1, (int) $resB->fetchColumn(), 'B sees the discount as reserved');

            // Even a forced second reservation is stopped by the partial unique index.
            try {
                $b->prepare(self::INSERT_PAYMENT)->execute(['u' => $ids['users']['b'], 'plan' => $ids['plan'], 'd' => $ids['discount'], 'ref' => 'DRACE-B-'.bin2hex(random_bytes(3))]);
                $this->fail('A second reservation of the same discount must violate the unique index.');
            } catch (PDOException $e) {
                $this->assertSame('23505', $e->errorInfo[0] ?? null, 'unique_violation');
            }
            $b->rollBack();

            $this->assertSame(1, (int) $setup->query("SELECT count(*) FROM payments WHERE discount_id = {$ids['discount']}")->fetchColumn());
        } finally {
            if ($ids['discount']) {
                $setup->exec("DELETE FROM payments WHERE discount_id = {$ids['discount']}");
                $setup->exec("DELETE FROM discounts WHERE id = {$ids['discount']}");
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
