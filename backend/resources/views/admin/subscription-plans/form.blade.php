@extends('layouts.dashboard')

@section('title', $plan ? __('Edit Plan') : __('New Plan'))

@section('content')
    @php
        $selectedType = old('account_type', $plan?->account_type?->value);
        $selectedService = old('service', $plan?->service?->value);
        $selectedUnit = old('duration_unit', $plan?->duration_unit?->value ?? 'days');
        $platformPlan = ! $plan || ($plan->isPlatformTraineePlan());
        $includesWorkout = (bool) old('includes_workout', $plan ? $plan->includes_workout : true);
        $includesNutrition = (bool) old('includes_nutrition', $plan ? $plan->includes_nutrition : true);
        $priceValue = old('price', $plan ? sprintf('%d.%02d', intdiv($plan->price_minor, 100), $plan->price_minor % 100) : '');
    @endphp

    <x-card>
        <div class="table-header">
            <div class="table-title">{{ $plan ? __('Edit :name', ['name' => $plan->name]) : __('New subscription plan') }}</div>
            <a href="{{ route('admin.subscription-plans') }}" class="btn-outline btn-compact">{{ __('Back to plans') }}</a>
        </div>
        <div class="p-lg">
            <x-form-errors />
            <form class="flex flex-col gap-sm maxw-md" action="{{ $plan ? route('admin.subscription-plans.update', $plan->id) : route('admin.subscription-plans.store') }}" method="POST">
                @csrf
                @if ($plan)
                    @method('PUT')
                @endif
                <input aria-label="{{ __('Plan name') }}" class="field" type="text" name="name" value="{{ old('name', $plan?->name) }}" required minlength="2" maxlength="120" placeholder="{{ __('Plan name') }}">
                <textarea aria-label="{{ __('Description (optional)') }}" class="field" name="description" rows="3" maxlength="2000" placeholder="{{ __('Description (optional)') }}">{{ old('description', $plan?->description) }}</textarea>
                @if ($plan)
                    <div class="fs-secondary"><span class="text-muted">{{ __('Account type:') }}</span> <span class="badge badge-gold">{{ Label::of($plan->account_type->value) }}</span> {{ __('(cannot be changed)') }}</div>
                @else
                    <select aria-label="{{ __('Account type') }}" class="field" name="account_type" required>
                        <option value="">{{ __('Account type') }}</option>
                        @foreach ($accountTypes as $type)
                            <option value="{{ $type }}" {{ $selectedType === $type ? 'selected' : '' }}>{{ Label::of($type) }}</option>
                        @endforeach
                    </select>
                @endif
                <select aria-label="{{ __('Service') }}" class="field" name="service">
                    <option value="">{{ __('Platform plan (no coaching service)') }}</option>
                    @foreach ($services as $service)
                        <option value="{{ $service }}" {{ $selectedService === $service ? 'selected' : '' }}>{{ __(':service coaching (trainee plans only)', ['service' => Label::of($service)]) }}</option>
                    @endforeach
                </select>
                <div class="flex gap-compact">
                    <input aria-label="{{ __('Duration') }}" class="field flex-1" type="number" name="duration_value" value="{{ old('duration_value', $plan?->duration_value) }}" required min="1" max="3650" placeholder="{{ __('Duration') }}">
                    <select aria-label="{{ __('Duration unit') }}" class="field flex-1" name="duration_unit" required>
                        @foreach ($durationUnits as $unit)
                            <option value="{{ $unit }}" {{ $selectedUnit === $unit ? 'selected' : '' }}>{{ Label::of($unit) }}</option>
                        @endforeach
                    </select>
                </div>
                <input aria-label="{{ __('Price in EGP (e.g. 650.00)') }}" class="field" type="text" name="price" value="{{ $priceValue }}" required inputmode="decimal" pattern="\d+(\.\d{1,2})?" placeholder="{{ __('Price in EGP (e.g. 650.00)') }}">
                @if ($platformPlan)
                    <fieldset class="flex flex-col gap-xs">
                        <legend class="fs-secondary">{{ __('Included features (platform trainee plans: at least one)') }}</legend>
                        <input type="hidden" name="includes_workout" value="0">
                        <label class="flex gap-xs"><input type="checkbox" name="includes_workout" value="1" {{ $includesWorkout ? 'checked' : '' }}> {{ __('Workout (own programs, custom exercises, schedule, AI workout plans)') }}</label>
                        <input type="hidden" name="includes_nutrition" value="0">
                        <label class="flex gap-xs"><input type="checkbox" name="includes_nutrition" value="1" {{ $includesNutrition ? 'checked' : '' }}> {{ __('Nutrition (own nutrition plans, AI nutrition plans)') }}</label>
                    </fieldset>
                    <textarea aria-label="{{ __('Payment instructions shown to the trainee before activation (plain text, optional, up to 4000 characters)') }}" class="field" name="payment_instructions" rows="5" maxlength="4000" placeholder="{{ __('Payment instructions shown to the trainee before activation (plain text, optional, up to 4000 characters)') }}">{{ old('payment_instructions', $plan?->payment_instructions) }}</textarea>
                    <p class="text-muted fs-label">{{ __('Platform trainee plans are sold in days (1 to 730). The trainee pays outside the app, receives an activation code from the administrator, and redeems it. Instructions are shown verbatim as plain text.') }}</p>
                @endif
                <p class="text-muted fs-label">{{ __('A coaching service plan is bought by a trainee for one specific coach and grants that service for the period; it never grants a platform subscription. The service cannot be changed once a payment or subscription exists. Prices are global per service, not per coach.') }}</p>
                <p class="text-muted fs-label">{{ __('Limits: up to 3650 days, 120 months or 10 years. Changing a plan never changes existing subscriptions; they keep the name, duration and price they were created with.') }}</p>
                <button type="submit" class="btn-gold btn-compact">{{ $plan ? __('Save changes') : __('Create plan') }}</button>
            </form>
        </div>
    </x-card>
@endsection
