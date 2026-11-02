@extends('layouts.dashboard')

@section('title', 'Workout Programs')

@section('content')
    @include('coach.partials.errors')
    <x-card title="Authored Workout Programs">
        <x-slot:actions>
            @if($coachCanManage)
                <a href="{{ route('coach.programs.create') }}" class="btn-gold">New Program</a>
            @else
                <span class="btn-gold btn-disabled" aria-disabled="true">New Program</span>
            @endif
        
        </x-slot:actions>
        <x-table>
            <thead>
                <tr>
                    <th>Program Title</th>
                    <th>Description</th>
                    <th>Days</th>
                    <th>Exercises Breakdown</th>
                    <th>Active Trainees</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($programs as $prog)
                    <tr>
                        <td><strong>{{ $prog->name }}</strong></td>
                        <td class="muted maxw-sm">{{ $prog->description }}</td>
                        <td><span class="badge badge-gold">{{ $prog->days->count() }} Training Days</span></td>
                        <td>
                            @foreach($prog->days as $day)
                                <div class="fs-label mb-hairline">
                                    <strong>Day {{ $day->day_number }}:</strong> {{ $day->name }} ({{ $day->exercises->count() }} exercises)
                                </div>
                            @endforeach
                        </td>
                        <td>{{ $prog->assignments->where('status.value', 'active')->count() }} Active</td>
                        <td>
                            <span class="badge {{ $prog->is_active ? 'badge-active' : 'badge-inactive' }}">
                                {{ $prog->is_active ? 'Active' : 'Archived' }}
                            </span>
                        </td>
                        <td>
                            <div class="row-actions">
                                <a href="{{ route('coach.programs.show', $prog->id) }}" class="btn-outline btn-small">Open</a>
                                @if($coachCanManage)
                                    <a href="{{ route('coach.programs.edit', $prog->id) }}" class="btn-outline btn-small">Edit</a>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <x-table-empty :cols="7">No programs found.</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
    </x-card>
@endsection
