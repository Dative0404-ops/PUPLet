<?php

namespace App\Http\Controllers\Admin;

// Base class with shared controller helpers.
use App\Http\Controllers\Controller;
// Shared validation rules for the subject form.
use App\Http\Requests\SubjectRequest;
// Shared validation rules for the topic form.
use App\Http\Requests\TopicRequest;
// A LET coverage area such as General Education.
use App\Models\Subject;
// A topic inside a subject.
use App\Models\Topic;
// Returned when an action redirects the browser.
use Illuminate\Http\RedirectResponse;
// The current request: form input and signed-in user.
use Illuminate\Http\Request;
// Eloquent's array-like result wrapper.
use Illuminate\Support\Collection;
// Returned when an action renders a Blade template.
use Illuminate\View\View;

/**
 * Manage subjects and topics in the LET reviewer catalog.
 */
class CatalogController extends Controller
{
    /**
     * Show the whole LET coverage.
     */
    public function index(): View
    {
        // Get every subject with its topics, ordering, and question counts.
        $subjects = Subject::query()
            // Also fetch each subject's topics in the same query, ordered by position then name.
            ->with(['topics' => fn ($query) => $query->withCount('questions')
                ->orderBy('sort_order')
                ->orderBy('name'),
            ])
            ->withCount('topics')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            // Group the subjects by area.
            ->groupBy('area');

        // Build one section per known area.
        $areas = [];

        foreach (Subject::AREA_LABELS as $area => $label) {
            $areas[] = [
                'area' => $area,
                'label' => $label,
                // This area's subjects, or an empty list when there are none.
                'subjects' => $subjects->get($area, new Collection),
            ];
        }

        return view('admin.catalog', [
            'areas' => $areas,
            // The label map, so forms can offer the area options.
            'areaLabels' => Subject::AREA_LABELS,
        ]);
    }

    /**
     * Add a subject to one of the LET areas.
     */
    public function storeSubject(SubjectRequest $request): RedirectResponse
    {
        $data = $request->validated();
        // No position given? Put the new subject at the end of its area.
        $data['sort_order'] ??= $this->nextSubjectOrder($data['area']);

        Subject::create($data);

        return back()->with('status', 'The subject has been added.');
    }

    /**
     * Rename a subject, move it to another area, or reorder it.
     */
    public function updateSubject(SubjectRequest $request, Subject $subject): RedirectResponse
    {
        // Save the changes, but drop a blank order so the position stays the same.
        $subject->update($this->withoutBlankOrder($request->validated()));

        return back()->with('status', 'The subject has been updated.');
    }

    /**
     * Delete a subject, once it holds no topics.
     */
    public function destroySubject(Subject $subject): RedirectResponse
    {
        // Block the delete while the subject still has topics.
        if ($subject->topics()->exists()) {
            return back()->withErrors([
                // Key the catalog view reads for this error.
                'catalog' => 'Delete or move the topics under "'.$subject->name.'" before removing the subject.',
            ]);
        }

        $subject->delete();

        return back()->with('status', 'The subject has been deleted.');
    }

    /**
     * Add a topic under a subject.
     */
    public function storeTopic(TopicRequest $request): RedirectResponse
    {
        $data = $request->validated();
        // No position given? Put the new topic at the end of its subject.
        $data['sort_order'] ??= $this->nextTopicOrder($data['subject_id']);

        Topic::create($data);

        return back()->with('status', 'The topic has been added.');
    }

    /**
     * Rename a topic, move it to another subject, or reorder it.
     */
    public function updateTopic(TopicRequest $request, Topic $topic): RedirectResponse
    {
        // Save the changes, but drop a blank order so the position stays the same.
        $topic->update($this->withoutBlankOrder($request->validated()));

        return back()->with('status', 'The topic has been updated.');
    }

    /**
     * Delete a topic, once it holds no questions.
     */
    public function destroyTopic(Topic $topic): RedirectResponse
    {
        // Block the delete while questions remain under this topic.
        $questions = $topic->questions()->count();

        if ($questions > 0) {
            return back()->withErrors([
                // Key the catalog view reads for this error.
                'catalog' => 'Move or delete the '.$questions.' question(s) under "'.$topic->name.'" first.',
            ]);
        }

        $topic->delete();

        return back()->with('status', 'The topic has been deleted.');
    }

    /**
     * Drop a blank sort order so an existing position is left alone.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function withoutBlankOrder(array $data): array
    {
        // A blank (null) sort order means "leave the position unchanged".
        if (($data['sort_order'] ?? null) === null) {
            // Remove the key so update() does not overwrite the stored position.
            unset($data['sort_order']);
        }

        return $data;
    }

    /**
     * The position a new subject takes at the end of its area.
     */
    private function nextSubjectOrder(string $area): int
    {
        // Highest existing position in the area, plus one.
        return (int) Subject::where('area', $area)->max('sort_order') + 1;
    }

    /**
     * The position a new topic takes at the end of its subject.
     */
    private function nextTopicOrder(int $subjectId): int
    {
        // Highest existing position in the subject, plus one.
        return (int) Topic::where('subject_id', $subjectId)->max('sort_order') + 1;
    }
}
