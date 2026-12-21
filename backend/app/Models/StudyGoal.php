<?php

namespace App\Models;

use Database\Factories\StudyGoalFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The weekly targets one candidate sets for themselves.
 *
 * Deliberately a plain model: a goal carries no privilege and no state machine,
 * so every column is mass assignable and nothing here needs a guard. It is a
 * singleton per candidate (`study_goals.user_id` is unique), which is why the
 * relation is a `belongsTo` rather than the `hasMany` the other user-owned
 * records use.
 */
class StudyGoal extends Model
{
    /** @use HasFactory<StudyGoalFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'weekly_exams',
        'weekly_minutes',
        'target_readiness',
    ];

    /**
     * What a candidate starts with before they have set anything.
     *
     * Read by the API when a goal has never been saved and by the seeder, so the
     * dashboard has a shape to render from the first sign-in.
     *
     * @var array<string, int>
     */
    public const DEFAULTS = [
        'weekly_exams' => 3,
        'weekly_minutes' => 180,
        'target_readiness' => 75,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'weekly_exams' => 'integer',
            'weekly_minutes' => 'integer',
            'target_readiness' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
