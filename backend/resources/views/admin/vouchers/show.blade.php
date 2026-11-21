@extends('layouts.dashboard')

@section('title', 'Voucher '.$voucher->code)

@section('content')
    <x-form-errors />

    <x-card class="mb-lg">
        <div class="table-header">
            <div class="table-title">Voucher <code>{{ $voucher->code }}</code> @include('admin.vouchers._state', ['voucher' => $voucher])</div>
            <a href="{{ route('admin.vouchers') }}" class="btn-outline">Back to vouchers</a>
        </div>
        <x-table>
            <tbody>
                <tr><th>Discount</th><td>{{ rtrim(rtrim(number_format($voucher->percent_bp / 100, 2, '.', ''), '0'), '.') }}%</td></tr>
                <tr><th>Assigned trainee</th><td>{{ $voucher->trainee ? $voucher->trainee->name.' ('.$voucher->trainee->email.')' : 'Any trainee' }}</td></tr>
                <tr><th>Plan</th><td>{{ $voucher->plan?->name ?? 'Any trainee plan' }}</td></tr>
                <tr><th>Redemptions</th><td>{{ $voucher->redeemed_count }} of {{ $voucher->max_redemptions }} (reserved and redeemed)</td></tr>
                <tr><th>Created</th><td>{{ $voucher->created_at?->utc()->format('Y-m-d H:i') }} UTC by {{ $voucher->creator?->name ?? '—' }}</td></tr>
                <tr><th>Last changed by</th><td>{{ $voucher->updater?->name ?? '—' }}</td></tr>
                @if (! $voucher->is_active)
                    <tr><th>Deactivated</th><td>{{ $voucher->deactivated_at?->utc()->format('Y-m-d H:i') }} UTC by {{ $voucher->deactivator?->name ?? '—' }}: {{ $voucher->deactivation_reason }}</td></tr>
                @endif
            </tbody>
        </x-table>
    </x-card>

    <x-card title="Edit voucher" class="mb-lg">
        <div class="p-lg">
            <p class="text-muted fs-secondary mb-md">The code cannot change.</p>
            <form action="{{ route('admin.vouchers.update', $voucher->id) }}" method="POST" class="flex flex-col gap-sm">
                @csrf
                @method('PUT')
                @include('admin.vouchers._fields')
                <div><button type="submit" class="btn-gold">Save changes</button></div>
            </form>
        </div>
    </x-card>

    <x-card title="Availability" class="mb-lg">
        <div class="p-lg">
            @if ($voucher->is_active)
                <form class="flex gap-sm" action="{{ route('admin.vouchers.deactivate', $voucher->id) }}" method="POST">
                    @csrf
                    <input aria-label="Reason" class="field" type="text" name="reason" required minlength="3" maxlength="1000" placeholder="Reason for deactivating">
                    <button type="submit" class="btn-outline">Deactivate</button>
                </form>
            @else
                <form action="{{ route('admin.vouchers.activate', $voucher->id) }}" method="POST">
                    @csrf
                    <button type="submit" class="btn-gold">Activate</button>
                </form>
            @endif
        </div>
    </x-card>

    <x-card title="Redemptions" class="mb-lg">
        <x-table>
            <thead><tr><th>Trainee</th><th>Payment</th><th>Status</th><th>Redeemed</th><th>Released</th></tr></thead>
            <tbody>
                @forelse ($redemptions as $row)
                    <tr>
                        <td>{{ $row->user?->name }}</td>
                        <td>
                            @if ($row->payment_id)
                                <a href="{{ route('admin.payments.show', $row->payment_id) }}">#{{ $row->payment_id }}</a>
                                ({{ $row->payment?->status?->value }})
                            @else
                                —
                            @endif
                        </td>
                        <td>{{ ucfirst($row->status) }}</td>
                        <td>{{ $row->redeemed_at?->utc()->format('Y-m-d H:i') ?? '—' }}</td>
                        <td>{{ $row->released_at?->utc()->format('Y-m-d H:i') ?? '—' }}</td>
                    </tr>
                @empty
                    <x-table-empty :cols="5">No redemptions yet.</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
    </x-card>

    <x-card title="Audit trail">
        <x-table>
            <thead><tr><th>When (UTC)</th><th>Action</th><th>By</th></tr></thead>
            <tbody>
                @forelse ($audit as $entry)
                    <tr>
                        <td>{{ $entry->created_at?->utc()->format('Y-m-d H:i') }}</td>
                        <td>{{ $entry->action }}</td>
                        <td>{{ $entry->actor?->name ?? 'System' }}</td>
                    </tr>
                @empty
                    <x-table-empty :cols="3">No audit entries.</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
    </x-card>
@endsection
