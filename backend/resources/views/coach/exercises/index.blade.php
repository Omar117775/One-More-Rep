@extends('layouts.dashboard')

@section('title', 'Exercise Catalog')

@section('content')
    <div class="table-card">
        <div class="table-header">
            <div class="table-title">Exercise Library</div>
        </div>
        <table>
            <thead>
                <tr>
                    <th>Exercise Name</th>
                    <th>Muscle Group</th>
                    <th>Equipment</th>
                    <th>Instructions Preview</th>
                    <th>Scope</th>
                </tr>
            </thead>
            <tbody>
                @forelse($exercises as $ex)
                    <tr>
                        <td><strong>{{ $ex->name }}</strong></td>
                        <td><span class="badge badge-gold">{{ ucfirst($ex->muscle_group) }}</span></td>
                        <td>{{ ucfirst($ex->equipment ?? 'None') }}</td>
                        <td style="max-width: 320px; font-size: 12.5px; color: var(--neutral-gray)">
                            {{ \Illuminate\Support\Str::limit($ex->instructions, 70) }}
                        </td>
                        <td>
                            <span class="badge {{ $ex->is_public ? 'badge-active' : 'badge-gold' }}">
                                {{ $ex->is_public ? 'Approved' : 'Legacy private' }}
                            </span>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" style="text-align: center; color: var(--neutral-gray); padding: 30px;">
                            No exercises available.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
        <div style="padding: 16px 24px;">
            {{ $exercises->links() }}
        </div>
    </div>

    @php
        $fieldStyle = 'padding: 8px 14px; background: #0d0d0d; border: 1px solid rgba(255, 255, 255, 0.15); border-radius: 6px; color: var(--warm-white); font-size: 13px;';
    @endphp
    <div class="table-card" style="margin-top: 24px;">
        <div class="table-header">
            <div class="table-title">Request missing exercise</div>
        </div>
        <div style="padding: 24px;">
            @if ($errors->any())
                <div class="alert alert-error">
                    @foreach ($errors->all() as $error)
                        <div>{{ $error }}</div>
                    @endforeach
                </div>
            @endif
            <p style="color: var(--neutral-gray); font-size: 13px; margin-bottom: 16px;">
                Can't find an exercise? Ask the super admin to add it to the library. You can use it in programs once it is approved.
            </p>
            <form action="{{ route('coach.exercise-requests.store') }}" method="POST" style="display: flex; flex-direction: column; gap: 12px; max-width: 520px;">
                @csrf
                <input type="text" name="name" value="{{ old('name') }}" required minlength="2" maxlength="120" placeholder="Exercise name" style="{{ $fieldStyle }}">
                <select name="muscle_group" required style="{{ $fieldStyle }}">
                    @foreach ($muscleGroups as $group)
                        <option value="{{ $group }}" {{ old('muscle_group') === $group ? 'selected' : '' }}>{{ ucfirst(str_replace('_', ' ', $group)) }}</option>
                    @endforeach
                </select>
                <select name="equipment" style="{{ $fieldStyle }}">
                    <option value="">No equipment specified</option>
                    @foreach ($equipment as $item)
                        <option value="{{ $item }}" {{ old('equipment') === $item ? 'selected' : '' }}>{{ ucfirst(str_replace('_', ' ', $item)) }}</option>
                    @endforeach
                </select>
                <textarea name="instructions" rows="3" maxlength="5000" placeholder="Instructions (optional)" style="{{ $fieldStyle }}">{{ old('instructions') }}</textarea>
                <textarea name="justification" rows="2" maxlength="1000" placeholder="Why is it needed? (optional)" style="{{ $fieldStyle }}">{{ old('justification') }}</textarea>
                <button type="submit" class="btn-gold" style="padding: 8px 14px;">Submit Request</button>
            </form>
        </div>
    </div>

    <div class="table-card">
        <div class="table-header">
            <div class="table-title">My exercise requests</div>
        </div>
        <table>
            <thead>
                <tr><th>Name</th><th>Muscle Group</th><th>Status</th><th>Rejection Reason</th></tr>
            </thead>
            <tbody>
                @forelse ($myRequests as $req)
                    <tr>
                        <td><strong>{{ $req->name }}</strong></td>
                        <td><span class="badge badge-gold">{{ ucfirst(str_replace('_', ' ', $req->muscle_group)) }}</span></td>
                        <td>
                            <span class="badge {{ $req->status->value === 'approved' ? 'badge-active' : ($req->status->value === 'rejected' ? 'badge-danger' : 'badge-gold') }}">
                                {{ ucfirst($req->status->value) }}
                            </span>
                        </td>
                        <td style="font-size: 12.5px; color: var(--neutral-gray);">{{ $req->rejection_reason }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" style="text-align: center; color: var(--neutral-gray); padding: 30px;">No requests yet.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($legacyPrivate->isNotEmpty())
        <div class="table-card" style="margin-top: 24px;">
            <div class="table-header">
                <div class="table-title">Legacy private exercises (read-only)</div>
            </div>
            <p style="padding: 0 24px; color: var(--neutral-gray); font-size: 12.5px;">
                These were created before the approved library. They remain visible for existing programs but cannot be used in new programs.
            </p>
            <table>
                <thead>
                    <tr><th>Exercise Name</th><th>Muscle Group</th><th>Equipment</th></tr>
                </thead>
                <tbody>
                    @foreach ($legacyPrivate as $ex)
                        <tr>
                            <td><strong>{{ $ex->name }}</strong></td>
                            <td><span class="badge badge-gold">{{ ucfirst($ex->muscle_group) }}</span></td>
                            <td>{{ ucfirst($ex->equipment ?? 'None') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endsection
