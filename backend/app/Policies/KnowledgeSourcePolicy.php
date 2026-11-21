<?php

namespace App\Policies;

use App\Models\User;

/** The Nutrition Knowledge Base is managed by the super admin only (sources, documents, review, indexing, search). */
class KnowledgeSourcePolicy
{
    public function manage(User $user): bool
    {
        return $user->isSuperAdmin();
    }
}
