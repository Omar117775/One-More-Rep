@if (! empty($activationCode))
    <div class="alert alert-success" role="alert">
        <div style="font-weight: 700; margin-bottom: 6px;">Activation code (shown once)</div>
        <div style="font-family: monospace; font-size: 18px; letter-spacing: 1px; user-select: all;">{{ $activationCode }}</div>
        <div style="font-size: 12px; margin-top: 6px;">Copy it now and send it to the trainee. It is not stored and cannot be shown again.</div>
    </div>
@endif
