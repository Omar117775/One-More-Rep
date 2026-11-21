<?php

namespace App\Http\Resources;

use App\Support\Iso;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AuditLogResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'actor_user_id' => $this->actor_user_id,
            'actor' => $this->whenLoaded('actor', fn () => $this->actor === null ? null : ['id' => $this->actor->id, 'name' => $this->actor->name]),
            'action' => $this->action,
            'entity_type' => $this->entity_type,
            'entity_id' => $this->entity_id,
            'metadata' => $this->scrub((array) ($this->metadata ?? [])),
            'created_at' => Iso::at($this->created_at),
        ];
    }

    /** Email addresses never leave the audit store through the API (keys containing "email" are dropped). */
    private function scrub(array $metadata): array
    {
        $out = [];

        foreach ($metadata as $key => $value) {
            if (is_string($key) && str_contains(strtolower($key), 'email')) {
                continue;
            }

            $out[$key] = is_array($value) ? $this->scrub($value) : $value;
        }

        return $out;
    }
}
