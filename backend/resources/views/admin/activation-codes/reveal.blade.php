@extends('layouts.dashboard')

@section('title', __('Activation code'))

@section('content')
    <x-card>
        <div class="table-header">
            <div class="table-title">{{ __('Activation code #:id - :name', ['id' => $code->id, 'name' => $code->plan?->name]) }}</div>
            <a href="{{ route('admin.activation-codes', ['batch_id' => $code->batch_id]) }}" class="btn-outline btn-compact">{{ __('Back to codes') }}</a>
        </div>
        <div class="p-lg flex flex-col gap-sm maxw-md">
            <label class="fs-secondary" for="plain-code">{{ __('Select the code and copy it. This view is audited and the code is not stored in your browser history.') }}</label>
            <input id="plain-code" class="field mono code-display" type="text" readonly value="{{ $plain }}" autocomplete="off">
            <p class="text-muted fs-label">{{ __('Unused, not tied to any account. The first account that redeems it receives the plan.') }}</p>
        </div>
    </x-card>
@endsection
