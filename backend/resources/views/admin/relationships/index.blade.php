@extends('layouts.dashboard')

@section('title', 'Coach Assignments')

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

    <div class="table-card" style="margin-bottom: 24px;">
        <div class="table-header">
            <div class="table-title">Assign a trainee to a coach</div>
        </div>
        <div style="padding: 24px;">
            <p style="color: var(--neutral-gray); font-size: 13px; margin-bottom: 16px;">
                A trainee can have only one active coach. End the current assignment before assigning a different coach.
            </p>
            <form action="{{ route('admin.relationships.store') }}" method="POST" style="display: flex; gap: 10px; flex-wrap: wrap;">
                @csrf
                <select name="coach_id" required style="{{ $fieldStyle }}">
                    <option value="">Select coach</option>
                    @foreach ($coaches as $coach)
                        <option value="{{ $coach->id }}" {{ (string) old('coach_id') === (string) $coach->id ? 'selected' : '' }}>{{ $coach->name }} ({{ $coach->email }})</option>
                    @endforeach
                </select>
                <select name="trainee_id" required style="{{ $fieldStyle }}">
                    <option value="">Select trainee</option>
                    @foreach ($trainees as $trainee)
                        <option value="{{ $trainee->id }}" {{ (string) old('trainee_id') === (string) $trainee->id ? 'selected' : '' }}>{{ $trainee->name }} ({{ $trainee->email }})</option>
                    @endforeach
                </select>
                <button type="submit" class="btn-gold" style="padding: 8px 14px;">Assign</button>
            </form>
        </div>
    </div>

    <div class="table-card">
        <div class="table-header">
            <div class="table-title">Assignments</div>
            <form action="{{ route('admin.relationships') }}" method="GET" style="display: flex; gap: 8px;">
                <input type="text" name="search" value="{{ $search }}" maxlength="100" placeholder="Coach or trainee name..." style="{{ $fieldStyle }}">
                <select name="status" style="{{ $fieldStyle }}">
                    <option value="all" {{ $status === 'all' ? 'selected' : '' }}>All</option>
                    @foreach ($statuses as $s)
                        <option value="{{ $s }}" {{ $status === $s ? 'selected' : '' }}>{{ ucfirst($s) }}</option>
                    @endforeach
                </select>
                <button type="submit" class="btn-outline">Filter</button>
            </form>
        </div>
        <table>
            <thead>
                <tr><th>Trainee</th><th>Coach</th><th>Status</th><th>Started</th><th>Ended</th><th>Action</th></tr>
            </thead>
            <tbody>
                @forelse ($relationships as $rel)
                    <tr>
                        <td>
                            @if ($rel->trainee)
                                <a href="{{ route('admin.users.show', $rel->trainee_id) }}" style="color: var(--metallic-gold);">{{ $rel->trainee->name }}</a>
                            @endif
                        </td>
                        <td>
                            @if ($rel->coach)
                                <a href="{{ route('admin.users.show', $rel->coach_id) }}" style="color: var(--metallic-gold);">{{ $rel->coach->name }}</a>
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
                                    <button type="submit" class="btn-outline" style="padding: 4px 10px; font-size: 11.5px; border-color: var(--danger); color: var(--danger);">End assignment</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" style="text-align: center; color: var(--neutral-gray); padding: 30px;">No assignments found.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
        <div style="padding: 16px 24px;">
            {{ $relationships->links() }}
        </div>
    </div>
@endsection
