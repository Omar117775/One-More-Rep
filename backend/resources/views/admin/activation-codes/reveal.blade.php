@extends('layouts.dashboard')

@section('title', 'Activation code')

@section('content')
    <x-card>
        <div class="table-header">
            <div class="table-title">Activation code #{{ $code->id }} - {{ $code->plan?->name }}</div>
            <a href="{{ route('admin.activation-codes', ['batch_id' => $code->batch_id]) }}" class="btn-outline btn-compact">Back to codes</a>
        </div>
        <div class="p-lg flex flex-col gap-sm maxw-md">
            <label class="fs-secondary" for="plain-code">Select the code and copy it. This view is audited and the code is not stored in your browser history.</label>
            <input id="plain-code" class="field mono code-display" type="text" readonly value="{{ $plain }}" autocomplete="off">
            <p class="text-muted fs-label">Unused, not tied to any account. The first account that redeems it receives the plan.</p>
        </div>
    </x-card>
@endsection
