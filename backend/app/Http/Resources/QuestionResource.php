<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Question */
class QuestionResource extends JsonResource
{
    /**
     * The admin question payload.
     *
     * `subject` and `topic` are included only when the caller eager-loaded them
     * (the list does; the one-row mutations do not), so the SPA gets the names it
     * needs to render the table without every response paying for the joins.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'body' => $this->body,
            'options' => $this->options,
            'correct_index' => $this->correct_index,
            'explanation' => $this->explanation,
            'difficulty' => $this->difficulty,
            'bloom_level' => $this->bloom_level,
            'origin' => $this->origin,
            'status' => $this->status,
            'subject_id' => $this->subject_id,
            'topic_id' => $this->topic_id,
            'source_document_id' => $this->source_document_id,
            'source_page' => $this->source_page,
            'generation_id' => $this->generation_id,
            'verified_by' => $this->verified_by,
            'verified_at' => $this->verified_at,
            'archived_at' => $this->archived_at,
            'subject' => new SubjectResource($this->whenLoaded('subject')),
            'topic' => new TopicResource($this->whenLoaded('topic')),
            // How many reports are still open against this item, when the caller
            // counted them (the moderation queue does). The escalation badge is
            // drawn from this figure beside the configured threshold; a bank list
            // that did not ask for the count simply omits it.
            'open_reports_count' => $this->whenHas('open_reports_count'),
            // The latest AI verdict, shown beside the Approve/Reject buttons.
            // Present only when the caller eager-loaded it (the bank list does).
            'verification' => new QuestionVerificationResource($this->whenLoaded('latestVerification')),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
