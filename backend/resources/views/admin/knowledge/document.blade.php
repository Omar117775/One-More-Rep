@extends('layouts.dashboard')

@section('title', __('Document review'))

@section('content')
    <x-form-errors />

    @php($status = $document->status->value)
    <x-card>
        <div class="table-header">
            <div class="table-title" dir="auto">{{ __(':title - v:version', ['title' => $document->source->title, 'version' => $document->version]) }}</div>
            <div class="flex gap-compact">
                <a href="{{ route('admin.knowledge.show', $document->source_id) }}" class="btn-outline btn-compact">{{ __('Back to source') }}</a>
                @if ($status === 'pending_review' || ($status === 'failed' && $document->chunks_count > 0))
                    <form action="{{ route('admin.knowledge.documents.approve', $document->id) }}" method="POST" data-confirm="{{ __('Approve these chunks and index them? Spartan AI may cite this text once indexing finishes.') }}">
                        @csrf
                        <button type="submit" class="btn-gold btn-compact">{{ $status === 'failed' ? __('Retry indexing') : __('Approve and index') }}</button>
                    </form>
                @endif
                @if ($status === 'pending_review' || $status === 'failed')
                    <form action="{{ route('admin.knowledge.documents.reject', $document->id) }}" method="POST" data-confirm="{{ __('Reject this document?') }}">
                        @csrf
                        <button type="submit" class="btn-outline btn-compact">{{ __('Reject') }}</button>
                    </form>
                @endif
                @if ($status === 'indexed' || $status === 'superseded')
                    <form action="{{ route('admin.knowledge.documents.reindex', $document->id) }}" method="POST" data-confirm="{{ __('Re-embed this text as a new version? The current version stays active until it finishes.') }}">
                        @csrf
                        <button type="submit" class="btn-outline btn-compact">{{ __('Re-index') }}</button>
                    </form>
                @endif
            </div>
        </div>
        <div class="p-lg">
            <p>
                <span class="badge {{ $status === 'indexed' ? 'badge-active' : ($status === 'failed' ? 'badge-inactive' : 'badge-gold') }}">{{ Label::of($status) }}</span>
                @if ($document->error)<span class="fs-secondary">{{ __('Error: :error', ['error' => $document->error]) }}</span>@endif
            </p>
            <p class="fs-secondary text-muted" dir="auto">
                {{ __('File: :original_filename | :byte_size bytes | Pages: :page_count | Chunks: :chunks_count | Embedding: :embedding_dims', ['original_filename' => $document->original_filename, 'byte_size' => number_format($document->byte_size, 0, '.', app()->getLocale() === 'ar' ? '٬' : ','), 'page_count' => $document->page_count ?? __('N/A'), 'chunks_count' => $document->chunks_count, 'embedding_dims' => $document->embedding_model ? $document->embedding_model.' / '.$document->embedding_dims : __('Not yet')]) }}
            </p>
            <p class="fs-secondary text-muted">{{ __('Check the extracted text against the original before approving. Page numbers shown come from the PDF itself.') }}</p>
        </div>
    </x-card>

    <x-card :title="__('Chunks')">
        <x-table>
            <thead><tr><th>#</th><th>{{ __('Pages') }}</th><th>{{ __('Heading') }}</th><th>{{ __('Text') }}</th><th>{{ __('Embedded') }}</th></tr></thead>
            <tbody>
                @forelse ($chunks as $chunk)
                    <tr>
                        <td>{{ $chunk->ordinal + 1 }}</td>
                        <td>{{ $chunk->page_start === null ? __('N/A') : ($chunk->page_start === $chunk->page_end ? $chunk->page_start : $chunk->page_start.'-'.$chunk->page_end) }}</td>
                        <td dir="auto">{{ $chunk->heading }}</td>
                        <td dir="auto" class="pre-wrap">{{ $chunk->content }}</td>
                        <td>{{ $chunk->embedding !== null ? __('Yes') : __('No') }}</td>
                    </tr>
                @empty
                    <x-table-empty :cols="5">{{ __('No chunks.') }}</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
        <x-pager :paginator="$chunks" />
    </x-card>
@endsection
