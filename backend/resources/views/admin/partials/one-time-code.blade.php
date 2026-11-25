@if (! empty($activationCode))
    <x-alert type="success">
        <div class="fw-bold mb-xs">{{ __('Activation code (shown once)') }}</div>
        <div class="mono code-display">{{ $activationCode }}</div>
        <div class="fs-label mt-xs">{{ __('Copy it now and send it to the trainee. It is not stored and cannot be shown again.') }}</div>
    </x-alert>
@endif
