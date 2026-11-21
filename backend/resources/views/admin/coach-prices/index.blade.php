@extends('layouts.dashboard')

@section('title', 'Coach Prices')

@section('content')
    <x-form-errors />

    <x-card title="Set a coach-specific price" class="mb-lg">
        <div class="p-lg">
            <p class="text-muted fs-secondary mb-md">
                Overrides the price of a coaching service plan for one coach. Changes are kept as history. Untick "available" to stop trainees buying that plan for this coach. Remove the override to use the plan price again.
            </p>
            <form class="flex gap-sm flex-wrap" action="{{ route('admin.coach-prices.store') }}" method="POST">
                @csrf
                <select aria-label="Coach" class="field" name="coach_id" required>
                    <option value="">Select coach</option>
                    @foreach ($coaches as $coach)
                        <option value="{{ $coach->id }}" {{ (string) old('coach_id') === (string) $coach->id ? 'selected' : '' }}>{{ $coach->name }}</option>
                    @endforeach
                </select>
                <select aria-label="Plan" class="field" name="plan_id" required>
                    <option value="">Select service plan</option>
                    @foreach ($plans as $plan)
                        <option value="{{ $plan->id }}" {{ (string) old('plan_id') === (string) $plan->id ? 'selected' : '' }}>{{ $plan->name }} ({{ $plan->service->value }}, {{ \App\Support\Money::format($plan->price_minor, $plan->currency) }})</option>
                    @endforeach
                </select>
                <input aria-label="Price, e.g. 150.00" class="field" type="text" name="price" value="{{ old('price') }}" inputmode="decimal" placeholder="Price, e.g. 150.00" required>
                <label class="flex gap-xs"><input type="checkbox" name="is_available" value="1" checked> Available</label>
                <input aria-label="Reason (optional)" class="field" type="text" name="reason" value="{{ old('reason') }}" maxlength="500" placeholder="Reason (optional)">
                <button type="submit" class="btn-gold btn-compact">Save price</button>
            </form>
        </div>
    </x-card>

    <x-card title="Coach prices">
        <x-table>
            <thead>
                <tr><th>#</th><th>Coach</th><th>Plan</th><th>Plan price</th><th>Coach price</th><th>Available</th><th>State</th><th>Action</th></tr>
            </thead>
            <tbody>
                @forelse ($prices as $row)
                    <tr>
                        <td>{{ $row->id }}</td>
                        <td>{{ $row->coach?->name }}</td>
                        <td>{{ $row->plan?->name }} ({{ $row->plan?->service?->value }})</td>
                        <td>{{ $row->plan ? \App\Support\Money::format($row->plan->price_minor, $row->plan->currency) : '' }}</td>
                        <td>{{ $row->plan ? \App\Support\Money::format($row->price_minor, $row->plan->currency) : $row->price_minor }}</td>
                        <td>{{ $row->is_available ? 'Yes' : 'No' }}</td>
                        <td><span class="badge {{ $row->deactivated_at ? 'badge-inactive' : 'badge-active' }}">{{ $row->deactivated_at ? 'History' : 'Active' }}</span></td>
                        <td>
                            @if (! $row->deactivated_at)
                                <form class="flex gap-xs" action="{{ route('admin.coach-prices.deactivate', $row->id) }}" method="POST">
                                    @csrf
                                    <input aria-label="Reason" class="field field-compact" type="text" name="reason" maxlength="500" placeholder="Reason">
                                    <button type="submit" class="btn-outline btn-xs">Remove</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <x-table-empty :cols="8">No coach-specific prices yet.</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
        <x-pager :paginator="$prices" />
    </x-card>
@endsection
