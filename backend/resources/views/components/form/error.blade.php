{{-- First validation error of one field (dot notation: days.0.name). role="alert" is left to the summary (x-form-errors). --}}
@props(['name', 'id' => null])
@php($message = isset($errors) ? $errors->first($name) : null)
@if ($message)
    <p {{ $attributes->class('form-error')->merge(['id' => $id]) }}>{{ $message }}</p>
@endif
