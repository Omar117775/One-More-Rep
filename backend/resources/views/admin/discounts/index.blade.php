@extends('layouts.dashboard')

@section('title', 'Discounts')

@section('content')
    @php
        $fieldStyle = 'padding: 8px 14px; background: #0d0d0d; border: 1px solid rgba(255, 255, 255, 0.15); border-radius: 6px; color: var(--warm-white); font-size: 13px;';
    @endphp

    @if ($errors->any())
        <div class="alert alert-error">
            @foreach ($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    <div class="table-card" style="margin-bottom: 24px;">
        <div class="table-header"><div class="table-title">New discount for a trainee</div></div>
        <div style="padding: 24px;">
            <p style="color: var(--neutral-gray); font-size: 13px; margin-bottom: 16px;">
                Each discount is single-use and applies to one purchase. It cannot be combined with an activation code.
            </p>
            <form action="{{ route('admin.discounts.store') }}" method="POST" style="display: flex; gap: 10px; flex-wrap: wrap;">
                @csrf
                <select name="trainee_id" required style="{{ $fieldStyle }}">
                    <option value="">Select trainee</option>
                    @foreach ($trainees as $trainee)
                        <option value="{{ $trainee->id }}" {{ (string) old('trainee_id') === (string) $trainee->id ? 'selected' : '' }}>{{ $trainee->name }} ({{ $trainee->email }})</option>
                    @endforeach
                </select>
                <select name="type" required style="{{ $fieldStyle }}">
                    <option value="fixed" {{ old('type') === 'fixed' ? 'selected' : '' }}>Fixed amount (EGP)</option>
                    <option value="percent" {{ old('type') === 'percent' ? 'selected' : '' }}>Percentage</option>
                </select>
                <input type="text" name="amount" value="{{ old('amount') }}" inputmode="decimal" placeholder="Amount, e.g. 100.00" style="{{ $fieldStyle }}">
                <input type="number" name="percent_bp" value="{{ old('percent_bp') }}" min="1" max="10000" placeholder="Basis points (1500 = 15%)" style="{{ $fieldStyle }}">
                <select name="plan_id" style="{{ $fieldStyle }}">
                    <option value="">Any trainee plan</option>
                    @foreach ($plans as $plan)
                        <option value="{{ $plan->id }}" {{ (string) old('plan_id') === (string) $plan->id ? 'selected' : '' }}>{{ $plan->name }}</option>
                    @endforeach
                </select>
                <input type="datetime-local" name="valid_from" value="{{ old('valid_from') }}" title="Valid from (UTC)" style="{{ $fieldStyle }}">
                <input type="datetime-local" name="valid_until" value="{{ old('valid_until') }}" title="Valid until (UTC)" style="{{ $fieldStyle }}">
                <button type="submit" class="btn-gold" style="padding: 8px 14px;">Create</button>
            </form>
        </div>
    </div>

    <div class="table-card">
        <div class="table-header">
            <div class="table-title">Discounts</div>
            <form action="{{ route('admin.discounts') }}" method="GET" style="display: flex; gap: 8px;">
                <select name="status" style="{{ $fieldStyle }}">
                    <option value="">All</option>
                    @foreach (['available', 'consumed', 'revoked'] as $s)
                        <option value="{{ $s }}" {{ ($filters['status'] ?? '') === $s ? 'selected' : '' }}>{{ ucfirst($s) }}</option>
                    @endforeach
                </select>
                <button type="submit" class="btn-outline">Filter</button>
            </form>
        </div>
        <table>
            <thead>
                <tr><th>#</th><th>Trainee</th><th>Value</th><th>Plan</th><th>Window (UTC)</th><th>State</th><th>Action</th></tr>
            </thead>
            <tbody>
                @forelse ($discounts as $discount)
                    <tr>
                        <td>{{ $discount->id }}</td>
                        <td>{{ $discount->trainee?->name }}</td>
                        <td>
                            @if ($discount->type === \App\Enums\Enums\DiscountType::FIXED)
                                {{ \App\Support\Money::format($discount->amount_minor, $discount->currency) }}
                            @else
                                {{ rtrim(rtrim(number_format($discount->percent_bp / 100, 2, '.', ''), '0'), '.') }}%
                            @endif
                        </td>
                        <td>{{ $discount->plan?->name ?? 'Any' }}</td>
                        <td>{{ $discount->valid_from?->utc()->format('Y-m-d H:i') ?? '…' }} → {{ $discount->valid_until?->utc()->format('Y-m-d H:i') ?? '…' }}</td>
                        <td>
                            @if ($discount->revoked_at)
                                <span class="badge badge-inactive">Revoked</span>
                            @elseif ($discount->consumed_at)
                                <span class="badge badge-gold">Consumed</span>
                            @else
                                <span class="badge badge-active">Available</span>
                            @endif
                        </td>
                        <td>
                            @if (! $discount->revoked_at && ! $discount->consumed_at)
                                <form action="{{ route('admin.discounts.revoke', $discount->id) }}" method="POST" style="display: flex; gap: 6px;">
                                    @csrf
                                    <input type="text" name="reason" required minlength="3" maxlength="1000" placeholder="Reason" style="{{ $fieldStyle }} padding: 4px 8px;">
                                    <button type="submit" class="btn-outline" style="padding: 4px 10px; font-size: 11.5px;">Revoke</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" style="text-align: center; color: var(--neutral-gray); padding: 30px;">No discounts yet.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
        <div style="padding: 16px 24px;">
            {{ $discounts->links() }}
        </div>
    </div>
@endsection
