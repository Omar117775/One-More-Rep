<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\Enums\AuditAction;
use App\Enums\Enums\KnowledgeSourceStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\KnowledgeSourceRequest;
use App\Http\Requests\Admin\UploadKnowledgeDocumentRequest;
use App\Http\Resources\KnowledgeChunkResource;
use App\Http\Resources\KnowledgeDocumentResource;
use App\Http\Resources\KnowledgeSourceResource;
use App\Models\KnowledgeDocument;
use App\Models\KnowledgeSource;
use App\Services\Audit\AuditLogger;
use App\Services\Knowledge\Contracts\KnowledgeRetriever;
use App\Services\Knowledge\KnowledgeDocumentService;
use App\Services\Knowledge\KnowledgeSourceService;
use App\Support\Pagination\PaginationConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Super admin Nutrition Knowledge Base: sources, document versions, review, indexing and a retrieval test. Every write is audited. */
class KnowledgeController extends Controller
{
    public function __construct(
        private readonly KnowledgeSourceService $sources,
        private readonly KnowledgeDocumentService $documents,
        private readonly KnowledgeRetriever $retriever,
        private readonly AuditLogger $audit,
    ) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('manage', KnowledgeSource::class);

        $filters = $request->validate([
            'status' => ['sometimes', 'nullable', Rule::enum(KnowledgeSourceStatus::class)],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        return KnowledgeSourceResource::collection(
            KnowledgeSource::query()
                ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
                ->orderByDesc('id')
                ->paginate(PaginationConfig::perPage($filters['per_page'] ?? null))
        )->response();
    }

    public function show(int $source): JsonResponse
    {
        Gate::authorize('manage', KnowledgeSource::class);

        return (new KnowledgeSourceResource(KnowledgeSource::query()->with(['documents' => fn ($q) => $q->withCount('chunks')->orderByDesc('version')])->findOrFail($source)))->response();
    }

    public function store(KnowledgeSourceRequest $request): JsonResponse
    {
        Gate::authorize('manage', KnowledgeSource::class);

        return (new KnowledgeSourceResource($this->sources->create($request->user(), $request->validated())))->response()->setStatusCode(201);
    }

    public function update(KnowledgeSourceRequest $request, int $source): JsonResponse
    {
        Gate::authorize('manage', KnowledgeSource::class);

        return (new KnowledgeSourceResource($this->sources->update($request->user(), KnowledgeSource::query()->findOrFail($source), $request->validated())))->response();
    }

    public function destroy(Request $request, int $source): JsonResponse
    {
        Gate::authorize('manage', KnowledgeSource::class);
        $this->sources->delete($request->user(), KnowledgeSource::query()->findOrFail($source));

        return response()->json(null, 204);
    }

    public function approve(Request $request, int $source): JsonResponse
    {
        Gate::authorize('manage', KnowledgeSource::class);

        return (new KnowledgeSourceResource($this->sources->approve($request->user(), KnowledgeSource::query()->findOrFail($source))))->response();
    }

    public function retire(Request $request, int $source): JsonResponse
    {
        Gate::authorize('manage', KnowledgeSource::class);

        return (new KnowledgeSourceResource($this->sources->retire($request->user(), KnowledgeSource::query()->findOrFail($source))))->response();
    }

    public function upload(UploadKnowledgeDocumentRequest $request, int $source): JsonResponse
    {
        Gate::authorize('manage', KnowledgeSource::class);
        $document = $this->documents->upload($request->user(), KnowledgeSource::query()->findOrFail($source), $request->file('file'));

        return (new KnowledgeDocumentResource($document->loadCount('chunks')))->response()->setStatusCode(201);
    }

    public function document(int $document): JsonResponse
    {
        Gate::authorize('manage', KnowledgeSource::class);

        return (new KnowledgeDocumentResource(KnowledgeDocument::query()->withCount('chunks')->findOrFail($document)))->response();
    }

    public function chunks(Request $request, int $document): JsonResponse
    {
        Gate::authorize('manage', KnowledgeSource::class);
        $request->validate(['per_page' => ['sometimes', 'integer', 'min:1', 'max:100']]);
        $model = KnowledgeDocument::query()->findOrFail($document);

        return KnowledgeChunkResource::collection(
            $model->chunks()->orderBy('ordinal')->paginate(PaginationConfig::perPage($request->integer('per_page') ?: null))
        )->response();
    }

    public function approveDocument(Request $request, int $document): JsonResponse
    {
        Gate::authorize('manage', KnowledgeSource::class);

        return (new KnowledgeDocumentResource($this->documents->approveAndIndex($request->user(), KnowledgeDocument::query()->findOrFail($document))->loadCount('chunks')))->response();
    }

    public function rejectDocument(Request $request, int $document): JsonResponse
    {
        Gate::authorize('manage', KnowledgeSource::class);

        return (new KnowledgeDocumentResource($this->documents->reject($request->user(), KnowledgeDocument::query()->findOrFail($document))->loadCount('chunks')))->response();
    }

    public function reindexDocument(Request $request, int $document): JsonResponse
    {
        Gate::authorize('manage', KnowledgeSource::class);

        return (new KnowledgeDocumentResource($this->documents->reindex($request->user(), KnowledgeDocument::query()->findOrFail($document))->loadCount('chunks')))->response()->setStatusCode(202);
    }

    /** Retrieval test: the same retriever Spartan AI uses. The query is audited by length only. */
    public function search(Request $request): JsonResponse
    {
        Gate::authorize('manage', KnowledgeSource::class);

        $data = $request->validate([
            'q' => ['required', 'string', 'min:2', 'max:500'],
            'top_k' => ['sometimes', 'integer', 'min:1', 'max:20'],
        ]);

        $result = $this->retriever->retrieve($data['q'], $data['top_k'] ?? null);
        $hits = array_map(fn ($hit) => $hit->toArray(), $result->hits);

        $this->audit->log($request->user(), AuditAction::KNOWLEDGE_SEARCHED->value, $request->user(), [
            'query_length' => mb_strlen($data['q']), 'chunk_ids' => array_column($hits, 'chunk_id'), 'degraded' => $result->degraded,
        ]);

        return response()->json(['data' => $hits, 'meta' => ['degraded' => $result->degraded, 'has_content' => $result->hasContent]]);
    }
}
