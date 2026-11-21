<?php

namespace App\Console\Commands;

use App\Enums\Enums\PaymentStatus;
use App\Models\Payment;
use App\Models\PaymentRefund;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Read-only payment reconciliation. Prints ids and counts only (no personal data) and exits non-zero when anything
 * needs an operator, so it can be wired into cron / monitoring.
 */
class ReconcilePaymentsCommand extends Command
{
    protected $signature = 'payments:reconcile {--days=30 : Look back this many days for late successes} {--grace=15 : Minutes before a stuck item is reported}';

    protected $description = 'Report unresolved gateway events, stuck pending payments, late successes and stuck refunds (exit 1 when any).';

    public function handle(): int
    {
        $grace = now()->subMinutes(max(1, (int) $this->option('grace')));
        $since = now()->subDays(max(1, (int) $this->option('days')));

        $unresolved = DB::table('payment_gateway_events')
            ->where(fn ($q) => $q->where('processing_status', 'failed')->orWhere(fn ($r) => $r->where('processing_status', 'retry')->where('received_at', '<', $grace)))
            ->orderBy('id')->limit(200)->get(['id', 'processing_status', 'attempts', 'event_type'])
            ->map(fn ($e) => "#{$e->id} {$e->event_type} {$e->processing_status} attempts={$e->attempts}")->all();

        $expired = Payment::query()
            ->where('status', PaymentStatus::PENDING->value)
            ->where('checkout_expires_at', '<', $grace)
            ->orderBy('id')->limit(200)->pluck('id')->map(fn ($id) => "payment #{$id}")->all();

        $late = DB::table('payment_gateway_events as e')
            ->join('payments as p', 'p.id', '=', 'e.payment_id')
            ->where('e.event_type', 'TRANSACTION:success')
            ->where('e.hmac_valid', true)
            ->where('e.received_at', '>=', $since)
            ->where(fn ($q) => $q->where('p.status', '!=', PaymentStatus::PAID->value)->orWhereColumn('p.gateway_transaction_id', '!=', 'e.gateway_transaction_id'))
            ->orderBy('e.id')->limit(200)->get(['e.id as event_id', 'p.id as payment_id', 'p.status'])
            ->map(fn ($r) => "payment #{$r->payment_id} ({$r->status}) event #{$r->event_id}")->all();

        $refunds = PaymentRefund::query()
            ->where(fn ($q) => $q->where('status', PaymentRefund::PENDING)->orWhere('status', PaymentRefund::REQUESTED))
            ->where('updated_at', '<', $grace)
            ->orderBy('id')->limit(200)->get(['id', 'payment_id', 'status'])
            ->map(fn ($r) => "refund #{$r->id} of payment #{$r->payment_id} {$r->status}")->all();

        $over = DB::table('payment_refunds as r')
            ->join('payments as p', 'p.id', '=', 'r.payment_id')
            ->where('r.status', PaymentRefund::SUCCEEDED)
            ->groupBy('p.id', 'p.final_minor')
            ->havingRaw('SUM(r.amount_minor) > p.final_minor')
            ->orderBy('p.id')->limit(200)->get(['p.id', 'p.final_minor'])
            ->map(fn ($r) => "payment #{$r->id} refunded more than it was paid (final {$r->final_minor})")->all();

        $sections = [
            'Unresolved gateway events (failed, or retrying past the grace period)' => $unresolved,
            'Pending payments past their expiry (the expire command should have closed them)' => $expired,
            'Late or duplicate successful transactions on non-paid / other payments (money taken: refund manually)' => $late,
            'Refunds stuck without provider confirmation' => $refunds,
            'Payments refunded for more than their amount (provider-side over-refund: recover manually)' => $over,
        ];

        $issues = 0;

        foreach ($sections as $title => $items) {
            $this->line(sprintf('%s: %d', $title, count($items)));

            foreach ($items as $item) {
                $this->line('  - '.$item);
            }

            $issues += count($items);
        }

        $this->newLine();
        $this->line($issues === 0 ? 'Result: nothing to reconcile.' : "Result: {$issues} item(s) need attention.");

        return $issues === 0 ? self::SUCCESS : self::FAILURE;
    }
}
