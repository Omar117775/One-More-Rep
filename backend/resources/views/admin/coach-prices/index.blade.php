@extends('layouts.dashboard')

@section('title', __('Coach Prices'))

@section('content')
    <x-form-errors />

    <x-card :title="__('Set a coach-specific price')" class="mb-lg">
        <div class="p-lg">
            <p class="text-muted fs-secondary mb-md">
                {{ __('Overrides the price of a coaching service plan for one coach. Changes are kept as history. Untick "available" to stop trainees buying that plan for this coach. Remove the override to use the plan price again.') }}
            </p>
            <form class="flex gap-sm flex-wrap" action="{{ route('admin.coach-prices.store') }}" method="POST">
                @csrf
                <select aria-label="{{ __('Coach') }}" class="field" name="coach_id" required>
                    <option value="">{{ __('Select coach') }}</option>
                    @foreach ($coaches as $coach)
                        <option value="{{ $coach->id }}" {{ (string) old('coach_id') === (string) $coach->id ? 'selected' : '' }}>{{ $coach->name }}</option>
                    @endforeach
                </select>
                <select aria-label="{{ __('Plan') }}" class="field" name="plan_id" required>
                    <option value="">{{ __('Select service plan') }}</option>
                    @foreach ($plans as $plan)
                        <option value="{{ $plan->id }}" {{ (string) old('plan_id') === (string) $plan->id ? 'selected' : '' }}>{{ $plan->name }} ({{ Label::lower($plan->service->value) }}, {{ \App\Support\Money::display($plan->price_minor, $plan->currency) }})</option>
                    @endforeach
                </select>
                <input aria-label="{{ __('Price, e.g. 150.00') }}" class="field" type="text" name="price" value="{{ old('price') }}" inputmode="decimal" placeholder="{{ __('Price, e.g. 150.00') }}" required>
                <label class="flex gap-xs"><input type="checkbox" name="is_available" value="1" checked> {{ __('Available') }}</label>
                <input aria-label="{{ __('Reason (optional)') }}" class="field" type="text" name="reason" value="{{ old('reason') }}" maxlength="500" placeholder="{{ __('Reason (optional)') }}">
                <button type="submit" class="btn-gold btn-compact">{{ __('Save price') }}</button>
            </form>
        </div>
    </x-card>

    <x-card :title="__('Coach prices')">
        <x-table>
            <thead>
                <tr><th>#</th><th>{{ __('Coach') }}</th><th>{{ __('Plan') }}</th><th>{{ __('Plan price') }}</th><th>{{ __('Coach price') }}</th><th>{{ __('Available') }}</th><th>{{ __('State') }}</th><th>{{ __('Action') }}</th></tr>
            </thead>
            <tbody>
                @forelse ($prices as $row)
                    <tr>
                        <td>{{ $row->id }}</td>
                        <td>{{ $row->coach?->name }}</td>
                        <td>{{ $row->plan?->name }} ({{ Label::lower($row->plan?->service?->value) }})</td>
                        <td>{{ $row->plan ? \App\Support\Money::display($row->plan->price_minor, $row->plan->currency) : '' }}</td>
                        <td>{{ $row->plan ? \App\Support\Money::display($row->price_minor, $row->plan->currency) : $row->price_minor }}</td>
                        <td>{{ $row->is_available ? __('Yes') : __('No') }}</td>
                        <td><span class="badge {{ $row->deactivated_at ? 'badge-inactive' : 'badge-active' }}">{{ $row->deactivated_at ? __('History') : __('Active') }}</span></td>
                        <td>
                            @if (! $row->deactivated_at)
                                <form class="flex gap-xs" action="{{ route('admin.coach-prices.deactivate', $row->id) }}" method="POST">
                                    @csrf
                                    <input aria-label="{{ __('Reason') }}" class="field field-compact" type="text" name="reason" maxlength="500" placeholder="{{ __('Reason') }}">
                                    <button type="submit" class="btn-outline btn-xs">{{ __('Remove') }}</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <x-table-empty :cols="8">{{ __('No coach-specific prices yet.') }}</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
        <x-pager :paginator="$prices" />
    </x-card>
@endsection
