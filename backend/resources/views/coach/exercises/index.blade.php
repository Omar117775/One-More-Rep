@extends('layouts.dashboard')

@section('title', 'Exercise Catalog')

@section('content')
    <x-card title="Exercise Library">
        <x-table>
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
                        <td class="maxw-sm fs-label text-muted">
                            {{ \Illuminate\Support\Str::limit($ex->instructions, 70) }}
                        </td>
                        <td>
                            <span class="badge {{ $ex->is_public ? 'badge-active' : 'badge-gold' }}">
                                {{ $ex->is_public ? 'Approved' : 'Legacy private' }}
                            </span>
                        </td>
                    </tr>
                @empty
                    <x-table-empty :cols="5">No exercises available.</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
        <x-pager :paginator="$exercises" />
    </x-card>

    <x-card title="Request missing exercise" class="mt-lg">
        <div class="p-lg">
            <x-form-errors />
            <p class="text-muted fs-secondary mb-md">
                Can't find an exercise? Ask the super admin to add it to the library. You can use it in programs once it is approved.
            </p>
            <form class="flex flex-col gap-sm maxw-lg" action="{{ route('coach.exercise-requests.store') }}" method="POST">
                @csrf
                <input aria-label="Exercise name" class="field" type="text" name="name" value="{{ old('name') }}" required minlength="2" maxlength="120" placeholder="Exercise name">
                <select aria-label="Muscle group" class="field" name="muscle_group" required>
                    @foreach ($muscleGroups as $group)
                        <option value="{{ $group }}" {{ old('muscle_group') === $group ? 'selected' : '' }}>{{ ucfirst(str_replace('_', ' ', $group)) }}</option>
                    @endforeach
                </select>
                <select aria-label="Equipment" class="field" name="equipment">
                    <option value="">No equipment specified</option>
                    @foreach ($equipment as $item)
                        <option value="{{ $item }}" {{ old('equipment') === $item ? 'selected' : '' }}>{{ ucfirst(str_replace('_', ' ', $item)) }}</option>
                    @endforeach
                </select>
                <textarea aria-label="Instructions (optional)" class="field" name="instructions" rows="3" maxlength="5000" placeholder="Instructions (optional)">{{ old('instructions') }}</textarea>
                <textarea aria-label="Why is it needed? (optional)" class="field" name="justification" rows="2" maxlength="1000" placeholder="Why is it needed? (optional)">{{ old('justification') }}</textarea>
                <button type="submit" class="btn-gold btn-compact">Submit Request</button>
            </form>
        </div>
    </x-card>

    <x-card title="My exercise requests">
        <x-table>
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
                        <td class="fs-label text-muted">{{ $req->rejection_reason }}</td>
                    </tr>
                @empty
                    <x-table-empty :cols="4">No requests yet.</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
    </x-card>

    @if ($legacyPrivate->isNotEmpty())
        <x-card title="Legacy private exercises (read-only)" class="mt-lg">
            <p class="px-lg text-muted fs-label">
                These were created before the approved library. They remain visible for existing programs but cannot be used in new programs.
            </p>
            <x-table>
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
            </x-table>
        </x-card>
    @endif
@endsection
