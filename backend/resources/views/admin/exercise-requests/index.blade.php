@extends('layouts.dashboard')

@section('title', 'Exercise Requests')

@section('content')
    <x-form-errors />

    <x-card title="Coach exercise requests">
        <x-slot:actions>
            <x-filter-bar :action="route('admin.exercise-requests')" class="gap-compact">
                <select aria-label="Status" class="field" name="status">
                    @foreach ($statuses as $s)
                        <option value="{{ $s }}" {{ $status === $s ? 'selected' : '' }}>{{ ucfirst($s) }}</option>
                    @endforeach
                </select>
                <button type="submit" class="btn-outline">Filter</button>
            </x-filter-bar>
        
        </x-slot:actions>
        <x-table>
            <thead>
                <tr><th>Requested by</th><th>Exercise</th><th>Status</th><th>Review</th></tr>
            </thead>
            <tbody>
                @forelse ($exerciseRequests as $req)
                    <tr>
                        <td>{{ $req->requester?->name }}<br><span class="fs-label text-muted">{{ $req->requester?->email }}</span></td>
                        <td>
                            <strong>{{ $req->name }}</strong><br>
                            <span class="badge badge-gold">{{ ucfirst(str_replace('_', ' ', $req->muscle_group)) }}</span>
                            @if ($req->justification)
                                <div class="fs-label text-muted mt-xs maxw-sm">{{ $req->justification }}</div>
                            @endif
                        </td>
                        <td>
                            <span class="badge {{ $req->status->value === 'approved' ? 'badge-active' : ($req->status->value === 'rejected' ? 'badge-danger' : 'badge-gold') }}">
                                {{ ucfirst($req->status->value) }}
                            </span>
                            @if ($req->rejection_reason)
                                <div class="fs-label text-muted mt-xs">{{ $req->rejection_reason }}</div>
                            @endif
                        </td>
                        <td>
                            @if ($req->status->value === 'pending')
                                <form class="flex flex-col gap-compact maxw-sm mb-sm" action="{{ route('admin.exercise-requests.approve', $req->id) }}" method="POST">
                                    @csrf
                                    <input aria-label="Name" class="field" type="text" name="name" value="{{ $req->name }}" required minlength="2" maxlength="120">
                                    <select aria-label="Muscle group" class="field" name="muscle_group">
                                        @foreach ($muscleGroups as $group)
                                            <option value="{{ $group }}" {{ $req->muscle_group === $group ? 'selected' : '' }}>{{ ucfirst(str_replace('_', ' ', $group)) }}</option>
                                        @endforeach
                                    </select>
                                    <select aria-label="Equipment" class="field" name="equipment">
                                        <option value="">No equipment specified</option>
                                        @foreach ($equipment as $item)
                                            <option value="{{ $item }}" {{ $req->equipment === $item ? 'selected' : '' }}>{{ ucfirst(str_replace('_', ' ', $item)) }}</option>
                                        @endforeach
                                    </select>
                                    <textarea aria-label="Instructions" class="field" name="instructions" rows="2" maxlength="5000">{{ $req->instructions }}</textarea>
                                    <button type="submit" class="btn-gold btn-compact">Approve</button>
                                </form>
                                <form class="flex flex-col gap-compact maxw-sm" action="{{ route('admin.exercise-requests.reject', $req->id) }}" method="POST">
                                    @csrf
                                    <input aria-label="Rejection reason" class="field" type="text" name="reason" required minlength="2" maxlength="1000" placeholder="Rejection reason">
                                    <button type="submit" class="btn-outline">Reject</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <x-table-empty :cols="4">No {{ $status }} requests.</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
        <x-pager :paginator="$exerciseRequests" />
    </x-card>
@endsection
