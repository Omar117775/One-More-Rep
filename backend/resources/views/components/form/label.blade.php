{{-- Visible label; the asterisk is decorative, the control itself carries `required`. --}}
@props(['for' => null, 'required' => false])
<label {{ $attributes->class('form-label')->merge(['for' => $for]) }}>{{ $slot }}@if ($required)<span class="form-required" aria-hidden="true">*</span>@endif</label>
