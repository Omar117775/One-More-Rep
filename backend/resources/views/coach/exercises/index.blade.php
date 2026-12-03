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
                        <td><span class="badge badge-gold">{{ Label::muscle($ex->muscle_group) }}</span></td>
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
            <form class="form-stack maxw-lg" action="{{ route('coach.exercise-requests.store') }}" method="POST">
                @csrf
                @php($labelled = fn (array $values) => collect($values)->mapWithKeys(fn ($v) => [$v => Label::of($v)])->all())
                @php($muscleLabelled = fn (array $values) => collect($values)->mapWithKeys(fn ($v) => [$v => Label::muscle($v)])->all())
                <x-form.input name="name" :label="__('Exercise name')" required minlength="2" maxlength="120" />
                <div class="form-row">
                    <x-form.select name="muscle_group" :label="__('Muscle group')" :options="$muscleLabelled($muscleGroups)" required />
                    <x-form.select name="equipment" :label="__('Equipment')" :placeholder="__('No equipment specified')" :options="$labelled($equipment)" />
                </div>
                <x-form.textarea name="instructions" :label="__('Instructions (optional)')" rows="3" maxlength="5000" />
                <x-form.textarea name="justification" :label="__('Why is it needed? (optional)')" rows="2" maxlength="1000" />
                <div class="form-actions">
                    <button type="submit" class="btn-gold btn-compact">{{ __('Submit Request') }}</button>
                </div>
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
                        <td><span class="badge badge-gold">{{ Label::muscle($req->muscle_group) }}</span></td>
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
                            <td><span class="badge badge-gold">{{ Label::muscle($ex->muscle_group) }}</span></td>
                            <td>{{ Label::of($ex->equipment ?? __('None')) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </x-table>
        </x-card>
    @endif
@endsection
