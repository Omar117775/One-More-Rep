@extends('layouts.dashboard')

@section('title', $source->title)

@section('content')
    <x-form-errors />

    <x-card>
        <div class="table-header">
            <div class="table-title" dir="auto">{{ $source->title }}</div>
            <div class="flex gap-compact">
                <a href="{{ route('admin.knowledge') }}" class="btn-outline btn-compact">{{ __('Back') }}</a>
                @if ($source->status->value === 'draft')
                    <form action="{{ route('admin.knowledge.approve', $source->id) }}" method="POST" data-confirm="{{ __('Approve this source? Confirm you have verified the license and rights note.') }}">
                        @csrf
                        <button type="submit" class="btn-gold btn-compact">{{ __('Approve source') }}</button>
                    </form>
                @endif
                @if ($source->status->value !== 'retired')
                    <form action="{{ route('admin.knowledge.retire', $source->id) }}" method="POST" data-confirm="{{ __('Retire this source? Spartan AI stops using it immediately. This cannot be undone.') }}">
                        @csrf
                        <button type="submit" class="btn-outline btn-compact">{{ __('Retire') }}</button>
                    </form>
                @endif
            </div>
        </div>
        <div class="p-lg">
            <p>
                <span class="badge {{ $source->status->value === 'approved' ? 'badge-active' : ($source->status->value === 'retired' ? 'badge-inactive' : 'badge-gold') }}">{{ Label::of($source->status->value) }}</span>
                <span class="badge badge-gold">{{ strtoupper($source->language) }}</span>
            </p>
            <p dir="auto"><strong>{{ __('Publisher:') }}</strong> {{ $source->publisher }}@if ($source->authors) | <strong>{{ __('Authors:') }}</strong> {{ $source->authors }}@endif</p>
            @if ($source->url)<p dir="auto"><strong>{{ __('URL:') }}</strong> {{ $source->url }}</p>@endif
            <p dir="auto"><strong>{{ __('License:') }}</strong> {{ $source->license }}</p>
            <p class="fs-secondary text-muted" dir="auto"><strong>{{ __('Rights note:') }}</strong> {{ $source->rights_note }}</p>
        </div>
    </x-card>

    @if ($source->status->value !== 'retired')
        <x-card :title="__('Upload a document version')">
            <div class="p-lg">
                @if (\App\Support\Uploads::enabled())
                    <form class="flex flex-wrap gap-sm" action="{{ route('admin.knowledge.upload', $source->id) }}" method="POST" enctype="multipart/form-data">
                        @csrf
                        <input class="field" type="file" name="file" required accept=".pdf,.txt,.md,.markdown,.html,.htm">
                        <button type="submit" class="btn-gold btn-compact">{{ __('Upload and extract') }}</button>
                    </form>
                    <p class="fs-secondary text-muted">{{ __('PDF, TXT, Markdown or HTML, up to :maxMb MB. Text is extracted and split into chunks for your review; nothing is used until you approve it.', ['maxMb' => $maxMb]) }}</p>
                @else
                    <p class="fs-secondary text-muted" role="status">{{ __('Document uploads are temporarily disabled on this server.') }}</p>
                @endif
            </div>
        </x-card>
    @endif

    <x-card :title="__('Document versions')">
        <x-table>
            <thead><tr><th>{{ __('Version') }}</th><th>{{ __('File') }}</th><th>{{ __('Pages') }}</th><th>{{ __('Chunks') }}</th><th>{{ __('Status') }}</th><th>{{ __('Embedding') }}</th><th></th></tr></thead>
            <tbody>
                @forelse ($documents as $document)
                    <tr>
                        <td>{{ __('v:version', ['version' => $document->version]) }}</td>
                        <td dir="auto">{{ $document->original_filename }}</td>
                        <td>{{ $document->page_count ?? __('N/A') }}</td>
                        <td>{{ $document->chunks_count }}</td>
                        <td>
                            <span class="badge {{ $document->status->value === 'indexed' ? 'badge-active' : ($document->status->value === 'failed' ? 'badge-inactive' : 'badge-gold') }}">{{ Label::of($document->status->value) }}</span>
                            @if ($document->error)<span class="fs-secondary text-muted">{{ $document->error }}</span>@endif
                        </td>
                        <td>{{ $document->embedding_model ? $document->embedding_model.' / '.$document->embedding_dims : '' }}</td>
                        <td><a href="{{ route('admin.knowledge.documents.show', $document->id) }}" class="btn-outline btn-xs">{{ __('Review') }}</a></td>
                    </tr>
                @empty
                    <x-table-empty :cols="7">{{ __('No documents uploaded.') }}</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
    </x-card>
@endsection
