<x-card title="Nutrition Plans">
    <x-slot:actions>
        @if($coachCanManage)
            <a href="{{ route('coach.nutrition.create', $trainee->id) }}" class="btn-gold btn-small">New plan</a>
        @else
            <span class="muted">Creating plans is disabled while your coach subscription is expired.</span>
        @endif
    </x-slot:actions>
    <x-table>
        <thead>
            <tr>
                <th>Plan</th>
                <th>Dates</th>
                <th>Totals (all days)</th>
                <th>Status</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            @forelse($nutritionPlans as $plan)
                <tr>
                    <td><strong>{{ $plan->title }}</strong></td>
                    <td>{{ $plan->starts_on?->toFormattedDateString() ?? '—' }} to {{ $plan->ends_on?->toFormattedDateString() ?? '—' }}</td>
                    <td>
                        {{ $plan->computedTotals['kcal'] }} kcal ·
                        P {{ $plan->computedTotals['protein_g'] }} g · C {{ $plan->computedTotals['carbs_g'] }} g · F {{ $plan->computedTotals['fat_g'] }} g
                    </td>
                    <td><span class="badge {{ $plan->is_active ? 'badge-active' : 'badge-inactive' }}">{{ $plan->is_active ? 'Active' : 'Inactive' }}</span></td>
                    <td>
                        <div class="row-actions">
                            <a href="{{ route('coach.nutrition.edit', [$trainee->id, $plan->id]) }}" class="btn-outline btn-small">Edit</a>
                            <form action="{{ route('coach.nutrition.'.($plan->is_active ? 'deactivate' : 'activate'), [$trainee->id, $plan->id]) }}" method="POST">
                                @csrf
                                <button type="submit" class="btn-outline btn-small" @disabled(! $coachCanManage)>{{ $plan->is_active ? 'Deactivate' : 'Activate' }}</button>
                            </form>
                            <form action="{{ route('coach.nutrition.destroy', [$trainee->id, $plan->id]) }}" method="POST"
                                  data-confirm="Delete this nutrition plan? The trainee will no longer see it.">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn-danger btn-small" @disabled(! $coachCanManage)>Delete</button>
                            </form>
                        </div>
                    </td>
                </tr>
            @empty
                <x-table-empty :cols="5">No nutrition plans yet.</x-table-empty>
            @endforelse
        </tbody>
    </x-table>
</x-card>
