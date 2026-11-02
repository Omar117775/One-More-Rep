@extends('layouts.dashboard')

@section('title', 'Coach Assignments')

@section('content')
    <x-form-errors />

    <x-card title="Assign a trainee to a coach" class="mb-lg">
        <div class="p-lg">
            <p class="text-muted fs-secondary mb-md">
                A trainee can have only one active coach. End the current assignment before assigning a different coach.
            </p>
            <form class="flex gap-sm flex-wrap" action="{{ route('admin.relationships.store') }}" method="POST">
                @csrf
                <select class="field" name="coach_id" required>
                    <option value="">Select coach</option>
                    @foreach ($coaches as $coach)
                        <option value="{{ $coach->id }}" {{ (string) old('coach_id') === (string) $coach->id ? 'selected' : '' }}>{{ $coach->name }} ({{ $coach->email }})</option>
                    @endforeach
                </select>
                <select class="field" name="trainee_id" required>
                    <option value="">Select trainee</option>
                    @foreach ($trainees as $trainee)
                        <option value="{{ $trainee->id }}" {{ (string) old('trainee_id') === (string) $trainee->id ? 'selected' : '' }}>{{ $trainee->name }} ({{ $trainee->email }})</option>
                    @endforeach
                </select>
                <button type="submit" class="btn-gold btn-compact">Assign</button>
            </form>
        </div>
    </x-card>

    <x-card title="Assignments">
        <x-slot:actions>
            <x-filter-bar :action="route('admin.relationships')" class="gap-compact">
                <input class="field" type="text" name="search" value="{{ $search }}" maxlength="100" placeholder="Coach or trainee name...">
                <select class="field" name="status">
                    <option value="all" {{ $status === 'all' ? 'selected' : '' }}>All</option>
                    @foreach ($statuses as $s)
                        <option value="{{ $s }}" {{ $status === $s ? 'selected' : '' }}>{{ ucfirst($s) }}</option>
                    @endforeach
                </select>
                <button type="submit" class="btn-outline">Filter</button>
            </x-filter-bar>
        
        </x-slot:actions>
        <x-table>
            <thead>
                <tr><th>Trainee</th><th>Coach</th><th>Status</th><th>Started</th><th>Ended</th><th>Action</th></tr>
            </thead>
            <tbody>
                @forelse ($relationships as $rel)
                    <tr>
                        <td>
                            @if ($rel->trainee)
                                <a class="text-gold" href="{{ route('admin.users.show', $rel->trainee_id) }}">{{ $rel->trainee->name }}</a>
                            @endif
                        </td>
                        <td>
                            @if ($rel->coach)
                                <a class="text-gold" href="{{ route('admin.users.show', $rel->coach_id) }}">{{ $rel->coach->name }}</a>
                            @endif
                        </td>
                        <td>
                            <span class="badge {{ $rel->status->value === 'active' ? 'badge-active' : ($rel->status->value === 'pending' ? 'badge-gold' : 'badge-inactive') }}">{{ ucfirst($rel->status->value) }}</span>
                        </td>
                        <td>{{ $rel->started_at?->format('Y-m-d') ?? '-' }}</td>
                        <td>{{ $rel->ended_at?->format('Y-m-d') ?? '-' }}</td>
                        <td>
                            @if ($rel->status->value === 'active')
                                <form action="{{ route('admin.relationships.end', $rel->id) }}" method="POST" onsubmit="return confirm('End this assignment? The coach will lose access to this trainee and their active workout assignments will end. History is kept.');">
                                    @csrf
                                    <button type="submit" class="btn-outline btn-xs btn-outline-danger">End assignment</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <x-table-empty :cols="6">No assignments found.</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
        <x-pager :paginator="$relationships" />
    </x-card>
@endsection
