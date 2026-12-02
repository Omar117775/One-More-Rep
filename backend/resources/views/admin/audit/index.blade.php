@extends('layouts.dashboard')

@section('title', __('Audit Log'))

@section('content')
    <x-form-errors />

    <x-card :title="__('Audit events (read-only)')">
        <x-slot:actions>
            <x-filter-bar :action="route('admin.audit')" class="gap-compact">
                <select aria-label="{{ __('Action') }}" class="field" name="action">
                    <option value="">{{ __('All actions') }}</option>
                    @foreach ($actions as $action)
                        <option value="{{ $action->value }}" {{ ($filters['action'] ?? '') === $action->value ? 'selected' : '' }}>{{ \App\Support\Localization\Label::action($action) }}</option>
                    @endforeach
                </select>
                <input aria-label="{{ __('Actor user id') }}" class="field w-md" type="number" name="actor_id" min="1" value="{{ $filters['actor_id'] ?? '' }}" placeholder="{{ __('Actor user id') }}">
                <input aria-label="{{ __('Entity type (e.g. User)') }}" class="field" type="text" name="entity_type" maxlength="120" value="{{ $filters['entity_type'] ?? '' }}" placeholder="{{ __('Entity type (e.g. User)') }}">
                <input aria-label="{{ __('From') }}" class="field" type="date" name="from" value="{{ $filters['from'] ?? '' }}">
                <input aria-label="{{ __('To') }}" class="field" type="date" name="to" value="{{ $filters['to'] ?? '' }}">
                <button type="submit" class="btn-outline">{{ __('Filter') }}</button>
            </x-filter-bar>
        
        </x-slot:actions>
        <x-table>
            <thead>
                <tr><th>{{ __('When') }}</th><th>{{ __('Actor') }}</th><th>{{ __('Action') }}</th><th>{{ __('Entity') }}</th><th>{{ __('Details') }}</th></tr>
            </thead>
            <tbody>
                @forelse ($logs as $log)
                    <tr>
                        <td>{{ $log->created_at?->format('Y-m-d H:i:s') }}</td>
                        <td>{{ $log->actor?->name ?? ($log->actor_user_id ? '#'.$log->actor_user_id : __('System')) }}</td>
                        <td><span class="badge badge-gold">{{ \App\Support\Localization\Label::action($log->action) }}</span></td>
                        <td>{{ \App\Support\Localization\Label::entity((string) $log->entity_type) }} <bdi>#{{ $log->entity_id }}</bdi></td>
                        <td>@include('admin.partials.audit-metadata', ['metadata' => $log->metadata])</td>
                    </tr>
                @empty
                    <x-table-empty :cols="5">{{ __('No audit events match.') }}</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
        <x-pager :paginator="$logs" />
    </x-card>
@endsection
