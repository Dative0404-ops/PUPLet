<?php

namespace App\Models;

use App\Enums\ChatMode;
use App\Enums\ChatRole;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One turn of a study-assistant chat.
 *
 * A user turn is the question; an assistant turn is the grounded answer and
 * carries the citations it was drawn from, held as JSON so the chips can be
 * re-rendered when a chat is reopened. `mode` is set on assistant turns only and
 * records which behaviour produced the answer — see `ChatMode`.
 */
class ConversationMessage extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'conversation_id',
        'role',
        'mode',
        'content',
        'sources',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => ChatRole::class,
            'mode' => ChatMode::class,
            'sources' => 'array',
        ];
    }

    /** @return BelongsTo<Conversation, $this> */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }
}
