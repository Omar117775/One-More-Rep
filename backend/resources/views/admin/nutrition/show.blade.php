@extends('layouts.dashboard')

@section('title', __('Nutrition Plan #:id', ['id' => $plan->id]))

@section('content')
    @php
        $weekdays = [1 => __('Monday'), 2 => __('Tuesday'), 3 => __('Wednesday'), 4 => __('Thursday'), 5 => __('Friday'), 6 => __('Saturday'), 7 => __('Sunday')];
    @endphp

    <div class="mb-md">
        <a href="{{ route('admin.nutrition') }}" class="btn-outline btn-small"><span class="dir-arrow" aria-hidden="true">←</span> {{ __('Back') }}</a>
    </div>

    <x-card title="{{ $plan->title }}">
        <div class="panel-body stack">
            <div>
                <span class="badge badge-gold">{{ Label::lower($plan->source->value) }}</span>
                @if ($plan->trashed())
                    <span class="badge badge-inactive">{{ __('Deleted :deleted_at', ['deleted_at' => $plan->deleted_at?->format('Y-m-d H:i')]) }}</span>
                @else
                    <span class="badge {{ $plan->is_active ? 'badge-active' : 'badge-inactive' }}">{{ $plan->is_active ? __('Active') : __('Inactive') }}</span>
                @endif
            </div>
            <div class="muted">
                {{ __('Trainee: :trainee_id', ['trainee_id' => $plan->trainee?->name ?? '#'.$plan->trainee_id]) }}
                @if ($plan->coach_id) {{ __('· Coach: :coach_id', ['coach_id' => $plan->coach?->name ?? '#'.$plan->coach_id]) }} @endif
                {{ __('· Plan total (live rows): :computedTotals kcal, P :computedTotals2 g, C :computedTotals3 g, F :computedTotals4 g', ['computedTotals' => $plan->computedTotals['kcal'], 'computedTotals2' => $plan->computedTotals['protein_g'], 'computedTotals3' => $plan->computedTotals['carbs_g'], 'computedTotals4' => $plan->computedTotals['fat_g']]) }}
            </div>
            @if ($plan->notes)
                <div>{{ $plan->notes }}</div>
            @endif
        </div>
    </x-card>

    @foreach ($plan->days as $day)
        <x-card title="{{ $day->day_of_week === null ? __('Every day') : $weekdays[$day->day_of_week] }}{{ $day->trashed() ? ' (removed)' : '' }}">
            <div class="panel-body">
                @foreach ($day->meals as $meal)
                    <div class="builder-item">
                        <div class="builder-title">
                            {{ $meal->name }} @if ($meal->timeLabel()) · {{ $meal->timeLabel() }} @endif
                            @if ($meal->trashed()) <span class="badge badge-inactive">{{ __('removed') }}</span> @endif
                        </div>
                        <x-table>
                            <thead><tr><th>{{ __('Food') }}</th><th>{{ __('Quantity') }}</th><th>{{ __('kcal') }}</th><th>{{ __('P (g)') }}</th><th>{{ __('C (g)') }}</th><th>{{ __('F (g)') }}</th><th></th></tr></thead>
                            <tbody>
                                @foreach ($meal->items as $item)
                                    <tr>
                                        <td>{{ $item->food_name }}</td>
                                        <td>{{ $item->quantity }} {{ Label::lower($item->unit->value) }}</td>
                                        <td>{{ $item->kcal }}</td>
                                        <td>{{ $item->protein_g }}</td>
                                        <td>{{ $item->carbs_g }}</td>
                                        <td>{{ $item->fat_g }}</td>
                                        <td>@if ($item->trashed()) <span class="badge badge-inactive">{{ __('removed') }}</span> @endif</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </x-table>
                    </div>
                @endforeach
            </div>
        </x-card>
    @endforeach
@endsection
