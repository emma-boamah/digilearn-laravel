<?php

namespace App\Http\Controllers;

use App\Models\LevelProgression;
use App\Models\UserProgress;
use App\Services\LearningHistoryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class ProgressController extends Controller
{
    public function __construct(
        private readonly LearningHistoryService $historyService
    ) {
    }

    /**
     * Show unified Progress & Learning History dashboard.
     */
    public function index(Request $request)
    {
        $user = Auth::user();
        $requestedGroup = $user->current_level_group ?? session('selected_level_group', 'primary-lower');
        $overview = $this->historyService->getDashboardOverview($user, $requestedGroup);

        $activeTab = $request->get('tab', 'overview');
        $filter = $request->get('filter', 'all'); // all, in_progress, completed
        $type = $request->get('type', 'all');     // all, lesson, quiz
        $search = $request->get('search');
        $page = max(1, (int) $request->get('page', 1));

        $history = $this->historyService->getUnifiedHistory(
            $user->id,
            $filter,
            $type,
            $search,
            12,
            $page
        );

        return view('dashboard.my-progress', array_merge($overview, [
            'activeTab' => $activeTab,
            'filter' => $filter,
            'type' => $type,
            'search' => $search,
            'historyItems' => $history['items'],
            'historyStats' => $history['stats'],
        ]));
    }

    /**
     * Unified Learning History endpoint (also handles legacy /dashboard/my-projects).
     */
    public function history(Request $request)
    {
        return redirect()->route('dashboard.my-progress', array_filter([
            'tab' => 'history',
            'filter' => $request->get('filter'),
            'type' => $request->get('type'),
            'search' => $request->get('search'),
        ]));
    }

    /**
     * Show detailed progress report for a grade level (Option C: no locked grades).
     */
    public function detailedReport($grade = null)
    {
        $reportData = $this->historyService->getDetailedReportData(Auth::user(), $grade);

        if (!$reportData) {
            return redirect()->route('dashboard.my-progress')
                ->with('error', 'The requested grade could not be found.');
        }

        return view('dashboard.detailed-report', $reportData)
            ->with('academicYear', get_academic_year());
    }

    /**
     * Record lesson watch progress and sync dashboard aggregates.
     */
    public function recordLessonProgress(Request $request, $lessonId)
    {
        $request->validate([
            'watch_time' => 'required|integer|min:0',
            'current_timestamp' => 'nullable|integer|min:0',
            'total_duration' => 'nullable|numeric|min:1',
            'lesson_data' => 'required|array',
        ]);

        $lessonData = $request->lesson_data;
        if ($request->has('current_timestamp')) {
            $lessonData['current_timestamp'] = $request->current_timestamp;
        }

        $result = $this->historyService->recordLessonWatch(
            Auth::id(),
            $lessonData,
            (int) $request->watch_time,
            $request->total_duration ?: 300
        );

        $completion = $result['completion'];

        return response()->json([
            'success' => true,
            'completion_percentage' => $completion->completion_percentage,
            'fully_completed' => $completion->fully_completed,
            'message' => $completion->fully_completed ? 'Lesson completed!' : 'Progress saved',
        ]);
    }

    /**
     * Record a quiz attempt via the structured API endpoint and sync progress.
     */
    public function recordQuizAttempt(Request $request, $quizId)
    {
        $request->validate([
            'answers' => 'required|array',
            'time_taken' => 'required|integer|min:1',
            'quiz_data' => 'required|array',
        ]);

        $attempt = $this->historyService->recordQuizSubmission(
            Auth::id(),
            $request->quiz_data,
            $request->answers,
            (int) $request->time_taken
        );

        return response()->json([
            'success' => true,
            'score_percentage' => $attempt->score_percentage,
            'passed' => $attempt->passed,
            'correct_answers' => $attempt->correct_answers,
            'total_questions' => $attempt->total_questions,
            'message' => $attempt->passed ? 'Quiz passed!' : 'Quiz completed. Try again to improve your score.',
        ]);
    }

    /**
     * Option C: Progression is purely informational — returns current metrics without locking
     * or auto-mutating the user's grade.
     */
    public function checkProgression($level)
    {
        $canonicalGroup = $this->historyService->resolveLevelGroupSlug($level);
        $progress = $this->historyService->syncUserProgress(Auth::id(), $canonicalGroup);

        return response()->json([
            'success' => true,
            'eligible' => false,
            'auto_progression_enabled' => false,
            'current_level' => $canonicalGroup,
            'next_level' => null,
            'progress_data' => $progress->getPerformanceMetrics(),
            'message' => 'All grades are open — you can explore any grade level freely.',
        ]);
    }

    /**
     * Manually record a level transition for a student (admin action).
     */
    public function manualProgression(Request $request, $userId, $toLevel)
    {
        $request->validate([
            'from_level' => 'required|string',
            'reason' => 'nullable|string',
        ]);

        $fromLevel = $request->from_level;
        $fromGroup = $this->historyService->resolveLevelGroupSlug($fromLevel);
        $toGroup = $this->historyService->resolveLevelGroupSlug($toLevel);

        LevelProgression::recordProgression($userId, $fromLevel, $toLevel, [
            'from_level_group' => $fromGroup,
            'to_level_group' => $toGroup,
            'final_score' => 0,
            'lessons_completed' => 0,
            'quizzes_passed' => 0,
            'average_quiz_score' => 0,
            'criteria_met' => ['manual_progression' => true, 'reason' => $request->reason],
        ]);

        session(['selected_level_group' => $toGroup]);

        Log::info('manual_level_progression', [
            'admin_user_id' => Auth::id(),
            'target_user_id' => $userId,
            'from_level' => $fromLevel,
            'to_level' => $toLevel,
            'reason' => $request->reason,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'User level transition recorded successfully.',
        ]);
    }

    /**
     * Refresh recent lessons and quizzes data for live dashboard updates.
     */
    public function refreshRecentLessons(Request $request)
    {
        $user = Auth::user();
        $currentLevel = $user->current_level_group ?? session('selected_level_group', 'primary-lower');
        $snapshot = $this->historyService->getRecentActivitySnapshot($user->id, $currentLevel);

        return response()->json(array_merge(['success' => true], $snapshot));
    }
}
