@extends('layouts.dashboard')

@section('title', __('Exercise Requests'))

@section('content')
    <x-form-errors />

    <x-card :title="__('Coach exercise requests')">
        <x-slot:actions>
            <x-filter-bar :action="route('admin.exercise-requests')" class="gap-compact">
                <select aria-label="{{ __('Status') }}" class="field" name="status">
                    @foreach ($statuses as $s)
                        <option value="{{ $s }}" {{ $status === $s ? 'selected' : '' }}>{{ Label::of($s) }}</option>
                    @endforeach
                </select>
                <button type="submit" class="btn-outline">{{ __('Filter') }}</button>
            </x-filter-bar>
        
        </x-slot:actions>
        <x-table>
            <thead>
                <tr><th>{{ __('Requested by') }}</th><th>{{ __('Exercise') }}</th><th>{{ __('Status') }}</th><th>{{ __('Review') }}</th></tr>
            </thead>
            <tbody>
                @forelse ($exerciseRequests as $req)
                    <tr>
                        <td>{{ $req->requester?->name }}<br><span class="fs-label text-muted"><bdi>{{ $req->requester?->email }}</bdi></span></td>
                        <td>
                            <strong>{{ $req->name }}</strong><br>
                            <span class="badge badge-gold">{{ Label::muscle($req->muscle_group) }}</span>
                            @if ($req->justification)
                                <div class="fs-label text-muted mt-xs maxw-sm">{{ $req->justification }}</div>
                            @endif
                        </td>
                        <td>
                            <span class="badge {{ $req->status->value === 'approved' ? 'badge-active' : ($req->status->value === 'rejected' ? 'badge-danger' : 'badge-gold') }}">
                                {{ Label::of($req->status->value) }}
                            </span>
                            @if ($req->rejection_reason)
                                <div class="fs-label text-muted mt-xs">{{ $req->rejection_reason }}</div>
                            @endif
                        </td>
                        <td>
                            @if ($req->status->value === 'pending')
                                @php($labelled = fn (array $values) => collect($values)->mapWithKeys(fn ($v) => [$v => Label::of($v)])->all())
                                @php($muscleLabelled = fn (array $values) => collect($values)->mapWithKeys(fn ($v) => [$v => Label::muscle($v)])->all())
                                {{-- Several requests per page: ids are prefixed per request; values are the request's own (no old input). --}}
                                <form class="form-stack maxw-sm mb-sm" action="{{ route('admin.exercise-requests.approve', $req->id) }}" method="POST">
                                    @csrf
                                    <x-form.input name="name" :id="'req-'.$req->id.'-name'" :label="__('Name')" :value="$req->name" :old="false" required minlength="2" maxlength="120" class="field-compact" />
                                    <x-form.select name="muscle_group" :id="'req-'.$req->id.'-muscle'" :label="__('Muscle group')" :options="$muscleLabelled($muscleGroups)" :selected="$req->muscle_group" :old="false" class="field-compact" />
                                    <x-form.select name="equipment" :id="'req-'.$req->id.'-equipment'" :label="__('Equipment')" :placeholder="__('No equipment specified')" :options="$labelled($equipment)" :selected="$req->equipment" :old="false" class="field-compact" />
                                    <x-form.textarea name="instructions" :id="'req-'.$req->id.'-instructions'" :label="__('Instructions')" :value="$req->instructions" :old="false" rows="2" maxlength="5000" />
                                    <div class="form-actions"><button type="submit" class="btn-gold btn-compact">{{ __('Approve') }}</button></div>
                                </form>
                                <form class="form-stack maxw-sm" action="{{ route('admin.exercise-requests.reject', $req->id) }}" method="POST">
                                    @csrf
                                    <x-form.input name="reason" :id="'req-'.$req->id.'-reason'" :label="__('Rejection reason')" :old="false" required minlength="2" maxlength="1000" class="field-compact" />
                                    <div class="form-actions"><button type="submit" class="btn-outline">{{ __('Reject') }}</button></div>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <x-table-empty :cols="4">{{ __('No :status requests.', ['status' => Label::lower($status)]) }}</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
        <x-pager :paginator="$exerciseRequests" />
    </x-card>
@endsection
