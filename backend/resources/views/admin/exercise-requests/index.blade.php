@extends('layouts.dashboard')

@section('title', 'Exercise Requests')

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
            <div class="table-title">Coach exercise requests</div>
            <form action="{{ route('admin.exercise-requests') }}" method="GET" style="display: flex; gap: 8px;">
                <select name="status" style="{{ $fieldStyle }}">
                    @foreach ($statuses as $s)
                        <option value="{{ $s }}" {{ $status === $s ? 'selected' : '' }}>{{ ucfirst($s) }}</option>
                    @endforeach
                </select>
                <button type="submit" class="btn-outline">Filter</button>
            </form>
        </div>
        <table>
            <thead>
                <tr><th>Requested by</th><th>Exercise</th><th>Status</th><th>Review</th></tr>
            </thead>
            <tbody>
                @forelse ($exerciseRequests as $req)
                    <tr>
                        <td>{{ $req->requester?->name }}<br><span style="font-size: 12px; color: var(--neutral-gray);">{{ $req->requester?->email }}</span></td>
                        <td>
                            <strong>{{ $req->name }}</strong><br>
                            <span class="badge badge-gold">{{ ucfirst(str_replace('_', ' ', $req->muscle_group)) }}</span>
                            @if ($req->justification)
                                <div style="font-size: 12.5px; color: var(--neutral-gray); margin-top: 6px; max-width: 320px;">{{ $req->justification }}</div>
                            @endif
                        </td>
                        <td>
                            <span class="badge {{ $req->status->value === 'approved' ? 'badge-active' : ($req->status->value === 'rejected' ? 'badge-danger' : 'badge-gold') }}">
                                {{ ucfirst($req->status->value) }}
                            </span>
                            @if ($req->rejection_reason)
                                <div style="font-size: 12.5px; color: var(--neutral-gray); margin-top: 6px;">{{ $req->rejection_reason }}</div>
                            @endif
                        </td>
                        <td>
                            @if ($req->status->value === 'pending')
                                <form action="{{ route('admin.exercise-requests.approve', $req->id) }}" method="POST" style="display: flex; flex-direction: column; gap: 8px; max-width: 320px; margin-bottom: 12px;">
                                    @csrf
                                    <input type="text" name="name" value="{{ $req->name }}" required minlength="2" maxlength="120" style="{{ $fieldStyle }}">
                                    <select name="muscle_group" style="{{ $fieldStyle }}">
                                        @foreach ($muscleGroups as $group)
                                            <option value="{{ $group }}" {{ $req->muscle_group === $group ? 'selected' : '' }}>{{ ucfirst(str_replace('_', ' ', $group)) }}</option>
                                        @endforeach
                                    </select>
                                    <select name="equipment" style="{{ $fieldStyle }}">
                                        <option value="">No equipment specified</option>
                                        @foreach ($equipment as $item)
                                            <option value="{{ $item }}" {{ $req->equipment === $item ? 'selected' : '' }}>{{ ucfirst(str_replace('_', ' ', $item)) }}</option>
                                        @endforeach
                                    </select>
                                    <textarea name="instructions" rows="2" maxlength="5000" style="{{ $fieldStyle }}">{{ $req->instructions }}</textarea>
                                    <button type="submit" class="btn-gold" style="padding: 8px 14px;">Approve</button>
                                </form>
                                <form action="{{ route('admin.exercise-requests.reject', $req->id) }}" method="POST" style="display: flex; flex-direction: column; gap: 8px; max-width: 320px;">
                                    @csrf
                                    <input type="text" name="reason" required minlength="2" maxlength="1000" placeholder="Rejection reason" style="{{ $fieldStyle }}">
                                    <button type="submit" class="btn-outline">Reject</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" style="text-align: center; color: var(--neutral-gray); padding: 30px;">No {{ $status }} requests.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
        <div style="padding: 16px 24px;">
            {{ $exerciseRequests->links() }}
        </div>
    </div>
@endsection
