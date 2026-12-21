<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One resumable study-assistant chat.
 *
 * History is kept here rather than in the browser: the turns live in
 * `conversation_messages` and the scope the chat was opened in lives on this row
 * (a subject, or nothing for "all subjects"; a document when the chat is about
 * summarising one). Having both server-side is what lets a chat be resumed and
 * gives the assistant real multi-turn context.
 */
class Conversation extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'subject_id',
        'document_id',
        'title',
    ];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The retrieval scope: a subject, or null for "all subjects".
     *
     * @return BelongsTo<Subject, $this>
     */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    /**
     * The document a summary chat is about, if this one is.
     *
     * @return BelongsTo<Document, $this>
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    /**
     * The turns, oldest first — the order they are replayed to the assistant.
     *
     * @return HasMany<ConversationMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(ConversationMessage::class)->orderBy('id');
    }
}
