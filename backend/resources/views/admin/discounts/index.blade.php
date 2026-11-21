@extends('layouts.dashboard')

@section('title', 'Discounts')

@section('content')
    <x-form-errors />

    <x-card title="New discount for a trainee" class="mb-lg">
        <div class="p-lg">
            <p class="text-muted fs-secondary mb-md">
                Each discount is single-use and applies to one purchase. It cannot be combined with an activation code.
            </p>
            <form class="flex gap-sm flex-wrap" action="{{ route('admin.discounts.store') }}" method="POST">
                @csrf
                <select aria-label="Trainee" class="field" name="trainee_id" required>
                    <option value="">Select trainee</option>
                    @foreach ($trainees as $trainee)
                        <option value="{{ $trainee->id }}" {{ (string) old('trainee_id') === (string) $trainee->id ? 'selected' : '' }}>{{ $trainee->name }} ({{ $trainee->email }})</option>
                    @endforeach
                </select>
                <select aria-label="Type" class="field" name="type" required>
                    <option value="fixed" {{ old('type') === 'fixed' ? 'selected' : '' }}>Fixed amount (EGP)</option>
                    <option value="percent" {{ old('type') === 'percent' ? 'selected' : '' }}>Percentage</option>
                </select>
                <input aria-label="Amount, e.g. 100.00" class="field" type="text" name="amount" value="{{ old('amount') }}" inputmode="decimal" placeholder="Amount, e.g. 100.00">
                <input aria-label="Basis points (1500 = 15%)" class="field" type="number" name="percent_bp" value="{{ old('percent_bp') }}" min="1" max="10000" placeholder="Basis points (1500 = 15%)">
                <select aria-label="Plan" class="field" name="plan_id">
                    <option value="">Any trainee plan</option>
                    @foreach ($plans as $plan)
                        <option value="{{ $plan->id }}" {{ (string) old('plan_id') === (string) $plan->id ? 'selected' : '' }}>{{ $plan->name }}</option>
                    @endforeach
                </select>
                <input aria-label="Valid from" class="field" type="datetime-local" name="valid_from" value="{{ old('valid_from') }}" title="Valid from (UTC)">
                <input aria-label="Valid until" class="field" type="datetime-local" name="valid_until" value="{{ old('valid_until') }}" title="Valid until (UTC)">
                <button type="submit" class="btn-gold btn-compact">Create</button>
            </form>
        </div>
    </x-card>

    <x-card title="Discounts">
        <x-slot:actions>
            <x-filter-bar :action="route('admin.discounts')" class="gap-compact">
                <select aria-label="Status" class="field" name="status">
                    <option value="">All</option>
                    @foreach (['available', 'consumed', 'revoked'] as $s)
                        <option value="{{ $s }}" {{ ($filters['status'] ?? '') === $s ? 'selected' : '' }}>{{ ucfirst($s) }}</option>
                    @endforeach
                </select>
                <button type="submit" class="btn-outline">Filter</button>
            </x-filter-bar>
        
        </x-slot:actions>
        <x-table>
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
                                <form class="flex gap-xs" action="{{ route('admin.discounts.revoke', $discount->id) }}" method="POST">
                                    @csrf
                                    <input aria-label="Reason" class="field field-compact" type="text" name="reason" required minlength="3" maxlength="1000" placeholder="Reason">
                                    <button type="submit" class="btn-outline btn-xs">Revoke</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <x-table-empty :cols="7">No discounts yet.</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
        <x-pager :paginator="$discounts" />
    </x-card>
@endsection
