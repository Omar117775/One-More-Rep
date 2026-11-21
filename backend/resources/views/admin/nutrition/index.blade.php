@extends('layouts.dashboard')

@section('title', 'Nutrition Plans')

@section('content')
    <x-form-errors />

    <x-card title="Nutrition plans (read-only audit view)">
        <x-slot:actions>
            <x-filter-bar :action="route('admin.nutrition')" class="gap-compact">
                <select aria-label="Source" class="field" name="source">
                    <option value="">All sources</option>
                    <option value="coach" {{ ($filters['source'] ?? '') === 'coach' ? 'selected' : '' }}>Coach</option>
                    <option value="trainee" {{ ($filters['source'] ?? '') === 'trainee' ? 'selected' : '' }}>Trainee</option>
                </select>
                <input aria-label="Trainee id" class="field w-md" type="number" name="trainee_id" min="1" value="{{ $filters['trainee_id'] ?? '' }}" placeholder="Trainee id">
                <input aria-label="Coach id" class="field w-md" type="number" name="coach_id" min="1" value="{{ $filters['coach_id'] ?? '' }}" placeholder="Coach id">
                <select aria-label="Deleted" class="field" name="deleted">
                    <option value="">Live and deleted</option>
                    <option value="0" {{ ($filters['deleted'] ?? '') === '0' ? 'selected' : '' }}>Live only</option>
                    <option value="1" {{ ($filters['deleted'] ?? '') === '1' ? 'selected' : '' }}>Deleted only</option>
                </select>
                <button type="submit" class="btn-outline">Filter</button>
            </x-filter-bar>
        </x-slot:actions>
        <x-table>
            <thead>
                <tr><th>ID</th><th>Title</th><th>Source</th><th>Trainee</th><th>Coach</th><th>Status</th><th>kcal</th><th></th></tr>
            </thead>
            <tbody>
                @forelse ($plans as $plan)
                    <tr>
                        <td>#{{ $plan->id }}</td>
                        <td>{{ $plan->title }}</td>
                        <td><span class="badge badge-gold">{{ $plan->source->value }}</span></td>
                        <td>{{ $plan->trainee?->name ?? '#'.$plan->trainee_id }}</td>
                        <td>{{ $plan->coach?->name ?? ($plan->coach_id ? '#'.$plan->coach_id : '—') }}</td>
                        <td>
                            @if ($plan->trashed())
                                <span class="badge badge-inactive">Deleted</span>
                            @else
                                <span class="badge {{ $plan->is_active ? 'badge-active' : 'badge-inactive' }}">{{ $plan->is_active ? 'Active' : 'Inactive' }}</span>
                            @endif
                        </td>
                        <td>{{ $plan->computedTotals['kcal'] ?? 0 }}</td>
                        <td><a class="btn-outline btn-small" href="{{ route('admin.nutrition.show', $plan->id) }}">View</a></td>
                    </tr>
                @empty
                    <x-table-empty :cols="8">No nutrition plans match.</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
        <x-pager :paginator="$plans" />
    </x-card>
@endsection
