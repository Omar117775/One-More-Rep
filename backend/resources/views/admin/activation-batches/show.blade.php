@extends('layouts.dashboard')

@section('title', 'Batch #'.$batch->id)

@section('content')
    <x-form-errors />

    <x-card class="mb-lg">
        <div class="table-header">
            <div class="table-title">Batch #{{ $batch->id }} - {{ $batch->plan?->name }}</div>
            <a href="{{ route('admin.activation-batches') }}" class="btn-outline btn-compact">Back to batches</a>
        </div>
        <div class="p-lg flex flex-col gap-xs">
            <div><span class="text-muted">Quantity:</span> {{ $batch->quantity }}</div>
            <div><span class="text-muted">Expires (UTC):</span> {{ $batch->expires_at?->utc()->format('Y-m-d H:i') ?? 'Never' }}</div>
            <div><span class="text-muted">Created by:</span> {{ $batch->creator?->name }} on {{ $batch->created_at->utc()->format('Y-m-d H:i') }} UTC</div>
            @if ($batch->note)
                <div><span class="text-muted">Note:</span> {{ $batch->note }}</div>
            @endif
            <div class="flex gap-md flex-wrap">
                <span>Unused: <strong>{{ $batch->counts['unused'] }}</strong></span>
                <span>Redeemed: <strong>{{ $batch->counts['redeemed'] }}</strong></span>
                <span>Expired: <strong>{{ $batch->counts['expired'] }}</strong></span>
                <span>Revoked: <strong>{{ $batch->counts['revoked'] }}</strong></span>
            </div>
            <div class="flex gap-sm flex-wrap">
                <a href="{{ route('admin.activation-codes', ['batch_id' => $batch->id]) }}" class="btn-outline btn-compact">Browse codes</a>
                @if ($batch->counts['unused'] > 0)
                    <form action="{{ route('admin.activation-codes.export') }}" method="POST">
                        @csrf
                        <input type="hidden" name="batch_id" value="{{ $batch->id }}">
                        <button type="submit" class="btn-gold btn-compact">Export unused codes (CSV)</button>
                    </form>
                @endif
            </div>
        </div>
    </x-card>

    @if ($batch->counts['unused'] > 0 || $batch->counts['expired'] > 0)
        <x-card title="Revoke all unused codes of this batch">
            <div class="p-lg">
                <form class="flex gap-sm flex-wrap" action="{{ route('admin.activation-codes.bulk-revoke') }}" method="POST">
                    @csrf
                    <input type="hidden" name="batch_id" value="{{ $batch->id }}">
                    <input aria-label="Reason" class="field" type="text" name="reason" required minlength="3" maxlength="1000" placeholder="Reason">
                    <button type="submit" class="btn-outline btn-compact">Revoke unused codes</button>
                </form>
            </div>
        </x-card>
    @endif
@endsection
