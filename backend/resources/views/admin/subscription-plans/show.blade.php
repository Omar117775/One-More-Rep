@extends('layouts.dashboard')

@section('title', $plan->name)

@section('content')
    <x-card class="mb-lg">
        <div class="table-header">
            <div class="table-title">{{ $plan->name }}</div>
            <div class="flex gap-xs">
                <a href="{{ route('admin.subscription-plans.edit', $plan->id) }}" class="btn-outline btn-compact">Edit</a>
                <a href="{{ route('admin.subscription-plans') }}" class="btn-outline btn-compact">Back to plans</a>
            </div>
        </div>
        <div class="p-lg flex flex-col gap-xs">
            <div><span class="text-muted">Status:</span> <span class="badge {{ $plan->is_active ? 'badge-active' : 'badge-inactive' }}">{{ $plan->is_active ? 'Active' : 'Inactive' }}</span></div>
            <div><span class="text-muted">Duration:</span> {{ $plan->duration_value }} {{ $plan->duration_unit->value }}</div>
            <div><span class="text-muted">Price:</span> {{ \App\Support\Money::format($plan->price_minor, $plan->currency) }}</div>
            @if ($plan->isPlatformTraineePlan())
                <div><span class="text-muted">Features:</span> {{ collect([$plan->includes_workout ? 'Workout' : null, $plan->includes_nutrition ? 'Nutrition' : null])->filter()->implode(' + ') }}</div>
                @if ($plan->payment_instructions)
                    <div><span class="text-muted">Payment instructions:</span></div>
                    <div class="pre-wrap">{{ $plan->payment_instructions }}</div>
                @endif
            @endif
        </div>
    </x-card>

    @if ($plan->isPlatformTraineePlan())
        <x-card title="Plan codes" class="mb-lg">
            <div class="p-lg flex gap-md flex-wrap">
                <div>Total: <strong>{{ $summary['total'] }}</strong></div>
                <div>Unused: <strong>{{ $summary['unused'] }}</strong></div>
                <div>Redeemed: <strong>{{ $summary['redeemed'] }}</strong></div>
                <div>Expired: <strong>{{ $summary['expired'] }}</strong></div>
                <div>Revoked: <strong>{{ $summary['revoked'] }}</strong></div>
                <a href="{{ route('admin.activation-codes', ['plan_id' => $plan->id, 'source' => 'batch']) }}" class="btn-outline btn-xs">Browse codes</a>
                <a href="{{ route('admin.activation-batches', ['plan_id' => $plan->id]) }}" class="btn-outline btn-xs">Batches and generation</a>
            </div>
        </x-card>

        <x-card title="Batches (latest 10)" class="mb-lg">
            <x-table>
                <thead><tr><th>#</th><th>Quantity</th><th>Unused</th><th>Redeemed</th><th>Expires (UTC)</th><th>Note</th></tr></thead>
                <tbody>
                    @forelse ($batches as $batch)
                        <tr>
                            <td><a href="{{ route('admin.activation-batches.show', $batch->id) }}">#{{ $batch->id }}</a></td>
                            <td>{{ $batch->quantity }}</td>
                            <td>{{ $batch->counts['unused'] }}</td>
                            <td>{{ $batch->counts['redeemed'] }}</td>
                            <td>{{ $batch->expires_at?->utc()->format('Y-m-d H:i') ?? 'Never' }}</td>
                            <td>{{ $batch->note }}</td>
                        </tr>
                    @empty
                        <x-table-empty :cols="6">No batches yet.</x-table-empty>
                    @endforelse
                </tbody>
            </x-table>
        </x-card>

        <x-card title="Redemptions (latest 10)" class="mb-lg">
            <x-table>
                <thead><tr><th>Code</th><th>Trainee</th><th>Redeemed (UTC)</th><th>Subscription</th></tr></thead>
                <tbody>
                    @forelse ($redemptions as $code)
                        <tr>
                            <td class="mono">OMR-{{ $code->prefix }}…</td>
                            <td>{{ $code->user?->name }}</td>
                            <td>{{ $code->redeemed_at?->utc()->format('Y-m-d H:i') }}</td>
                            <td>#{{ $code->redeemed_subscription_id }}</td>
                        </tr>
                    @empty
                        <x-table-empty :cols="4">No redemptions yet.</x-table-empty>
                    @endforelse
                </tbody>
            </x-table>
        </x-card>
    @endif

    <x-card title="Subscription history (latest 10)">
        <x-table>
            <thead><tr><th>#</th><th>Trainee</th><th>Starts (UTC)</th><th>Ends (UTC)</th><th>Status</th></tr></thead>
            <tbody>
                @forelse ($subscriptions as $subscription)
                    <tr>
                        <td>{{ $subscription->id }}</td>
                        <td>{{ $subscription->user?->name }}</td>
                        <td>{{ $subscription->starts_at->utc()->format('Y-m-d H:i') }}</td>
                        <td>{{ $subscription->ends_at->utc()->format('Y-m-d H:i') }}</td>
                        <td>{{ ucfirst($subscription->effectiveStatus()->value) }}</td>
                    </tr>
                @empty
                    <x-table-empty :cols="5">No subscriptions were created from this plan yet.</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
    </x-card>
@endsection
