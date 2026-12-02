@extends('layouts.dashboard')

@section('title', __('Subscription'))

@section('content')
    <x-form-errors />

    <x-card :title="__('Current subscription')">
        <div class="p-lg">
            @if ($current)
                <p>
                    <span class="badge badge-active">{{ __('Active') }}</span>
                    <strong>{{ $current->plan_name }}</strong>
                    {{ __('until :utc UTC', ['utc' => $current->ends_at->utc()->format('Y-m-d H:i')]) }}
                </p>
                <p class="text-muted fs-secondary mt-xs">
                    {{ __('Features: Workout :features, Nutrition :features2.', ['features' => $features['workout'] ? 'included' : 'not included', 'features2' => $features['nutrition'] ? 'included' : 'not included']) }}
                </p>
            @else
                <p><span class="badge badge-inactive">{{ __('No active subscription') }}</span></p>
                <p class="text-muted fs-secondary mt-xs">{{ __('You can still view your trainees, programs and history. Renew below to manage them again.') }}</p>
            @endif
        </div>
    </x-card>

    <x-card :title="__('Plans')" class="mt-lg">
        <div class="p-lg">
            @forelse ($plans as $plan)
                <div class="mb-md">
                    <strong>{{ $plan->name }}</strong>
                    <div class="text-muted fs-secondary">
                        {{ __(':currency for :duration_value :duration_unit', ['currency' => \App\Support\Money::display($plan->price_minor, $plan->currency), 'duration_value' => $plan->duration_value, 'duration_unit' => $plan->duration_unit->value]) }}
                        @if ($plan->includes_workout || $plan->includes_nutrition)
                            {{ __('— includes :implode', ['implode' => collect([$plan->includes_workout ? __('Workout') : null, $plan->includes_nutrition ? __('Nutrition') : null])->filter()->implode(' and ')]) }}
                        @endif
                    </div>
                    @if ($plan->description)
                        <div class="fs-secondary">{{ $plan->description }}</div>
                    @endif
                </div>
            @empty
                <p class="text-muted">{{ __('No plans are available right now.') }}</p>
            @endforelse
        </div>
    </x-card>

    @if ($plans->isNotEmpty())
        <x-card :title="__('Pay online')" class="mt-lg">
            <div class="p-lg">
                <p class="text-muted fs-secondary mb-md">
                    {{ __('Pay securely online with a card or mobile wallet. The price is set by the server and your subscription starts only after the provider confirms the payment.') }}
                </p>
                @if ($paymentsAvailable)
                    @if ($testMode)
                        <div class="alert alert-warning" role="status">{{ __('TEST MODE — no real money, no card needed') }}</div>
                    @endif
                    <form class="flex flex-col gap-sm maxw-lg" action="{{ route('coach.subscription.checkout') }}" method="POST">
                        @csrf
                        <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                        <select aria-label="{{ __('Plan') }}" class="field" name="plan_id" required>
                            @foreach ($plans as $plan)
                                <option value="{{ $plan->id }}" {{ (string) old('plan_id') === (string) $plan->id ? 'selected' : '' }}>
                                    {{ $plan->name }} — {{ \App\Support\Money::display($plan->price_minor, $plan->currency) }}
                                </option>
                            @endforeach
                        </select>
                        <select aria-label="{{ __('Payment method') }}" class="field" name="method" required>
                            @foreach ($methods as $method)
                                <option value="{{ $method }}">{{ $method === 'wallet' ? __('Mobile wallet') : __('Card') }}</option>
                            @endforeach
                        </select>
                        <button type="submit" class="btn-gold">{{ __('Pay online') }}</button>
                    </form>
                @else
                    <p class="text-muted" role="status">{{ __('Online payments are not available right now. Please try again later.') }}</p>
                @endif
            </div>
        </x-card>
    @endif

    <x-card :title="__('My payments')" class="mt-lg">
        <x-table>
            <thead><tr><th>{{ __('Date') }}</th><th>{{ __('Plan') }}</th><th>{{ __('Amount due') }}</th><th>{{ __('Status') }}</th><th>{{ __('Receipt') }}</th></tr></thead>
            <tbody>
                @forelse ($payments as $payment)
                    <tr>
                        <td>{{ $payment->submitted_at?->utc()->format('Y-m-d') }}</td>
                        <td>{{ $payment->plan_name }}</td>
                        <td>{{ \App\Support\Money::display($payment->final_minor, $payment->currency) }}</td>
                        <td>
                            {{ Label::of($payment->status->value) }}
                            @if ($payment->gateway === 'mock')
                                <span class="badge badge-gold">{{ __('Test payment') }}</span>
                            @endif
                            @if ($payment->gateway && $payment->status === \App\Enums\Enums\PaymentStatus::PENDING)
                                <form class="inline" action="{{ route('coach.subscription.checkout.cancel', $payment->id) }}" method="POST" data-confirm="{{ __('Cancel this pending checkout?') }}">
                                    @csrf
                                    <button type="submit" class="btn-outline btn-xs">{{ __('Cancel checkout') }}</button>
                                </form>
                            @endif
                        </td>
                        <td>{{ $payment->receipt?->number ?? '—' }}</td>
                    </tr>
                @empty
                    <x-table-empty :cols="5">{{ __('No payments yet.') }}</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
    </x-card>

    <x-card :title="__('Subscription history')" class="mt-lg">
        <x-table>
            <thead><tr><th>{{ __('Plan') }}</th><th>{{ __('Starts') }}</th><th>{{ __('Ends') }}</th><th>{{ __('Status') }}</th></tr></thead>
            <tbody>
                @forelse ($history as $sub)
                    <tr>
                        <td>{{ $sub->plan_name }}</td>
                        <td>{{ $sub->starts_at?->utc()->format('Y-m-d') }}</td>
                        <td>{{ $sub->ends_at?->utc()->format('Y-m-d') }}</td>
                        <td>{{ Label::of($sub->effectiveStatus()->value) }}</td>
                    </tr>
                @empty
                    <x-table-empty :cols="4">{{ __('No subscriptions yet.') }}</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
    </x-card>
@endsection
