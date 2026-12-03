@extends('layouts.dashboard')

@section('title', __('Voucher :code', ['code' => $voucher->code]))

@section('content')
    <x-form-errors />

    <x-card class="mb-lg">
        <div class="table-header">
            <div class="table-title">{{ __('Voucher') }} <code><bdi>{{ $voucher->code }}</bdi></code> @include('admin.vouchers._state', ['voucher' => $voucher])</div>
            <a href="{{ route('admin.vouchers') }}" class="btn-outline">{{ __('Back to vouchers') }}</a>
        </div>
        <x-table>
            <tbody>
                <tr><th>{{ __('Discount') }}</th><td>{{ rtrim(rtrim(number_format($voucher->percent_bp / 100, 2, '.', ''), '0'), '.') }}%</td></tr>
                <tr><th>{{ __('Assigned trainee') }}</th><td>{{ $voucher->trainee ? $voucher->trainee->name.' ('.$voucher->trainee->email.')' : __('Any trainee') }}</td></tr>
                <tr><th>{{ __('Plan') }}</th><td>{{ $voucher->plan?->name ?? __('Any trainee plan') }}</td></tr>
                <tr><th>{{ __('Redemptions') }}</th><td>{{ __(':redeemed_count of :max_redemptions (reserved and redeemed)', ['redeemed_count' => $voucher->redeemed_count, 'max_redemptions' => $voucher->max_redemptions]) }}</td></tr>
                <tr><th>{{ __('Created') }}</th><td>{{ __(':utc UTC by :name', ['utc' => $voucher->created_at?->utc()->format('Y-m-d H:i'), 'name' => $voucher->creator?->name ?? '—']) }}</td></tr>
                <tr><th>{{ __('Last changed by') }}</th><td>{{ $voucher->updater?->name ?? '—' }}</td></tr>
                @if (! $voucher->is_active)
                    <tr><th>{{ __('Deactivated') }}</th><td>{{ __(':utc UTC by :name: :deactivation_reason', ['utc' => $voucher->deactivated_at?->utc()->format('Y-m-d H:i'), 'name' => $voucher->deactivator?->name ?? '—', 'deactivation_reason' => $voucher->deactivation_reason]) }}</td></tr>
                @endif
            </tbody>
        </x-table>
    </x-card>

    <x-card :title="__('Edit voucher')" class="mb-lg">
        <div class="p-lg">
            <p class="text-muted fs-secondary mb-md">{{ __('The code cannot change.') }}</p>
            <form action="{{ route('admin.vouchers.update', $voucher->id) }}" method="POST" class="form-stack maxw-lg">
                @csrf
                @method('PUT')
                @include('admin.vouchers._fields')
                <div class="form-actions"><button type="submit" class="btn-gold">{{ __('Save changes') }}</button></div>
            </form>
        </div>
    </x-card>

    <x-card :title="__('Availability')" class="mb-lg">
        <div class="p-lg">
            @if ($voucher->is_active)
                {{-- E2E 2026-12-03: a blank reason was reported only in the top banner; the component puts it under the field. --}}
                <form action="{{ route('admin.vouchers.deactivate', $voucher->id) }}" method="POST">
                    @csrf
                    <x-form.input name="reason" id="voucher-deactivate-reason" :label="__('Reason for deactivating')" required minlength="3" maxlength="1000" />
                    <button type="submit" class="btn-outline">{{ __('Deactivate') }}</button>
                </form>
            @else
                <form action="{{ route('admin.vouchers.activate', $voucher->id) }}" method="POST">
                    @csrf
                    <button type="submit" class="btn-gold">{{ __('Activate') }}</button>
                </form>
            @endif
        </div>
    </x-card>

    <x-card :title="__('Redemptions')" class="mb-lg">
        <x-table>
            <thead><tr><th>{{ __('Trainee') }}</th><th>{{ __('Payment') }}</th><th>{{ __('Status') }}</th><th>{{ __('Redeemed') }}</th><th>{{ __('Released') }}</th></tr></thead>
            <tbody>
                @forelse ($redemptions as $row)
                    <tr>
                        <td>{{ $row->user?->name }}</td>
                        <td>
                            @if ($row->payment_id)
                                <a href="{{ route('admin.payments.show', $row->payment_id) }}">#{{ $row->payment_id }}</a>
                                ({{ Label::lower($row->payment?->status?->value) }})
                            @else
                                —
                            @endif
                        </td>
                        <td>{{ Label::of($row->status) }}</td>
                        <td>{{ $row->redeemed_at?->utc()->format('Y-m-d H:i') ?? '—' }}</td>
                        <td>{{ $row->released_at?->utc()->format('Y-m-d H:i') ?? '—' }}</td>
                    </tr>
                @empty
                    <x-table-empty :cols="5">{{ __('No redemptions yet.') }}</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
    </x-card>

    <x-card :title="__('Audit trail')">
        <x-table>
            <thead><tr><th>{{ __('When (UTC)') }}</th><th>{{ __('Action') }}</th><th>{{ __('By') }}</th></tr></thead>
            <tbody>
                @forelse ($audit as $entry)
                    <tr>
                        <td>{{ $entry->created_at?->utc()->format('Y-m-d H:i') }}</td>
                        <td>{{ $entry->action }}</td>
                        <td>{{ $entry->actor?->name ?? __('System') }}</td>
                    </tr>
                @empty
                    <x-table-empty :cols="3">{{ __('No audit entries.') }}</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
    </x-card>
@endsection
