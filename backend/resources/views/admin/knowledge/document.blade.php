@extends('layouts.dashboard')

@section('title', 'Document review')

@section('content')
    <x-form-errors />

    @php($status = $document->status->value)
    <x-card>
        <div class="table-header">
            <div class="table-title" dir="auto">{{ $document->source->title }} - v{{ $document->version }}</div>
            <div class="flex gap-compact">
                <a href="{{ route('admin.knowledge.show', $document->source_id) }}" class="btn-outline btn-compact">Back to source</a>
                @if ($status === 'pending_review' || ($status === 'failed' && $document->chunks_count > 0))
                    <form action="{{ route('admin.knowledge.documents.approve', $document->id) }}" method="POST" data-confirm="Approve these chunks and index them? Spartan AI may cite this text once indexing finishes.">
                        @csrf
                        <button type="submit" class="btn-gold btn-compact">{{ $status === 'failed' ? 'Retry indexing' : 'Approve and index' }}</button>
                    </form>
                @endif
                @if ($status === 'pending_review' || $status === 'failed')
                    <form action="{{ route('admin.knowledge.documents.reject', $document->id) }}" method="POST" data-confirm="Reject this document?">
                        @csrf
                        <button type="submit" class="btn-outline btn-compact">Reject</button>
                    </form>
                @endif
                @if ($status === 'indexed' || $status === 'superseded')
                    <form action="{{ route('admin.knowledge.documents.reindex', $document->id) }}" method="POST" data-confirm="Re-embed this text as a new version? The current version stays active until it finishes.">
                        @csrf
                        <button type="submit" class="btn-outline btn-compact">Re-index</button>
                    </form>
                @endif
            </div>
        </div>
        <div class="p-lg">
            <p>
                <span class="badge {{ $status === 'indexed' ? 'badge-active' : ($status === 'failed' ? 'badge-inactive' : 'badge-gold') }}">{{ str_replace('_', ' ', ucfirst($status)) }}</span>
                @if ($document->error)<span class="fs-secondary">Error: {{ $document->error }}</span>@endif
            </p>
            <p class="fs-secondary text-muted" dir="auto">
                File: {{ $document->original_filename }} | {{ number_format($document->byte_size) }} bytes | Pages: {{ $document->page_count ?? 'n/a' }} | Chunks: {{ $document->chunks_count }}
                | Embedding: {{ $document->embedding_model ? $document->embedding_model.' / '.$document->embedding_dims : 'not yet' }}
            </p>
            <p class="fs-secondary text-muted">Check the extracted text against the original before approving. Page numbers shown come from the PDF itself.</p>
        </div>
    </x-card>

    <x-card title="Chunks">
        <x-table>
            <thead><tr><th>#</th><th>Pages</th><th>Heading</th><th>Text</th><th>Embedded</th></tr></thead>
            <tbody>
                @forelse ($chunks as $chunk)
                    <tr>
                        <td>{{ $chunk->ordinal + 1 }}</td>
                        <td>{{ $chunk->page_start === null ? 'n/a' : ($chunk->page_start === $chunk->page_end ? $chunk->page_start : $chunk->page_start.'-'.$chunk->page_end) }}</td>
                        <td dir="auto">{{ $chunk->heading }}</td>
                        <td dir="auto" class="pre-wrap">{{ $chunk->content }}</td>
                        <td>{{ $chunk->embedding !== null ? 'Yes' : 'No' }}</td>
                    </tr>
                @empty
                    <x-table-empty :cols="5">No chunks.</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
        <x-pager :paginator="$chunks" />
    </x-card>
@endsection
