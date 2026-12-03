{{-- First validation error of one field (dot notation: days.0.name), from the default or a named error bag. role="alert" is left to the summary (x-form-errors). --}}
@props(['name', 'id' => null, 'bag' => 'default'])
@php($message = isset($errors) ? $errors->getBag($bag)->first($name) : null)
@if ($message)
    <p {{ $attributes->class('form-error')->merge(['id' => $id]) }}>{{ $message }}</p>
@endif
