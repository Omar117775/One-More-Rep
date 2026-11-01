@extends('layouts.dashboard')

@section('title', 'Audit Log')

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

    <div class="table-card">
        <div class="table-header">
            <div class="table-title">Audit events (read-only)</div>
            <form action="{{ route('admin.audit') }}" method="GET" style="display: flex; gap: 8px; flex-wrap: wrap;">
                <select name="action" style="{{ $fieldStyle }}">
                    <option value="">All actions</option>
                    @foreach ($actions as $action)
                        <option value="{{ $action->value }}" {{ ($filters['action'] ?? '') === $action->value ? 'selected' : '' }}>{{ $action->value }}</option>
                    @endforeach
                </select>
                <input type="number" name="actor_id" min="1" value="{{ $filters['actor_id'] ?? '' }}" placeholder="Actor user id" style="{{ $fieldStyle }} width: 130px;">
                <input type="text" name="entity_type" maxlength="120" value="{{ $filters['entity_type'] ?? '' }}" placeholder="Entity type (e.g. User)" style="{{ $fieldStyle }}">
                <input type="date" name="from" value="{{ $filters['from'] ?? '' }}" style="{{ $fieldStyle }}">
                <input type="date" name="to" value="{{ $filters['to'] ?? '' }}" style="{{ $fieldStyle }}">
                <button type="submit" class="btn-outline">Filter</button>
            </form>
        </div>
        <table>
            <thead>
                <tr><th>When</th><th>Actor</th><th>Action</th><th>Entity</th><th>Details</th></tr>
            </thead>
            <tbody>
                @forelse ($logs as $log)
                    <tr>
                        <td>{{ $log->created_at?->format('Y-m-d H:i:s') }}</td>
                        <td>{{ $log->actor?->name ?? ($log->actor_user_id ? '#'.$log->actor_user_id : 'System') }}</td>
                        <td><span class="badge badge-gold">{{ $log->action }}</span></td>
                        <td>{{ class_basename((string) $log->entity_type) }} #{{ $log->entity_id }}</td>
                        <td>@include('admin.partials.audit-metadata', ['metadata' => $log->metadata])</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" style="text-align: center; color: var(--neutral-gray); padding: 30px;">No audit events match.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
        <div style="padding: 16px 24px;">
            {{ $logs->links() }}
        </div>
    </div>
@endsection
