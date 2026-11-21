<?php

namespace App\Models;

use App\Enums\Enums\CoachService;
use App\Enums\Enums\PaymentMethod;
use App\Enums\Enums\PaymentStatus;
use App\Enums\Enums\SubscriptionAccountType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Payment extends Model
{
    /** Set explicitly by PaymentService; amounts are never mass-assigned from requests. */
    protected $guarded = ['*'];

    protected $hidden = ['evidence_path'];

    /** Not persisted: set by PaymentService::markReferenceConflicts() (S-M1). */
    public bool $referenceConflict = false;

    /** Not persisted: id of another APPROVED payment sharing this reference (late duplicate), if any. */
    public ?int $conflictsWithApprovedId = null;

    protected function casts(): array
    {
        return [
            'account_type' => SubscriptionAccountType::class,
            'status' => PaymentStatus::class,
            'service' => CoachService::class,
            'method' => PaymentMethod::class,
            'duration_value' => 'integer',
            'price_minor' => 'integer',
            'discount_amount_minor' => 'integer',
            'discount_percent_bp' => 'integer',
            'discount_minor' => 'integer',
            'final_minor' => 'integer',
            'reported_amount_minor' => 'integer',
            'evidence_size' => 'integer',
            'transaction_date' => 'date',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'paid_at' => 'datetime',
            'checkout_expires_at' => 'datetime',
            'voucher_percent_bp' => 'integer',
            'refunded_minor' => 'integer',
        ];
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(PaymentRefund::class)->orderBy('id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'plan_id');
    }

    public function relationship(): BelongsTo
    {
        return $this->belongsTo(CoachTraineeRelationship::class, 'relationship_id');
    }

    public function isServicePayment(): bool
    {
        return $this->relationship_id !== null;
    }

    /** Coach display name (profile display name, else account name) when the relationship and coach are loaded. */
    public function coachDisplayName(): ?string
    {
        $coach = $this->relationship?->coach;

        return $coach === null ? null : ($coach->coachProfile?->display_name ?: $coach->name);
    }

    public function discount(): BelongsTo
    {
        return $this->belongsTo(Discount::class);
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(DiscountVoucher::class, 'voucher_id');
    }

    public function isGateway(): bool
    {
        return $this->gateway !== null;
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function receipt(): HasOne
    {
        return $this->hasOne(Receipt::class);
    }

    public function hasEvidence(): bool
    {
        return $this->evidence_path !== null;
    }
}
