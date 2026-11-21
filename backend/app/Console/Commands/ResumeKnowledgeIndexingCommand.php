<?php

namespace App\Console\Commands;

use App\Enums\Enums\KnowledgeDocumentStatus;
use App\Jobs\IndexKnowledgeDocument;
use App\Models\KnowledgeDocument;
use Illuminate\Console\Command;

/**
 * Re-queues knowledge documents left in `indexing` (e.g. the worker stopped mid-way). Safe to run any time: the job is
 * unique per document and never overlaps, and the indexer resumes from the first chunk without a vector. Never publishes
 * anything by itself; publication still happens only when every chunk is embedded.
 */
class ResumeKnowledgeIndexingCommand extends Command
{
    protected $signature = 'knowledge:resume-indexing';

    protected $description = 'Re-queue knowledge documents that are still in the indexing state';

    public function handle(): int
    {
        $ids = KnowledgeDocument::query()
            ->where('status', KnowledgeDocumentStatus::INDEXING->value)
            ->orderBy('id')
            ->pluck('id');

        foreach ($ids as $id) {
            IndexKnowledgeDocument::dispatch((int) $id);
        }

        $this->info($ids->isEmpty() ? 'No documents are waiting for indexing.' : 'Queued '.$ids->count().' document(s) for indexing.');

        return self::SUCCESS;
    }
}
