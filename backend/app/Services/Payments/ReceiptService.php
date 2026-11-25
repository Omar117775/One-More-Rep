<?php

namespace App\Services\Payments;

use App\Enums\Enums\AuditAction;
use App\Enums\Enums\PaymentMethod;
use App\Enums\Enums\ReceiptLineKind;
use App\Models\Payment;
use App\Models\Receipt;
use App\Models\ReceiptLine;
use App\Models\ReceiptVoid;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Receipt numbering, issue and void (PRODUCT_DECISIONS_R1 #11, #14, I-6).
 *
 * Numbers are OMR-YYYY-NNNNNN. The year is the approval instant in the business timezone. The
 * sequence comes from a per-year counter row that is locked inside the approval transaction, so
 * allocation is serialised and gapless; a void never touches the counter, so numbers are never reused.
 */
class ReceiptService
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function businessYear(?CarbonImmutable $at = null): int
    {
        return ($at ?? CarbonImmutable::now())
            ->setTimezone((string) config('app.business_timezone', 'Africa/Cairo'))
            ->year;
    }

    /** Allocate the next sequence for the year. Must run inside the approval transaction. */
    public function allocateSequence(int $year): int
    {
        DB::table('receipt_counters')->insertOrIgnore([
            'year' => $year,
            'last_sequence' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $last = (int) DB::table('receipt_counters')->where('year', $year)->lockForUpdate()->value('last_sequence');
        $next = $last + 1;

        DB::table('receipt_counters')->where('year', $year)->update(['last_sequence' => $next, 'updated_at' => now()]);

        return $next;
    }

    public static function formatNumber(int $year, int $sequence): string
    {
        return sprintf('OMR-%d-%06d', $year, $sequence);
    }

    /**
     * Issue the receipt for an approved (manual), paid (gateway) or fully discounted payment. Call inside the
     * approving transaction. $admin is the issuer: the approving super admin, or the payer for online payments
     * (receipts.issued_by is NOT NULL).
     */
    public function issue(User $admin, Payment $payment): Receipt
    {
        $now = CarbonImmutable::now();
        $year = $this->businessYear($now);
        $sequence = $this->allocateSequence($year);
        $customer = User::query()->findOrFail($payment->user_id);

        $receipt = new Receipt;
        $receipt->payment_id = $payment->id;
        $receipt->user_id = $payment->user_id;
        $receipt->year = $year;
        $receipt->sequence = $sequence;
        $receipt->number = self::formatNumber($year, $sequence);
        $receipt->issued_by = $admin->id;
        $receipt->issued_at = $now;
        $receipt->customer_name = $customer->name;
        $receipt->customer_email = $customer->email;
        $receipt->plan_name = $payment->plan_name;
        $receipt->duration_unit = $payment->duration_unit;
        $receipt->duration_value = $payment->duration_value;
        $online = $payment->isGateway() || $payment->method === PaymentMethod::FULLY_DISCOUNTED;
        // Legacy manual payments keep `method`; gateway and zero-value payments use the payment_method snapshot.
        $receipt->method = $online ? null : $payment->method?->value;
        $receipt->payment_method = $online ? $payment->method?->value : null;
        $receipt->gateway_reference = $payment->gateway_transaction_id;
        $receipt->paid_at = $online ? ($payment->paid_at ?? $now) : null;
        $receipt->currency = $payment->currency;
        $receipt->total_minor = $payment->final_minor;
        $receipt->save();

        $this->addLine($receipt, 1, ReceiptLineKind::PRICE, $this->priceDescription($payment), $payment->price_minor);

        if ($payment->discount_minor > 0) {
            $this->addLine($receipt, 2, ReceiptLineKind::DISCOUNT, $this->discountDescription($payment), -$payment->discount_minor);
        }

        $this->auditLogger->log($admin, AuditAction::RECEIPT_ISSUED->value, $receipt, [
            'receipt_id' => $receipt->id,
            'payment_id' => $payment->id,
            'number' => $receipt->number,
            'total_minor' => $receipt->total_minor,
        ]);

        return $receipt;
    }

    /** Voucher payments name the code and percentage on the (negative) discount line. */
    private function discountDescription(Payment $payment): string
    {
        if ($payment->voucher_code === null) {
            return 'Discount';
        }

        $percent = rtrim(rtrim(number_format((int) $payment->voucher_percent_bp / 100, 2, '.', ''), '0'), '.');

        return "Voucher {$payment->voucher_code} ({$percent}%)";
    }

    /** Service purchases snapshot service, coach and period: "Workout coaching — <coach> — 1 months". */
    private function priceDescription(Payment $payment): string
    {
        $period = "{$payment->duration_value} {$payment->duration_unit}";

        if (! $payment->isServicePayment()) {
            return "{$payment->plan_name} ({$period})";
        }

        // Display names are user-controlled text frozen into an immutable record: strip control characters
        // and newlines, collapse whitespace and cap the length (the line description column is 255).
        $coach = preg_replace('/[\p{Cc}\p{Cf}]+/u', ' ', $payment->coachDisplayName() ?? '') ?? '';
        $coach = trim((string) preg_replace('/\s+/u', ' ', $coach));
        $coach = $coach === '' ? 'Coach' : mb_substr($coach, 0, 80);

        return ucfirst($payment->service->value)." coaching — {$coach} — {$period}";
    }

    private function addLine(Receipt $receipt, int $position, ReceiptLineKind $kind, string $description, int $amountMinor): void
    {
        $line = new ReceiptLine;
        $line->receipt_id = $receipt->id;
        $line->position = $position;
        $line->kind = $kind;
        $line->description = $description;
        $line->amount_minor = $amountMinor;
        $line->save();
    }

    /**
     * Void a receipt with a mandatory reason. Inserts a receipt_voids row only: the receipt, the
     * payment, the subscription and any activation code are left untouched (I-4).
     */
    public function void(User $admin, Receipt $receipt, string $reason): ReceiptVoid
    {
        try {
            return DB::transaction(function () use ($admin, $receipt, $reason): ReceiptVoid {
                // Serialise concurrent voids on the (immutable) receipt row.
                Receipt::query()->lockForUpdate()->findOrFail($receipt->id);

                if (ReceiptVoid::query()->where('receipt_id', $receipt->id)->exists()) {
                    throw new ConflictHttpException(__('This receipt is already voided.'));
                }

                $void = new ReceiptVoid;
                $void->receipt_id = $receipt->id;
                $void->voided_by = $admin->id;
                $void->reason = $reason;
                $void->voided_at = now();
                $void->save();

                $this->auditLogger->log($admin, AuditAction::RECEIPT_VOIDED->value, $receipt, [
                    'receipt_id' => $receipt->id,
                    'payment_id' => $receipt->payment_id,
                    'void_reason' => $reason,
                ]);

                return $void;
            });
        } catch (UniqueConstraintViolationException) {
            throw new ConflictHttpException(__('This receipt is already voided.'));
        }
    }

    /** @param array{user_id?: int, voided?: bool, year?: int} $filters */
    public function query(array $filters = []): Builder
    {
        return Receipt::query()
            ->with(['void', 'payment.relationship.coach.coachProfile'])
            ->when(isset($filters['user_id']), fn (Builder $q) => $q->where('user_id', $filters['user_id']))
            ->when(isset($filters['year']), fn (Builder $q) => $q->where('year', $filters['year']))
            ->when(($filters['voided'] ?? null) === true, fn (Builder $q) => $q->whereHas('void'))
            ->when(($filters['voided'] ?? null) === false, fn (Builder $q) => $q->whereDoesntHave('void'))
            ->orderByDesc('year')
            ->orderByDesc('sequence');
    }
}
