@extends('layouts.dashboard')

@section('title', 'Activation Code Batches')

@section('content')
    <x-form-errors />

    <x-card title="Generate activation codes" class="mb-lg">
        <div class="p-lg">
            <p class="text-muted fs-secondary mb-md">
                Codes belong to one plan and are not tied to a user. Whoever redeems a code first gets the plan, starting at redemption. Unused codes can be viewed, copied and exported until they are redeemed, revoked or expired.
            </p>
            <form class="flex flex-col gap-sm maxw-md" action="{{ route('admin.activation-batches.store') }}" method="POST">
                @csrf
                <select aria-label="Plan" class="field" name="plan_id" required>
                    <option value="">Select a plan</option>
                    @foreach ($plans as $plan)
                        <option value="{{ $plan->id }}" {{ (string) old('plan_id', $filters['plan_id'] ?? '') === (string) $plan->id ? 'selected' : '' }}>{{ $plan->name }} ({{ $plan->duration_value }} {{ $plan->duration_unit->value }})</option>
                    @endforeach
                </select>
                <input aria-label="Quantity (1-5000)" class="field" type="number" name="quantity" value="{{ old('quantity', 10) }}" min="1" max="5000" required placeholder="Quantity (1-5000)">
                <input aria-label="Valid for (days, 1-730) - empty means no expiry" class="field" type="number" name="expires_in_days" value="{{ old('expires_in_days') }}" min="1" max="730" placeholder="Valid for (days, 1-730) - empty means no expiry">
                <input aria-label="Note (optional)" class="field" type="text" name="note" value="{{ old('note') }}" maxlength="500" placeholder="Note (optional)">
                <div><button type="submit" class="btn-gold btn-compact">Generate</button></div>
            </form>
        </div>
    </x-card>

    <x-card title="Batches">
        <x-slot:actions>
            <x-filter-bar :action="route('admin.activation-batches')" class="gap-compact">
                <select aria-label="Plan" class="field" name="plan_id">
                    <option value="">All plans</option>
                    @foreach ($plans as $plan)
                        <option value="{{ $plan->id }}" {{ (string) ($filters['plan_id'] ?? '') === (string) $plan->id ? 'selected' : '' }}>{{ $plan->name }}</option>
                    @endforeach
                </select>
                <button type="submit" class="btn-outline">Filter</button>
            </x-filter-bar>
        </x-slot:actions>
        <x-table>
            <thead><tr><th>#</th><th>Plan</th><th>Quantity</th><th>Unused</th><th>Redeemed</th><th>Expired</th><th>Revoked</th><th>Expires (UTC)</th><th>Note</th></tr></thead>
            <tbody>
                @forelse ($batches as $batch)
                    <tr>
                        <td><a href="{{ route('admin.activation-batches.show', $batch->id) }}">#{{ $batch->id }}</a></td>
                        <td>{{ $batch->plan?->name }}</td>
                        <td>{{ $batch->quantity }}</td>
                        <td>{{ $batch->counts['unused'] }}</td>
                        <td>{{ $batch->counts['redeemed'] }}</td>
                        <td>{{ $batch->counts['expired'] }}</td>
                        <td>{{ $batch->counts['revoked'] }}</td>
                        <td>{{ $batch->expires_at?->utc()->format('Y-m-d H:i') ?? 'Never' }}</td>
                        <td>{{ $batch->note }}</td>
                    </tr>
                @empty
                    <x-table-empty :cols="9">No batches yet.</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
        <x-pager :paginator="$batches" />
    </x-card>
@endsection
