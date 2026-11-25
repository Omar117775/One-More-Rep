@extends('layouts.dashboard')

@section('title', __('Trainees Roster'))

@section('content')
    <x-card :title="__('All Assigned Trainees')">
        <x-slot:actions>
            <x-filter-bar :action="route('coach.trainees')" class="gap-sm">
                <input aria-label="{{ __('Search by name...') }}" class="field" type="text" name="search" value="{{ $search }}" placeholder="{{ __('Search by name...') }}">
                <button type="submit" class="btn-gold btn-compact">{{ __('Filter') }}</button>
            </x-filter-bar>
        
        </x-slot:actions>
        <x-table>
            <thead>
                <tr>
                    <th>{{ __('Trainee') }}</th>
                    <th>{{ __('Services') }}</th>
                    <th>{{ __('Current Active Program') }}</th>
                    <th>{{ __('Assigned Since') }}</th>
                    <th>{{ __('Status') }}</th>
                    <th>{{ __('Action') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($relationships as $rel)
                    <tr>
                        <td><strong>{{ $rel->trainee->name }}</strong></td>
                        <td>
                            @forelse($rel->services->pluck('service.value')->unique() as $svc)
                                <span class="badge badge-gold">{{ Label::of($svc) }}</span>
                            @empty
                                <span class="text-muted">{{ __('No active service') }}</span>
                            @endforelse
                        </td>
                        <td>
                            @php
                                $activeAssignment = $rel->trainee->workoutAssignments->firstWhere('status.value', 'active');
                            @endphp
                            @if($activeAssignment && $activeAssignment->program)
                                <span class="badge badge-gold">{{ $activeAssignment->program->name }}</span>
                            @else
                                <span class="text-muted">{{ __('None Assigned') }}</span>
                            @endif
                        </td>
                        <td>{{ $rel->started_at ? \Illuminate\Support\Carbon::parse($rel->started_at)->translatedFormat('M j, Y') : __('N/A') }}</td>
                        <td><span class="badge badge-active">{{ Label::lower($rel->status?->value) }}</span></td>
                        <td>
                            @if($rel->services->isNotEmpty())
                                <a href="{{ route('coach.trainees.show', $rel->trainee->id) }}" class="btn-outline btn-xs">{{ __('Review Profile') }}</a>
                            @endif
                        </td>
                    </tr>
                @empty
                    <x-table-empty :cols="6">{{ __('No trainees matched your filter.') }}</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
    </x-card>
@endsection
