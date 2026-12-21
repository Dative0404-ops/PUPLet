<?php

namespace App\Models;

use Database\Factories\AiUsageLogFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What one AI provider call cost.
 *
 * A pure ledger: nothing here is ever edited, and the link back to the batch is
 * `nullOnDelete`, so the record of what was spent outlives the thing it paid
 * for.
 */
class AiUsageLog extends Model
{
    /** @use HasFactory<AiUsageLogFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'question_generation_id',
        'question_verification_id',
        'conversation_id',
        'provider',
        'model',
        'prompt_tokens',
        'completion_tokens',
        'total_tokens',
        'cost_usd',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'prompt_tokens' => 'integer',
            'completion_tokens' => 'integer',
            'total_tokens' => 'integer',
            'cost_usd' => 'decimal:6',
        ];
    }

    /** @return BelongsTo<QuestionGeneration, $this> */
    public function generation(): BelongsTo
    {
        return $this->belongsTo(QuestionGeneration::class, 'question_generation_id');
    }

    /** @return BelongsTo<QuestionVerification, $this> */
    public function verification(): BelongsTo
    {
        return $this->belongsTo(QuestionVerification::class, 'question_verification_id');
    }

    /** @return BelongsTo<Conversation, $this> */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }
}
