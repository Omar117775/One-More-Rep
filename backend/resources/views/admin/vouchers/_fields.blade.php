@php
    $v = $voucher ?? null;
    $locked = $v !== null && $v->redeemed_count > 0;
    $percentValue = old('percent', $v ? rtrim(rtrim(number_format($v->percent_bp / 100, 2, '.', ''), '0'), '.') : '');
@endphp
<x-form.input name="percent" id="voucher-percent" :label="__('Discount percentage (15 to 100)')" :value="$percentValue" :old="false" inputmode="decimal" :placeholder="__('e.g. 20')" required :disabled="$locked" />
<x-form.select name="trainee_id" id="voucher-trainee" :label="__('Assigned trainee (optional, empty = any trainee)')" :placeholder="__('Any trainee')" :disabled="$locked">
    @foreach ($trainees as $trainee)
        <option value="{{ $trainee->id }}" @selected((string) old('trainee_id', $v?->trainee_id) === (string) $trainee->id)>{{ $trainee->name }} (<bdi>{{ $trainee->email }}</bdi>)</option>
    @endforeach
</x-form.select>
<x-form.select name="plan_id" id="voucher-plan" :label="__('Plan (optional, empty = any trainee plan)')" :placeholder="__('Any trainee plan')" :options="$plans->pluck('name', 'id')->all()" :selected="$v?->plan_id" :disabled="$locked" />
<x-form.input name="max_redemptions" id="voucher-max" type="number" :label="__('Maximum redemptions')" :value="$v?->max_redemptions ?? 1" min="1" max="100000" />
<div class="form-row">
    <x-form.input name="valid_from" id="voucher-from" type="datetime-local" :label="__('Valid from (UTC, optional)')" :value="$v?->valid_from?->utc()->format('Y-m-d\TH:i')" />
    <x-form.input name="valid_until" id="voucher-until" type="datetime-local" :label="__('Valid until (UTC, optional)')" :value="$v?->valid_until?->utc()->format('Y-m-d\TH:i')" />
</div>
@if ($locked)
    <p class="text-muted fs-secondary">{{ __('This voucher was already used or reserved: its value, assignee and plan are frozen.') }}</p>
@endif
