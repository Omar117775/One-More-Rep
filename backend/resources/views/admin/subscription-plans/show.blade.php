@extends('layouts.dashboard')

@section('title', $plan->name)

@section('content')
    <x-card class="mb-lg">
        <div class="table-header">
            <div class="table-title">{{ $plan->name }}</div>
            <div class="flex gap-xs">
                <a href="{{ route('admin.subscription-plans.edit', $plan->id) }}" class="btn-outline btn-compact">{{ __('Edit') }}</a>
                <a href="{{ route('admin.subscription-plans') }}" class="btn-outline btn-compact">{{ __('Back to plans') }}</a>
            </div>
        </div>
        <div class="p-lg flex flex-col gap-xs">
            <div><span class="text-muted">{{ __('Status:') }}</span> <span class="badge {{ $plan->is_active ? 'badge-active' : 'badge-inactive' }}">{{ $plan->is_active ? __('Active') : __('Inactive') }}</span></div>
            <div><span class="text-muted">{{ __('Duration:') }}</span> {{ $plan->duration_value }} {{ Label::lower($plan->duration_unit->value) }}</div>
            <div><span class="text-muted">{{ __('Price:') }}</span> {{ \App\Support\Money::display($plan->price_minor, $plan->currency) }}</div>
            @if ($plan->isPlatformTraineePlan())
                <div><span class="text-muted">{{ __('Features:') }}</span> {{ collect([$plan->includes_workout ? __('Workout') : null, $plan->includes_nutrition ? __('Nutrition') : null])->filter()->implode(' + ') }}</div>
                @if ($plan->payment_instructions)
                    <div><span class="text-muted">{{ __('Payment instructions:') }}</span></div>
                    <div class="pre-wrap">{{ $plan->payment_instructions }}</div>
                @endif
            @endif
        </div>
    </x-card>

    @if ($plan->isPlatformTraineePlan())
        <x-card :title="__('Plan codes')" class="mb-lg">
            <div class="p-lg flex gap-md flex-wrap">
                <div>{{ __('Total:') }} <strong>{{ $summary['total'] }}</strong></div>
                <div>{{ __('Unused:') }} <strong>{{ $summary['unused'] }}</strong></div>
                <div>{{ __('Redeemed:') }} <strong>{{ $summary['redeemed'] }}</strong></div>
                <div>{{ __('Expired:') }} <strong>{{ $summary['expired'] }}</strong></div>
                <div>{{ __('Revoked:') }} <strong>{{ $summary['revoked'] }}</strong></div>
                <a href="{{ route('admin.activation-codes', ['plan_id' => $plan->id, 'source' => 'batch']) }}" class="btn-outline btn-xs">{{ __('Browse codes') }}</a>
                <a href="{{ route('admin.activation-batches', ['plan_id' => $plan->id]) }}" class="btn-outline btn-xs">{{ __('Batches and generation') }}</a>
            </div>
        </x-card>

        <x-card :title="__('Batches (latest 10)')" class="mb-lg">
            <x-table>
                <thead><tr><th>#</th><th>{{ __('Quantity') }}</th><th>{{ __('Unused') }}</th><th>{{ __('Redeemed') }}</th><th>{{ __('Expires (UTC)') }}</th><th>{{ __('Note') }}</th></tr></thead>
                <tbody>
                    @forelse ($batches as $batch)
                        <tr>
                            <td><a href="{{ route('admin.activation-batches.show', $batch->id) }}">#{{ $batch->id }}</a></td>
                            <td>{{ $batch->quantity }}</td>
                            <td>{{ $batch->counts['unused'] }}</td>
                            <td>{{ $batch->counts['redeemed'] }}</td>
                            <td>{{ $batch->expires_at?->utc()->format('Y-m-d H:i') ?? __('Never') }}</td>
                            <td>{{ $batch->note }}</td>
                        </tr>
                    @empty
                        <x-table-empty :cols="6">{{ __('No batches yet.') }}</x-table-empty>
                    @endforelse
                </tbody>
            </x-table>
        </x-card>

        <x-card :title="__('Redemptions (latest 10)')" class="mb-lg">
            <x-table>
                <thead><tr><th>{{ __('Code') }}</th><th>{{ __('Trainee') }}</th><th>{{ __('Redeemed (UTC)') }}</th><th>{{ __('Subscription') }}</th></tr></thead>
                <tbody>
                    @forelse ($redemptions as $code)
                        <tr>
                            <td class="mono">{{ __('OMR-:prefix…', ['prefix' => $code->prefix]) }}</td>
                            <td>{{ $code->user?->name }}</td>
                            <td>{{ $code->redeemed_at?->utc()->format('Y-m-d H:i') }}</td>
                            <td>#{{ $code->redeemed_subscription_id }}</td>
                        </tr>
                    @empty
                        <x-table-empty :cols="4">{{ __('No redemptions yet.') }}</x-table-empty>
                    @endforelse
                </tbody>
            </x-table>
        </x-card>
    @endif

    <x-card :title="__('Subscription history (latest 10)')">
        <x-table>
            <thead><tr><th>#</th><th>{{ __('Trainee') }}</th><th>{{ __('Starts (UTC)') }}</th><th>{{ __('Ends (UTC)') }}</th><th>{{ __('Status') }}</th></tr></thead>
            <tbody>
                @forelse ($subscriptions as $subscription)
                    <tr>
                        <td>{{ $subscription->id }}</td>
                        <td>{{ $subscription->user?->name }}</td>
                        <td>{{ $subscription->starts_at->utc()->format('Y-m-d H:i') }}</td>
                        <td>{{ $subscription->ends_at->utc()->format('Y-m-d H:i') }}</td>
                        <td>{{ Label::of($subscription->effectiveStatus()->value) }}</td>
                    </tr>
                @empty
                    <x-table-empty :cols="5">{{ __('No subscriptions were created from this plan yet.') }}</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
    </x-card>
@endsection
