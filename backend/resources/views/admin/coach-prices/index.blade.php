@extends('layouts.dashboard')

@section('title', __('Coach Prices'))

@section('content')
    <x-form-errors />

    <x-card :title="__('Set a coach-specific price')" class="mb-lg">
        <div class="p-lg">
            <p class="text-muted fs-secondary mb-md">
                {{ __('Overrides the price of a coaching service plan for one coach. Changes are kept as history. Untick "available" to stop trainees buying that plan for this coach. Remove the override to use the plan price again.') }}
            </p>
            <form class="form-stack maxw-lg" action="{{ route('admin.coach-prices.store') }}" method="POST">
                @csrf
                <div class="form-row">
                    <x-form.select name="coach_id" :label="__('Coach')" :placeholder="__('Select coach')" required
                        :options="$coaches->mapWithKeys(fn ($coach) => [$coach->id => $coach->name])->all()" />
                    <x-form.select name="plan_id" :label="__('Plan')" :placeholder="__('Select service plan')" required
                        :options="$plans->mapWithKeys(fn ($plan) => [$plan->id => $plan->name.' ('.Label::lower($plan->service->value).', '.\App\Support\Money::display($plan->price_minor, $plan->currency).')'])->all()" />
                </div>
                <div class="form-row">
                    <x-form.input name="price" :label="__('Price, e.g. 150.00')" inputmode="decimal" required />
                    <x-form.input name="reason" :label="__('Reason (optional)')" maxlength="500" />
                </div>
                <x-form.checkbox name="is_available" :label="__('Available')" checked />
                <div class="form-actions"><button type="submit" class="btn-gold btn-compact">{{ __('Save price') }}</button></div>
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
