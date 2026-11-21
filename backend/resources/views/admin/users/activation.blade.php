@extends('layouts.dashboard')

@section('title', 'User Activation')

@section('content')
    <x-form-errors />

    <x-card class="mb-lg">
        <div class="table-header">
            <div class="table-title">Activation: {{ $user->name }}</div>
            <a href="{{ route('admin.users.show', $user->id) }}" class="btn-outline btn-compact">Back to user</a>
        </div>
        <div class="p-lg flex flex-col gap-sm fs-body">
            <div>
                <span class="text-muted">State:</span>
                @if ($user->isActivated())
                    <span class="badge badge-active">Activated ({{ $user->activation_source?->value }})</span>
                    {{ $user->activated_at?->utc()->format('Y-m-d H:i') }} UTC
                @elseif ($requires)
                    <span class="badge badge-gold">Not activated</span>
                @else
                    <span class="badge badge-inactive">Exempt (not a trainee account)</span>
                @endif
            </div>
            @if ($requires)
                <form class="flex gap-sm flex-wrap" action="{{ route('admin.users.activate', $user->id) }}" method="POST">
                    @csrf
                    <input aria-label="Reason (audited)" class="field" type="text" name="reason" required minlength="3" maxlength="500" placeholder="Reason (audited)">
                    <button type="submit" class="btn-gold btn-compact">Activate without a code</button>
                    <a class="btn-outline btn-compact" href="{{ route('admin.activation-codes', ['user_id' => $user->id]) }}">Issue a code instead</a>
                </form>
            @endif
        </div>
    </x-card>

    <x-card title="Requests" class="mb-lg">
        <x-table>
            <thead><tr><th>Reference</th><th>Status</th><th>Requested (UTC)</th><th>Resolution</th></tr></thead>
            <tbody>
                @forelse ($requests as $row)
                    <tr>
                        <td class="mono">{{ $row->reference }}</td>
                        <td>{{ ucfirst($row->status->value) }}</td>
                        <td>{{ $row->created_at?->utc()->format('Y-m-d H:i') }}</td>
                        <td>{{ $row->resolution_note ?? ($row->fulfilled_code_id ? 'Code #'.$row->fulfilled_code_id : '') }}</td>
                    </tr>
                @empty
                    <x-table-empty :cols="4">No requests.</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
    </x-card>

    <x-card title="Codes">
        <x-table>
            <thead><tr><th>#</th><th>Prefix</th><th>Source</th><th>Items</th><th>Status</th><th>Expires (UTC)</th></tr></thead>
            <tbody>
                @forelse ($codes as $code)
                    <tr>
                        <td>{{ $code->id }}</td>
                        <td class="mono">OMR-{{ $code->prefix }}…</td>
                        <td>{{ $code->source?->value ?? 'payment' }}</td>
                        <td>{{ $code->items->map(fn ($i) => $i->plan_name.($i->service ? ' ('.$i->service->value.')' : ''))->implode(', ') ?: 'Payment code' }}</td>
                        <td>{{ ucfirst($code->status()) }}</td>
                        <td>{{ $code->expires_at->utc()->format('Y-m-d H:i') }}</td>
                    </tr>
                @empty
                    <x-table-empty :cols="6">No codes.</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
    </x-card>
@endsection
