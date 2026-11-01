@extends('layouts.dashboard')

@section('title', 'Subscription Plans')

@section('content')
    @php
        $fieldStyle = 'padding: 8px 14px; background: #0d0d0d; border: 1px solid rgba(255, 255, 255, 0.15); border-radius: 6px; color: var(--warm-white); font-size: 13px;';
    @endphp

    <div class="table-card">
        <div class="table-header">
            <div class="table-title">Subscription plans</div>
            <form action="{{ route('admin.subscription-plans') }}" method="GET" style="display: flex; gap: 8px; flex-wrap: wrap;">
                <select name="account_type" style="{{ $fieldStyle }}">
                    <option value="">Coach and trainee plans</option>
                    @foreach ($accountTypes as $type)
                        <option value="{{ $type }}" {{ ($filters['account_type'] ?? '') === $type ? 'selected' : '' }}>{{ ucfirst($type) }} plans</option>
                    @endforeach
                </select>
                <select name="status" style="{{ $fieldStyle }}">
                    <option value="">Active and inactive</option>
                    <option value="active" {{ ($filters['status'] ?? '') === 'active' ? 'selected' : '' }}>Active</option>
                    <option value="inactive" {{ ($filters['status'] ?? '') === 'inactive' ? 'selected' : '' }}>Inactive</option>
                </select>
                <button type="submit" class="btn-outline">Filter</button>
                <a href="{{ route('admin.subscription-plans.create') }}" class="btn-gold" style="padding: 8px 14px;">New plan</a>
            </form>
        </div>
        <table>
            <thead>
                <tr><th>Name</th><th>Account type</th><th>Duration</th><th>Price</th><th>Status</th><th>Action</th></tr>
            </thead>
            <tbody>
                @forelse ($plans as $plan)
                    <tr>
                        <td>
                            <strong>{{ $plan->name }}</strong>
                            @if ($plan->description)
                                <div style="color: var(--neutral-gray); font-size: 12px;">{{ \Illuminate\Support\Str::limit($plan->description, 80) }}</div>
                            @endif
                        </td>
                        <td><span class="badge badge-gold">{{ ucfirst($plan->account_type->value) }}</span></td>
                        <td>{{ $plan->duration_value }} {{ $plan->duration_unit->value }}</td>
                        <td>{{ \App\Support\Money::format($plan->price_minor, $plan->currency) }}</td>
                        <td><span class="badge {{ $plan->is_active ? 'badge-active' : 'badge-inactive' }}">{{ $plan->is_active ? 'Active' : 'Inactive' }}</span></td>
                        <td style="display: flex; gap: 6px;">
                            <a href="{{ route('admin.subscription-plans.edit', $plan->id) }}" class="btn-outline" style="padding: 4px 10px; font-size: 11.5px;">Edit</a>
                            <form action="{{ route('admin.subscription-plans.'.($plan->is_active ? 'deactivate' : 'activate'), $plan->id) }}" method="POST">
                                @csrf
                                <button type="submit" class="btn-outline" style="padding: 4px 10px; font-size: 11.5px;">{{ $plan->is_active ? 'Deactivate' : 'Activate' }}</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" style="text-align: center; color: var(--neutral-gray); padding: 30px;">No subscription plans yet. Create the first one.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
        <div style="padding: 16px 24px;">
            {{ $plans->links() }}
        </div>
    </div>
@endsection
