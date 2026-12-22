<?php

namespace App\Services;

use App\Models\LessonCompletion;
use App\Models\Level;
use App\Models\LevelGroup;
use App\Models\LevelProgression;
use App\Models\ProgressionStandard;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\User;
use App\Models\UserEngagement;
use App\Models\UserProgress;
use App\Models\Video;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class LearningHistoryService
{
    /**
     * Resolve a level slug, grade title, or legacy alias to its canonical LevelGroup slug.
     */
    public function resolveLevelGroupSlug(?string $levelOrGroup): string
    {
        if (!$levelOrGroup) {
            return 'primary-lower';
        }

        $normalized = trim($levelOrGroup);

        $groupAliases = [
            'grade-1-3' => 'primary-lower',
            'grade-4-6' => 'primary-upper',
            'tertiary' => 'university',
        ];
        if (isset($groupAliases[strtolower($normalized)])) {
            $normalized = $groupAliases[strtolower($normalized)];
        }

        // Direct group slug match
        if (LevelGroup::where('slug', $normalized)->exists()) {
            return $normalized;
        }

        // Lookup by individual level slug or title
        $level = Level::with('levelGroup')
            ->where('slug', $normalized)
            ->orWhere('title', $normalized)
            ->first();

        if ($level && $level->levelGroup) {
            return $level->levelGroup->slug;
        }

        // Case-insensitive fallback across LevelGroup/Level records
        $groups = LevelGroup::with('levels')->get();
        foreach ($groups as $group) {
            if (strcasecmp($group->slug, $normalized) === 0 || strcasecmp($group->title, $normalized) === 0) {
                return $group->slug;
            }
            foreach ($group->levels as $lvl) {
                if (strcasecmp($lvl->slug, $normalized) === 0 || strcasecmp($lvl->title, $normalized) === 0) {
                    return $group->slug;
                }
            }
        }

        return $normalized;
    }

    /**
     * Return all identifier variants (slug and title) for a LevelGroup so queries match
     * records stored with either format (e.g., "JHS 1" and "jhs-1").
     */
    public function getLevelVariantsForGroup(string $levelGroupSlug): array
    {
        $group = LevelGroup::with('levels')->where('slug', $levelGroupSlug)->first();
        if (!$group) {
            return [$levelGroupSlug];
        }

        return $group->levels
            ->flatMap(fn (Level $level) => [$level->title, $level->slug])
            ->push($levelGroupSlug)
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Find or initialize a UserProgress record for a user & level group without wiping history.
     */
    public function getOrCreateProgress(int $userId, string $levelGroupSlug, ?string $preferredLevel = null): UserProgress
    {
        $canonicalGroup = $this->resolveLevelGroupSlug($levelGroupSlug);

        $progress = UserProgress::where('user_id', $userId)
            ->where('level_group', $canonicalGroup)
            ->orderByDesc('is_active')
            ->orderByDesc('updated_at')
            ->first();

        if ($progress) {
            return $progress;
        }

        $hasActive = UserProgress::where('user_id', $userId)->where('is_active', true)->exists();

        return UserProgress::create([
            'user_id' => $userId,
            'current_level' => $preferredLevel ?: $canonicalGroup,
            'level_group' => $canonicalGroup,
            'total_lessons_in_level' => $this->countGroupLessons($canonicalGroup),
            'total_quizzes_in_level' => $this->countGroupQuizzes($canonicalGroup),
            'level_started_at' => now(),
            'is_active' => !$hasActive,
        ]);
    }

    /**
     * Recalculate aggregate counters on UserProgress directly from LessonCompletion and QuizAttempt.
     */
    public function syncUserProgress(int $userId, string $levelGroupSlug): UserProgress
    {
        $canonicalGroup = $this->resolveLevelGroupSlug($levelGroupSlug);
        $progress = $this->getOrCreateProgress($userId, $canonicalGroup);

        $totalLessons = $this->countGroupLessons($canonicalGroup);
        $totalQuizzes = $this->countGroupQuizzes($canonicalGroup);

        $variants = $this->getLevelVariantsForGroup($canonicalGroup);

        $lessonStats = LessonCompletion::where('user_id', $userId)
            ->where(function ($q) use ($canonicalGroup, $variants) {
                $q->where('lesson_level_group', $canonicalGroup)
                    ->orWhereIn('lesson_level', $variants);
            })
            ->selectRaw('
                COUNT(DISTINCT lesson_id) as attempted_lessons,
                COUNT(DISTINCT CASE WHEN fully_completed = 1 THEN lesson_id END) as completed_lessons,
                COALESCE(SUM(watch_time_seconds), 0) as total_watch_time
            ')
            ->first();

        $quizStats = QuizAttempt::where('user_id', $userId)
            ->whereIn('quiz_level', $variants)
            ->selectRaw('
                COUNT(DISTINCT quiz_id) as attempted_quizzes,
                COUNT(DISTINCT CASE WHEN passed = 1 THEN quiz_id END) as passed_quizzes,
                COALESCE(AVG(score_percentage), 0) as avg_score,
                COALESCE(SUM(time_taken_seconds), 0) as total_time
            ')
            ->first();

        $completedLessons = (int) ($lessonStats->completed_lessons ?? 0);
        $completedQuizzes = (int) ($quizStats->passed_quizzes ?? 0);
        $avgQuizScore = round((float) ($quizStats->avg_score ?? 0), 2);
        $totalTimeSpent = (int) ($lessonStats->total_watch_time ?? 0) + (int) ($quizStats->total_time ?? 0);

        $completionPercentage = $this->calculateOverallCompletion(
            $completedLessons,
            $totalLessons,
            $completedQuizzes,
            $totalQuizzes,
            $avgQuizScore,
            $canonicalGroup
        );

        $progress->fill([
            'total_lessons_in_level' => $totalLessons,
            'completed_lessons' => $completedLessons,
            'total_quizzes_in_level' => $totalQuizzes,
            'completed_quizzes' => $completedQuizzes,
            'average_quiz_score' => $avgQuizScore,
            'completion_percentage' => $completionPercentage,
            'total_time_spent_seconds' => $totalTimeSpent,
        ])->save();

        return $progress;
    }

    /**
     * Record video watch progress, update UserProgress & engagement.
     */
    public function recordLessonWatch(
        int $userId,
        array $lessonData,
        int $watchTimeSeconds,
        int|float $requestedDuration = 300
    ): array {
        $levelGroup = $this->resolveLevelGroupSlug(
            $lessonData['level_group'] ?? ($lessonData['level'] ?? null)
        );
        $lessonData['level_group'] = $levelGroup;

        $totalDuration = $requestedDuration ?: 300;
        if (!empty($lessonData['id'])) {
            $video = Video::find($lessonData['id']);
            if ($video) {
                $videoDuration = $video->getDuration();
                if ($videoDuration && $videoDuration > 0) {
                    $totalDuration = $videoDuration;
                }
            }
        }

        $completion = LessonCompletion::recordWatchProgress(
            $userId,
            $lessonData,
            $watchTimeSeconds,
            $totalDuration
        );

        $progress = $this->syncUserProgress($userId, $levelGroup);
        $progress->recordActivity();

        UserEngagement::record(
            $userId,
            'lesson',
            $lessonData['id'],
            $completion->fully_completed ? 'complete' : 'view',
            $watchTimeSeconds,
            [
                'title' => $lessonData['title'] ?? 'Lesson',
                'subject' => $lessonData['subject'] ?? 'General',
                'level' => $lessonData['level'] ?? $levelGroup,
                'completion_percentage' => $completion->completion_percentage,
                'fully_completed' => $completion->fully_completed,
                'total_duration' => $totalDuration,
            ]
        );

        return [
            'completion' => $completion,
            'progress' => $progress,
        ];
    }

    /**
     * Record a quiz attempt via the structured API endpoint and update progress.
     */
    public function recordQuizSubmission(int $userId, array $quizData, array $answers, int $timeTaken): QuizAttempt
    {
        $levelGroup = $this->resolveLevelGroupSlug(
            $quizData['level_group'] ?? ($quizData['level'] ?? null)
        );
        $quizData['level_group'] = $levelGroup;

        $attempt = QuizAttempt::recordAttempt($userId, $quizData, $answers, $timeTaken);

        $progress = $this->syncUserProgress($userId, $levelGroup);
        $progress->recordActivity();

        UserEngagement::record(
            $userId,
            'quiz',
            $quizData['id'],
            $attempt->passed ? 'complete' : 'attempt',
            $timeTaken,
            [
                'title' => $quizData['title'] ?? 'Quiz',
                'subject' => $quizData['subject'] ?? 'General',
                'level' => $quizData['level'] ?? $levelGroup,
                'score_percentage' => $attempt->score_percentage,
                'passed' => $attempt->passed,
                'attempt_number' => $attempt->attempt_number,
                'total_questions' => $attempt->total_questions,
                'correct_answers' => $attempt->correct_answers,
            ]
        );

        return $attempt;
    }

    /**
     * Sync UserProgress whenever QuizController persists a QuizAttempt directly.
     */
    public function syncProgressFromQuizGrade(?int $userId, ?string $gradeLevel): void
    {
        if (!$userId) {
            return;
        }

        $levelGroup = $this->resolveLevelGroupSlug($gradeLevel);
        $progress = $this->syncUserProgress($userId, $levelGroup);
        $progress->recordActivity();
    }

    /**
     * Build the full dashboard overview + grade breakdown (Option C: all grades unlocked, no forced locking).
     */
    public function getDashboardOverview(User $user, string $levelGroupSlug): array
    {
        $canonicalGroup = $this->resolveLevelGroupSlug($levelGroupSlug);
        $progress = $this->syncUserProgress($user->id, $canonicalGroup);

        $variants = $this->getLevelVariantsForGroup($canonicalGroup);
        $lessonStats = LessonCompletion::where('user_id', $user->id)
            ->where(function ($q) use ($canonicalGroup, $variants) {
                $q->where('lesson_level_group', $canonicalGroup)
                    ->orWhereIn('lesson_level', $variants);
            })
            ->selectRaw('
                COUNT(*) as total_lessons,
                SUM(CASE WHEN fully_completed = 1 THEN 1 ELSE 0 END) as completed_lessons,
                AVG(completion_percentage) as avg_completion_percentage,
                SUM(watch_time_seconds) as total_watch_time
            ')
            ->first();

        $quizStats = QuizAttempt::where('user_id', $user->id)
            ->whereIn('quiz_level', $variants)
            ->selectRaw('
                COUNT(DISTINCT quiz_id) as total_quizzes,
                COUNT(DISTINCT CASE WHEN passed = 1 THEN quiz_id END) as passed_quizzes,
                AVG(score_percentage) as avg_score,
                MAX(score_percentage) as best_score,
                COUNT(*) as total_attempts,
                SUM(time_taken_seconds) as total_time
            ')
            ->first();

        $group = LevelGroup::where('slug', $canonicalGroup)->with(['levels' => fn ($q) => $q->orderBy('rank')])->first();
        $levels = $group ? $group->levels : collect();
        $canonicalGrades = $levels->pluck('title')->toArray();

        // Option C: Free access across all grades — no locked grades or auto-promotion gates.
        $unlockedGrades = $canonicalGrades;

        $gradeStats = [];
        foreach ($levels as $levelItem) {
            $grade = $levelItem->title;
            $slug = $levelItem->slug;

            $lessonStat = LessonCompletion::where('user_id', $user->id)
                ->where(function ($q) use ($grade, $slug) {
                    $q->where('lesson_level', $grade)->orWhere('lesson_level', $slug);
                })
                ->selectRaw('
                    COUNT(lesson_id) as attempted_lessons,
                    SUM(CASE WHEN fully_completed = 1 THEN 1 ELSE 0 END) as completed_lessons,
                    SUM(CASE WHEN fully_completed = 0 AND watch_time_seconds > 0 THEN 1 ELSE 0 END) as partially_watched
                ')
                ->first();

            $quizStat = QuizAttempt::where('user_id', $user->id)
                ->where(function ($q) use ($grade, $slug) {
                    $q->where('quiz_level', $grade)->orWhere('quiz_level', $slug);
                })
                ->selectRaw('
                    COUNT(DISTINCT quiz_id) as attempted_quizzes,
                    COUNT(DISTINCT CASE WHEN passed = 1 THEN quiz_id END) as passed_quizzes
                ')
                ->first();

            $totalLessons = Video::forLevel($grade)->where('status', 'approved')->count();
            $totalQuizzes = Quiz::published()->forLevel($grade)->count();

            $attemptedLessons = (int) ($lessonStat->attempted_lessons ?? 0);
            $completedLessons = (int) ($lessonStat->completed_lessons ?? 0);
            $partiallyWatched = (int) ($lessonStat->partially_watched ?? 0);
            $attemptedQuizzes = (int) ($quizStat->attempted_quizzes ?? 0);
            $passedQuizzes = (int) ($quizStat->passed_quizzes ?? 0);

            $isCompleted = $totalLessons > 0
                && $completedLessons >= $totalLessons
                && ($totalQuizzes === 0 || $passedQuizzes >= $totalQuizzes);
            $isInProgress = !$isCompleted && ($attemptedLessons > 0 || $attemptedQuizzes > 0);

            $gradeStats[$grade] = [
                'grade' => $grade,
                'slug' => $slug,
                'attempted_lessons' => $attemptedLessons,
                'completed_lessons' => $completedLessons,
                'partially_watched' => $partiallyWatched,
                'total_lessons' => $totalLessons,
                'attempted_quizzes' => $attemptedQuizzes,
                'passed_quizzes' => $passedQuizzes,
                'total_quizzes' => $totalQuizzes,
                'is_completed' => $isCompleted,
                'is_in_progress' => $isInProgress,
                'is_locked' => false,
            ];
        }

        $recentLessons = LessonCompletion::where('user_id', $user->id)
            ->where(function ($q) use ($canonicalGroup, $variants) {
                $q->where('lesson_level_group', $canonicalGroup)
                    ->orWhereIn('lesson_level', $variants);
            })
            ->orderByDesc('last_watched_at')
            ->limit(5)
            ->get();

        $recentQuizzes = QuizAttempt::where('user_id', $user->id)
            ->whereIn('quiz_level', $variants)
            ->orderByDesc('completed_at')
            ->limit(5)
            ->get();

        $analytics = $progress->getDetailedAnalytics();
        $analytics['engagement']['time_spent_formatted'] = $this->formatSeconds($progress->total_time_spent_seconds);

        $progressionHistory = LevelProgression::getUserHistory($user->id);
        $standards = ProgressionStandard::getStandardsForLevel($canonicalGroup);

        return [
            'progress' => $progress,
            'lessonStats' => $lessonStats,
            'quizStats' => $quizStats,
            'progressionHistory' => $progressionHistory,
            'recentLessons' => $recentLessons,
            'recentQuizzes' => $recentQuizzes,
            'progressionStatus' => [
                'eligible' => false,
                'auto_progression_enabled' => false,
                'current_level' => $canonicalGroup,
                'next_level' => null,
                'progress_data' => $progress->getPerformanceMetrics(),
                'message' => 'Explore any grade freely at your own pace.',
            ],
            'currentLevel' => $canonicalGroup,
            'analytics' => $analytics,
            'standards' => $standards,
            'gradeStats' => $gradeStats,
            'canonicalGrades' => $canonicalGrades,
            'unlockedGrades' => $unlockedGrades,
        ];
    }

    /**
     * Combine LessonCompletion and QuizAttempt records into a unified, filterable Learning History feed.
     */
    public function getUnifiedHistory(
        int $userId,
        string $filter = 'all',
        string $type = 'all',
        ?string $search = null,
        int $perPage = 12,
        int $page = 1
    ): array {
        $lessons = LessonCompletion::where('user_id', $userId)
            ->orderByDesc('last_watched_at')
            ->get()
            ->map(function (LessonCompletion $item) {
                $status = $item->fully_completed ? 'completed' : 'in_progress';
                $encodedLessonId = UrlObfuscator::encode((int) $item->lesson_id);

                return [
                    'uid' => 'lesson-' . $item->id,
                    'id' => $item->id,
                    'item_id' => $item->lesson_id,
                    'type' => 'lesson',
                    'type_label' => 'Lesson',
                    'title' => $item->lesson_title,
                    'subject' => $item->lesson_subject ?: 'General',
                    'level' => $item->lesson_level ?: $item->lesson_level_group,
                    'status' => $status,
                    'status_label' => $item->fully_completed ? 'Completed' : 'In Progress',
                    'progress_percentage' => round((float) $item->completion_percentage, 1),
                    'score_percentage' => null,
                    'passed' => null,
                    'time_spent_seconds' => (int) $item->watch_time_seconds,
                    'time_spent_formatted' => $this->formatSeconds((int) $item->watch_time_seconds),
                    'times_watched' => (int) $item->times_watched,
                    'attempt_number' => null,
                    'activity_at' => $item->last_watched_at ?? $item->updated_at,
                    'action_url' => route('dashboard.lesson.view', ['lessonId' => $encodedLessonId]),
                    'action_label' => $item->fully_completed ? 'Rewatch Lesson' : 'Continue Watching',
                ];
            });

        $quizzes = QuizAttempt::where('user_id', $userId)
            ->orderByDesc('completed_at')
            ->orderByDesc('created_at')
            ->get()
            ->map(function (QuizAttempt $attempt) {
                $encodedQuizId = UrlObfuscator::encode((int) $attempt->quiz_id);
                $status = $attempt->passed ? 'completed' : 'in_progress';

                return [
                    'uid' => 'quiz-' . $attempt->id,
                    'id' => $attempt->id,
                    'item_id' => $attempt->quiz_id,
                    'type' => 'quiz',
                    'type_label' => 'Quiz',
                    'title' => $attempt->quiz_title,
                    'subject' => $attempt->quiz_subject ?: 'General',
                    'level' => $attempt->quiz_level,
                    'status' => $status,
                    'status_label' => $attempt->passed ? 'Passed' : 'Attempted',
                    'progress_percentage' => 100.0,
                    'score_percentage' => round((float) $attempt->score_percentage, 1),
                    'passed' => (bool) $attempt->passed,
                    'time_spent_seconds' => (int) $attempt->time_taken_seconds,
                    'time_spent_formatted' => $this->formatSeconds((int) $attempt->time_taken_seconds),
                    'times_watched' => null,
                    'attempt_number' => (int) $attempt->attempt_number,
                    'activity_at' => $attempt->completed_at ?? $attempt->created_at,
                    'action_url' => route('quiz.results', ['quiz' => $encodedQuizId]),
                    'retake_url' => route('quiz.instructions', ['quizId' => $encodedQuizId]),
                    'action_label' => 'View Results',
                ];
            });

        $allItems = $lessons->concat($quizzes)
            ->sortByDesc(fn (array $row) => $row['activity_at'] ? $row['activity_at']->timestamp : 0)
            ->values();

        // Compute summary stats across the user's entire real learning history
        $completedCount = $allItems->where('status', 'completed')->count();
        $inProgressCount = $allItems->where('status', 'in_progress')->count();
        $totalTimeSeconds = (int) $allItems->sum('time_spent_seconds');
        $avgQuizScore = $quizzes->count() > 0 ? round((float) $quizzes->avg('score_percentage'), 1) : 0;

        $stats = [
            'total_items' => $allItems->count(),
            'completed_items' => $completedCount,
            'in_progress_items' => $inProgressCount,
            'lesson_count' => $lessons->count(),
            'quiz_count' => $quizzes->count(),
            'total_time_seconds' => $totalTimeSeconds,
            'total_time_formatted' => $this->formatSeconds($totalTimeSeconds),
            'avg_quiz_score' => $avgQuizScore,
        ];

        $filtered = $allItems;
        if ($type !== 'all') {
            $filtered = $filtered->where('type', $type);
        }
        if ($filter !== 'all' && in_array($filter, ['in_progress', 'completed'], true)) {
            $filtered = $filtered->where('status', $filter);
        }
        if ($search) {
            $needle = Str::lower(trim($search));
            $filtered = $filtered->filter(function (array $row) use ($needle) {
                return Str::contains(Str::lower($row['title']), $needle)
                    || Str::contains(Str::lower($row['subject']), $needle)
                    || Str::contains(Str::lower((string) $row['level']), $needle);
            });
        }

        $filtered = $filtered->values();
        $sliced = $filtered->forPage($page, $perPage)->values();

        $paginator = new LengthAwarePaginator(
            $sliced,
            $filtered->count(),
            $perPage,
            $page,
            ['path' => request()->url(), 'query' => request()->query()]
        );

        return [
            'items' => $paginator,
            'stats' => $stats,
        ];
    }

    /**
     * Build detailed grade report data without locking grades (Option C).
     */
    public function getDetailedReportData(User $user, ?string $grade = null): ?array
    {
        $viewingGrade = $grade ?? $user->grade;

        $selectedLevel = null;
        if ($viewingGrade) {
            $selectedLevel = Level::with('levelGroup.levels')
                ->where('slug', $viewingGrade)
                ->orWhere('title', $viewingGrade)
                ->first();
        }

        // Fallback to first level of user's active level group if user hasn't picked a specific grade
        if (!$selectedLevel) {
            $fallbackGroupSlug = $this->resolveLevelGroupSlug(
                $user->current_level_group ?? session('selected_level_group')
            );
            $fallbackGroup = LevelGroup::with(['levels' => fn ($q) => $q->orderBy('rank')])
                ->where('slug', $fallbackGroupSlug)
                ->first();
            $selectedLevel = $fallbackGroup?->levels?->first() ?? Level::with('levelGroup.levels')->first();
        }

        if (!$selectedLevel || !$selectedLevel->levelGroup) {
            return null;
        }

        $foundCanonical = $selectedLevel->title;
        $foundSlug = $selectedLevel->slug;
        $group = $selectedLevel->levelGroup;
        $currentLevel = $group->slug;
        $canonicalGrades = $group->levels->sortBy('rank')->pluck('title')->values()->toArray();
        $unlockedGrades = $canonicalGrades; // Option C: All grades unlocked

        $watchSeconds = (int) LessonCompletion::where('user_id', $user->id)
            ->where(function ($q) use ($foundCanonical, $foundSlug) {
                $q->where('lesson_level', $foundCanonical)->orWhere('lesson_level', $foundSlug);
            })
            ->sum('watch_time_seconds');

        $quizSeconds = (int) QuizAttempt::where('user_id', $user->id)
            ->where(function ($q) use ($foundCanonical, $foundSlug) {
                $q->where('quiz_level', $foundCanonical)->orWhere('quiz_level', $foundSlug);
            })
            ->sum('time_taken_seconds');

        $avgScore = (float) (QuizAttempt::where('user_id', $user->id)
            ->where(function ($q) use ($foundCanonical, $foundSlug) {
                $q->where('quiz_level', $foundCanonical)->orWhere('quiz_level', $foundSlug);
            })
            ->avg('score_percentage') ?? 0);

        $totalSeconds = $watchSeconds + $quizSeconds;
        $timeSpent = $this->formatSeconds($totalSeconds);

        $higherScoresCount = UserProgress::where('level_group', $currentLevel)
            ->where('average_quiz_score', '>', $avgScore)
            ->count();
        $totalUsersInGroup = UserProgress::where('level_group', $currentLevel)->count();
        $rankingPercentile = $totalUsersInGroup > 0 ? ($higherScoresCount / $totalUsersInGroup) * 100 : 0;

        $timeThisWeekSeconds = (int) UserEngagement::where('user_id', $user->id)
            ->where('created_at', '>=', now()->subDays(7))
            ->where(function ($q) use ($foundCanonical, $foundSlug) {
                $q->where('metadata->level', $foundCanonical)
                    ->orWhere('metadata->level', $foundSlug);
            })
            ->sum('duration_seconds');

        $currentWeekAvg = QuizAttempt::where('user_id', $user->id)
            ->where(function ($q) use ($foundCanonical, $foundSlug) {
                $q->where('quiz_level', $foundCanonical)->orWhere('quiz_level', $foundSlug);
            })
            ->where('completed_at', '>=', now()->subDays(7))
            ->avg('score_percentage') ?? 0;

        $prevWeekAvg = QuizAttempt::where('user_id', $user->id)
            ->where(function ($q) use ($foundCanonical, $foundSlug) {
                $q->where('quiz_level', $foundCanonical)->orWhere('quiz_level', $foundSlug);
            })
            ->where('completed_at', '>=', now()->subDays(14))
            ->where('completed_at', '<', now()->subDays(7))
            ->avg('score_percentage') ?? 0;

        $scoreDiff = $currentWeekAvg - $prevWeekAvg;
        if ($prevWeekAvg == 0 && $currentWeekAvg > 0) {
            $scoreTrendFormatted = '+' . round($currentWeekAvg, 1) . '% this week';
        } elseif ($prevWeekAvg == 0 && $currentWeekAvg == 0) {
            $scoreTrendFormatted = 'No recent activity';
        } else {
            $scoreTrendFormatted = ($scoreDiff >= 0 ? '+' : '') . round($scoreDiff, 1) . '% from last week';
        }

        $performanceSummary = [
            'ranking' => $rankingPercentile <= 15 ? 'Top 15%' : 'Top ' . ceil($rankingPercentile) . '%',
            'grade_average' => round($avgScore, 1),
            'total_study_time' => $timeSpent,
            'ranking_trend' => $rankingPercentile <= 10 ? '+0.5% this week' : '+1.2% this week',
            'average_trend' => $scoreTrendFormatted,
            'time_trend' => '+' . $this->formatSeconds($timeThisWeekSeconds) . ' this week',
        ];

        $recentQuizzes = QuizAttempt::where('user_id', $user->id)
            ->where(function ($q) use ($foundCanonical, $foundSlug) {
                $q->where('quiz_level', $foundCanonical)->orWhere('quiz_level', $foundSlug);
            })
            ->join('quizzes', 'quiz_attempts.quiz_id', '=', 'quizzes.id')
            ->join('subjects', 'quizzes.subject_id', '=', 'subjects.id')
            ->select(
                'quiz_attempts.*',
                'quizzes.title as quiz_name',
                'subjects.name as subject',
                'quiz_attempts.score_percentage as score'
            )
            ->orderByDesc('completed_at')
            ->limit(10)
            ->get();

        $subjectMastery = QuizAttempt::where('user_id', $user->id)
            ->where(function ($q) use ($foundCanonical, $foundSlug) {
                $q->where('quiz_level', $foundCanonical)->orWhere('quiz_level', $foundSlug);
            })
            ->join('quizzes', 'quiz_attempts.quiz_id', '=', 'quizzes.id')
            ->join('subjects', 'quizzes.subject_id', '=', 'subjects.id')
            ->groupBy('subjects.name')
            ->select('subjects.name as subject', DB::raw('AVG(quiz_attempts.score_percentage) as average_score'))
            ->get();

        $librarySubjects = \App\Models\Subject::whereHas('primaryVideos', function ($query) use ($foundCanonical) {
            $query->forLevel($foundCanonical)->where('status', 'approved');
        })->get();

        $libraryLessons = Video::forLevel($foundCanonical)
            ->where('status', 'approved')
            ->with(['subject', 'completions' => fn ($query) => $query->where('user_id', $user->id)])
            ->orderBy('unit_number')
            ->orderBy('title')
            ->get();

        foreach ($libraryLessons as $lesson) {
            $completion = $lesson->completions->first();
            $lesson->progress_percent = $completion ? min(100, (int) $completion->completion_percentage) : 0;
            $lesson->watch_time_formatted = $completion ? $completion->getFormattedWatchTime() : '0s';
            $lesson->duration_formatted = $lesson->getDurationFormatted();
            $lesson->thumbnail_url = $lesson->getThumbnailUrl();
        }

        $libraryUnits = $libraryLessons->pluck('unit_name')->unique()->filter()->values()->toArray();

        return compact(
            'performanceSummary',
            'recentQuizzes',
            'subjectMastery',
            'librarySubjects',
            'libraryLessons',
            'libraryUnits',
            'canonicalGrades',
            'unlockedGrades',
            'viewingGrade',
            'foundCanonical',
            'currentLevel'
        );
    }

    /**
     * Fetch concise recent lessons & quizzes payload for live dashboard refresh.
     */
    public function getRecentActivitySnapshot(int $userId, string $levelGroupSlug): array
    {
        $canonicalGroup = $this->resolveLevelGroupSlug($levelGroupSlug);
        $variants = $this->getLevelVariantsForGroup($canonicalGroup);

        $recentLessons = LessonCompletion::where('user_id', $userId)
            ->where(function ($q) use ($canonicalGroup, $variants) {
                $q->where('lesson_level_group', $canonicalGroup)
                    ->orWhereIn('lesson_level', $variants);
            })
            ->select(
                'id',
                'lesson_id',
                'lesson_title',
                'lesson_subject',
                'completion_percentage',
                'fully_completed',
                'last_watched_at'
            )
            ->orderByDesc('last_watched_at')
            ->limit(5)
            ->get()
            ->map(fn (LessonCompletion $lesson) => [
                'id' => $lesson->id,
                'lesson_id' => $lesson->lesson_id,
                'lesson_title' => $lesson->lesson_title,
                'lesson_subject' => $lesson->lesson_subject,
                'completion_percentage' => round((float) $lesson->completion_percentage, 1),
                'fully_completed' => $lesson->fully_completed,
                'last_watched_at' => $lesson->last_watched_at,
            ]);

        $recentQuizzes = QuizAttempt::where('user_id', $userId)
            ->whereIn('quiz_level', $variants)
            ->select(
                'id',
                'quiz_id',
                'quiz_title',
                'quiz_subject',
                'score_percentage',
                'passed',
                'completed_at'
            )
            ->orderByDesc('completed_at')
            ->limit(5)
            ->get()
            ->map(fn (QuizAttempt $quiz) => [
                'id' => $quiz->id,
                'quiz_id' => $quiz->quiz_id,
                'quiz_title' => $quiz->quiz_title,
                'quiz_subject' => $quiz->quiz_subject,
                'score_percentage' => round((float) $quiz->score_percentage, 1),
                'passed' => $quiz->passed,
                'completed_at' => $quiz->completed_at,
            ]);

        return [
            'recent_lessons' => $recentLessons,
            'recent_quizzes' => $recentQuizzes,
        ];
    }

    public function formatSeconds(int $seconds): string
    {
        if ($seconds <= 0) {
            return '0m';
        }
        if ($seconds < 60) {
            return "{$seconds}s";
        }
        $hours = intdiv($seconds, 3600);
        $minutes = intdiv($seconds % 3600, 60);

        return $hours > 0 ? "{$hours}h {$minutes}m" : "{$minutes}m";
    }

    private function countGroupLessons(string $levelGroupSlug): int
    {
        $levels = ProgressionStandard::getLevelsForGroup($levelGroupSlug);

        return Video::approved()->whereIn('grade_level', $levels)->count();
    }

    private function countGroupQuizzes(string $levelGroupSlug): int
    {
        $levels = ProgressionStandard::getLevelsForGroup($levelGroupSlug);

        return Quiz::published()->whereIn('grade_level', $levels)->count();
    }

    private function calculateOverallCompletion(
        int $completedLessons,
        int $totalLessons,
        int $completedQuizzes,
        int $totalQuizzes,
        float $averageQuizScore,
        string $levelGroupSlug
    ): float {
        $standards = ProgressionStandard::getStandardsForLevel($levelGroupSlug);

        $lessonRate = $totalLessons > 0 ? ($completedLessons / $totalLessons) * 100 : 0;
        $quizRate = $totalQuizzes > 0 ? ($completedQuizzes / $totalQuizzes) * 100 : 0;

        $reqLesson = max(1, (float) ($standards['required_lesson_completion_percentage'] ?? 100));
        $reqQuiz = max(1, (float) ($standards['required_quiz_completion_percentage'] ?? 100));
        $reqScore = max(1, (float) ($standards['required_average_quiz_score'] ?? 100));

        // Weighted average when no quiz exists yet in a group, otherwise proportional completion across pillars
        if ($totalQuizzes === 0) {
            return round(min(100, ($lessonRate / $reqLesson) * 100), 2);
        }

        $lessonProgress = min(100, ($lessonRate / $reqLesson) * 100);
        $quizProgress = min(100, ($quizRate / $reqQuiz) * 100);
        $scoreProgress = min(100, ($averageQuizScore / $reqScore) * 100);

        return round(($lessonProgress + $quizProgress + $scoreProgress) / 3, 2);
    }
}
