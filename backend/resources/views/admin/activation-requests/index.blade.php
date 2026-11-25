@extends('layouts.dashboard')

@section('title', __('Activation Requests'))

@section('content')
    @php
        $badge = ['pending' => 'badge-gold', 'fulfilled' => 'badge-active', 'canceled' => 'badge-inactive'];
    @endphp

    <x-form-errors />

    <x-card :title="__('Activation requests')">
        <x-slot:actions>
            <x-filter-bar :action="route('admin.activation-requests')" class="gap-compact">
                <select aria-label="{{ __('Status') }}" class="field" name="status">
                    <option value="">{{ __('All') }}</option>
                    @foreach (['pending', 'fulfilled', 'canceled'] as $s)
                        <option value="{{ $s }}" {{ ($filters['status'] ?? '') === $s ? 'selected' : '' }}>{{ Label::of($s) }}</option>
                    @endforeach
                </select>
                <button type="submit" class="btn-outline">{{ __('Filter') }}</button>
            </x-filter-bar>
        </x-slot:actions>
        <p class="px-lg pb-sm text-muted fs-secondary">
            {{ __('A trainee asks for activation in the app. Handle any communication or payment confirmation with the trainee outside the application, then issue a code from the row. The reference is not a code.') }}
        </p>
        <x-table>
            <thead>
                <tr><th>{{ __('Reference') }}</th><th>{{ __('Trainee') }}</th><th>{{ __('Note') }}</th><th>{{ __('Requested (UTC)') }}</th><th>{{ __('Status') }}</th><th>{{ __('Action') }}</th></tr>
            </thead>
            <tbody>
                @forelse ($requests as $row)
                    <tr>
                        <td class="mono"><bdi>{{ $row->reference }}</bdi></td>
                        <td><a class="text-gold" href="{{ route('admin.users.activation', $row->user_id) }}">{{ $row->user?->name }}</a><div class="text-muted fs-label"><bdi>{{ $row->user?->email }}</bdi></div></td>
                        <td>{{ $row->note }}</td>
                        <td>{{ $row->created_at?->utc()->format('Y-m-d H:i') }}</td>
                        <td><span class="badge {{ $badge[$row->status->value] }}">{{ Label::of($row->status->value) }}</span></td>
                        <td>
                            @if ($row->status === \App\Enums\Enums\ActivationRequestStatus::PENDING)
                                <a class="btn-gold btn-xs" href="{{ route('admin.activation-codes', ['user_id' => $row->user_id, 'activation_request_id' => $row->id]) }}">{{ __('Issue code') }}</a>
                                <form class="flex gap-xs mt-xs" action="{{ route('admin.activation-requests.cancel', $row->id) }}" method="POST">
                                    @csrf
                                    <input aria-label="{{ __('Reason') }}" class="field field-compact" type="text" name="reason" required minlength="3" maxlength="500" placeholder="{{ __('Reason') }}">
                                    <button type="submit" class="btn-outline btn-xs">{{ __('Cancel') }}</button>
                                </form>
                            @else
                                {{ $row->resolution_note }}
                            @endif
                        </td>
                    </tr>
                @empty
                    <x-table-empty :cols="6">{{ __('No activation requests.') }}</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
        <x-pager :paginator="$requests" />
    </x-card>
@endsection
