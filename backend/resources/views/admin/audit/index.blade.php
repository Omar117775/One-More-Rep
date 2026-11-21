@extends('layouts.dashboard')

@section('title', 'Audit Log')

@section('content')
    <x-form-errors />

    <x-card title="Audit events (read-only)">
        <x-slot:actions>
            <x-filter-bar :action="route('admin.audit')" class="gap-compact">
                <select aria-label="Action" class="field" name="action">
                    <option value="">All actions</option>
                    @foreach ($actions as $action)
                        <option value="{{ $action->value }}" {{ ($filters['action'] ?? '') === $action->value ? 'selected' : '' }}>{{ $action->value }}</option>
                    @endforeach
                </select>
                <input aria-label="Actor user id" class="field w-md" type="number" name="actor_id" min="1" value="{{ $filters['actor_id'] ?? '' }}" placeholder="Actor user id">
                <input aria-label="Entity type (e.g. User)" class="field" type="text" name="entity_type" maxlength="120" value="{{ $filters['entity_type'] ?? '' }}" placeholder="Entity type (e.g. User)">
                <input aria-label="From" class="field" type="date" name="from" value="{{ $filters['from'] ?? '' }}">
                <input aria-label="To" class="field" type="date" name="to" value="{{ $filters['to'] ?? '' }}">
                <button type="submit" class="btn-outline">Filter</button>
            </x-filter-bar>
        
        </x-slot:actions>
        <x-table>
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
                    <x-table-empty :cols="5">No audit events match.</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
        <x-pager :paginator="$logs" />
    </x-card>
@endsection
