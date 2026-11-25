<x-card :title="__('Nutrition Plans')">
    <x-slot:actions>
        @if($coachCanManage)
            <a href="{{ route('coach.nutrition.create', $trainee->id) }}" class="btn-gold btn-small">{{ __('New plan') }}</a>
        @else
            <span class="muted">{{ __('Creating plans is disabled while your coach subscription is expired.') }}</span>
        @endif
    </x-slot:actions>
    <x-table>
        <thead>
            <tr>
                <th>{{ __('Plan') }}</th>
                <th>{{ __('Dates') }}</th>
                <th>{{ __('Totals (all days)') }}</th>
                <th>{{ __('Status') }}</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            @forelse($nutritionPlans as $plan)
                <tr>
                    <td><strong>{{ $plan->title }}</strong></td>
                    <td>{{ __(':toFormattedDateString to :toFormattedDateString2', ['toFormattedDateString' => $plan->starts_on?->translatedFormat('M j, Y') ?? '—', 'toFormattedDateString2' => $plan->ends_on?->translatedFormat('M j, Y') ?? '—']) }}</td>
                    <td>
                        {{ __(':computedTotals kcal · P :computedTotals2 g · C :computedTotals3 g · F :computedTotals4 g', ['computedTotals' => $plan->computedTotals['kcal'], 'computedTotals2' => $plan->computedTotals['protein_g'], 'computedTotals3' => $plan->computedTotals['carbs_g'], 'computedTotals4' => $plan->computedTotals['fat_g']]) }}
                    </td>
                    <td><span class="badge {{ $plan->is_active ? 'badge-active' : 'badge-inactive' }}">{{ $plan->is_active ? __('Active') : __('Inactive') }}</span></td>
                    <td>
                        <div class="row-actions">
                            <a href="{{ route('coach.nutrition.edit', [$trainee->id, $plan->id]) }}" class="btn-outline btn-small">{{ __('Edit') }}</a>
                            <form action="{{ route('coach.nutrition.'.($plan->is_active ? 'deactivate' : 'activate'), [$trainee->id, $plan->id]) }}" method="POST">
                                @csrf
                                <button type="submit" class="btn-outline btn-small" @disabled(! $coachCanManage)>{{ $plan->is_active ? __('Deactivate') : __('Activate') }}</button>
                            </form>
                            <form action="{{ route('coach.nutrition.destroy', [$trainee->id, $plan->id]) }}" method="POST"
                                  data-confirm="{{ __('Delete this nutrition plan? The trainee will no longer see it.') }}">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn-danger btn-small" @disabled(! $coachCanManage)>{{ __('Delete') }}</button>
                            </form>
                        </div>
                    </td>
                </tr>
            @empty
                <x-table-empty :cols="5">{{ __('No nutrition plans yet.') }}</x-table-empty>
            @endforelse
        </tbody>
    </x-table>
</x-card>
