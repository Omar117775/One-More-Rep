@extends('layouts.dashboard')

@section('title', __('Batch #:id', ['id' => $batch->id]))

@section('content')
    <x-form-errors />

    <x-card class="mb-lg">
        <div class="table-header">
            <div class="table-title">{{ __('Batch #:id - :name', ['id' => $batch->id, 'name' => $batch->plan?->name]) }}</div>
            <a href="{{ route('admin.activation-batches') }}" class="btn-outline btn-compact">{{ __('Back to batches') }}</a>
        </div>
        <div class="p-lg flex flex-col gap-xs">
            <div><span class="text-muted">{{ __('Quantity:') }}</span> {{ $batch->quantity }}</div>
            <div><span class="text-muted">{{ __('Expires (UTC):') }}</span> {{ $batch->expires_at?->utc()->format('Y-m-d H:i') ?? __('Never') }}</div>
            <div><span class="text-muted">{{ __('Created by:') }}</span> {{ __(':name on :utc UTC', ['name' => $batch->creator?->name, 'utc' => $batch->created_at->utc()->format('Y-m-d H:i')]) }}</div>
            @if ($batch->note)
                <div><span class="text-muted">{{ __('Note:') }}</span> {{ $batch->note }}</div>
            @endif
            <div class="flex gap-md flex-wrap">
                <span>{{ __('Unused:') }} <strong>{{ $batch->counts['unused'] }}</strong></span>
                <span>{{ __('Redeemed:') }} <strong>{{ $batch->counts['redeemed'] }}</strong></span>
                <span>{{ __('Expired:') }} <strong>{{ $batch->counts['expired'] }}</strong></span>
                <span>{{ __('Revoked:') }} <strong>{{ $batch->counts['revoked'] }}</strong></span>
            </div>
            <div class="flex gap-sm flex-wrap">
                <a href="{{ route('admin.activation-codes', ['batch_id' => $batch->id]) }}" class="btn-outline btn-compact">{{ __('Browse codes') }}</a>
                @if ($batch->counts['unused'] > 0)
                    <form action="{{ route('admin.activation-codes.export') }}" method="POST">
                        @csrf
                        <input type="hidden" name="batch_id" value="{{ $batch->id }}">
                        <button type="submit" class="btn-gold btn-compact">{{ __('Export unused codes (CSV)') }}</button>
                    </form>
                @endif
            </div>
        </div>
    </x-card>

    @if ($batch->counts['unused'] > 0 || $batch->counts['expired'] > 0)
        <x-card :title="__('Revoke all unused codes of this batch')">
            <div class="p-lg">
                <form class="flex gap-sm flex-wrap" action="{{ route('admin.activation-codes.bulk-revoke') }}" method="POST">
                    @csrf
                    <input type="hidden" name="batch_id" value="{{ $batch->id }}">
                    <input aria-label="{{ __('Reason') }}" class="field" type="text" name="reason" required minlength="3" maxlength="1000" placeholder="{{ __('Reason') }}">
                    <button type="submit" class="btn-outline btn-compact">{{ __('Revoke unused codes') }}</button>
                </form>
            </div>
        </x-card>
    @endif
@endsection
