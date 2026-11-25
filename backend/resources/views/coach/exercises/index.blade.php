@extends('layouts.dashboard')

@section('title', __('Exercise Catalog'))

@section('content')
    <x-card :title="__('Exercise Library')">
        <x-table>
            <thead>
                <tr>
                    <th>{{ __('Exercise Name') }}</th>
                    <th>{{ __('Muscle Group') }}</th>
                    <th>{{ __('Equipment') }}</th>
                    <th>{{ __('Instructions Preview') }}</th>
                    <th>{{ __('Scope') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($exercises as $ex)
                    <tr>
                        <td><strong>{{ $ex->name }}</strong></td>
                        <td><span class="badge badge-gold">{{ Label::of($ex->muscle_group) }}</span></td>
                        <td>{{ Label::of($ex->equipment ?? __('None')) }}</td>
                        <td class="maxw-sm fs-label text-muted">
                            {{ \Illuminate\Support\Str::limit($ex->instructions, 70) }}
                        </td>
                        <td>
                            <span class="badge {{ $ex->is_public ? 'badge-active' : 'badge-gold' }}">
                                {{ $ex->is_public ? __('Approved') : __('Legacy private') }}
                            </span>
                        </td>
                    </tr>
                @empty
                    <x-table-empty :cols="5">{{ __('No exercises available.') }}</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
        <x-pager :paginator="$exercises" />
    </x-card>

    <x-card :title="__('Request missing exercise')" class="mt-lg">
        <div class="p-lg">
            <x-form-errors />
            <p class="text-muted fs-secondary mb-md">
                {{ __('Can\'t find an exercise? Ask the super admin to add it to the library. You can use it in programs once it is approved.') }}
            </p>
            <form class="flex flex-col gap-sm maxw-lg" action="{{ route('coach.exercise-requests.store') }}" method="POST">
                @csrf
                <input aria-label="{{ __('Exercise name') }}" class="field" type="text" name="name" value="{{ old('name') }}" required minlength="2" maxlength="120" placeholder="{{ __('Exercise name') }}">
                <select aria-label="{{ __('Muscle group') }}" class="field" name="muscle_group" required>
                    @foreach ($muscleGroups as $group)
                        <option value="{{ $group }}" {{ old('muscle_group') === $group ? 'selected' : '' }}>{{ Label::of($group) }}</option>
                    @endforeach
                </select>
                <select aria-label="{{ __('Equipment') }}" class="field" name="equipment">
                    <option value="">{{ __('No equipment specified') }}</option>
                    @foreach ($equipment as $item)
                        <option value="{{ $item }}" {{ old('equipment') === $item ? 'selected' : '' }}>{{ Label::of($item) }}</option>
                    @endforeach
                </select>
                <textarea aria-label="{{ __('Instructions (optional)') }}" class="field" name="instructions" rows="3" maxlength="5000" placeholder="{{ __('Instructions (optional)') }}">{{ old('instructions') }}</textarea>
                <textarea aria-label="{{ __('Why is it needed? (optional)') }}" class="field" name="justification" rows="2" maxlength="1000" placeholder="{{ __('Why is it needed? (optional)') }}">{{ old('justification') }}</textarea>
                <button type="submit" class="btn-gold btn-compact">{{ __('Submit Request') }}</button>
            </form>
        </div>
    </x-card>

    <x-card :title="__('My exercise requests')">
        <x-table>
            <thead>
                <tr><th>{{ __('Name') }}</th><th>{{ __('Muscle Group') }}</th><th>{{ __('Status') }}</th><th>{{ __('Rejection Reason') }}</th></tr>
            </thead>
            <tbody>
                @forelse ($myRequests as $req)
                    <tr>
                        <td><strong>{{ $req->name }}</strong></td>
                        <td><span class="badge badge-gold">{{ Label::of($req->muscle_group) }}</span></td>
                        <td>
                            <span class="badge {{ $req->status->value === 'approved' ? 'badge-active' : ($req->status->value === 'rejected' ? 'badge-danger' : 'badge-gold') }}">
                                {{ Label::of($req->status->value) }}
                            </span>
                        </td>
                        <td class="fs-label text-muted">{{ $req->rejection_reason }}</td>
                    </tr>
                @empty
                    <x-table-empty :cols="4">{{ __('No requests yet.') }}</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
    </x-card>

    @if ($legacyPrivate->isNotEmpty())
        <x-card :title="__('Legacy private exercises (read-only)')" class="mt-lg">
            <p class="px-lg text-muted fs-label">
                {{ __('These were created before the approved library. They remain visible for existing programs but cannot be used in new programs.') }}
            </p>
            <x-table>
                <thead>
                    <tr><th>{{ __('Exercise Name') }}</th><th>{{ __('Muscle Group') }}</th><th>{{ __('Equipment') }}</th></tr>
                </thead>
                <tbody>
                    @foreach ($legacyPrivate as $ex)
                        <tr>
                            <td><strong>{{ $ex->name }}</strong></td>
                            <td><span class="badge badge-gold">{{ Label::of($ex->muscle_group) }}</span></td>
                            <td>{{ Label::of($ex->equipment ?? __('None')) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </x-table>
        </x-card>
    @endif
@endsection
