@php
    $v = $voucher ?? null;
    $locked = $v !== null && $v->redeemed_count > 0;
    $percentValue = old('percent', $v ? rtrim(rtrim(number_format($v->percent_bp / 100, 2, '.', ''), '0'), '.') : '');
@endphp
<div class="flex flex-col gap-sm maxw-lg">
    <label class="fs-label" for="voucher-percent">Discount percentage (15 to 100)</label>
    <input id="voucher-percent" class="field" type="text" name="percent" value="{{ $percentValue }}" inputmode="decimal" placeholder="e.g. 20" required @disabled($locked)>
    <label class="fs-label" for="voucher-trainee">Assigned trainee (optional, empty = any trainee)</label>
    <select id="voucher-trainee" class="field" name="trainee_id" @disabled($locked)>
        <option value="">Any trainee</option>
        @foreach ($trainees as $trainee)
            <option value="{{ $trainee->id }}" {{ (string) old('trainee_id', $v?->trainee_id) === (string) $trainee->id ? 'selected' : '' }}>{{ $trainee->name }} ({{ $trainee->email }})</option>
        @endforeach
    </select>
    <label class="fs-label" for="voucher-plan">Plan (optional, empty = any trainee plan)</label>
    <select id="voucher-plan" class="field" name="plan_id" @disabled($locked)>
        <option value="">Any trainee plan</option>
        @foreach ($plans as $plan)
            <option value="{{ $plan->id }}" {{ (string) old('plan_id', $v?->plan_id) === (string) $plan->id ? 'selected' : '' }}>{{ $plan->name }}</option>
        @endforeach
    </select>
    <label class="fs-label" for="voucher-max">Maximum redemptions</label>
    <input id="voucher-max" class="field" type="number" name="max_redemptions" min="1" max="100000" value="{{ old('max_redemptions', $v?->max_redemptions ?? 1) }}">
    <label class="fs-label" for="voucher-from">Valid from (UTC, optional)</label>
    <input id="voucher-from" class="field" type="datetime-local" name="valid_from" value="{{ old('valid_from', $v?->valid_from?->utc()->format('Y-m-d\TH:i')) }}">
    <label class="fs-label" for="voucher-until">Valid until (UTC, optional)</label>
    <input id="voucher-until" class="field" type="datetime-local" name="valid_until" value="{{ old('valid_until', $v?->valid_until?->utc()->format('Y-m-d\TH:i')) }}">
    @if ($locked)
        <p class="text-muted fs-secondary">This voucher was already used or reserved: its value, assignee and plan are frozen.</p>
    @endif
</div>
