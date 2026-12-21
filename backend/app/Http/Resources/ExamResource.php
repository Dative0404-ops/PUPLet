<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Exam */
class ExamResource extends JsonResource
{
    /**
     * An exam blueprint.
     *
     * The whole configuration is exposed — mode, timed/duration, and the area,
     * subject, topic and difficulty scopes — because the setup screen and the
     * catalogue both render it and neither should have to guess. `subject` and
     * `topic` are included only when eager-loaded.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'mode' => $this->mode,
            'timed' => $this->timed,
            'duration_minutes' => $this->duration_minutes,
            'area' => $this->area,
            'subject_id' => $this->subject_id,
            'topic_id' => $this->topic_id,
            'difficulty' => $this->difficulty,
            'question_count' => $this->question_count,
            'passing_percentage' => $this->passing_percentage,
            'is_published' => $this->is_published,
            'subject' => new SubjectResource($this->whenLoaded('subject')),
            'topic' => new TopicResource($this->whenLoaded('topic')),
            'created_at' => $this->created_at,
        ];
    }
}
