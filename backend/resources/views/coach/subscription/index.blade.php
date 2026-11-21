@extends('layouts.dashboard')

@section('title', 'Subscription')

@section('content')
    <x-form-errors />

    <x-card title="Current subscription">
        <div class="p-lg">
            @if ($current)
                <p>
                    <span class="badge badge-active">Active</span>
                    <strong>{{ $current->plan_name }}</strong>
                    until {{ $current->ends_at->utc()->format('Y-m-d H:i') }} UTC
                </p>
                <p class="text-muted fs-secondary mt-xs">
                    Features:
                    Workout {{ $features['workout'] ? 'included' : 'not included' }},
                    Nutrition {{ $features['nutrition'] ? 'included' : 'not included' }}.
                </p>
            @else
                <p><span class="badge badge-inactive">No active subscription</span></p>
                <p class="text-muted fs-secondary mt-xs">You can still view your trainees, programs and history. Renew below to manage them again.</p>
            @endif
        </div>
    </x-card>

    <x-card title="Plans" class="mt-lg">
        <div class="p-lg">
            @forelse ($plans as $plan)
                <div class="mb-md">
                    <strong>{{ $plan->name }}</strong>
                    <div class="text-muted fs-secondary">
                        {{ \App\Support\Money::format($plan->price_minor, $plan->currency) }}
                        for {{ $plan->duration_value }} {{ $plan->duration_unit->value }}
                        @if ($plan->includes_workout || $plan->includes_nutrition)
                            — includes {{ collect([$plan->includes_workout ? 'Workout' : null, $plan->includes_nutrition ? 'Nutrition' : null])->filter()->implode(' and ') }}
                        @endif
                    </div>
                    @if ($plan->description)
                        <div class="fs-secondary">{{ $plan->description }}</div>
                    @endif
                </div>
            @empty
                <p class="text-muted">No plans are available right now.</p>
            @endforelse
        </div>
    </x-card>

    @if ($plans->isNotEmpty())
        <x-card title="Pay with Paymob" class="mt-lg">
            <div class="p-lg">
                <p class="text-muted fs-secondary mb-md">
                    Pay securely online with a card or mobile wallet. The price is set by the server and your subscription starts
                    only after Paymob confirms the payment.
                </p>
                @if ($paymentsAvailable)
                    <form class="flex flex-col gap-sm maxw-lg" action="{{ route('coach.subscription.checkout') }}" method="POST">
                        @csrf
                        <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                        <select aria-label="Plan" class="field" name="plan_id" required>
                            @foreach ($plans as $plan)
                                <option value="{{ $plan->id }}" {{ (string) old('plan_id') === (string) $plan->id ? 'selected' : '' }}>
                                    {{ $plan->name }} — {{ \App\Support\Money::format($plan->price_minor, $plan->currency) }}
                                </option>
                            @endforeach
                        </select>
                        <select aria-label="Payment method" class="field" name="method" required>
                            @foreach ($methods as $method)
                                <option value="{{ $method }}">{{ $method === 'wallet' ? 'Mobile wallet' : 'Card' }}</option>
                            @endforeach
                        </select>
                        <button type="submit" class="btn-gold">Pay with Paymob</button>
                    </form>
                @else
                    <p class="text-muted" role="status">Online payments are not available right now. Please try again later.</p>
                @endif
            </div>
        </x-card>
    @endif

    <x-card title="My payments" class="mt-lg">
        <x-table>
            <thead><tr><th>Date</th><th>Plan</th><th>Amount due</th><th>Status</th><th>Receipt</th></tr></thead>
            <tbody>
                @forelse ($payments as $payment)
                    <tr>
                        <td>{{ $payment->submitted_at?->utc()->format('Y-m-d') }}</td>
                        <td>{{ $payment->plan_name }}</td>
                        <td>{{ \App\Support\Money::format($payment->final_minor, $payment->currency) }}</td>
                        <td>
                            {{ ucfirst($payment->status->value) }}
                            @if ($payment->gateway && $payment->status === \App\Enums\Enums\PaymentStatus::PENDING)
                                <form class="inline" action="{{ route('coach.subscription.checkout.cancel', $payment->id) }}" method="POST" data-confirm="Cancel this pending checkout?">
                                    @csrf
                                    <button type="submit" class="btn-outline btn-xs">Cancel checkout</button>
                                </form>
                            @endif
                        </td>
                        <td>{{ $payment->receipt?->number ?? '—' }}</td>
                    </tr>
                @empty
                    <x-table-empty :cols="5">No payments yet.</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
    </x-card>

    <x-card title="Subscription history" class="mt-lg">
        <x-table>
            <thead><tr><th>Plan</th><th>Starts</th><th>Ends</th><th>Status</th></tr></thead>
            <tbody>
                @forelse ($history as $sub)
                    <tr>
                        <td>{{ $sub->plan_name }}</td>
                        <td>{{ $sub->starts_at?->utc()->format('Y-m-d') }}</td>
                        <td>{{ $sub->ends_at?->utc()->format('Y-m-d') }}</td>
                        <td>{{ ucfirst($sub->effectiveStatus()->value) }}</td>
                    </tr>
                @empty
                    <x-table-empty :cols="4">No subscriptions yet.</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
    </x-card>
@endsection
