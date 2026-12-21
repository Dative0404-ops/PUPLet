<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Support\LetTrack;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class StudentTrackController extends Controller
{
    /**
     * Update the LET track of the signed-in student.
     */
    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'exam_type' => ['required', Rule::in(array_keys(LetTrack::EXAM_TYPES))],
            'specialization' => [
                'required',
                'string',
                Rule::in(LetTrack::specializations($request->input('exam_type'))),
            ],
        ]);

        $request->user()->update($validated);

        return redirect()
            ->route('dashboard')
            ->with('status', 'Your LET track has been updated.');
    }
}
