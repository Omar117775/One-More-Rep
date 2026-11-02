<?php

namespace Tests\Concerns;

use App\Enums\Enums\DiscountType;
use App\Models\Discount;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Laravel\Sanctum\Sanctum;

/** Helpers for the M5 payment, receipt and activation-code tests. Requires CreatesUsers. */
trait CreatesPayments
{
    private int $referenceCounter = 0;

    protected function businessToday(): string
    {
        return now(config('app.business_timezone'))->toDateString();
    }

    protected function paymentPayload(SubscriptionPlan $plan, array $overrides = []): array
    {
        $this->referenceCounter++;

        return array_merge([
            'plan_id' => $plan->id,
            'method' => 'vodafone_cash',
            'payer_identifier' => '01012345678',
            'transaction_reference' => 'VF-TX-'.str_pad((string) $this->referenceCounter, 6, '0', STR_PAD_LEFT),
            'amount' => number_format($plan->price_minor / 100, 2, '.', ''),
            'transaction_date' => $this->businessToday(),
        ], $overrides);
    }

    protected function submitPayment(User $user, SubscriptionPlan $plan, array $overrides = [])
    {
        Sanctum::actingAs($user);

        return $this->postJson('/api/v1/payments', $this->paymentPayload($plan, $overrides));
    }

    protected function createDiscount(User $admin, User $trainee, array $overrides = []): Discount
    {
        $discount = new Discount;
        $discount->trainee_id = $trainee->id;
        $discount->type = $overrides['type'] ?? DiscountType::FIXED;
        if ($discount->type === DiscountType::FIXED) {
            $discount->amount_minor = $overrides['amount_minor'] ?? 10000;
            $discount->currency = 'EGP';
        } else {
            $discount->percent_bp = $overrides['percent_bp'] ?? 1500;
        }
        $discount->plan_id = $overrides['plan_id'] ?? null;
        $discount->valid_from = $overrides['valid_from'] ?? null;
        $discount->valid_until = $overrides['valid_until'] ?? null;
        $discount->created_by = $admin->id;
        $discount->save();

        return $discount;
    }

    /** Submit as $user, then approve as $admin with the exact amount due. Returns the approve response. */
    protected function submitAndApprove(User $admin, User $user, SubscriptionPlan $plan, array $overrides = [])
    {
        $response = $this->submitPayment($user, $plan, $overrides)->assertCreated();
        $payment = $response->json('data');

        Sanctum::actingAs($admin);

        return $this->postJson("/api/v1/admin/payments/{$payment['id']}/approve", [
            'amount' => $payment['final_minor'] > 0 ? number_format($payment['final_minor'] / 100, 2, '.', '') : null,
        ]);
    }

    /**
     * A real on-disk upload so the validator sniffs content (Laravel's fake files report a MIME type
     * derived from the file name, which would defeat the point of these tests).
     */
    protected function realUpload(string $content, string $name): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'omr');
        file_put_contents($path, $content);

        return new UploadedFile($path, $name, null, null, true);
    }

    protected function pngFile(string $name = 'proof.png'): UploadedFile
    {
        return $this->realUpload(base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='), $name);
    }

    protected function pdfFile(string $name = 'proof.pdf'): UploadedFile
    {
        return $this->realUpload("%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n", $name);
    }
}
