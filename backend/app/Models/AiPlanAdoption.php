<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Records that an assistant plan message became the user's own program or nutrition plan (once per message and type). */
class AiPlanAdoption extends Model
{
    public const UPDATED_AT = null;

    public const TYPE_WORKOUT = 'workout';

    public const TYPE_NUTRITION = 'nutrition';

    protected $guarded = ['*'];

    public function message(): BelongsTo
    {
        return $this->belongsTo(AiMessage::class, 'ai_message_id');
    }
}
