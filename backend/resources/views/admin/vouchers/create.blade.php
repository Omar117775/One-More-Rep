@extends('layouts.dashboard')

@section('title', __('New voucher'))

@section('content')
    <x-form-errors />

    <x-card :title="__('New discount voucher')">
        <div class="p-lg">
            <p class="text-muted fs-secondary mb-md">
                {{ __('Leave the code empty to generate one. Codes use letters, digits and dashes and are stored in upper case.') }}
            </p>
            <form action="{{ route('admin.vouchers.store') }}" method="POST" class="flex flex-col gap-sm">
                @csrf
                <div class="flex flex-col gap-sm maxw-lg">
                    <label class="fs-label" for="voucher-code">{{ __('Code (optional)') }}</label>
                    <input id="voucher-code" class="field" type="text" name="code" value="{{ old('code') }}" maxlength="32" placeholder="{{ __('Generated if empty') }}">
                </div>
                @include('admin.vouchers._fields', ['voucher' => null])
                <div class="flex gap-sm">
                    <button type="submit" class="btn-gold">{{ __('Create voucher') }}</button>
                    <a href="{{ route('admin.vouchers') }}" class="btn-outline">{{ __('Cancel') }}</a>
                </div>
            </form>
        </div>
    </x-card>
@endsection
