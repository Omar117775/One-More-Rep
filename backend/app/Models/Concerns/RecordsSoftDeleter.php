<?php

namespace App\Models\Concerns;

/**
 * For models using SoftDeletes with a `deleted_by` column. Writes deleted_by and deleted_at in
 * one UPDATE so the PostgreSQL CHECK (deleted_by IS NULL OR deleted_at IS NOT NULL) always holds.
 */
trait RecordsSoftDeleter
{
    public function softDeleteBy(int $userId): void
    {
        $this->forceFill([
            'deleted_by' => $userId,
            $this->getDeletedAtColumn() => $this->freshTimestamp(),
        ])->save();
    }
}
