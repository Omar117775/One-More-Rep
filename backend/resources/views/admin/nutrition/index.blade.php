@extends('layouts.dashboard')

@section('title', __('Nutrition Plans'))

@section('content')
    <x-form-errors />

    <x-card :title="__('Nutrition plans (read-only audit view)')">
        <x-slot:actions>
            <x-filter-bar :action="route('admin.nutrition')" class="gap-compact">
                <select aria-label="{{ __('Source') }}" class="field" name="source">
                    <option value="">{{ __('All sources') }}</option>
                    <option value="coach" {{ ($filters['source'] ?? '') === 'coach' ? 'selected' : '' }}>{{ __('Coach') }}</option>
                    <option value="trainee" {{ ($filters['source'] ?? '') === 'trainee' ? 'selected' : '' }}>{{ __('Trainee') }}</option>
                </select>
                <input aria-label="{{ __('Trainee id') }}" class="field w-md" type="number" name="trainee_id" min="1" value="{{ $filters['trainee_id'] ?? '' }}" placeholder="{{ __('Trainee id') }}">
                <input aria-label="{{ __('Coach id') }}" class="field w-md" type="number" name="coach_id" min="1" value="{{ $filters['coach_id'] ?? '' }}" placeholder="{{ __('Coach id') }}">
                <select aria-label="{{ __('Deleted') }}" class="field" name="deleted">
                    <option value="">{{ __('Live and deleted') }}</option>
                    <option value="0" {{ ($filters['deleted'] ?? '') === '0' ? 'selected' : '' }}>{{ __('Live only') }}</option>
                    <option value="1" {{ ($filters['deleted'] ?? '') === '1' ? 'selected' : '' }}>{{ __('Deleted only') }}</option>
                </select>
                <button type="submit" class="btn-outline">{{ __('Filter') }}</button>
            </x-filter-bar>
        </x-slot:actions>
        <x-table>
            <thead>
                <tr><th>{{ __('ID') }}</th><th>{{ __('Title') }}</th><th>{{ __('Source') }}</th><th>{{ __('Trainee') }}</th><th>{{ __('Coach') }}</th><th>{{ __('Status') }}</th><th>{{ __('kcal') }}</th><th></th></tr>
            </thead>
            <tbody>
                @forelse ($plans as $plan)
                    <tr>
                        <td>#{{ $plan->id }}</td>
                        <td>{{ $plan->title }}</td>
                        <td><span class="badge badge-gold">{{ Label::lower($plan->source->value) }}</span></td>
                        <td>{{ $plan->trainee?->name ?? '#'.$plan->trainee_id }}</td>
                        <td>{{ $plan->coach?->name ?? ($plan->coach_id ? '#'.$plan->coach_id : '—') }}</td>
                        <td>
                            @if ($plan->trashed())
                                <span class="badge badge-inactive">{{ __('Deleted') }}</span>
                            @else
                                <span class="badge {{ $plan->is_active ? 'badge-active' : 'badge-inactive' }}">{{ $plan->is_active ? __('Active') : __('Inactive') }}</span>
                            @endif
                        </td>
                        <td>{{ $plan->computedTotals['kcal'] ?? 0 }}</td>
                        <td><a class="btn-outline btn-small" href="{{ route('admin.nutrition.show', $plan->id) }}">{{ __('View') }}</a></td>
                    </tr>
                @empty
                    <x-table-empty :cols="8">{{ __('No nutrition plans match.') }}</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
        <x-pager :paginator="$plans" />
    </x-card>
@endsection
