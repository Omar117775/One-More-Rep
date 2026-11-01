@extends('layouts.dashboard')

@section('title', $plan ? 'Edit Plan' : 'New Plan')

@section('content')
    @php
        $fieldStyle = 'padding: 8px 14px; background: #0d0d0d; border: 1px solid rgba(255, 255, 255, 0.15); border-radius: 6px; color: var(--warm-white); font-size: 13px;';
        $selectedType = old('account_type', $plan?->account_type?->value);
        $selectedUnit = old('duration_unit', $plan?->duration_unit?->value ?? 'months');
        $priceValue = old('price', $plan ? sprintf('%d.%02d', intdiv($plan->price_minor, 100), $plan->price_minor % 100) : '');
    @endphp

    <div class="table-card">
        <div class="table-header">
            <div class="table-title">{{ $plan ? 'Edit '.$plan->name : 'New subscription plan' }}</div>
            <a href="{{ route('admin.subscription-plans') }}" class="btn-outline" style="padding: 8px 14px;">Back to plans</a>
        </div>
        <div style="padding: 24px;">
            @if ($errors->any())
                <div class="alert alert-error">
                    @foreach ($errors->all() as $error)
                        <div>{{ $error }}</div>
                    @endforeach
                </div>
            @endif
            <form action="{{ $plan ? route('admin.subscription-plans.update', $plan->id) : route('admin.subscription-plans.store') }}" method="POST" style="display: flex; flex-direction: column; gap: 12px; max-width: 420px;">
                @csrf
                @if ($plan)
                    @method('PUT')
                @endif
                <input type="text" name="name" value="{{ old('name', $plan?->name) }}" required minlength="2" maxlength="120" placeholder="Plan name" style="{{ $fieldStyle }}">
                <textarea name="description" rows="3" maxlength="2000" placeholder="Description (optional)" style="{{ $fieldStyle }}">{{ old('description', $plan?->description) }}</textarea>
                @if ($plan)
                    <div style="font-size: 13px;"><span style="color: var(--neutral-gray);">Account type:</span> <span class="badge badge-gold">{{ ucfirst($plan->account_type->value) }}</span> (cannot be changed)</div>
                @else
                    <select name="account_type" required style="{{ $fieldStyle }}">
                        <option value="">Account type</option>
                        @foreach ($accountTypes as $type)
                            <option value="{{ $type }}" {{ $selectedType === $type ? 'selected' : '' }}>{{ ucfirst($type) }}</option>
                        @endforeach
                    </select>
                @endif
                <div style="display: flex; gap: 8px;">
                    <input type="number" name="duration_value" value="{{ old('duration_value', $plan?->duration_value) }}" required min="1" max="3650" placeholder="Duration" style="{{ $fieldStyle }} flex: 1;">
                    <select name="duration_unit" required style="{{ $fieldStyle }} flex: 1;">
                        @foreach ($durationUnits as $unit)
                            <option value="{{ $unit }}" {{ $selectedUnit === $unit ? 'selected' : '' }}>{{ ucfirst($unit) }}</option>
                        @endforeach
                    </select>
                </div>
                <input type="text" name="price" value="{{ $priceValue }}" required inputmode="decimal" pattern="\d+(\.\d{1,2})?" placeholder="Price in EGP (e.g. 650.00)" style="{{ $fieldStyle }}">
                <p style="color: var(--neutral-gray); font-size: 12.5px;">Limits: up to 3650 days, 120 months or 10 years. Changing a plan never changes existing subscriptions; they keep the name, duration and price they were created with.</p>
                <button type="submit" class="btn-gold" style="padding: 8px 14px;">{{ $plan ? 'Save changes' : 'Create plan' }}</button>
            </form>
        </div>
    </div>
@endsection
