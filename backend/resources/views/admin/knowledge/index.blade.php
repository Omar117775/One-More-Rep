@extends('layouts.dashboard')

@section('title', __('Nutrition Knowledge Base'))

@section('content')
    <x-card :title="__('Nutrition knowledge base')">
        <x-slot:actions>
            <x-filter-bar :action="route('admin.knowledge')" class="gap-compact">
                <select aria-label="{{ __('Status') }}" class="field" name="status">
                    <option value="">{{ __('All statuses') }}</option>
                    @foreach ($statuses as $status)
                        <option value="{{ $status }}" {{ ($filters['status'] ?? '') === $status ? 'selected' : '' }}>{{ Label::of($status) }}</option>
                    @endforeach
                </select>
                <button type="submit" class="btn-outline">{{ __('Filter') }}</button>
                <a href="{{ route('admin.knowledge.create') }}" class="btn-gold btn-compact">{{ __('New source') }}</a>
            </x-filter-bar>
        </x-slot:actions>
        <p class="p-lg fs-secondary text-muted">{{ __('Spartan AI cites only approved sources listed here. Upload a document only if you have verified the right to use it (license and rights note are required).') }}</p>
        <x-table>
            <thead>
                <tr><th>{{ __('Title') }}</th><th>{{ __('Publisher') }}</th><th>{{ __('License') }}</th><th>{{ __('Language') }}</th><th>{{ __('Documents') }}</th><th>{{ __('Status') }}</th><th>{{ __('Action') }}</th></tr>
            </thead>
            <tbody>
                @forelse ($sources as $source)
                    <tr>
                        <td><strong dir="auto">{{ $source->title }}</strong></td>
                        <td dir="auto">{{ $source->publisher }}</td>
                        <td dir="auto">{{ $source->license }}</td>
                        <td>{{ strtoupper($source->language) }}</td>
                        <td>{{ $source->documents_count }}</td>
                        <td><span class="badge {{ $source->status->value === 'approved' ? 'badge-active' : ($source->status->value === 'retired' ? 'badge-inactive' : 'badge-gold') }}">{{ Label::of($source->status->value) }}</span></td>
                        <td><a href="{{ route('admin.knowledge.show', $source->id) }}" class="btn-outline btn-xs">{{ __('Open') }}</a></td>
                    </tr>
                @empty
                    <x-table-empty :cols="7">{{ __('No sources yet. Nothing is shipped with the app; add a source whose license you have verified.') }}</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
        <x-pager :paginator="$sources" />
    </x-card>
@endsection
