<?php

namespace App\Http\Controllers\Web\Admin;

use App\Enums\Enums\KnowledgeSourceStatus;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\KnowledgeSourceRequest;
use App\Http\Requests\Admin\UploadKnowledgeDocumentRequest;
use App\Models\KnowledgeDocument;
use App\Models\KnowledgeSource;
use App\Services\Knowledge\KnowledgeDocumentService;
use App\Services\Knowledge\KnowledgeSourceService;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Web Nutrition Knowledge Base management (super admin). Same services as the API; every write is audited. */
class AdminKnowledgeController extends Controller
{
    public function __construct(
        private readonly KnowledgeSourceService $sources,
        private readonly KnowledgeDocumentService $documents,
    ) {}

    public function index(Request $request): View
    {
        $this->authorize('manage', KnowledgeSource::class);

        $filters = $request->validate(['status' => ['nullable', Rule::enum(KnowledgeSourceStatus::class)]]);

        return view('admin.knowledge.index', [
            'sources' => KnowledgeSource::query()
                ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
                ->withCount('documents')->orderByDesc('id')->paginate(20)->withQueryString(),
            'filters' => $filters,
            'statuses' => KnowledgeSourceStatus::values(),
        ]);
    }

    public function create(): View
    {
        $this->authorize('manage', KnowledgeSource::class);

        return view('admin.knowledge.form', ['source' => null]);
    }

    public function store(KnowledgeSourceRequest $request): RedirectResponse
    {
        $this->authorize('manage', KnowledgeSource::class);
        $source = $this->sources->create($request->user(), $request->validated());

        return redirect()->route('admin.knowledge.show', $source->id)->with('success', __('Source created as a draft. Approve it before indexing documents.'));
    }

    public function show(int $id): View
    {
        $this->authorize('manage', KnowledgeSource::class);

        return view('admin.knowledge.show', [
            'source' => KnowledgeSource::query()->findOrFail($id),
            'documents' => KnowledgeDocument::query()->where('source_id', $id)->withCount('chunks')->orderByDesc('version')->get(),
            'maxMb' => (int) config('ai.knowledge.max_upload_mb', 20),
        ]);
    }

    public function approve(Request $request, int $id): RedirectResponse
    {
        return $this->act(fn () => $this->sources->approve($request->user(), KnowledgeSource::query()->findOrFail($id)), 'Source approved.', route('admin.knowledge.show', $id));
    }

    public function retire(Request $request, int $id): RedirectResponse
    {
        return $this->act(fn () => $this->sources->retire($request->user(), KnowledgeSource::query()->findOrFail($id)), 'Source retired. Its content is no longer used by Spartan AI.', route('admin.knowledge.show', $id));
    }

    public function upload(UploadKnowledgeDocumentRequest $request, int $id): RedirectResponse
    {
        $this->authorize('manage', KnowledgeSource::class);

        return $this->act(function () use ($request, $id) {
            $document = $this->documents->upload($request->user(), KnowledgeSource::query()->findOrFail($id), $request->file('file'));

            return redirect()->route('admin.knowledge.documents.show', $document->id)->with(
                $document->status->value === 'failed' ? 'error' : 'success',
                $document->status->value === 'failed' ? __('Extraction failed: :error', ['error' => $document->error]) : __('Text extracted. Review the chunks, then approve.')
            );
        }, null, route('admin.knowledge.show', $id));
    }

    public function document(int $id): View
    {
        $this->authorize('manage', KnowledgeSource::class);
        $document = KnowledgeDocument::query()->withCount('chunks')->with('source')->findOrFail($id);

        return view('admin.knowledge.document', [
            'document' => $document,
            'chunks' => $document->chunks()->orderBy('ordinal')->paginate(15),
        ]);
    }

    public function approveDocument(Request $request, int $id): RedirectResponse
    {
        return $this->act(fn () => $this->documents->approveAndIndex($request->user(), KnowledgeDocument::query()->findOrFail($id)), 'Approved. Indexing finished or queued; check the status below.', route('admin.knowledge.documents.show', $id));
    }

    public function rejectDocument(Request $request, int $id): RedirectResponse
    {
        return $this->act(fn () => $this->documents->reject($request->user(), KnowledgeDocument::query()->findOrFail($id)), 'Document rejected.', route('admin.knowledge.documents.show', $id));
    }

    public function reindexDocument(Request $request, int $id): RedirectResponse
    {
        return $this->act(function () use ($request, $id) {
            $copy = $this->documents->reindex($request->user(), KnowledgeDocument::query()->findOrFail($id));

            return redirect()->route('admin.knowledge.documents.show', $copy->id)->with('success', __('Re-index started as a new version; the current version stays active until it finishes.'));
        }, null, route('admin.knowledge.documents.show', $id));
    }

    /** Runs a service call; a workflow conflict becomes a form error instead of a bare HTTP error page. */
    private function act(Closure $action, ?string $success, string $back): RedirectResponse
    {
        $this->authorize('manage', KnowledgeSource::class);

        try {
            $result = $action();
        } catch (ApiException $e) {
            return redirect($back)->withErrors(['knowledge' => __($e->getMessage())]);
        }

        return $result instanceof RedirectResponse ? $result : redirect($back)->with('success', $success === null ? null : __($success));
    }
}
