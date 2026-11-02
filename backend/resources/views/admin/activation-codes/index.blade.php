@extends('layouts.dashboard')

@section('title', 'Activation Codes')

@section('content')
    @php
        $badge = ['active' => 'badge-active', 'redeemed' => 'badge-gold', 'revoked' => 'badge-inactive', 'expired' => 'badge-inactive'];
    @endphp

    @include('admin.partials.one-time-code')

    <x-form-errors />

    <x-card title="Activation codes">
        <x-slot:actions>
            <x-filter-bar :action="route('admin.activation-codes')" class="gap-compact">
                <select class="field" name="status">
                    <option value="">All</option>
                    @foreach (['active', 'redeemed', 'revoked', 'expired'] as $s)
                        <option value="{{ $s }}" {{ ($filters['status'] ?? '') === $s ? 'selected' : '' }}>{{ ucfirst($s) }}</option>
                    @endforeach
                </select>
                <button type="submit" class="btn-outline">Filter</button>
            </x-filter-bar>
        
        </x-slot:actions>
        <p class="px-lg pb-sm text-muted fs-secondary">
            Codes are issued when a trainee payment is approved and are shown once at that moment. Only the first characters (prefix) are kept here to identify a code.
        </p>
        <x-table>
            <thead>
                <tr><th>#</th><th>Prefix</th><th>Trainee</th><th>Plan</th><th>Expires (UTC)</th><th>Status</th><th>Action</th></tr>
            </thead>
            <tbody>
                @forelse ($codes as $code)
                    @php($status = $code->status())
                    <tr>
                        <td>{{ $code->id }}</td>
                        <td class="mono">OMR-{{ $code->prefix }}…</td>
                        <td>{{ $code->user?->name }}</td>
                        <td>{{ $code->plan?->name }}</td>
                        <td>{{ $code->expires_at->utc()->format('Y-m-d H:i') }}</td>
                        <td><span class="badge {{ $badge[$status] }}">{{ ucfirst($status) }}</span></td>
                        <td>
                            @if ($status !== 'redeemed' && $code->replaced_by_id === null)
                                <form class="flex gap-xs mb-xs" action="{{ route('admin.activation-codes.reissue', $code->id) }}" method="POST">
                                    @csrf
                                    <input class="field field-compact" type="text" name="reason" required minlength="3" maxlength="1000" placeholder="Reason">
                                    <button type="submit" class="btn-outline btn-xs">Reissue</button>
                                </form>
                            @endif
                            @if ($status === 'active')
                                <form class="flex gap-xs" action="{{ route('admin.activation-codes.revoke', $code->id) }}" method="POST">
                                    @csrf
                                    <input class="field field-compact" type="text" name="reason" required minlength="3" maxlength="1000" placeholder="Reason">
                                    <button type="submit" class="btn-outline btn-xs">Revoke</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <x-table-empty :cols="7">No activation codes yet.</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
        <x-pager :paginator="$codes" />
    </x-card>
@endsection
