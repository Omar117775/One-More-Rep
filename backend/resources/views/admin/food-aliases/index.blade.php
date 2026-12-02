@extends('layouts.dashboard')

@section('title', __('Food Alias Review'))

@section('content')
    <x-form-errors />

    <x-card :title="__('Food alias review')">
        <x-slot:actions>
            <x-filter-bar :action="route('admin.food-aliases')" class="gap-compact">
                <select aria-label="{{ __('Status') }}" class="field" name="status">
                    <option value="pending" {{ $status === 'pending' ? 'selected' : '' }}>{{ __('Pending') }}</option>
                    <option value="approved" {{ $status === 'approved' ? 'selected' : '' }}>{{ __('Approved') }}</option>
                    <option value="rejected" {{ $status === 'rejected' ? 'selected' : '' }}>{{ __('Rejected') }}</option>
                </select>
                <button type="submit" class="btn-outline">{{ __('Filter') }}</button>
            </x-filter-bar>
        </x-slot:actions>
        <p class="p-lg fs-secondary text-muted">{{ __('Pending aliases are searchable, but are never used to pick a food automatically. Approve an alias only after checking it names that exact food (including its cooking state). Rejecting a curated alias keeps it as rejected (hidden from search and matching, and never re-imported); a rejected alias can be approved again.') }}</p>

        @if ($status === 'pending' && $aliases->count() > 0)
            <form id="bulk-approve" action="{{ route('admin.food-aliases.approve') }}" method="POST">@csrf</form>
        @endif

        <x-table>
            <thead>
                <tr>
                    @if ($status === 'pending')<th></th>@endif
                    <th>{{ __('Food') }}</th><th>{{ __('Alias') }}</th><th>{{ __('Locale') }}</th><th>{{ __('Source') }}</th><th>{{ __('Note') }}</th><th>{{ __('Status') }}</th><th>{{ __('Action') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($aliases as $alias)
                    <tr>
                        @if ($status === 'pending')
                            <td><input type="checkbox" name="ids[]" value="{{ $alias->id }}" form="bulk-approve" aria-label="{{ __('Select alias :alias', ['alias' => $alias->alias]) }}"></td>
                        @endif
                        <td><a href="{{ route('admin.foods.show', $alias->food_id) }}">{{ $alias->food?->name_en }}</a>@if ($alias->food?->source_ref) <span class="text-muted">#{{ $alias->food->source_ref }}</span>@endif</td>
                        <td dir="auto"><strong>{{ $alias->alias }}</strong></td>
                        <td>{{ \App\Support\Localization\Label::locale($alias->locale->value) }}</td>
                        <td><span class="badge badge-gold" title="{{ $alias->source->value }}">{{ \App\Support\Localization\Label::of($alias->source) }}</span></td>
                        <td class="fs-secondary" dir="auto">{{ $alias->source_note }}</td>
                        <td><span class="badge {{ match ($alias->status->value) { 'approved' => 'badge-active', 'rejected' => 'badge-danger', default => 'badge-gold' } }}">{{ Label::of($alias->status->value) }}</span></td>
                        <td>
                            <div class="flex gap-compact">
                                @if ($status !== 'approved')
                                    <form action="{{ route('admin.foods.aliases.approve', [$alias->food_id, $alias->id]) }}" method="POST">
                                        @csrf
                                        <button type="submit" class="btn-gold btn-xs">{{ __('Approve') }}</button>
                                    </form>
                                @endif
                                @if ($status !== 'rejected')
                                    <form action="{{ route('admin.foods.aliases.destroy', [$alias->food_id, $alias->id]) }}" method="POST" data-confirm="{{ $alias->source->value === 'curated_list' ? __('Reject this alias?') : __('Delete this alias?') }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn-outline btn-xs">{{ $alias->source->value === 'curated_list' ? __('Reject') : __('Remove') }}</button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <x-table-empty :cols="8">{!! __('No :status aliases. Import the curated list with :command.', ['status' => e($status), 'command' => '<code>php artisan foods:import-aliases</code>']) !!}</x-table-empty>
                @endforelse
            </tbody>
        </x-table>

        @if ($status === 'pending' && $aliases->count() > 0)
            <div class="p-lg">
                <button type="submit" form="bulk-approve" class="btn-gold btn-compact">{{ __('Approve selected') }}</button>
            </div>
        @endif
        <x-pager :paginator="$aliases" />
    </x-card>
@endsection
