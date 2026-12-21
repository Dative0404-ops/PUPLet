<?php

namespace App\Models;

use App\Enums\Difficulty;
use App\Enums\ExamMode;
use App\Enums\SubjectCategory;
use Database\Factories\ExamFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Exam extends Model
{
    /** @use HasFactory<ExamFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'title',
        'description',
        'mode',
        'timed',
        'duration_minutes',
        'area',
        'subject_id',
        'topic_id',
        'difficulty',
        'question_count',
        'passing_percentage',
        'is_published',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'mode' => ExamMode::class,
            'area' => SubjectCategory::class,
            'difficulty' => Difficulty::class,
            'timed' => 'boolean',
            'duration_minutes' => 'integer',
            'question_count' => 'integer',
            'passing_percentage' => 'integer',
            'is_published' => 'boolean',
        ];
    }

    /** @return BelongsTo<Subject, $this> */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    /** @return BelongsTo<Topic, $this> */
    public function topic(): BelongsTo
    {
        return $this->belongsTo(Topic::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<ExamAttempt, $this> */
    public function attempts(): HasMany
    {
        return $this->hasMany(ExamAttempt::class);
    }
}
