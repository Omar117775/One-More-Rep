@extends('layouts.dashboard')

@section('title', 'Discount vouchers')

@section('content')
    <x-form-errors />

    <x-card title="Discount vouchers">
        <x-slot:actions>
            <x-filter-bar :action="route('admin.vouchers')" class="gap-compact">
                <input aria-label="Code" class="field" type="text" name="code" value="{{ $filters['code'] ?? '' }}" maxlength="32" placeholder="Code">
                <select aria-label="Status" class="field" name="status">
                    <option value="">All</option>
                    @foreach (['active', 'inactive', 'expired', 'exhausted'] as $s)
                        <option value="{{ $s }}" {{ ($filters['status'] ?? '') === $s ? 'selected' : '' }}>{{ ucfirst($s) }}</option>
                    @endforeach
                </select>
                <button type="submit" class="btn-outline">Filter</button>
            </x-filter-bar>
            <a href="{{ route('admin.vouchers.create') }}" class="btn-gold btn-compact">New voucher</a>
        </x-slot:actions>
        <p class="text-muted fs-secondary p-lg">
            Vouchers apply to trainee purchases only (15% to 100% off). A 100% voucher activates the plan without a payment.
            Vouchers are separate from activation codes.
        </p>
        <x-table>
            <thead>
                <tr><th>Code</th><th>Discount</th><th>Trainee</th><th>Plan</th><th>Used</th><th>Window (UTC)</th><th>State</th><th></th></tr>
            </thead>
            <tbody>
                @forelse ($vouchers as $voucher)
                    <tr>
                        <td><code>{{ $voucher->code }}</code></td>
                        <td>{{ rtrim(rtrim(number_format($voucher->percent_bp / 100, 2, '.', ''), '0'), '.') }}%</td>
                        <td>{{ $voucher->trainee?->name ?? 'Any' }}</td>
                        <td>{{ $voucher->plan?->name ?? 'Any' }}</td>
                        <td>{{ $voucher->redeemed_count }} / {{ $voucher->max_redemptions }}</td>
                        <td>{{ $voucher->valid_from?->utc()->format('Y-m-d H:i') ?? '…' }} → {{ $voucher->valid_until?->utc()->format('Y-m-d H:i') ?? '…' }}</td>
                        <td>@include('admin.vouchers._state', ['voucher' => $voucher])</td>
                        <td><a class="btn-outline btn-xs" href="{{ route('admin.vouchers.show', $voucher->id) }}">Open</a></td>
                    </tr>
                @empty
                    <x-table-empty :cols="8">No vouchers yet.</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
        <x-pager :paginator="$vouchers" />
    </x-card>
@endsection
