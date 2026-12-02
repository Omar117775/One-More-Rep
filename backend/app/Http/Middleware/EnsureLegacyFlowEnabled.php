<?php

namespace App\Http\Middleware;

use App\Exceptions\ApiErrorRenderer;
use App\Exceptions\ApiException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Retired purchase flows (payment migration): manual payment submission and new activation-code issuance answer
 * 410 Gone ({code: manual_payments_retired | issuance_retired}) unless the matching flag in config/payments.php is on.
 * Reads of history, admin approve/reject of already submitted payments and redemption of existing codes are not
 * behind this middleware. On the web dashboards the request is sent back with an error message instead.
 */
class EnsureLegacyFlowEnabled
{
    private const FLOWS = [
        'manual_payments' => ['legacy_manual_payments', 'manual_payments_retired', 'Manual payments are retired. Online payment is not available.'],
        'code_issuance' => ['legacy_code_issuance', 'issuance_retired', 'Activation codes are no longer issued. Subscriptions are activated by an online payment or a voucher.'],
    ];

    public function handle(Request $request, Closure $next, string $flow): Response
    {
        [$flag, $code, $message] = self::FLOWS[$flow];

        if ((bool) config('payments.'.$flag, false)) {
            return $next($request);
        }

        if (ApiErrorRenderer::wants($request)) {
            throw new ApiException(410, $message, $code);
        }

        return back()->with('error', __($message));
    }
}
