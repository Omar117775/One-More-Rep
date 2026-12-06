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
            <form class="form-stack maxw-md" action="{{ $plan ? route('admin.subscription-plans.update', $plan->id) : route('admin.subscription-plans.store') }}" method="POST">
                @csrf
                @if ($plan)
                    @method('PUT')
                @endif
                <x-form.input name="name" :label="__('Plan name')" :value="$plan?->name" required minlength="2" maxlength="120" />
                <x-form.textarea name="description" :label="__('Description (optional)')" :value="$plan?->description" rows="3" maxlength="2000" />
                @if ($plan)
                    <div class="fs-secondary"><span class="text-muted">{{ __('Account type:') }}</span> <span class="badge badge-gold">{{ Label::of($plan->account_type->value) }}</span> {{ __('(cannot be changed)') }}</div>
                @else
                    <x-form.select name="account_type" :label="__('Account type')" :placeholder="__('Account type')" :options="collect($accountTypes)->mapWithKeys(fn ($type) => [$type => Label::of($type)])->all()" :selected="$selectedType" :old="false" required />
                @endif
                <x-form.select name="service" :label="__('Service')" :placeholder="__('Platform plan (no coaching service)')" :options="collect($services)->mapWithKeys(fn ($service) => [$service => __(':service coaching (trainee plans only)', ['service' => Label::of($service)])])->all()" :selected="$selectedService" :old="false" />
                <div class="form-row">
                    <x-form.input name="duration_value" type="number" :label="__('Duration')" :value="$plan?->duration_value" required min="1" max="3650" />
                    <x-form.select name="duration_unit" :label="__('Duration unit')" :options="collect($durationUnits)->mapWithKeys(fn ($unit) => [$unit => Label::of($unit)])->all()" :selected="$selectedUnit" :old="false" required />
                </div>
                <x-form.input name="price" :label="__('Price in EGP (e.g. 650.00)')" :value="$priceValue" :old="false" required inputmode="decimal" pattern="\d+(\.\d{1,2})?" />
                @if ($platformPlan)
                    <fieldset class="form-group form-fieldset">
                        <legend class="form-label">{{ __('Included features (platform trainee plans: at least one)') }}</legend>
                        <x-form.checkbox name="includes_workout" unchecked="0" :checked="$includesWorkout" :label="__('Workout (own programs, custom exercises, schedule, AI workout plans)')" />
                        <x-form.checkbox name="includes_nutrition" unchecked="0" :checked="$includesNutrition" :label="__('Nutrition (own nutrition plans, AI nutrition plans)')" />
                    </fieldset>
                    <x-form.textarea name="payment_instructions" :label="__('Payment instructions shown to the trainee before activation (plain text, optional, up to 4000 characters)')" :value="$plan?->payment_instructions" rows="5" maxlength="4000"
                        :help="__('Platform trainee plans are sold in days (1 to 730). Trainees buy online at checkout. In testing, the mock gateway (labelled TEST) completes the payment; a 100% voucher activates the plan without contacting any gateway. Instructions are shown verbatim as plain text.')" />
                @endif
                <x-form.help>{{ __('A coaching service plan is bought by a trainee for one specific coach and grants that service for the period; it never grants a platform subscription. The service cannot be changed once a payment or subscription exists. Prices are global per service, not per coach.') }}</x-form.help>
                <x-form.help>{{ __('Limits: up to 3650 days, 120 months or 10 years. Changing a plan never changes existing subscriptions; they keep the name, duration and price they were created with.') }}</x-form.help>
                <div class="form-actions">
                    <button type="submit" class="btn-gold btn-compact">{{ $plan ? __('Save changes') : __('Create plan') }}</button>
                </div>
            </form>
        </div>
    </x-card>
@endsection
