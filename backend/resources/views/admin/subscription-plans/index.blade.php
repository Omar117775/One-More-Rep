@extends('layouts.dashboard')

@section('title', 'Subscription Plans')

@section('content')
    <x-card title="Subscription plans">
        <x-slot:actions>
            <x-filter-bar :action="route('admin.subscription-plans')" class="gap-compact">
                <select aria-label="Account type" class="field" name="account_type">
                    <option value="">Coach and trainee plans</option>
                    @foreach ($accountTypes as $type)
                        <option value="{{ $type }}" {{ ($filters['account_type'] ?? '') === $type ? 'selected' : '' }}>{{ ucfirst($type) }} plans</option>
                    @endforeach
                </select>
                <select aria-label="Service" class="field" name="service">
                    <option value="">Platform and service plans</option>
                    <option value="platform" {{ ($filters['service'] ?? '') === 'platform' ? 'selected' : '' }}>Platform plans</option>
                    @foreach ($services as $service)
                        <option value="{{ $service }}" {{ ($filters['service'] ?? '') === $service ? 'selected' : '' }}>{{ ucfirst($service) }} coaching plans</option>
                    @endforeach
                </select>
                <select aria-label="Status" class="field" name="status">
                    <option value="">Active and inactive</option>
                    <option value="active" {{ ($filters['status'] ?? '') === 'active' ? 'selected' : '' }}>Active</option>
                    <option value="inactive" {{ ($filters['status'] ?? '') === 'inactive' ? 'selected' : '' }}>Inactive</option>
                </select>
                <button type="submit" class="btn-outline">Filter</button>
                <a href="{{ route('admin.subscription-plans.create') }}" class="btn-gold btn-compact">New plan</a>
            </x-filter-bar>
        
        </x-slot:actions>
        <x-table>
            <thead>
                <tr><th>Name</th><th>Account type</th><th>Service</th><th>Duration</th><th>Price</th><th>Features</th><th>Status</th><th>Action</th></tr>
            </thead>
            <tbody>
                @forelse ($plans as $plan)
                    <tr>
                        <td>
                            <a href="{{ route('admin.subscription-plans.show', $plan->id) }}"><strong>{{ $plan->name }}</strong></a>
                            @if ($plan->description)
                                <div class="text-muted fs-label">{{ \Illuminate\Support\Str::limit($plan->description, 80) }}</div>
                            @endif
                        </td>
                        <td><span class="badge badge-gold">{{ ucfirst($plan->account_type->value) }}</span></td>
                        <td>{{ $plan->service ? ucfirst($plan->service->value).' coaching' : 'Platform' }}</td>
                        <td>{{ $plan->duration_value }} {{ $plan->duration_unit->value }}</td>
                        <td>{{ \App\Support\Money::format($plan->price_minor, $plan->currency) }}</td>
                        <td>
                            @if ($plan->isPlatformTraineePlan())
                                {{ collect([$plan->includes_workout ? 'Workout' : null, $plan->includes_nutrition ? 'Nutrition' : null])->filter()->implode(' + ') }}
                            @else
                                —
                            @endif
                        </td>
                        <td><span class="badge {{ $plan->is_active ? 'badge-active' : 'badge-inactive' }}">{{ $plan->is_active ? 'Active' : 'Inactive' }}</span></td>
                        <td class="flex gap-xs">
                            <a href="{{ route('admin.subscription-plans.edit', $plan->id) }}" class="btn-outline btn-xs">Edit</a>
                            <form action="{{ route('admin.subscription-plans.'.($plan->is_active ? 'deactivate' : 'activate'), $plan->id) }}" method="POST">
                                @csrf
                                @if ($plan->is_active && $plan->isPlatformTraineePlan())
                                    <label class="flex gap-xs fs-label"><input type="checkbox" name="revoke_unused_codes" value="1"> Also revoke unused codes</label>
                                    <input aria-label="Reason (if revoking)" class="field field-compact" type="text" name="reason" maxlength="1000" placeholder="Reason (if revoking)">
                                @endif
                                <button type="submit" class="btn-outline btn-xs">{{ $plan->is_active ? 'Deactivate' : 'Activate' }}</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <x-table-empty :cols="8">No subscription plans yet. Create the first one.</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
        <x-pager :paginator="$plans" />
    </x-card>
@endsection
