@extends('layouts.dashboard')

@section('title', __('User Activation'))

@section('content')
    <x-form-errors />

    <x-card class="mb-lg">
        <div class="table-header">
            <div class="table-title">{{ __('Activation: :name', ['name' => $user->name]) }}</div>
            <a href="{{ route('admin.users.show', $user->id) }}" class="btn-outline btn-compact">{{ __('Back to user') }}</a>
        </div>
        <div class="p-lg flex flex-col gap-sm fs-body">
            <div>
                <span class="text-muted">{{ __('State:') }}</span>
                @if ($user->isActivated())
                    <span class="badge badge-active">{{ __('Activated (:activation_source)', ['activation_source' => $user->activation_source?->value]) }}</span>
                    {{ __(':utc UTC', ['utc' => $user->activated_at?->utc()->format('Y-m-d H:i')]) }}
                @elseif ($requires)
                    <span class="badge badge-gold">{{ __('Not activated') }}</span>
                @else
                    <span class="badge badge-inactive">{{ __('Exempt (not a trainee account)') }}</span>
                @endif
            </div>
            @if ($requires && $user->account_deleted_at !== null)
                <p class="text-muted fs-secondary">{{ __('A deleted account cannot be activated.') }}</p>
            @elseif ($requires)
                <form class="flex gap-sm flex-wrap" action="{{ route('admin.users.activate', $user->id) }}" method="POST">
                    @csrf
                    <input aria-label="{{ __('Reason (audited)') }}" class="field" type="text" name="reason" required minlength="3" maxlength="500" placeholder="{{ __('Reason (audited)') }}">
                    <button type="submit" class="btn-gold btn-compact">{{ __('Activate without a code') }}</button>
                    <a class="btn-outline btn-compact" href="{{ route('admin.activation-codes', ['user_id' => $user->id]) }}">{{ __('Issue a code instead') }}</a>
                </form>
            @endif
        </div>
    </x-card>

    <x-card :title="__('Requests')" class="mb-lg">
        <x-table>
            <thead><tr><th>{{ __('Reference') }}</th><th>{{ __('Status') }}</th><th>{{ __('Requested (UTC)') }}</th><th>{{ __('Resolution') }}</th></tr></thead>
            <tbody>
                @forelse ($requests as $row)
                    <tr>
                        <td class="mono"><bdi>{{ $row->reference }}</bdi></td>
                        <td>{{ Label::of($row->status->value) }}</td>
                        <td>{{ $row->created_at?->utc()->format('Y-m-d H:i') }}</td>
                        <td>{{ $row->resolution_note ?? ($row->fulfilled_code_id ? __('Code #:id', ['id' => $row->fulfilled_code_id]) : '') }}</td>
                    </tr>
                @empty
                    <x-table-empty :cols="4">{{ __('No requests.') }}</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
    </x-card>

    <x-card :title="__('Codes')">
        <x-table>
            <thead><tr><th>#</th><th>{{ __('Prefix') }}</th><th>{{ __('Source') }}</th><th>{{ __('Items') }}</th><th>{{ __('Status') }}</th><th>{{ __('Expires (UTC)') }}</th></tr></thead>
            <tbody>
                @forelse ($codes as $code)
                    <tr>
                        <td>{{ $code->id }}</td>
                        <td class="mono">{{ __('OMR-:prefix…', ['prefix' => $code->prefix]) }}</td>
                        <td>{{ \App\Support\Localization\Label::of($code->source?->value ?? 'payment') }}</td>
                        <td>{{ $code->items->map(fn ($i) => $i->plan_name.($i->service ? ' ('.$i->service->value.')' : ''))->implode(', ') ?: __('Payment code') }}</td>
                        <td>{{ Label::of($code->status()) }}</td>
                        <td>{{ $code->expires_at->utc()->format('Y-m-d H:i') }}</td>
                    </tr>
                @empty
                    <x-table-empty :cols="6">{{ __('No codes.') }}</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
    </x-card>
@endsection
