@php
    $now = now();
    $expired = $voucher->valid_until !== null && $voucher->valid_until <= $now;
    $exhausted = $voucher->redeemed_count >= $voucher->max_redemptions;
@endphp
@if (! $voucher->is_active)
    <span class="badge badge-inactive">{{ __('Inactive') }}</span>
@elseif ($expired)
    <span class="badge badge-warning">{{ __('Expired') }}</span>
@elseif ($exhausted)
    <span class="badge badge-gold">{{ __('Exhausted') }}</span>
@elseif ($voucher->valid_from !== null && $voucher->valid_from > $now)
    <span class="badge badge-info">{{ __('Scheduled') }}</span>
@else
    <span class="badge badge-active">{{ __('Active') }}</span>
@endif
