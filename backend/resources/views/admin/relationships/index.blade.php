@extends('layouts.dashboard')

@section('title', __('Coach Assignments'))

@section('content')
    <x-form-errors />

    <x-card :title="__('Assign a trainee to a coach')" class="mb-lg">
        <div class="p-lg">
            <p class="text-muted fs-secondary mb-md">
                {{ __('A trainee can have several coaches. Only the same coach and trainee pair cannot be assigned twice. Choose the services this coach holds; each service is audited and needs a reason. Reasons are stored in the audit log: do not include phone numbers or payment references.') }}
            </p>
            <form class="flex gap-sm flex-wrap" action="{{ route('admin.relationships.store') }}" method="POST">
                @csrf
                <select aria-label="{{ __('Coach') }}" class="field" name="coach_id" required>
                    <option value="">{{ __('Select coach') }}</option>
                    @foreach ($coaches as $coach)
                        <option value="{{ $coach->id }}" {{ (string) old('coach_id') === (string) $coach->id ? 'selected' : '' }}>{{ $coach->name }} (<bdi><bdi>{{ $coach->email }}</bdi></bdi>)</option>
                    @endforeach
                </select>
                <select aria-label="{{ __('Trainee') }}" class="field" name="trainee_id" required>
                    <option value="">{{ __('Select trainee') }}</option>
                    @foreach ($trainees as $trainee)
                        <option value="{{ $trainee->id }}" {{ (string) old('trainee_id') === (string) $trainee->id ? 'selected' : '' }}>{{ $trainee->name }} (<bdi><bdi>{{ $trainee->email }}</bdi></bdi>)</option>
                    @endforeach
                </select>
                <label class="flex gap-sm"><input type="checkbox" name="services[]" value="workout" {{ in_array('workout', (array) old('services', []), true) ? 'checked' : '' }}> {{ __('Workout') }}</label>
                <label class="flex gap-sm"><input type="checkbox" name="services[]" value="nutrition" {{ in_array('nutrition', (array) old('services', []), true) ? 'checked' : '' }}> {{ __('Nutrition') }}</label>
                <input aria-label="{{ __('Reason (required with services)') }}" class="field" type="text" name="reason" value="{{ old('reason') }}" maxlength="1000" placeholder="{{ __('Reason (required with services)') }}">
                <button type="submit" class="btn-gold btn-compact">{{ __('Assign') }}</button>
            </form>
        </div>
    </x-card>

    <x-card :title="__('Assignments')">
        <x-slot:actions>
            <x-filter-bar :action="route('admin.relationships')" class="gap-compact">
                <input aria-label="{{ __('Coach or trainee name...') }}" class="field" type="text" name="search" value="{{ $search }}" maxlength="100" placeholder="{{ __('Coach or trainee name...') }}">
                <select aria-label="{{ __('Status') }}" class="field" name="status">
                    <option value="all" {{ $status === 'all' ? 'selected' : '' }}>{{ __('All') }}</option>
                    @foreach ($statuses as $s)
                        <option value="{{ $s }}" {{ $status === $s ? 'selected' : '' }}>{{ Label::of($s) }}</option>
                    @endforeach
                </select>
                <button type="submit" class="btn-outline">{{ __('Filter') }}</button>
            </x-filter-bar>
        
        </x-slot:actions>
        <x-table>
            <thead>
                <tr><th>{{ __('Trainee') }}</th><th>{{ __('Coach') }}</th><th>{{ __('Status') }}</th><th>{{ __('Services') }}</th><th>{{ __('Started') }}</th><th>{{ __('Ended') }}</th><th>{{ __('Action') }}</th></tr>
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
                            <span class="badge {{ $rel->status->value === 'active' ? 'badge-active' : ($rel->status->value === 'pending' ? 'badge-gold' : 'badge-inactive') }}">{{ Label::of($rel->status->value) }}</span>
                        </td>
                        <td>
                            @foreach ($rel->services as $svc)
                                <div class="mb-sm">
                                    <span class="badge {{ $svc->isLive() ? 'badge-active' : 'badge-inactive' }}">{{ Label::of($svc->service->value) }}</span>
                                    <span class="text-muted fs-secondary">
                                        {{ $svc->starts_at->format('Y-m-d') }} - {{ $svc->ends_at?->format('Y-m-d') ?? 'open' }}
                                        ({{ Label::lower($svc->source->value) }}){{ $svc->revoked_at ? ', revoked' : '' }}
                                    </span>
                                    @if ($svc->revoked_at === null && $rel->status->value === 'active')
                                        <form class="flex gap-sm flex-wrap" action="{{ route('admin.relationships.services.revoke', $svc->id) }}" method="POST" data-confirm="{{ __('Revoke this service? The coach loses access immediately.') }}">
                                            @csrf
                                            <input class="field" type="text" name="reason" maxlength="1000" placeholder="{{ __('Revoke reason') }}" required aria-label="{{ __('Revoke reason') }}">
                                            <button type="submit" class="btn-outline btn-xs btn-outline-danger">{{ __('Revoke') }}</button>
                                        </form>
                                    @endif
                                </div>
                            @endforeach
                            @if ($rel->status->value === 'active')
                                <form class="flex gap-sm flex-wrap" action="{{ route('admin.relationships.services.grant', $rel->id) }}" method="POST">
                                    @csrf
                                    <select class="field" name="service" required aria-label="{{ __('Service') }}">
                                        <option value="workout">{{ __('Workout') }}</option>
                                        <option value="nutrition">{{ __('Nutrition') }}</option>
                                    </select>
                                    <input class="field" type="date" name="ends_at" aria-label="{{ __('Ends on (optional)') }}">
                                    <input class="field" type="text" name="reason" maxlength="1000" placeholder="{{ __('Grant reason (no phone numbers or payment references)') }}" required aria-label="{{ __('Grant reason') }}">
                                    <button type="submit" class="btn-gold btn-xs">{{ __('Grant') }}</button>
                                </form>
                            @endif
                        </td>
                        <td>{{ $rel->started_at?->format('Y-m-d') ?? '-' }}</td>
                        <td>{{ $rel->ended_at?->format('Y-m-d') ?? '-' }}</td>
                        <td>
                            @if ($rel->status->value === 'active')
                                <form action="{{ route('admin.relationships.end', $rel->id) }}" method="POST" data-confirm="{{ __('End this assignment? The coach will lose access to this trainee and their active workout assignments will end. History is kept.') }}">
                                    @csrf
                                    <button type="submit" class="btn-outline btn-xs btn-outline-danger">{{ __('End assignment') }}</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <x-table-empty :cols="7">{{ __('No assignments found.') }}</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
        <x-pager :paginator="$relationships" />
    </x-card>
@endsection
