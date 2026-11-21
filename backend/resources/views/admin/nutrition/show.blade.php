@extends('layouts.dashboard')

@section('title', 'Nutrition Plan #'.$plan->id)

@section('content')
    @php
        $weekdays = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];
    @endphp

    <div class="mb-md">
        <a href="{{ route('admin.nutrition') }}" class="btn-outline btn-small">← Back</a>
    </div>

    <x-card title="{{ $plan->title }}">
        <div class="panel-body stack">
            <div>
                <span class="badge badge-gold">{{ $plan->source->value }}</span>
                @if ($plan->trashed())
                    <span class="badge badge-inactive">Deleted {{ $plan->deleted_at?->format('Y-m-d H:i') }}</span>
                @else
                    <span class="badge {{ $plan->is_active ? 'badge-active' : 'badge-inactive' }}">{{ $plan->is_active ? 'Active' : 'Inactive' }}</span>
                @endif
            </div>
            <div class="muted">
                Trainee: {{ $plan->trainee?->name ?? '#'.$plan->trainee_id }}
                @if ($plan->coach_id) · Coach: {{ $plan->coach?->name ?? '#'.$plan->coach_id }} @endif
                · Plan total (live rows): {{ $plan->computedTotals['kcal'] }} kcal,
                P {{ $plan->computedTotals['protein_g'] }} g, C {{ $plan->computedTotals['carbs_g'] }} g, F {{ $plan->computedTotals['fat_g'] }} g
            </div>
            @if ($plan->notes)
                <div>{{ $plan->notes }}</div>
            @endif
        </div>
    </x-card>

    @foreach ($plan->days as $day)
        <x-card title="{{ $day->day_of_week === null ? 'Every day' : $weekdays[$day->day_of_week] }}{{ $day->trashed() ? ' (removed)' : '' }}">
            <div class="panel-body">
                @foreach ($day->meals as $meal)
                    <div class="builder-item">
                        <div class="builder-title">
                            {{ $meal->name }} @if ($meal->timeLabel()) · {{ $meal->timeLabel() }} @endif
                            @if ($meal->trashed()) <span class="badge badge-inactive">removed</span> @endif
                        </div>
                        <x-table>
                            <thead><tr><th>Food</th><th>Quantity</th><th>kcal</th><th>P (g)</th><th>C (g)</th><th>F (g)</th><th></th></tr></thead>
                            <tbody>
                                @foreach ($meal->items as $item)
                                    <tr>
                                        <td>{{ $item->food_name }}</td>
                                        <td>{{ $item->quantity }} {{ $item->unit->value }}</td>
                                        <td>{{ $item->kcal }}</td>
                                        <td>{{ $item->protein_g }}</td>
                                        <td>{{ $item->carbs_g }}</td>
                                        <td>{{ $item->fat_g }}</td>
                                        <td>@if ($item->trashed()) <span class="badge badge-inactive">removed</span> @endif</td>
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
