<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Subject;
use Illuminate\Http\Request;

class SubjectController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $statusFilter = $request->query('status');
        $search = trim((string) $request->query('q', ''));

        $query = Subject::with('creator')
            ->withCount(['videos', 'primaryVideos', 'quizzes', 'tutorSubjects'])
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 WHEN status = 'approved' THEN 1 ELSE 2 END")
            ->orderBy('name');

        if (in_array($statusFilter, [Subject::STATUS_APPROVED, Subject::STATUS_PENDING, Subject::STATUS_REJECTED], true)) {
            $query->where('status', $statusFilter);
        }

        if ($search !== '') {
            $query->where('name', 'like', "%{$search}%");
        }

        $subjects = $query->paginate(15)->appends($request->query());

        $statusCounts = [
            'all' => Subject::count(),
            'pending' => Subject::where('status', Subject::STATUS_PENDING)->count(),
            'approved' => Subject::where('status', Subject::STATUS_APPROVED)->count(),
            'rejected' => Subject::where('status', Subject::STATUS_REJECTED)->count(),
        ];

        return view('admin.subjects.index', compact('subjects', 'statusCounts', 'statusFilter', 'search'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        return view('admin.subjects.create');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255|unique:subjects,name',
            'description' => 'nullable|string|max:1000',
            'status' => 'nullable|in:approved,pending,rejected',
        ]);

        Subject::create([
            'name' => preg_replace('/\s+/', ' ', trim($validated['name'])),
            'description' => $validated['description'] ?? null,
            'status' => $validated['status'] ?? Subject::STATUS_APPROVED,
        ]);

        return redirect()->route('admin.subjects.index')->with('success', 'Subject created successfully!');
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Subject $subject)
    {
        $subject->loadCount(['videos', 'primaryVideos', 'quizzes', 'tutorSubjects']);

        return view('admin.subjects.edit', compact('subject'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Subject $subject)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255|unique:subjects,name,' . $subject->id,
            'description' => 'nullable|string|max:1000',
            'status' => 'required|in:approved,pending,rejected',
        ]);

        $subject->update([
            'name' => preg_replace('/\s+/', ' ', trim($validated['name'])),
            'description' => $validated['description'] ?? null,
            'status' => $validated['status'],
        ]);

        return redirect()->route('admin.subjects.index')->with('success', 'Subject updated successfully!');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Subject $subject)
    {
        // Check if subject is being used
        $videosCount = $subject->videos()->count() + $subject->primaryVideos()->count();
        $quizzesCount = $subject->quizzes()->count();

        if ($videosCount > 0 || $quizzesCount > 0) {
            return redirect()->back()->with('error', 'Cannot delete subject that is being used by content.');
        }

        $subject->delete();

        return redirect()->route('admin.subjects.index')->with('success', 'Subject deleted successfully!');
    }
}
