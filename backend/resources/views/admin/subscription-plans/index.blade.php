@extends('layouts.dashboard')

@section('title', __('Subscription Plans'))

@section('content')
    <x-card :title="__('Subscription plans')">
        <x-slot:actions>
            <x-filter-bar :action="route('admin.subscription-plans')" class="gap-compact">
                <select aria-label="{{ __('Account type') }}" class="field" name="account_type">
                    <option value="">{{ __('Coach and trainee plans') }}</option>
                    @foreach ($accountTypes as $type)
                        <option value="{{ $type }}" {{ ($filters['account_type'] ?? '') === $type ? 'selected' : '' }}>{{ __(':type plans', ['type' => Label::of($type)]) }}</option>
                    @endforeach
                </select>
                <select aria-label="{{ __('Service') }}" class="field" name="service">
                    <option value="">{{ __('Platform and service plans') }}</option>
                    <option value="platform" {{ ($filters['service'] ?? '') === 'platform' ? 'selected' : '' }}>{{ __('Platform plans') }}</option>
                    @foreach ($services as $service)
                        <option value="{{ $service }}" {{ ($filters['service'] ?? '') === $service ? 'selected' : '' }}>{{ __(':service coaching plans', ['service' => Label::of($service)]) }}</option>
                    @endforeach
                </select>
                <select aria-label="{{ __('Status') }}" class="field" name="status">
                    <option value="">{{ __('Active and inactive') }}</option>
                    <option value="active" {{ ($filters['status'] ?? '') === 'active' ? 'selected' : '' }}>{{ __('Active') }}</option>
                    <option value="inactive" {{ ($filters['status'] ?? '') === 'inactive' ? 'selected' : '' }}>{{ __('Inactive') }}</option>
                </select>
                <button type="submit" class="btn-outline">{{ __('Filter') }}</button>
                <a href="{{ route('admin.subscription-plans.create') }}" class="btn-gold btn-compact">{{ __('New plan') }}</a>
            </x-filter-bar>
        
        </x-slot:actions>
        <x-table>
            <thead>
                <tr><th>{{ __('Name') }}</th><th>{{ __('Account type') }}</th><th>{{ __('Service') }}</th><th>{{ __('Duration') }}</th><th>{{ __('Price') }}</th><th>{{ __('Features') }}</th><th>{{ __('Status') }}</th><th>{{ __('Action') }}</th></tr>
            </thead>
            <tbody>
                @forelse ($plans as $plan)
                    <tr>
                        <td>
                            <a href="{{ route('admin.subscription-plans.show', $plan->id) }}"><strong>{{ $plan->name }}</strong></a>
                            @if ($plan->description)
                                <div class="text-muted fs-label">{{ \Illuminate\Support\Str::limit($plan->description, 80) }}</div>
                            @endif
                        </td>
                        <td><span class="badge badge-gold">{{ Label::of($plan->account_type->value) }}</span></td>
                        <td>{{ $plan->service ? Label::of($plan->service->value).' coaching' : __('Platform') }}</td>
                        <td>{{ $plan->duration_value }} {{ Label::lower($plan->duration_unit->value) }}</td>
                        <td>{{ \App\Support\Money::display($plan->price_minor, $plan->currency) }}</td>
                        <td>
                            @if ($plan->isPlatformTraineePlan())
                                {{ collect([$plan->includes_workout ? __('Workout') : null, $plan->includes_nutrition ? __('Nutrition') : null])->filter()->implode(' + ') }}
                            @else
                                —
                            @endif
                        </td>
                        <td><span class="badge {{ $plan->is_active ? 'badge-active' : 'badge-inactive' }}">{{ $plan->is_active ? __('Active') : __('Inactive') }}</span></td>
                        <td class="flex gap-xs">
                            <a href="{{ route('admin.subscription-plans.edit', $plan->id) }}" class="btn-outline btn-xs">{{ __('Edit') }}</a>
                            <form action="{{ route('admin.subscription-plans.'.($plan->is_active ? 'deactivate' : 'activate'), $plan->id) }}" method="POST">
                                @csrf
                                @if ($plan->is_active && $plan->isPlatformTraineePlan())
                                    <label class="flex gap-xs fs-label"><input type="checkbox" name="revoke_unused_codes" value="1"> {{ __('Also revoke unused codes') }}</label>
                                    <input aria-label="{{ __('Reason (if revoking)') }}" class="field field-compact" type="text" name="reason" maxlength="1000" placeholder="{{ __('Reason (if revoking)') }}">
                                @endif
                                <button type="submit" class="btn-outline btn-xs">{{ $plan->is_active ? __('Deactivate') : __('Activate') }}</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <x-table-empty :cols="8">{{ __('No subscription plans yet. Create the first one.') }}</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
        <x-pager :paginator="$plans" />
    </x-card>
@endsection
