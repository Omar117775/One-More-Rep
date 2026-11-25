<?php

namespace App\Services\Knowledge;

use App\Enums\Enums\AuditAction;
use App\Enums\Enums\KnowledgeSourceStatus;
use App\Exceptions\ApiException;
use App\Models\KnowledgeSource;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

/** Admin writes of knowledge sources. Every write is audited with ids and field names only, never text. */
class KnowledgeSourceService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @param  array<string, mixed>  $data */
    public function create(User $actor, array $data): KnowledgeSource
    {
        return DB::transaction(function () use ($actor, $data) {
            $source = new KnowledgeSource;
            $source->forceFill($this->fields($data) + ['status' => KnowledgeSourceStatus::DRAFT->value, 'created_by' => $actor->id])->save();
            $this->audit->log($actor, AuditAction::KNOWLEDGE_SOURCE_CREATED->value, $source, ['language' => $source->language]);

            return $source;
        });
    }

    /** @param  array<string, mixed>  $data */
    public function update(User $actor, KnowledgeSource $source, array $data): KnowledgeSource
    {
        $this->assertNotRetired($source);

        return DB::transaction(function () use ($actor, $source, $data) {
            $source->forceFill($this->fields($data));
            $changed = array_keys($source->getDirty());
            $source->save();

            $this->audit->log($actor, AuditAction::KNOWLEDGE_SOURCE_UPDATED->value, $source, ['fields' => $changed]);

            return $source;
        });
    }

    public function approve(User $actor, KnowledgeSource $source): KnowledgeSource
    {
        if ($source->status !== KnowledgeSourceStatus::DRAFT) {
            throw new ApiException(409, __('Only a draft source can be approved.'), 'knowledge_conflict');
        }

        return DB::transaction(function () use ($actor, $source) {
            $source->forceFill(['status' => KnowledgeSourceStatus::APPROVED->value, 'approved_by' => $actor->id, 'approved_at' => now()])->save();
            $this->audit->log($actor, AuditAction::KNOWLEDGE_SOURCE_APPROVED->value, $source, []);

            return $source;
        });
    }

    /** Retiring is terminal: its chunks stop being retrieved immediately (KnowledgeChunk::active()). */
    public function retire(User $actor, KnowledgeSource $source): KnowledgeSource
    {
        $this->assertNotRetired($source);

        return DB::transaction(function () use ($actor, $source) {
            $wasApproved = $source->status === KnowledgeSourceStatus::APPROVED;
            $source->forceFill(['status' => KnowledgeSourceStatus::RETIRED->value, 'retired_at' => now()]);

            // A draft was never approved: keep the approval CHECK satisfied (approved_* are required once not draft).
            if (! $wasApproved) {
                $source->forceFill(['approved_by' => $actor->id, 'approved_at' => now()]);
            }

            $source->save();
            $this->audit->log($actor, AuditAction::KNOWLEDGE_SOURCE_RETIRED->value, $source, ['was_approved' => $wasApproved]);

            return $source;
        });
    }

    /** Only an untouched draft (no documents) is deleted; everything else is retired so history stays. */
    public function delete(User $actor, KnowledgeSource $source): void
    {
        if ($source->status !== KnowledgeSourceStatus::DRAFT || $source->documents()->exists()) {
            throw new ApiException(409, __('Only a draft source without documents can be deleted. Retire it instead.'), 'knowledge_conflict');
        }

        DB::transaction(function () use ($actor, $source) {
            $this->audit->log($actor, AuditAction::KNOWLEDGE_SOURCE_DELETED->value, $source, []);
            $source->delete();
        });
    }

    private function assertNotRetired(KnowledgeSource $source): void
    {
        if ($source->status === KnowledgeSourceStatus::RETIRED) {
            throw new ApiException(409, __('A retired source cannot be changed.'), 'knowledge_conflict');
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function fields(array $data): array
    {
        return array_intersect_key($data, array_flip(['title', 'publisher', 'authors', 'url', 'license', 'rights_note', 'language']));
    }
}
