@extends('layouts.dashboard')

@section('title', 'Coach Assignments')

@section('content')
    <x-form-errors />

    <x-card title="Assign a trainee to a coach" class="mb-lg">
        <div class="p-lg">
            <p class="text-muted fs-secondary mb-md">
                A trainee can have several coaches. Only the same coach and trainee pair cannot be assigned twice.
                Choose the services this coach holds; each service is audited and needs a reason.
                Reasons are stored in the audit log: do not include phone numbers or payment references.
            </p>
            <form class="flex gap-sm flex-wrap" action="{{ route('admin.relationships.store') }}" method="POST">
                @csrf
                <select aria-label="Coach" class="field" name="coach_id" required>
                    <option value="">Select coach</option>
                    @foreach ($coaches as $coach)
                        <option value="{{ $coach->id }}" {{ (string) old('coach_id') === (string) $coach->id ? 'selected' : '' }}>{{ $coach->name }} ({{ $coach->email }})</option>
                    @endforeach
                </select>
                <select aria-label="Trainee" class="field" name="trainee_id" required>
                    <option value="">Select trainee</option>
                    @foreach ($trainees as $trainee)
                        <option value="{{ $trainee->id }}" {{ (string) old('trainee_id') === (string) $trainee->id ? 'selected' : '' }}>{{ $trainee->name }} ({{ $trainee->email }})</option>
                    @endforeach
                </select>
                <label class="flex gap-sm"><input type="checkbox" name="services[]" value="workout" {{ in_array('workout', (array) old('services', []), true) ? 'checked' : '' }}> Workout</label>
                <label class="flex gap-sm"><input type="checkbox" name="services[]" value="nutrition" {{ in_array('nutrition', (array) old('services', []), true) ? 'checked' : '' }}> Nutrition</label>
                <input aria-label="Reason (required with services)" class="field" type="text" name="reason" value="{{ old('reason') }}" maxlength="1000" placeholder="Reason (required with services)">
                <button type="submit" class="btn-gold btn-compact">Assign</button>
            </form>
        </div>
    </x-card>

    <x-card title="Assignments">
        <x-slot:actions>
            <x-filter-bar :action="route('admin.relationships')" class="gap-compact">
                <input aria-label="Coach or trainee name..." class="field" type="text" name="search" value="{{ $search }}" maxlength="100" placeholder="Coach or trainee name...">
                <select aria-label="Status" class="field" name="status">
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
                <tr><th>Trainee</th><th>Coach</th><th>Status</th><th>Services</th><th>Started</th><th>Ended</th><th>Action</th></tr>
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
                        <td>
                            @foreach ($rel->services as $svc)
                                <div class="mb-sm">
                                    <span class="badge {{ $svc->isLive() ? 'badge-active' : 'badge-inactive' }}">{{ ucfirst($svc->service->value) }}</span>
                                    <span class="text-muted fs-secondary">
                                        {{ $svc->starts_at->format('Y-m-d') }} - {{ $svc->ends_at?->format('Y-m-d') ?? 'open' }}
                                        ({{ $svc->source->value }}){{ $svc->revoked_at ? ', revoked' : '' }}
                                    </span>
                                    @if ($svc->revoked_at === null && $rel->status->value === 'active')
                                        <form class="flex gap-sm flex-wrap" action="{{ route('admin.relationships.services.revoke', $svc->id) }}" method="POST" data-confirm="Revoke this service? The coach loses access immediately.">
                                            @csrf
                                            <input class="field" type="text" name="reason" maxlength="1000" placeholder="Revoke reason" required aria-label="Revoke reason">
                                            <button type="submit" class="btn-outline btn-xs btn-outline-danger">Revoke</button>
                                        </form>
                                    @endif
                                </div>
                            @endforeach
                            @if ($rel->status->value === 'active')
                                <form class="flex gap-sm flex-wrap" action="{{ route('admin.relationships.services.grant', $rel->id) }}" method="POST">
                                    @csrf
                                    <select class="field" name="service" required aria-label="Service">
                                        <option value="workout">Workout</option>
                                        <option value="nutrition">Nutrition</option>
                                    </select>
                                    <input class="field" type="date" name="ends_at" aria-label="Ends on (optional)">
                                    <input class="field" type="text" name="reason" maxlength="1000" placeholder="Grant reason (no phone numbers or payment references)" required aria-label="Grant reason">
                                    <button type="submit" class="btn-gold btn-xs">Grant</button>
                                </form>
                            @endif
                        </td>
                        <td>{{ $rel->started_at?->format('Y-m-d') ?? '-' }}</td>
                        <td>{{ $rel->ended_at?->format('Y-m-d') ?? '-' }}</td>
                        <td>
                            @if ($rel->status->value === 'active')
                                <form action="{{ route('admin.relationships.end', $rel->id) }}" method="POST" data-confirm="End this assignment? The coach will lose access to this trainee and their active workout assignments will end. History is kept.">
                                    @csrf
                                    <button type="submit" class="btn-outline btn-xs btn-outline-danger">End assignment</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <x-table-empty :cols="7">No assignments found.</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
        <x-pager :paginator="$relationships" />
    </x-card>
@endsection
