@extends('layouts.dashboard')

@section('title', __('Workout Programs'))

@section('content')
    @include('coach.partials.errors')
    <x-card :title="__('Authored Workout Programs')">
        <x-slot:actions>
            @if($coachCanManage)
                <a href="{{ route('coach.programs.create') }}" class="btn-gold">{{ __('New Program') }}</a>
            @else
                <span class="btn-gold btn-disabled" aria-disabled="true">{{ __('New Program') }}</span>
            @endif
        
        </x-slot:actions>
        <x-table>
            <thead>
                <tr>
                    <th>{{ __('Program Title') }}</th>
                    <th>{{ __('Description') }}</th>
                    <th>{{ __('Days') }}</th>
                    <th>{{ __('Exercises Breakdown') }}</th>
                    <th>{{ __('Active Trainees') }}</th>
                    <th>{{ __('Status') }}</th>
                    <th>{{ __('Actions') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($programs as $prog)
                    <tr>
                        <td><strong>{{ $prog->name }}</strong></td>
                        <td class="muted maxw-sm">{{ $prog->description }}</td>
                        <td><span class="badge badge-gold">{{ __(':count Training Days', ['count' => $prog->days->count()]) }}</span></td>
                        <td>
                            @foreach($prog->days as $day)
                                <div class="fs-label mb-hairline">
                                    <strong>{{ __('Day :day_number:', ['day_number' => $day->day_number]) }}</strong> {{ __(':name (:exercises_count exercises)', ['name' => $day->name, 'exercises_count' => $day->exercises_count]) }}
                                </div>
                            @endforeach
                        </td>
                        <td>{{ __(':active_assignments_count Active', ['active_assignments_count' => $prog->active_assignments_count]) }}</td>
                        <td>
                            <span class="badge {{ $prog->is_active ? 'badge-active' : 'badge-inactive' }}">
                                {{ $prog->is_active ? __('Active') : __('Archived') }}
                            </span>
                        </td>
                        <td>
                            <div class="row-actions">
                                <a href="{{ route('coach.programs.show', $prog->id) }}" class="btn-outline btn-small">{{ __('Open') }}</a>
                                @if($coachCanManage)
                                    <a href="{{ route('coach.programs.edit', $prog->id) }}" class="btn-outline btn-small">{{ __('Edit') }}</a>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <x-table-empty :cols="7">{{ __('No programs found.') }}</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
    </x-card>
@endsection
