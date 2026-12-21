<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Http\Requests\StudyGoal\UpdateStudyGoalRequest;
use App\Http\Resources\StudyGoalResource;
use App\Models\StudyGoal;
use App\Services\DssService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The candidate's dashboard and the study goal behind it.
 *
 * The dashboard is one aggregate payload: every figure on it is derived from the
 * same history, so composing it server-side saves the client five requests that
 * would each re-derive the same mastery. It is read-only and scoped to the
 * caller inside App\Services\DssService, so there is nothing to authorise.
 *
 * The goal endpoints do carry a policy — trivial, because a goal is a singleton
 * addressed without an id — so authorisation stays in the same place as
 * everywhere else rather than being an implicit fact about the URL.
 */
class DashboardController extends Controller
{
    public function __construct(private readonly DssService $dss)
    {
    }

    /** Everything the dashboard renders, in one payload. */
    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->dss->dashboard($request->user())]);
    }

    /** The candidate's weekly targets, defaulted until they are first set. */
    public function studyGoal(Request $request): JsonResponse
    {
        $this->authorize('viewAny', StudyGoal::class);

        return response()->json(['data' => new StudyGoalResource($this->goal($request))]);
    }

    /** Set the weekly targets. Creates the goal the first time it is saved. */
    public function updateStudyGoal(UpdateStudyGoalRequest $request): JsonResponse
    {
        $this->authorize('update', StudyGoal::class);

        $goal = StudyGoal::updateOrCreate(
            ['user_id' => $request->user()->id],
            $request->validated(),
        );

        return response()->json(['data' => new StudyGoalResource($goal)]);
    }

    /**
     * The candidate's saved goal, or an unsaved one carrying the defaults — so
     * the form has something to render before a goal has ever been set.
     */
    private function goal(Request $request): StudyGoal
    {
        return StudyGoal::query()->where('user_id', $request->user()->id)->first()
            ?? new StudyGoal(StudyGoal::DEFAULTS);
    }
}
