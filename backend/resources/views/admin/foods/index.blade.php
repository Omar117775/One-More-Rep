@extends('layouts.dashboard')

@section('title', 'Food Database')

@section('content')
    <x-card title="Food database">
        <x-slot:actions>
            <x-filter-bar :action="route('admin.foods')" class="gap-compact">
                <input aria-label="Search name or alias..." class="field" type="text" name="q" value="{{ $filters['q'] ?? '' }}" maxlength="100" placeholder="Search name or alias...">
                <select aria-label="Kind" class="field" name="kind">
                    <option value="">All kinds</option>
                    @foreach ($kinds as $kind)
                        <option value="{{ $kind }}" {{ ($filters['kind'] ?? '') === $kind ? 'selected' : '' }}>{{ ucfirst($kind) }}</option>
                    @endforeach
                </select>
                <select aria-label="Review" class="field" name="review">
                    <option value="">Reviewed and unreviewed</option>
                    <option value="reviewed" {{ ($filters['review'] ?? '') === 'reviewed' ? 'selected' : '' }}>Reviewed</option>
                    <option value="unreviewed" {{ ($filters['review'] ?? '') === 'unreviewed' ? 'selected' : '' }}>Unreviewed</option>
                </select>
                <button type="submit" class="btn-outline">Filter</button>
                <a href="{{ route('admin.foods.create') }}" class="btn-gold btn-compact">New food</a>
            </x-filter-bar>
        </x-slot:actions>
        <x-table>
            <thead>
                <tr><th>Name</th><th>Kind</th><th>kcal / 100 g</th><th>P / C / F</th><th>Quality</th><th>Source</th><th>Status</th><th>Action</th></tr>
            </thead>
            <tbody>
                @forelse ($foods as $food)
                    <tr>
                        <td><strong>{{ $food->name_en }}</strong>@if ($food->name_ar) <span class="text-muted">{{ $food->name_ar }}</span>@endif</td>
                        <td>{{ ucfirst($food->kind->value) }}</td>
                        <td>{{ $food->kcal }}</td>
                        <td>{{ $food->protein_g }} / {{ $food->carbs_g }} / {{ $food->fat_g }}</td>
                        <td><span class="badge badge-gold">{{ ucfirst($food->data_quality->value) }}</span></td>
                        <td>{{ $food->source->value }}{{ $food->source_ref ? ' #'.$food->source_ref : '' }}</td>
                        <td>
                            <span class="badge {{ $food->is_active ? 'badge-active' : 'badge-inactive' }}">{{ $food->is_active ? 'Active' : 'Inactive' }}</span>
                            <span class="badge {{ $food->reviewed_at ? 'badge-active' : 'badge-gold' }}">{{ $food->reviewed_at ? 'Reviewed' : 'Unreviewed' }}</span>
                        </td>
                        <td><a href="{{ route('admin.foods.show', $food->id) }}" class="btn-outline btn-xs">Open</a></td>
                    </tr>
                @empty
                    <x-table-empty :cols="8">No foods found. Import the USDA dataset with <code>php artisan foods:import-usda</code> or add one.</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
        <x-pager :paginator="$foods" />
    </x-card>
@endsection
