@extends('layouts.dashboard')

@section('title', $plan ? 'Edit Plan' : 'New Plan')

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
            <div class="table-title">{{ $plan ? 'Edit '.$plan->name : 'New subscription plan' }}</div>
            <a href="{{ route('admin.subscription-plans') }}" class="btn-outline btn-compact">Back to plans</a>
        </div>
        <div class="p-lg">
            <x-form-errors />
            <form class="flex flex-col gap-sm maxw-md" action="{{ $plan ? route('admin.subscription-plans.update', $plan->id) : route('admin.subscription-plans.store') }}" method="POST">
                @csrf
                @if ($plan)
                    @method('PUT')
                @endif
                <input aria-label="Plan name" class="field" type="text" name="name" value="{{ old('name', $plan?->name) }}" required minlength="2" maxlength="120" placeholder="Plan name">
                <textarea aria-label="Description (optional)" class="field" name="description" rows="3" maxlength="2000" placeholder="Description (optional)">{{ old('description', $plan?->description) }}</textarea>
                @if ($plan)
                    <div class="fs-secondary"><span class="text-muted">Account type:</span> <span class="badge badge-gold">{{ ucfirst($plan->account_type->value) }}</span> (cannot be changed)</div>
                @else
                    <select aria-label="Account type" class="field" name="account_type" required>
                        <option value="">Account type</option>
                        @foreach ($accountTypes as $type)
                            <option value="{{ $type }}" {{ $selectedType === $type ? 'selected' : '' }}>{{ ucfirst($type) }}</option>
                        @endforeach
                    </select>
                @endif
                <select aria-label="Service" class="field" name="service">
                    <option value="">Platform plan (no coaching service)</option>
                    @foreach ($services as $service)
                        <option value="{{ $service }}" {{ $selectedService === $service ? 'selected' : '' }}>{{ ucfirst($service) }} coaching (trainee plans only)</option>
                    @endforeach
                </select>
                <div class="flex gap-compact">
                    <input aria-label="Duration" class="field flex-1" type="number" name="duration_value" value="{{ old('duration_value', $plan?->duration_value) }}" required min="1" max="3650" placeholder="Duration">
                    <select aria-label="Duration unit" class="field flex-1" name="duration_unit" required>
                        @foreach ($durationUnits as $unit)
                            <option value="{{ $unit }}" {{ $selectedUnit === $unit ? 'selected' : '' }}>{{ ucfirst($unit) }}</option>
                        @endforeach
                    </select>
                </div>
                <input aria-label="Price in EGP (e.g. 650.00)" class="field" type="text" name="price" value="{{ $priceValue }}" required inputmode="decimal" pattern="\d+(\.\d{1,2})?" placeholder="Price in EGP (e.g. 650.00)">
                @if ($platformPlan)
                    <fieldset class="flex flex-col gap-xs">
                        <legend class="fs-secondary">Included features (platform trainee plans: at least one)</legend>
                        <input type="hidden" name="includes_workout" value="0">
                        <label class="flex gap-xs"><input type="checkbox" name="includes_workout" value="1" {{ $includesWorkout ? 'checked' : '' }}> Workout (own programs, custom exercises, schedule, AI workout plans)</label>
                        <input type="hidden" name="includes_nutrition" value="0">
                        <label class="flex gap-xs"><input type="checkbox" name="includes_nutrition" value="1" {{ $includesNutrition ? 'checked' : '' }}> Nutrition (own nutrition plans, AI nutrition plans)</label>
                    </fieldset>
                    <textarea aria-label="Payment instructions shown to the trainee before activation (plain text, optional, up to 4000 characters)" class="field" name="payment_instructions" rows="5" maxlength="4000" placeholder="Payment instructions shown to the trainee before activation (plain text, optional, up to 4000 characters)">{{ old('payment_instructions', $plan?->payment_instructions) }}</textarea>
                    <p class="text-muted fs-label">Platform trainee plans are sold in days (1 to 730). The trainee pays outside the app, receives an activation code from the administrator, and redeems it. Instructions are shown verbatim as plain text.</p>
                @endif
                <p class="text-muted fs-label">A coaching service plan is bought by a trainee for one specific coach and grants that service for the period; it never grants a platform subscription. The service cannot be changed once a payment or subscription exists. Prices are global per service, not per coach.</p>
                <p class="text-muted fs-label">Limits: up to 3650 days, 120 months or 10 years. Changing a plan never changes existing subscriptions; they keep the name, duration and price they were created with.</p>
                <button type="submit" class="btn-gold btn-compact">{{ $plan ? 'Save changes' : 'Create plan' }}</button>
            </form>
        </div>
    </x-card>
@endsection
