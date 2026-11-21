<?php

namespace App\Http\Resources;

use App\Models\AiPlanRequest;
use App\Support\Iso;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** `result_message` is the conversation message resource, only when succeeded (a plan or, if refused, a refusal message). */
class AiPlanRequestResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'conversation_id' => $this->conversation_id,
            'intent' => $this->intent,
            'status' => $this->status,
            'error_code' => $this->error_code,
            'attempts' => $this->attempts,
            'created_at' => Iso::at($this->created_at),
            'started_at' => Iso::at($this->started_at),
            'finished_at' => Iso::at($this->finished_at),
            'poll_after_seconds' => $this->isOpen() ? 3 : null,
            'result_message' => $this->status === AiPlanRequest::STATUS_SUCCEEDED && $this->resultMessage !== null
                ? new AiMessageResource($this->resultMessage)
                : null,
        ];
    }
}
