@extends('layouts.dashboard')

@section('title', $plan ? 'Edit Plan' : 'New Plan')

@section('content')
    @php
        $selectedType = old('account_type', $plan?->account_type?->value);
        $selectedUnit = old('duration_unit', $plan?->duration_unit?->value ?? 'months');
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
                <input class="field" type="text" name="name" value="{{ old('name', $plan?->name) }}" required minlength="2" maxlength="120" placeholder="Plan name">
                <textarea class="field" name="description" rows="3" maxlength="2000" placeholder="Description (optional)">{{ old('description', $plan?->description) }}</textarea>
                @if ($plan)
                    <div class="fs-secondary"><span class="text-muted">Account type:</span> <span class="badge badge-gold">{{ ucfirst($plan->account_type->value) }}</span> (cannot be changed)</div>
                @else
                    <select class="field" name="account_type" required>
                        <option value="">Account type</option>
                        @foreach ($accountTypes as $type)
                            <option value="{{ $type }}" {{ $selectedType === $type ? 'selected' : '' }}>{{ ucfirst($type) }}</option>
                        @endforeach
                    </select>
                @endif
                <div class="flex gap-compact">
                    <input class="field flex-1" type="number" name="duration_value" value="{{ old('duration_value', $plan?->duration_value) }}" required min="1" max="3650" placeholder="Duration">
                    <select class="field flex-1" name="duration_unit" required>
                        @foreach ($durationUnits as $unit)
                            <option value="{{ $unit }}" {{ $selectedUnit === $unit ? 'selected' : '' }}>{{ ucfirst($unit) }}</option>
                        @endforeach
                    </select>
                </div>
                <input class="field" type="text" name="price" value="{{ $priceValue }}" required inputmode="decimal" pattern="\d+(\.\d{1,2})?" placeholder="Price in EGP (e.g. 650.00)">
                <p class="text-muted fs-label">Limits: up to 3650 days, 120 months or 10 years. Changing a plan never changes existing subscriptions; they keep the name, duration and price they were created with.</p>
                <button type="submit" class="btn-gold btn-compact">{{ $plan ? 'Save changes' : 'Create plan' }}</button>
            </form>
        </div>
    </x-card>
@endsection
