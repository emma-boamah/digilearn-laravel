<?php

namespace App\Http\Controllers\Quiz;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\LevelGroup;
use App\Models\QuizViolation;
use App\Models\ContentCategory;
use App\Models\User;
use App\Models\UserProgress;
use App\Models\QuizRating;
use App\Services\SubscriptionAccessService;
use App\Services\UrlObfuscator;
use App\Services\LearningHistoryService;
use App\Services\Quiz\QuizAutomatedGradingService;

class QuizController extends Controller
{
    /**
     * Mapping of session level groups to database grade levels
     */
    private function getGradeLevelMapping()
    {
        return [
            'primary-lower' => ['Primary 1', 'Primary 2', 'Primary 3'],
            'grade-1-3' => ['Primary 1', 'Primary 2', 'Primary 3'],
            'grade-4-6' => ['Primary 4', 'Primary 5', 'Primary 6'],
            'jhs' => ['JHS 1', 'JHS 2', 'JHS 3'],
            'shs' => ['SHS 1', 'SHS 2', 'SHS 3'],
            'tertiary' => ['Tertiary'],
        ];
    }

    /**
     * Get a unique cache identifier for the current quiz participant (authenticated user or guest session).
     */
    private function getQuizActorKey(): string
    {
        if (Auth::id()) {
            return (string) Auth::id();
        }

        $guestId = session('guest_quiz_actor_id');
        if (!$guestId) {
            $guestId = Str::uuid()->toString();
            session(['guest_quiz_actor_id' => $guestId]);
        }

        return 'guest_' . $guestId;
    }

    /**
     * Get a deterministic positive integer seed key for question shuffling.
     */
    private function getQuizShuffleSeedKey(): int
    {
        if (Auth::id()) {
            return (int) Auth::id();
        }

        return abs(crc32($this->getQuizActorKey())) ?: 1;
    }

    /**
     * Show quiz listing page
     */
    public function index(Request $request)
    {
        $user = Auth::user();

        $levelGroups = LevelGroup::with('levels')->orderBy('display_order')->get();

        $context = $request->query('context', 'all');
        $selectedLevelGroup = $request->query('level_group', $user?->current_level_group ?? session('selected_level_group'));
        if (!$selectedLevelGroup && $request->filled('grade')) {
            $matchingLevel = \App\Models\Level::where('title', $request->query('grade'))->first();
            if ($matchingLevel && $matchingLevel->levelGroup) {
                $selectedLevelGroup = $matchingLevel->levelGroup->slug;
                session(['selected_level_group' => $selectedLevelGroup]);
            }
        }
        $selectedLevelGroup = $selectedLevelGroup ?: 'grade-1-3';
        $userId = Auth::id();

        // Determine subscription access outside cache
        $requiresSubscription = false;
        $allowedGradeLevels = [];
        if (!$user || !$user->is_superuser) {
            $allowedGradeLevels = SubscriptionAccessService::getAllowedGradeLevels($user);
            if (empty($allowedGradeLevels)) {
                $requiresSubscription = true;
            }
        }

        // Grade Unification & Locked Logic
        $group = LevelGroup::where('slug', $selectedLevelGroup)->with('levels')->first();
        $canonicalGrades = $group ? $group->levels->pluck('title')->toArray() : [];
        $unlockedGrades = $canonicalGrades;

        $selectedGrade = $request->query('grade');
        $validSelectedGrade = null;

        if ($selectedGrade) {
            if (in_array($selectedGrade, $unlockedGrades)) {
                $validSelectedGrade = $selectedGrade;
            } else {
                session()->flash('warning', 'Invalid grade selected.');
            }
        }
        // End Grade Unification

        // Cache key for base quiz data (changes less frequently)
        $cacheKey = "quizzes_v2.{$selectedLevelGroup}." . ($validSelectedGrade ?? 'all') . ".context.{$context}";
        $cacheDuration = 300; // 5 minutes

        // Get search term from request
        $search = $request->query('search');

        // Get base quiz data with caching
        $baseQuizzes = Cache::remember($cacheKey, $cacheDuration, function () use ($selectedLevelGroup, $validSelectedGrade, $userId, $allowedGradeLevels, $requiresSubscription, $user, $context) {
            $schoolId = $user ? $user->school_id : null;
            $query = Quiz::published()
                ->with(['uploader', 'ratings', 'attempts', 'subject', 'categories'])
                ->where(function ($q) use ($schoolId) {
                    if ($schoolId) {
                        $q->whereNull('school_id')->orWhere('school_id', $schoolId);
                    } else {
                        $q->whereNull('school_id');
                    }
                });

            if ($context && $context !== 'all') {
                $query->whereHas('categories', function ($q) use ($context) {
                    $q->where('slug', $context);
                });
            }

            // Filter by grade level if specified
            if ($validSelectedGrade) {
                // If a specific grade within the group is selected, filter by it
                $query->where('grade_level', $validSelectedGrade);
            } elseif ($selectedLevelGroup && $selectedLevelGroup !== 'all') {
                // Try to find levels belonging to this group
                $group = LevelGroup::where('slug', $selectedLevelGroup)->with('levels')->first();
                if ($group && $group->levels->count() > 0) {
                    $query->whereIn('grade_level', $group->levels->pluck('title')->toArray());
                } else {
                    // Fallback to mapping for legacy support
                    $mapping = $this->getGradeLevelMapping();
                    if (isset($mapping[$selectedLevelGroup])) {
                        $query->whereIn('grade_level', $mapping[$selectedLevelGroup]);
                    } else {
                        // Fallback to exact match if no mapping exists
                        $query->where('grade_level', $selectedLevelGroup);
                    }
                }
            }

            $quizzes = $query->orderBy('created_at', 'desc')->get();

            // Filter quizzes based on user's subscription access
            if (!$requiresSubscription && !empty($allowedGradeLevels)) {
                $quizzes = $quizzes->filter(function ($quiz) use ($allowedGradeLevels) {
                    return in_array($quiz->grade_level, $allowedGradeLevels);
                });
            } elseif ($requiresSubscription) {
                $quizzes = collect(); // No quizzes if no access
            }
            // Super users have access to all quizzes regardless of subscription

            return $quizzes;
        });

        // Filter by search if provided
        if ($search) {
            $baseQuizzes = $baseQuizzes->filter(function ($quiz) use ($search) {
                return stripos($quiz->title, $search) !== false ||
                    ($quiz->subject && stripos($quiz->subject->name, $search) !== false);
            });
        }

        // Filter by subject slug if provided
        $subjectSlug = $request->query('subject');
        if ($subjectSlug && $subjectSlug !== 'all') {
            $baseQuizzes = $baseQuizzes->filter(function ($quiz) use ($subjectSlug) {
                return Str::slug($quiz->subject?->name) === $subjectSlug;
            });
        }

        // Personalize with user-specific data (cached per user, or generic structure for guests)
        $quizzes = $baseQuizzes->map(function ($quiz) use ($userId) {
            $userCacheKey = $userId ? "quiz_user_data_v2.{$userId}.{$quiz->id}" : "quiz_guest_data_v2.{$quiz->id}";
            $userCacheDuration = 60; // 1 minute for user data

            return Cache::remember($userCacheKey, $userCacheDuration, function () use ($quiz, $userId) {
                // Only query attempts/ratings when authenticated
                $userAttempts = $userId
                    ? $quiz->attempts()->where('user_id', $userId)
                        ->orderByDesc('completed_at')
                        ->get(['score_percentage', 'total_questions', 'correct_answers'])
                    : collect();

                $userRating = $userId ? $quiz->getUserRating($userId) : null;

                // Parse quiz data for questions count
                $quizData = json_decode($quiz->quiz_data, true);
                $questionsCount = $quizData && isset($quizData['questions']) ? count($quizData['questions']) : 0;

                // Get time limit from quiz_data JSON if available, otherwise use database field
                $timeLimitMinutes = $quizData && isset($quizData['time_limit_minutes']) ? $quizData['time_limit_minutes'] : $quiz->time_limit_minutes;

                // Get difficulty level from quiz_data JSON if available, otherwise use database field
                $difficultyLevel = $quizData && isset($quizData['difficulty_level']) ? $quizData['difficulty_level'] : ($quiz->difficulty_level ?? 'medium');

                return [
                    'id' => $quiz->id,
                    'encoded_id' => UrlObfuscator::encode($quiz->id),
                    'title' => $quiz->title,
                    'subject' => $quiz->subject?->name,
                    'grade_level' => $quiz->grade_level,
                    'level_display' => $this->formatGradeLevel($quiz->grade_level),
                    'duration' => $quiz->formatted_time_limit,
                    'time_limit_minutes' => $timeLimitMinutes,
                    'questions_count' => $questionsCount,
                    'difficulty' => $difficultyLevel,
                    'description' => $quiz->title . ' quiz covering ' . ($quiz->subject?->name ?? 'various topics'),
                    'is_featured' => $quiz->is_featured,
                    'average_rating' => $quiz->average_rating,
                    'total_ratings' => $quiz->ratings->count(),
                    'total_attempts_count' => $quiz->total_attempts_count,
                    'user_rating' => $userRating ? $userRating->rating : null,
                    'user_review' => $userRating ? $userRating->review : null,
                    'attempts_count' => $userAttempts->count(),
                    'user_progress' => $userAttempts->isNotEmpty() ? (int) round($userAttempts->first()->score_percentage) : 0,
                    'last_result' => $userAttempts->isNotEmpty() ? [
                        'score' => (int) ($userAttempts->first()->correct_answers ?? 0),
                        'total' => (int) ($userAttempts->first()->total_questions ?? 0),
                        'percentage' => (int) round($userAttempts->first()->score_percentage ?? 0),
                    ] : null,
                    'categories' => $quiz->categories->map(function ($cat) {
                        return [
                            'id' => $cat->id,
                            'name' => $cat->name,
                            'slug' => $cat->slug
                        ];
                    })->toArray(),
                    'created_at' => $quiz->created_at,
                ];
            });
        });

        // Get available subjects for the subjects filter
        $subjects = $this->getSubjectsFromQuizzes($quizzes);
        $categories = ContentCategory::orderBy('name')->get();

        return view('dashboard.quiz.index', compact('quizzes', 'selectedLevelGroup', 'requiresSubscription', 'subjects', 'canonicalGrades', 'unlockedGrades', 'validSelectedGrade', 'levelGroups', 'context', 'categories'));
    }

    /**
     * Get unique subjects from the list of quizzes
     */
    private function getSubjectsFromQuizzes($quizzes)
    {
        $subjectIcons = [
            'Mathematics' => 'fas fa-calculator',
            'English' => 'fas fa-book',
            'Science' => 'fas fa-flask',
            'Social Studies' => 'fas fa-globe',
            'General Education' => 'fas fa-graduation-cap',
            'Primary Education' => 'fas fa-school',
            'Junior High School' => 'fas fa-chalkboard-teacher',
            'Senior High School' => 'fas fa-university',
            'Computer Science' => 'fas fa-laptop-code',
            'Business Administration' => 'fas fa-briefcase',
            'Medicine' => 'fas fa-stethoscope',
        ];

        $uniqueSubjects = $quizzes->pluck('subject')->unique()->filter()->values();

        $subjects = collect([
            [
                'name' => 'All',
                'slug' => 'all',
                'icon' => 'fas fa-th-large',
                'count' => $quizzes->count()
            ]
        ]);

        foreach ($uniqueSubjects as $subjectName) {
            $count = $quizzes->where('subject', $subjectName)->count();
            $subjects->push([
                'name' => $subjectName,
                'slug' => Str::slug($subjectName),
                'icon' => $subjectIcons[$subjectName] ?? 'fas fa-book-open',
                'count' => $count
            ]);
        }

        return $subjects;
    }

    /**
     * Show quiz instructions page
     */
    public function instructions($quizId)
    {
        // Get quiz data - replace with actual database query
        $quiz = $this->getQuizById($quizId);

        if (!$quiz) {
            return redirect()->route('quiz.index')->with('error', 'Quiz not found.');
        }

        // Add encoded ID for URL generation
        $quiz['encoded_id'] = UrlObfuscator::encode($quizId);

        return view('dashboard.quiz.instructions', compact('quiz'));
    }


    /**
     * Show quiz taking page
     */
    public function take($quizId)
    {
        $userId = Auth::id();
        $actorKey = $this->getQuizActorKey();
        // Get quiz data and questions
        $quiz = $this->getQuizById($quizId);

        if (!$quiz) {
            return redirect()->route('quiz.index')->with('error', 'Quiz not found.');
        }

        // --- ANTI-CHEAT: SESSION LOCK ---
        // Prevent concurrent access from multiple devices
        $sessionLockKey = "quiz_session_lock_{$actorKey}_{$quizId}";
        $existingSessionId = Cache::get($sessionLockKey);
        $currentSessionToken = Auth::check() ? session()->getId() : $actorKey;

        if ($existingSessionId && $existingSessionId !== $currentSessionToken) {
            // Check if existing session is still alive (heartbeat check is safer)
            // For now, we allow taking over if the last heartbeat is old (> 1 min)
            $heartbeatKey = "quiz_heartbeat_{$actorKey}_{$quizId}";
            $lastHeartbeat = Cache::get($heartbeatKey);

            if ($lastHeartbeat && (now()->timestamp - $lastHeartbeat) < 60) {
                return redirect()->route('quiz.index')->with('error', 'This quiz is already active on another device/browser.');
            }
        }

        // Bind this session to the attempt and initialize heartbeat
        Cache::put($sessionLockKey, $currentSessionToken, 3600);
        Cache::put("quiz_heartbeat_{$actorKey}_{$quizId}", now()->timestamp, 3600);
        // --- END SESSION LOCK ---

        // --- ANTI-CHEAT: SEEDED SHUFFLING ---
        if ($quiz['shuffle_questions'] ?? true) {
            $quiz = $this->applySeededShuffle($quiz, $this->getQuizShuffleSeedKey());
        }
        // --- END SHUFFLING ---

        // Add encoded ID for URL generation
        $quiz['encoded_id'] = UrlObfuscator::encode($quizId);

        // Convert duration to seconds
        $seconds = (is_array($quiz) && isset($quiz['time_limit_minutes']) ? $quiz['time_limit_minutes'] : 3) * 60;

        // Check if user has already taken this quiz
        $hasAttempted = $userId ? $this->checkUserAttempt($quizId, $userId) : false;

        return view('dashboard.quiz.take', compact('quiz', 'seconds', 'hasAttempted'));
    }

    /**
     * Show essay quiz page
     */
    public function takeEssay($quizId)
    {
        $quiz = $this->getQuizById($quizId);
        if (!$quiz) {
            return redirect()->route('quiz.index')->with('error', 'Quiz not found.');
        }

        // Add encoded ID for URL generation
        $quiz['encoded_id'] = UrlObfuscator::encode($quizId);

        // Filter for essay questions ONLY
        $quiz['questions'] = collect($quiz['questions'] ?? [])->filter(function ($q) {
            return ($q['type'] ?? '') === 'essay';
        })->values()->all();

        if (empty($quiz['questions'])) {
            return redirect()->route('quiz.instructions', UrlObfuscator::encode($quizId))
                ->with('error', 'This quiz does not contain any essay questions.');
        }

        $seconds = (is_array($quiz) && isset($quiz['time_limit_minutes']) ? $quiz['time_limit_minutes'] : 3) * 60;
        $hasAttempted = Auth::id() ? $this->checkUserAttempt($quizId, Auth::id()) : false;

        // Initialize anti-cheat heartbeat on essay quiz load
        $actorKey = $this->getQuizActorKey();
        Cache::put("quiz_heartbeat_{$actorKey}_{$quizId}", now()->timestamp, 3600);

        return view('dashboard.quiz.essay', compact('quiz', 'seconds', 'hasAttempted'));
    }

    /**
     * Submit essay response
     */
    public function submitEssay(Request $request, $quizId)
    {
        $quizId = UrlObfuscator::decode($quizId) ?? $quizId;
        $quiz = $this->getQuizById($quizId);

        if (!$quiz) {
            return redirect()->route('quiz.index')->with('error', 'Quiz not found.');
        }

        $isViolation = $request->has('integrity_violation') && $request->input('integrity_violation') == 'true';

        Log::info('submitEssay received submission', [
            'quiz_id' => $quizId,
            'user_id' => Auth::id(),
            'has_essay' => $request->filled('essay'),
            'essay_len' => strlen($request->input('essay', '')),
            'has_answers' => $request->filled('answers'),
            'time_spent' => $request->input('time_spent'),
            'is_violation' => $isViolation,
        ]);

        $request->validate([
            'essay' => 'nullable|string',
            'answers' => 'nullable|string',
            'time_spent' => 'nullable|integer|min:0',
        ]);

        $failedDueToViolation = $isViolation;

        // Anti-cheat heartbeat & points verification
        $actorKey = $this->getQuizActorKey();
        $heartbeatKey = "quiz_heartbeat_{$actorKey}_{$quizId}";
        $pointsKey = "quiz_points_{$actorKey}_{$quizId}";

        $lastHeartbeat = Cache::get($heartbeatKey);
        $currentPoints = Cache::get($pointsKey, 0);

        if ($currentPoints >= 10) {
            $failedDueToViolation = true;
        } elseif ($lastHeartbeat && (now()->timestamp - $lastHeartbeat > 300)) {
            // Only trigger violation if heartbeat was previously established and expired for > 5 minutes
            $failedDueToViolation = true;
        }

        Cache::forget($heartbeatKey);
        Cache::forget($pointsKey);

        $timeSpent = (int) $request->input('time_spent', 0);
        $answers = json_decode($request->input('answers', '[]'), true);

        // If answers JSON is missing/empty (legacy fallback), store the whole essay at index 0
        if (empty($answers)) {
            $answers = [0 => $request->input('essay')];
        }

        // Filter for essay questions ONLY to align indices with takeEssay
        $questions = collect($quiz['questions'] ?? [])->filter(function ($q) {
            return ($q['type'] ?? '') === 'essay';
        })->values()->all();
        $totalQuestions = count($questions);

        // Guests in Free Access Mode: evaluate in session without saving to DB or invoking AI grading
        if (!Auth::check()) {
            session()->put("guest_quiz_result_{$quizId}", [
                'quiz_id' => $quizId,
                'is_essay' => true,
                'answers' => $answers,
                'questions' => $questions,
                'time_taken' => $timeSpent,
                'score' => 0,
                'total' => $totalQuestions,
                'percentage' => 0,
                'failed_due_to_violation' => $failedDueToViolation,
                'status' => $failedDueToViolation ? 'failed' : 'pending',
            ]);

            return redirect()->route('quiz.results', [
                'quiz' => UrlObfuscator::encode($quizId),
                'score' => 0,
                'total' => $totalQuestions,
                'percentage' => 0,
                'failed_due_to_violation' => $failedDueToViolation,
            ])->with('info', 'Guest essay submitted for self-review. Sign up for a free account to save attempts and receive AI/instructor grading.');
        }

        // Record the attempt for review visibility
        $attempt = QuizAttempt::create([
            'user_id' => Auth::id(),
            'quiz_id' => $quizId,
            'quiz_title' => $quiz['title'] ?? 'Essay Quiz',
            'quiz_subject' => $quiz['subject'] ?? 'General',
            'quiz_level' => $quiz['grade_level'] ?? 'N/A', // Fixed to use grade_level from quiz
            'total_questions' => $totalQuestions,
            'correct_answers' => 0, // Default to 0, will be updated if AI grading works
            'incorrect_answers' => 0,
            'score_percentage' => 0,
            'time_taken_seconds' => $timeSpent,
            'passed' => false,
            'status' => 'pending', // Mark as pending for review
            'attempt_number' => QuizAttempt::where('user_id', Auth::id())->where('quiz_id', $quizId)->max('attempt_number') + 1,
            'answers' => $answers,
            'question_details' => $questions,
            'started_at' => now()->subSeconds($timeSpent),
            'completed_at' => now(),
        ]);

        // Attempt Instant AI Grading if Gemini is configured
        $score = 0;
        $percentage = 0;
        
        if ($failedDueToViolation) {
            $attempt->update([
                'status' => 'failed',
                'passed' => false,
                'score_percentage' => 0,
            ]);
        } elseif (config('services.gemini.key')) {
            try {
                $service = new QuizAutomatedGradingService();
                $suggestions = $service->suggestMarks($attempt);

                if (!empty($suggestions['marks'])) {
                    $totalEarned = 0;
                    foreach ($suggestions['marks'] as $mark) {
                        $totalEarned += (float) $mark;
                    }

                    $totalPossible = 0;
                    foreach ($questions as $q) {
                        if (empty($q['sub_questions'])) {
                            $totalPossible += ($q['points'] ?? 1);
                        } else {
                            foreach ($q['sub_questions'] as $sub) {
                                if (!empty($sub['has_sub_parts']) && !empty($sub['sub_parts'])) {
                                    foreach ($sub['sub_parts'] as $sp) {
                                        $totalPossible += ($sp['points'] ?? 1);
                                    }
                                } else {
                                    $totalPossible += ($sub['points'] ?? 1);
                                }
                            }
                        }
                    }

                    $score = (int) $totalEarned;
                    $percentage = $totalPossible > 0 ? round(($totalEarned / $totalPossible) * 100) : 0;

                    // Determine grading driver label
                    $driver = $suggestions['grading_driver'] ?? $service->getGradingDriver();
                    $isAiGraded = in_array($driver, ['gemini', 'openai']);
                    $gradedByLabel = $isAiGraded ? 'Gemini AI' : 'Automated (Keyword Match)';

                    // Update attempt with results
                    $attempt->update([
                        'correct_answers' => $score,
                        'score_percentage' => $percentage,
                        'passed' => $percentage >= 50, // Default threshold
                        'status' => $isAiGraded ? 'graded' : 'pending', // Fallback results stay pending for manual review
                        'grading_details' => [
                            'marks' => $suggestions['marks'],
                            'feedback' => $suggestions['feedback'],
                            'strengths' => $suggestions['strengths'] ?? [],
                            'weaknesses' => $suggestions['weaknesses'] ?? [],
                            'overall_feedback' => $isAiGraded ? 'Automated AI Evaluation' : 'Preliminary keyword-based evaluation. Manual review recommended.',
                            'total_possible' => $totalPossible,
                            'total_earned' => $totalEarned,
                            'ai_analysis' => $suggestions['analysis'] ?? [],
                            'grading_driver' => $driver,
                        ],
                        'graded_by' => $gradedByLabel,
                        'graded_at' => now(),
                    ]);
                }
            } catch (\Exception $e) {
                Log::error('Instant AI Grading Failed: ' . $e->getMessage());
                // Fallback to pending (which is already set)
            }
        }


        // ── CBT INTEGRATION HOOK (Essay) ──
        // Same logic as MCQ — if student belongs to a school and quiz is linked
        // to a CBT assessment, auto-record the score in the gradebook.
        try {
            $gradebookService = new \App\Services\GradebookService();
            $recorded = $gradebookService->recordCbtScore(Auth::id(), (int) $quizId, (float) $percentage);
            if ($recorded) {
                Log::info('CBT essay score recorded in gradebook', [
                    'student_id' => Auth::id(),
                    'quiz_id' => $quizId,
                    'percentage' => $percentage,
                ]);
            }
        } catch (\Exception $e) {
            Log::error('CBT gradebook hook failed for essay (non-blocking)', [
                'student_id' => Auth::id(),
                'quiz_id' => $quizId,
                'error' => $e->getMessage(),
            ]);
        }

        // Sync unified UserProgress aggregates (non-blocking)
        try {
            app(LearningHistoryService::class)->syncProgressFromQuizGrade(
                Auth::id(),
                $quiz['grade_level'] ?? null
            );
        } catch (\Exception $e) {
            Log::warning('Progress sync failed for essay quiz (non-blocking)', ['error' => $e->getMessage()]);
        }

        return redirect()->route('quiz.results', [
            'quiz' => UrlObfuscator::encode($quizId),
            'score' => $score,
            'total' => $totalQuestions,
            'percentage' => $percentage,
            'attempt' => $attempt->id,
        ])->with('success', 'Essay submitted and graded by AI.');
    }

    /**
     * Record a violation (anti-cheat)
     */
    public function violation(Request $request, $quizId)
    {
        $request->validate([
            'type' => 'required|string',
            'details' => 'nullable|string',
            'points' => 'nullable|integer',
        ]);

        $points = $request->input('points', 1);
        $userId = Auth::id();
        $actorKey = $this->getQuizActorKey();

        // Store violation record for authenticated users only
        if ($userId) {
            QuizViolation::recordViolation(
                $userId,
                $quizId,
                $request->input('type'),
                $request->input('details'),
                $points
            );
        }

        // Update total points in cache for this attempt
        $cacheKey = "quiz_points_{$actorKey}_{$quizId}";
        $currentPoints = Cache::get($cacheKey, 0);
        $newPoints = $currentPoints + $points;
        Cache::put($cacheKey, $newPoints, 3600); // 1 hour

        return response()->json([
            'status' => 'ok',
            'current_points' => $newPoints,
            'max_points' => 10 // Threshold
        ]);
    }

    /**
     * Handle student appeal request (anti-cheat)
     */
    public function appeal(Request $request, $quizId)
    {
        $userId = Auth::id();
        $quiz = $this->getQuizById($quizId);

        // 1. Record the appeal request as a violation entry
        QuizViolation::recordViolation(
            $userId,
            $quizId,
            'appeal_request',
            'Student requested an appeal for their integrity lockout.'
        );

        // 2. Identify all superusers (admins)
        $admins = User::where('is_superuser', true)->get();

        // 3. Prepare notification details
        $studentName = Auth::user()->name;
        $quizTitle = is_array($quiz) && isset($quiz['title']) ? $quiz['title'] : 'Quiz #' . $quizId;

        // 4. Send AdminNotification (In-App & Email)
        foreach ($admins as $admin) {
            $admin->notify(new \App\Notifications\AdminNotification(
                "Quiz Appeal Requested",
                "Student {$studentName} has requested an appeal for an integrity violation in '{$quizTitle}'.",
                null // Could link to a specific admin view in the future
            ));
        }

        return response()->json(['status' => 'ok']);
    }

    /**
     * Heartbeat (anti-cheat)
     */
    public function heartbeat(Request $request, $quizId)
    {
        $actorKey = $this->getQuizActorKey();
        $currentSessionToken = Auth::check() ? session()->getId() : $actorKey;

        // Session Lock Check
        $sessionLockKey = "quiz_session_lock_{$actorKey}_{$quizId}";
        if (Cache::has($sessionLockKey) && Cache::get($sessionLockKey) !== $currentSessionToken) {
            return response()->json([
                'status' => 'error',
                'error' => 'session_conflict',
                'message' => 'Multiple devices detected.'
            ], 403);
        }

        $cacheKey = "quiz_heartbeat_{$actorKey}_{$quizId}";
        Cache::put($cacheKey, now()->timestamp, 3600);

        // Also return current points to sync frontend if needed
        $pointsKey = "quiz_points_{$actorKey}_{$quizId}";
        $currentPoints = Cache::get($pointsKey, 0);

        return response()->json([
            'status' => 'ok',
            'current_points' => $currentPoints,
            'max_points' => 10
        ]);
    }

    /**
     * Submit quiz answers
     */
    public function submit(Request $request, $quizId)
    {
        $userId = Auth::id();
        $actorKey = $this->getQuizActorKey();
        $currentSessionToken = Auth::check() ? session()->getId() : $actorKey;

        // Session Lock Check
        $sessionLockKey = "quiz_session_lock_{$actorKey}_{$quizId}";
        if (Cache::has($sessionLockKey) && Cache::get($sessionLockKey) !== $currentSessionToken) {
            if ($userId) {
                QuizViolation::recordViolation(
                    $userId,
                    $quizId,
                    'session_hijack',
                    'Submission attempt from unauthorized session/device.'
                );
            }
            return response()->json([
                'status' => 'error',
                'error' => 'session_conflict'
            ], 403);
        }

        // Comprehensive authentication debugging
        Log::info('Quiz submit method called - AUTH DEBUG', [
            'quiz_id' => $quizId,
            'request_method' => $request->method(),
            'request_data' => $request->all(),
            'auth_check' => Auth::check(),
            'auth_id' => Auth::id(),
            'auth_user' => Auth::user() ? [
                'id' => Auth::user()->id,
                'name' => Auth::user()->name,
                'email' => Auth::user()->email,
            ] : null,
            'session_id' => session()->getId(),
            'session_auth_id' => session('auth.user_id', 'not_set'),
            'session_all' => session()->all(),
            'cookies' => $request->cookies->all(),
            'headers' => [
                'user_agent' => $request->userAgent(),
                'accept' => $request->header('Accept'),
                'content_type' => $request->header('Content-Type'),
                'x_requested_with' => $request->header('X-Requested-With'),
                'referer' => $request->header('Referer'),
            ]
        ]);

        // 1. Honey Pot (Bot Trap) Check
        if ($request->has('honeypot') && $request->input('honeypot') === 'violation') {
            Log::warning('Bot/Scraper detected via Honey Pot', [
                'user_id' => Auth::id(),
                'quiz_id' => $quizId,
                'ip' => $request->ip()
            ]);

            if (Auth::check()) {
                QuizViolation::recordViolation(
                    Auth::id(),
                    $quizId,
                    'bot_detected',
                    'Automated tool/scraper detected via hidden honeypot trap.',
                    10 // Instant lockout
                );
            }

            $request->merge(['failed_due_to_violation' => true]);
        }

        // Early validation to prevent array offset errors
        $answersInput = $request->input('answers');
        $timeSpentInput = $request->input('time_spent', 0);

        // Validate inputs before processing to prevent crashes
        if ($answersInput === null) {
            Log::error('Quiz submission failed: answers input is null', [
                'quiz_id' => $quizId,
                'request_data' => $request->all()
            ]);
            return redirect()->route('quiz.index')->with('error', 'Invalid quiz submission data.');
        }

        // Skip Laravel validation since we're handling JSON string to array conversion manually
        // The validation was failing because answers comes as JSON string, not array

        // Safe processing of answers
        if (is_string($answersInput)) {
            $answers = json_decode($answersInput, true) ?? [];
        } elseif (is_array($answersInput)) {
            $answers = $answersInput;
        } else {
            Log::error('Quiz submission failed: answers input is invalid type', [
                'quiz_id' => $quizId,
                'answers_type' => gettype($answersInput),
                'answers_value' => $answersInput
            ]);
            return redirect()->route('quiz.index')->with('error', 'Invalid answers format.');
        }

        $timeSpent = (int) $timeSpentInput;
        $failedDueToViolation = $request->input('failed_due_to_violation', false);

        // Anti-cheat heartbeat & points verification
        $userId = Auth::id();
        $actorKey = $this->getQuizActorKey();
        $heartbeatKey = "quiz_heartbeat_{$actorKey}_{$quizId}";
        $pointsKey = "quiz_points_{$actorKey}_{$quizId}";

        $lastHeartbeat = Cache::get($heartbeatKey);
        $currentPoints = Cache::get($pointsKey, 0);

        // If no heartbeat found or it's too old (> 2 minutes), it's a violation
        // We give 2 minutes because a user might have a slow connection or brief dip
        if (!$lastHeartbeat || (now()->timestamp - $lastHeartbeat > 120)) {
            Log::warning('Quiz heartbeat failed during submission', [
                'user_id' => $userId,
                'quiz_id' => $quizId,
                'last_heartbeat' => $lastHeartbeat
            ]);
            $failedDueToViolation = true;

            if ($userId) {
                QuizViolation::recordViolation(
                    $userId,
                    $quizId,
                    'heartbeat_failure',
                    'Quiz submitted without active heartbeat pings (potential script bypass).'
                );
            }
        }

        // Final points check
        if ($currentPoints >= 10) {
            $failedDueToViolation = true;
        }

        // Clear cache after submission
        Cache::forget($heartbeatKey);
        Cache::forget($pointsKey);

        Log::info('Parsed answers', [
            'original_answers' => $answersInput,
            'parsed_answers' => $answers,
            'answers_type' => gettype($answers),
            'answers_count' => is_array($answers) ? count($answers) : 'not_array'
        ]);

        // Additional validation after parsing
        if (!is_array($answers)) {
            Log::error('Quiz submission failed: answers is not an array after parsing', [
                'quiz_id' => $quizId,
                'answers_type' => gettype($answers),
                'original_input' => $answersInput
            ]);
            return redirect()->route('quiz.index')->with('error', 'Invalid answers format.');
        }

        // Get quiz data for logging
        $quiz = $this->getQuizById($quizId);

        // Validate quiz data to prevent array offset errors
        if (!$quiz || !is_array($quiz)) {
            Log::error('Quiz submission failed: invalid quiz data', [
                'quiz_id' => $quizId,
                'quiz_type' => gettype($quiz),
                'quiz_value' => $quiz
            ]);
            return redirect()->route('quiz.index')->with('error', 'Quiz not found or invalid data.');
        }

        // Safe logging to avoid array offset errors during logging
        $quizTitle = 'unknown';
        $questionsCount = 'no_questions_key';
        $quizKeys = 'not_array';

        if (is_array($quiz)) {
            $quizTitle = isset($quiz['title']) ? $quiz['title'] : 'unknown';
            $quizKeys = array_keys($quiz);
            if (isset($quiz['questions']) && is_array($quiz['questions'])) {
                $questionsCount = count($quiz['questions']);
            }
        }

        // Log detailed quiz submission data for debugging (minimal)
        Log::info('Quiz submission detailed data', [
            'quiz_id' => $quizId,
            'user_id' => Auth::id(),
            'answers_type' => gettype($answers),
            'answers_count' => is_array($answers) ? count($answers) : 'not_array',
            'time_spent' => $timeSpent,
            'failed_due_to_violation' => $failedDueToViolation,
            'quiz_title' => $quizTitle,
            'questions_in_quiz' => $questionsCount,
            'quiz_keys_available' => $quizKeys,
        ]);

        // Debug: Step-by-step execution tracking
        Log::info('DEBUG STEP 1: After detailed logging');

        try {
            // Test if we can access the method
            $methodExists = method_exists($this, 'processQuizSubmission');
            Log::info('DEBUG STEP 2: Method exists check', ['method_exists' => $methodExists]);

            // Test array access
            $answersCount = is_array($answers) ? count($answers) : 'not_array';
            Log::info('DEBUG STEP 3: Array access test', ['answers_count' => $answersCount]);

            // Test Auth access
            $userId = Auth::id();
            Log::info('DEBUG STEP 4: Auth access test', ['user_id' => $userId]);

            Log::info('About to call processQuizSubmission', [
                'quiz_id' => $quizId,
                'answers_count' => $answersCount,
                'time_spent' => $timeSpent,
                'user_id' => $userId,
                'method_exists' => $methodExists
            ]);

        } catch (\Exception $e) {
            Log::error('Exception during pre-method-call debugging', [
                'error' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString()
            ]);
            throw $e;
        }

        // Process quiz submission - pass authenticated user ID explicitly
        $result = $this->processQuizSubmission($quizId, $answers, $timeSpent, $failedDueToViolation, Auth::id());

        // Debug: Log after calling processQuizSubmission
        Log::info('processQuizSubmission returned', [
            'result' => $result,
            'result_type' => gettype($result)
        ]);


        // Log the submission for debugging - safe array access
        Log::info('Quiz submission processed', [
            'quiz_id' => $quizId,
            'answers' => $answers,
            'result' => $result,
            'result_type' => gettype($result),
            'result_keys' => is_array($result) ? array_keys($result) : 'not_array',
            'redirect_url' => route('quiz.results', [
                'quiz' => $quizId,
                'score' => is_array($result) && isset($result['score']) ? $result['score'] : 0,
                'total' => is_array($result) && isset($result['total']) ? $result['total'] : 0,
                'percentage' => is_array($result) && isset($result['percentage']) ? $result['percentage'] : 0,
                'failed_due_to_violation' => $failedDueToViolation
            ])
        ]);

        Log::info('About to redirect to results page');

        return redirect()->route('quiz.results', [
            'quiz' => UrlObfuscator::encode($quizId),
            'score' => is_array($result) && isset($result['score']) ? $result['score'] : 0,
            'total' => is_array($result) && isset($result['total']) ? $result['total'] : 0,
            'percentage' => is_array($result) && isset($result['percentage']) ? $result['percentage'] : 0,
            'failed_due_to_violation' => $failedDueToViolation
        ]);
    }

    /**
     * Show quiz results
     */
    public function results(Request $request)
    {
        $score = $request->input('score', session('score', 0));
        $total = $request->input('total', session('total', 10));
        $percentage = $request->input('percentage', session('percentage', 0));
        $encodedQuizId = $request->input('quiz', session('quiz_id'));
        $quizId = UrlObfuscator::decode($encodedQuizId) ?? $encodedQuizId;
        $failedDueToViolation = $request->input('failed_due_to_violation', session('failed_due_to_violation', false));

        $quiz = $this->getQuizById($quizId);
        if (!$quiz) {
            return redirect()->route('quiz.index')->with('error', 'Quiz not found.');
        }
        $quiz['encoded_id'] = UrlObfuscator::encode($quizId);
        $duration = is_array($quiz) && isset($quiz['duration']) ? $quiz['duration'] : '3 min';

        // Get user's data for rank and streak (authenticated users only)
        $userId = Auth::id();
        if ($userId) {
            $userTotalQuizzesPassed = UserProgress::where('user_id', $userId)
                ->sum('completed_quizzes');
            $rank = $this->calculateUserRank($userId, $userTotalQuizzesPassed);
            $streak = UserProgress::where('user_id', $userId)->max('current_streak_days') ?? 0;
            $hasRated = QuizRating::where('quiz_id', $quizId)
                ->where('user_id', $userId)
                ->exists();
        } else {
            $rank = null;
            $streak = 0;
            $hasRated = false;
        }

        // Build questions array with user answers for review - safe array access
        $questions = [];
        $timeTaken = 0;
        $grading = [];
        $analysis = [];
        $lastAttempt = null;
        if (is_array($quiz) && isset($quiz['questions']) && is_array($quiz['questions'])) {
            $guestSessionResult = !$userId ? session("guest_quiz_result_{$quizId}") : null;

            if ($userId) {
                // Get the specific attempt if requested, otherwise user's last attempt for this quiz
                $attemptId = $request->input('attempt');
                $attemptQuery = QuizAttempt::where('user_id', $userId)->where('quiz_id', $quizId);
                $lastAttempt = $attemptId ? ((clone $attemptQuery)->where('id', $attemptId)->first() ?? $attemptQuery->orderBy('completed_at', 'desc')->first()) : $attemptQuery->orderBy('completed_at', 'desc')->first();

                if ($lastAttempt && $lastAttempt->grading_details) {
                    $grading = $lastAttempt->grading_details;
                    $analysis = $grading['ai_analysis'] ?? [];
                }

                // Get questions from attempt if available, otherwise from quiz
                $attemptQuestions = $lastAttempt ? $lastAttempt->getParsedQuestions() : null;
                $userAnswers = $lastAttempt ? $lastAttempt->getParsedAnswers() : [];
                $timeTaken = $lastAttempt ? $lastAttempt->time_taken_seconds : 0;
            } elseif ($guestSessionResult) {
                $attemptQuestions = $guestSessionResult['questions'] ?? null;
                $userAnswers = $guestSessionResult['answers'] ?? [];
                $timeTaken = $guestSessionResult['time_taken'] ?? 0;
            } else {
                $attemptQuestions = null;
                $userAnswers = [];
                $timeTaken = 0;
            }

            if (empty($attemptQuestions)) {
                // Apply identical seeded shuffle to ensure review matches the user's view
                if ($quiz['shuffle_questions'] ?? true) {
                    $userIdForShuffle = $lastAttempt ? $lastAttempt->user_id : $this->getQuizShuffleSeedKey();
                    $quiz = $this->applySeededShuffle($quiz, $userIdForShuffle);
                }
                $attemptQuestions = $quiz['questions'];
            }

            foreach ($attemptQuestions as $index => $question) {
                if (!is_array($question)) {
                    Log::warning('Skipping invalid question in results', [
                        'quiz_id' => $quizId,
                        'question_index' => $index,
                        'question_type' => gettype($question)
                    ]);
                    continue;
                }

                $qType = $question['type'] ?? 'mcq';
                $userAnswer = isset($userAnswers[$index]) ? $userAnswers[$index] : null;
                $correctAnswer = isset($question['correct_answer']) ? $question['correct_answer'] : null;

                // For MCQ, cast to int for comparison. For essay, use string comparison or placeholder
                if ($qType === 'mcq') {
                    $userAnswer = $userAnswer !== null ? (int) $userAnswer : null;
                    $correctAnswer = $correctAnswer !== null ? (int) $correctAnswer : null;
                    $userCorrect = $userAnswer === $correctAnswer;
                } else {
                    // Essays are pending grading initially
                    $isGraded = ($lastAttempt->status ?? 'completed') === 'graded';
                    if (!$isGraded) {
                        $userCorrect = false;
                    } else {
                        // If graded, check if they earned marks for THIS question
                        $marks = $lastAttempt && is_array($lastAttempt->grading_details) ? ($lastAttempt->grading_details['marks'] ?? []) : [];
                        // Check if total marks for this qIdx is > 0
                        $qMarks = 0;
                        if (!empty($question['sub_questions'])) {
                            foreach ($question['sub_questions'] as $sIdx => $sub) {
                                if (!empty($sub['has_sub_parts']) && !empty($sub['sub_parts'])) {
                                    foreach ($sub['sub_parts'] as $spIdx => $sp) {
                                        $qMarks += (float) ($marks["{$index}_{$sIdx}_{$spIdx}"] ?? 0);
                                    }
                                } else {
                                    $qMarks += (float) ($marks["{$index}_{$sIdx}"] ?? 0);
                                }
                            }
                        } else {
                            $qMarks = (float) ($marks[$index] ?? 0);
                        }
                        $userCorrect = $qMarks > 0;
                    }
                }

                $questions[] = [
                    'id' => $question['id'] ?? null,
                    'type' => $qType,
                    'question' => $question['question'] ?? 'Question not available',
                    'preamble' => $question['preamble'] ?? null,
                    'options' => $question['options'] ?? [],
                    'sub_questions' => $question['sub_questions'] ?? [],
                    'correct_answer' => $correctAnswer,
                    'user_answer' => $userAnswer,
                    'user_correct' => $userCorrect,
                    'text' => $question['question'] ?? 'Question not available',
                    'points' => $question['points'] ?? 1,
                    'has_image' => !empty($question['image']),
                    'image' => $question['image'] ?? null
                ];
            }
        }

        $attempt = $lastAttempt;
        return view('dashboard.quiz.results', compact('score', 'total', 'percentage', 'quiz', 'duration', 'failedDueToViolation', 'questions', 'rank', 'streak', 'timeTaken', 'hasRated', 'grading', 'analysis', 'attempt'));
    }

    /**
     * Get sample quizzes (replace with database query)
     */
    private function getSampleQuizzes()
    {
        return [
            [
                'id' => 1,
                'title' => 'Living and Non Living organism',
                'subject' => 'Science Gr1-3',
                'level_display' => 'Grade 1-3',
                'duration' => '3 min',
                'questions_count' => 10,
                'difficulty' => 'easy',
                'description' => 'Learn about the differences between living and non-living things in our environment.',
                'attempts_count' => 0,
                'rating' => 0,
                'user_progress' => 0,
                'created_at' => now()
            ],
            [
                'id' => 2,
                'title' => 'Basic Mathematics',
                'subject' => 'Math Gr1-3',
                'level_display' => 'Grade 1-3',
                'duration' => '5 min',
                'questions_count' => 15,
                'difficulty' => 'easy',
                'description' => 'Practice fundamental math concepts including addition, subtraction, and number recognition.',
                'attempts_count' => 2,
                'rating' => 4,
                'user_progress' => 75,
                'created_at' => now()
            ],
            [
                'id' => 3,
                'title' => 'English Grammar Basics',
                'subject' => 'English Gr1-3',
                'level_display' => 'Grade 1-3',
                'duration' => '4 min',
                'questions_count' => 12,
                'difficulty' => 'easy',
                'description' => 'Master basic grammar rules, sentence structure, and vocabulary building.',
                'attempts_count' => 1,
                'rating' => 5,
                'user_progress' => 100,
                'created_at' => now()
            ],
            [
                'id' => 4,
                'title' => 'Colors and Shapes',
                'subject' => 'Art Gr1-3',
                'level_display' => 'Grade 1-3',
                'duration' => '3 min',
                'questions_count' => 8,
                'difficulty' => 'easy',
                'description' => 'Identify different colors, shapes, and their properties in everyday objects.',
                'attempts_count' => 0,
                'rating' => 0,
                'user_progress' => 0,
                'created_at' => now()
            ],
            [
                'id' => 5,
                'title' => 'Weather and Seasons',
                'subject' => 'Science Gr1-3',
                'level_display' => 'Grade 1-3',
                'duration' => '4 min',
                'questions_count' => 10,
                'difficulty' => 'medium',
                'description' => 'Explore different weather patterns and seasonal changes throughout the year.',
                'attempts_count' => 3,
                'rating' => 3,
                'user_progress' => 50,
                'created_at' => now()
            ],
            [
                'id' => 6,
                'title' => 'Simple Addition',
                'subject' => 'Math Gr1-3',
                'level_display' => 'Grade 1-3',
                'duration' => '6 min',
                'questions_count' => 20,
                'difficulty' => 'easy',
                'description' => 'Practice adding single-digit numbers with visual aids and step-by-step guidance.',
                'attempts_count' => 1,
                'rating' => 4,
                'user_progress' => 25,
                'created_at' => now()
            ],
        ];
    }

    /**
     * Get quiz by ID from database with caching
     */
    /**
     * Apply seeded shuffle to quiz questions and options
     * Ensures consistency between taking, submitting, and reviewing a quiz.
     */
    private function applySeededShuffle(array $quiz, $userId)
    {
        $quizId = $quiz['id'] ?? null;
        if (!$quizId || !$userId || !isset($quiz['questions']) || !is_array($quiz['questions'])) {
            return $quiz;
        }

        // Seed ensures the order is unique to this user + quiz, but stays consistent if they refresh
        $seed = (int) $userId + (int) $quizId;

        // Prevent double shuffling if the quiz data is already marked as shuffled for this seed
        if (isset($quiz['_shuffled_seed']) && $quiz['_shuffled_seed'] === $seed) {
            return $quiz;
        }

        // Deterministic question shuffle (Preamble-aware)
        $questions = $quiz['questions'];

        // Group questions by preamble
        $groups = [];
        $currentGroupIndex = -1;

        foreach ($questions as $q) {
            $preamble = $q['preamble'] ?? null;
            // Consider it a new preamble if it's not empty and not just an empty paragraph
            $isNewPreamble = !empty(trim($preamble ?? '')) && trim($preamble ?? '') !== '<p><br></p>';

            if ($isNewPreamble || $currentGroupIndex === -1) {
                $currentGroupIndex++;
                $groups[$currentGroupIndex] = [
                    'preamble' => $isNewPreamble ? $preamble : null,
                    'questions' => []
                ];
            }

            $groups[$currentGroupIndex]['questions'][] = $q;
        }

        // Shuffle the groups themselves
        mt_srand($seed);
        shuffle($groups);

        // Flatten back to $questions
        $flattenedQuestions = [];
        foreach ($groups as $groupIndex => $group) {
            $groupQuestions = $group['questions'];

            // Shuffle questions WITHIN the group
            mt_srand($seed + $groupIndex + 100);
            shuffle($groupQuestions);

            // Re-assign the preamble to the first question of the shuffled group
            // and clear it from the rest to avoid duplicates
            $groupPreamble = $group['preamble'];
            foreach ($groupQuestions as $idx => $gq) {
                if ($idx === 0) {
                    $gq['preamble'] = $groupPreamble;
                } else {
                    $gq['preamble'] = null;
                }
                $flattenedQuestions[] = $gq;
            }
        }

        $questions = $flattenedQuestions;
        mt_srand(); // Reset RNG

        // Shuffle options for each question and update correct_answer index
        $quiz['questions'] = array_map(function ($question, $qIndex) use ($seed) {
            if (isset($question['options']) && is_array($question['options'])) {
                $originalOptions = $question['options'];
                $originalCorrectIndex = isset($question['correct_answer']) ? (int) $question['correct_answer'] : null;

                // Track correct option value to find its new index after shuffle
                $correctValue = ($originalCorrectIndex !== null && isset($originalOptions[$originalCorrectIndex]))
                    ? $originalOptions[$originalCorrectIndex]
                    : null;

                // Deterministic option shuffle
                $options = $originalOptions;
                mt_srand($seed + $qIndex + 7);
                shuffle($options);
                mt_srand(); // Reset RNG

                // Update correct_answer if we found a match
                if ($correctValue !== null) {
                    $question['correct_answer'] = null; // Default if not found
                    foreach ($options as $newIndex => $val) {
                        if ($val === $correctValue) {
                            $question['correct_answer'] = $newIndex;
                            break;
                        }
                    }
                }
                $question['options'] = $options;
            }
            return $question;
        }, $questions, array_keys($questions));

        // Mark as shuffled with this seed to prevent redundant shuffles
        $quiz['_shuffled_seed'] = $seed;

        return $quiz;
    }

    public function getQuizById($quizId)
    {
        Log::info('getQuizById called', ['quiz_id' => $quizId]);

        // Standardize the ID (numeric or decoded) to ensure cache hits/misses are consistent
        $numericId = $quizId;
        if (!is_numeric($quizId)) {
            // Try to decode as an obfuscated ID
            $decodedId = UrlObfuscator::decode($quizId);
            
            // If decoding failed, it might be an SEO URL (e.g. "encodedID-slug")
            if (!$decodedId) {
                $parsed = UrlObfuscator::parseSeoUrl($quizId);
                $decodedId = $parsed['id'] ?? null;
            }
            
            if ($decodedId && is_numeric($decodedId)) {
                $numericId = $decodedId;
            }
        }

        $cacheKey = "quiz.{$numericId}";
        $cacheDuration = 600; // 10 minutes

        Log::info('getQuizById standardized cache key', ['cache_key' => $cacheKey, 'original_id' => $quizId]);

        try {
            $result = Cache::remember($cacheKey, $cacheDuration, function () use ($numericId) {
                Log::info('getQuizById cache miss, querying database', ['quiz_id' => $numericId]);

                $quiz = Quiz::with('uploader')->find($numericId);
                Log::info('getQuizById database result', ['quiz_found' => $quiz ? true : false]);

                if (!$quiz) {
                    Log::info('getQuizById returning null - quiz not found');
                    return null;
                }

                // Parse quiz_data JSON safely (string or array)
                $quizData = is_string($quiz->quiz_data) ? json_decode($quiz->quiz_data, true) : (is_array($quiz->quiz_data) ? $quiz->quiz_data : []);
                Log::info('getQuizById quiz_data parsed', [
                    'quiz_data_type' => gettype($quizData),
                    'has_questions' => $quizData && isset($quizData['questions']) ? 'yes' : 'no',
                    'questions_count' => $quizData && isset($quizData['questions']) ? count($quizData['questions']) : 0
                ]);

                // Process questions to add image URLs
                $processedQuestions = [];
                if ($quizData && isset($quizData['questions'])) {
                    foreach ($quizData['questions'] as $question) {
                        // Check if question has an image
                        if (isset($question['has_image']) && $question['has_image'] && isset($question['image_index'])) {
                            // Construct image URL based on quiz ID and image index
                            $question['image'] = $this->getQuizImageUrl($quiz->id, $question['image_index']);
                        }
                        $processedQuestions[] = $question;
                    }
                }

                // Get time limit from quiz_data JSON if available, otherwise use database field
                $timeLimitMinutes = $quizData && isset($quizData['time_limit_minutes']) ? $quizData['time_limit_minutes'] : $quiz->time_limit_minutes;

                // Get difficulty level from quiz_data JSON if available, otherwise use database field
                $difficultyLevel = $quizData && isset($quizData['difficulty_level']) ? $quizData['difficulty_level'] : ($quiz->difficulty_level ?? 'medium');

                // Format duration for display (e.g., "5 min" or "1 hour 30 min")
                $formattedDuration = $this->formatDuration($timeLimitMinutes);

                $result = [
                    'id' => $quiz->id,
                    'title' => $quiz->title,
                    'subject' => $quiz->subject?->name,
                    'grade_level' => $quiz->grade_level,
                    'duration' => $formattedDuration, // Use actual formatted duration
                    'time_limit_minutes' => $timeLimitMinutes,
                    'questions_count' => count($processedQuestions),
                    'essay_questions_count' => collect($processedQuestions)->where('type', 'essay')->count(),
                    'questions' => $processedQuestions,
                    'difficulty' => $difficultyLevel,
                    'uploader' => $quiz->uploader,
                    'shuffle_questions' => $quiz->shuffle_questions,
                ];

                Log::info('getQuizById returning result', ['result_keys' => array_keys($result)]);
                return $result;
            });

            Log::info('getQuizById final result', ['result_type' => gettype($result)]);
            return $result;

        } catch (\Exception $e) {
            Log::error('Exception in getQuizById', [
                'quiz_id' => $quizId,
                'error' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString()
            ]);
            throw $e;
        }
    }

    /**
     * Process quiz submission
     */
    private function processQuizSubmission($quizId, $answers, $timeSpent, $failedDueToViolation = false, $userId = null)
    {
        // Debug: Log that processQuizSubmission was called
        Log::info('processQuizSubmission method STARTED', [
            'quiz_id' => $quizId,
            'answers' => $answers,
            'time_spent' => $timeSpent,
            'failed_due_to_violation' => $failedDueToViolation,
            'user_id_param' => $userId,
            'auth_id' => Auth::id()
        ]);

        $quiz = $this->getQuizById($quizId);

        // Validate quiz data structure before processing
        if (!is_array($quiz) || !isset($quiz['questions']) || !is_array($quiz['questions'])) {
            Log::error('Quiz submission failed: invalid quiz structure', [
                'quiz_id' => $quizId,
                'quiz_type' => gettype($quiz),
                'has_questions' => is_array($quiz) && isset($quiz['questions']),
                'questions_type' => is_array($quiz) && isset($quiz['questions']) ? gettype($quiz['questions']) : 'N/A'
            ]);
            return [
                'score' => 0,
                'total' => 0,
                'percentage' => 0
            ];
        }

        if (!$quiz || !isset($quiz['questions'])) {
            Log::warning('Quiz submission failed: quiz not found or no questions', [
                'quiz_id' => $quizId,
                'quiz_data' => $quiz
            ]);
            return [
                'score' => 0,
                'total' => 0,
                'percentage' => 0
            ];
        }

        // Apply identical seeded shuffle to ensure marking matches the user's view
        if ($quiz['shuffle_questions'] ?? true) {
            $quiz = $this->applySeededShuffle($quiz, $userId ?: $this->getQuizShuffleSeedKey());
        }

        $questions = $quiz['questions'];
        $totalQuestions = count($questions);
        $correctAnswers = 0;

        Log::info('Processing quiz answers', [
            'quiz_id' => $quizId,
            'total_questions_in_quiz' => $totalQuestions,
            'answers_provided' => count($answers),
            'answers_array' => $answers,
            'questions_array' => $questions
        ]);

        foreach ($questions as $index => $question) {
            // Validate question structure before accessing array offsets
            if (!is_array($question) || !isset($question['correct_answer'])) {
                Log::warning('Invalid question structure, skipping', [
                    'question_index' => $index,
                    'question_type' => gettype($question),
                    'question_keys' => is_array($question) ? array_keys($question) : 'not_array'
                ]);
                continue; // Skip invalid questions instead of crashing
            }

            $userAnswer = isset($answers[$index]) ? (int) $answers[$index] : null;
            $correctAnswer = isset($question['correct_answer']) ? (int) $question['correct_answer'] : null;

            if ($userAnswer === $correctAnswer) {
                $correctAnswers++;
            }
        }

        // Integrity Override: If flagged as violation, force score to 0
        if ($failedDueToViolation) {
            $correctAnswers = 0;
            Log::info('Scoring override: Violation detected, forcing score to 0.', [
                'quiz_id' => $quizId,
                'user_id' => $userId ?: Auth::id()
            ]);
        }

        $percentage = $totalQuestions > 0 ? round(($correctAnswers / $totalQuestions) * 100) : 0;

        Log::info('Quiz scoring result', [
            'quiz_id' => $quizId,
            'total_questions' => $totalQuestions,
            'correct_answers' => $correctAnswers,
            'incorrect_answers' => $totalQuestions - $correctAnswers,
            'percentage' => $percentage
        ]);

        // Use provided userId or get from Auth
        $currentUserId = $userId ?: Auth::id();

        // Guests in Free Access Mode: store result in session without recording DB attempt
        if (!$currentUserId) {
            session()->put("guest_quiz_result_{$quizId}", [
                'quiz_id' => $quizId,
                'answers' => $answers,
                'questions' => $questions,
                'time_taken' => $timeSpent,
                'score' => $correctAnswers,
                'total' => $totalQuestions,
                'percentage' => $percentage,
                'failed_due_to_violation' => $failedDueToViolation,
                'status' => $failedDueToViolation ? 'failed' : 'completed',
            ]);

            return [
                'score' => $correctAnswers,
                'total' => $totalQuestions,
                'percentage' => $percentage
            ];
        }

        // Log pre-save validation data
        Log::info('Quiz attempt save validation', [
            'quiz_id' => $quizId,
            'user_id' => $currentUserId,
            'quiz_exists' => Quiz::where('id', $quizId)->exists(),
            'user_exists' => User::where('id', $currentUserId)->exists(),
            'data_to_save' => [
                'user_id' => $currentUserId,
                'quiz_id' => $quizId,
                'score_percentage' => $percentage,
                'total_questions' => $totalQuestions,
                'correct_answers' => $correctAnswers,
                'time_spent_seconds' => $timeSpent,
                'failed_due_to_violation' => $failedDueToViolation,
                'completed_at' => now(),
            ]
        ]);

        try {
            // Get quiz data for required fields
            $quiz = Quiz::find($quizId);

            // Save attempt to database
            $attempt = QuizAttempt::create([
                'user_id' => $currentUserId,
                'quiz_id' => $quizId,
                'quiz_title' => $quiz ? $quiz->title : 'Unknown Quiz',
                'quiz_subject' => $quiz ? ($quiz->subject?->name ?? 'Unknown Subject') : 'Unknown Subject',
                'quiz_level' => $quiz ? $quiz->grade_level : 'Unknown Level',
                'total_questions' => $totalQuestions,
                'correct_answers' => $correctAnswers,
                'incorrect_answers' => $totalQuestions - $correctAnswers,
                'score_percentage' => $percentage,
                'time_taken_seconds' => $timeSpent,
                'passed' => $percentage >= 50, // Default passing score
                'failed_due_to_violation' => $failedDueToViolation,
                'attempt_number' => $this->getNextAttemptNumber($quizId, $currentUserId),
                'answers' => $answers,
                'question_details' => $questions,
                'started_at' => now()->subSeconds($timeSpent),
                'completed_at' => now(),
            ]);

            Log::info('Quiz attempt saved successfully', [
                'attempt_id' => $attempt->id,
                'quiz_id' => $quizId,
                'user_id' => $currentUserId
            ]);

            // Link existing violations to this attempt
            // We search for violations for this user/quiz that don't have an attempt_id yet
            // and occurred within the last hour (to be safe)
            QuizViolation::where('user_id', $currentUserId)
                ->where('quiz_id', $quizId)
                ->whereNull('quiz_attempt_id')
                ->where('created_at', '>=', now()->subHour())
                ->update(['quiz_attempt_id' => $attempt->id]);

            // Sync unified UserProgress aggregates (non-blocking)
            app(LearningHistoryService::class)->syncProgressFromQuizGrade(
                $currentUserId,
                $quiz?->grade_level
            );

        } catch (\Illuminate\Database\QueryException $e) {
            Log::error('Database error saving quiz attempt', [
                'quiz_id' => $quizId,
                'user_id' => $currentUserId,
                'error_code' => $e->getCode(),
                'error_message' => $e->getMessage(),
                'sql_state' => $e->errorInfo[0] ?? null,
                'driver_error_code' => $e->errorInfo[1] ?? null,
                'driver_error_message' => $e->errorInfo[2] ?? null,
                'data_attempted' => [
                    'user_id' => $currentUserId,
                    'quiz_id' => $quizId,
                    'score_percentage' => $percentage,
                    'total_questions' => $totalQuestions,
                    'correct_answers' => $correctAnswers,
                    'time_spent_seconds' => $timeSpent,
                    'failed_due_to_violation' => $failedDueToViolation,
                ]
            ]);

            // For debugging, return the result anyway but log the error
            // This ensures quiz submission doesn't fail completely due to database issues
            Log::warning('Returning quiz result despite database error for debugging', [
                'quiz_id' => $quizId,
                'user_id' => $currentUserId,
                'result_returned' => [
                    'score' => $correctAnswers,
                    'total' => $totalQuestions,
                    'percentage' => $percentage
                ]
            ]);

            // Don't re-throw - return the result so quiz submission appears to work
            // but log the database issue for investigation

        } catch (\Exception $e) {
            Log::error('Unexpected error saving quiz attempt', [
                'quiz_id' => $quizId,
                'user_id' => $currentUserId,
                'error_type' => get_class($e),
                'error_message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString()
            ]);

            // For debugging, return the result anyway
            Log::warning('Returning quiz result despite unexpected error for debugging', [
                'quiz_id' => $quizId,
                'user_id' => $currentUserId,
                'result_returned' => [
                    'score' => $correctAnswers,
                    'total' => $totalQuestions,
                    'percentage' => $percentage
                ]
            ]);

            // Don't re-throw - return the result so quiz submission appears to work
        }

        // Clear user-specific cache for this quiz
        $userId = $currentUserId ?: Auth::id();
        Cache::forget("quiz_user_data.{$userId}.{$quizId}");

        // ── CBT INTEGRATION HOOK ──
        // If this student belongs to a school, check if this quiz is linked
        // to a CBT assessment and auto-record the score in the gradebook.
        // Individual users (school_id = null) are skipped by GradebookService.
        try {
            $gradebookService = new \App\Services\GradebookService();
            $recorded = $gradebookService->recordCbtScore($userId, (int) $quizId, (float) $percentage);
            if ($recorded) {
                Log::info('CBT score recorded in gradebook', [
                    'student_id' => $userId,
                    'quiz_id' => $quizId,
                    'percentage' => $percentage,
                ]);
            }
        } catch (\Exception $e) {
            // Never let gradebook issues break the quiz submission flow
            Log::error('CBT gradebook hook failed (non-blocking)', [
                'student_id' => $userId,
                'quiz_id' => $quizId,
                'error' => $e->getMessage(),
            ]);
        }

        return [
            'score' => $correctAnswers,
            'total' => $totalQuestions,
            'percentage' => $percentage
        ];
    }

    /**
     * Check if the user has already attempted the quiz
     */
    private function checkUserAttempt($quizId, $userId)
    {
        return QuizAttempt::where('quiz_id', $quizId)
            ->where('user_id', $userId)
            ->exists();
    }

    /**
     * Get the next attempt number for a user and quiz
     */
    private function getNextAttemptNumber($quizId, $userId)
    {
        return QuizAttempt::where('quiz_id', $quizId)
            ->where('user_id', $userId)
            ->max('attempt_number') + 1;
    }

    /**
     * Format grade level for display
     */
    private function formatGradeLevel($gradeLevel)
    {
        $levels = [
            'grade-1-3' => 'Grade 1-3',
            'grade-4-6' => 'Grade 4-6',
            'jhs' => 'Junior High School',
            'shs' => 'Senior High School',
            'tertiary' => 'Tertiary',
        ];

        return $levels[$gradeLevel] ?? ucfirst(str_replace('-', ' ', $gradeLevel));
    }

    /**
     * Calculate difficulty based on question count
     */
    private function calculateDifficulty($questionCount)
    {
        if ($questionCount <= 5)
            return 'easy';
        if ($questionCount <= 15)
            return 'medium';
        return 'hard';
    }

    /**
     * Format duration from minutes to readable string
     */
    private function formatDuration($minutes)
    {
        if ($minutes < 60) {
            return $minutes . ' min';
        }

        $hours = floor($minutes / 60);
        $remainingMinutes = $minutes % 60;

        if ($remainingMinutes == 0) {
            return $hours . ' hour' . ($hours > 1 ? 's' : '');
        }

        return $hours . ' hour' . ($hours > 1 ? 's' : '') . ' ' . $remainingMinutes . ' min';
    }

    /**
     * Rate a quiz
     */
    public function rate(Request $request, $quizId)
    {
        $request->validate([
            'rating' => 'required|integer|min:1|max:5',
            'review' => 'nullable|string|max:500',
        ]);

        $userId = Auth::id();

        // Find or create rating
        $rating = QuizRating::updateOrCreate(
            [
                'quiz_id' => $quizId,
                'user_id' => $userId,
            ],
            [
                'rating' => $request->rating,
                'review' => $request->review,
            ]
        );

        // Update quiz average rating
        $quiz = Quiz::find($quizId);
        if ($quiz) {
            $quiz->updateAverageRating();
        }

        // Clear user-specific cache for this quiz
        Cache::forget("quiz_user_data.{$userId}.{$quizId}");

        return response()->json([
            'success' => true,
            'message' => 'Rating submitted successfully',
            'rating' => $rating,
        ]);
    }

    /**
     * Get quiz image URL based on quiz ID and image index
     */
    private function getQuizImageUrl($quizId, $imageIndex)
    {
        // Check for different extensions
        $extensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];

        foreach ($extensions as $ext) {
            $path = "quiz_images/{$quizId}/{$imageIndex}.{$ext}";
            if (Storage::disk('public')->exists($path)) {
                return asset('storage/' . $path);
            }
        }

        return null; // Image not found
    }

    /**
     * Calculate user's rank based on total quizzes passed
     */
    private function calculateUserRank($userId, $userTotalQuizzesPassed)
    {
        // Count how many users have more quizzes passed than this user
        $usersWithHigherScore = UserProgress::where('completed_quizzes', '>', $userTotalQuizzesPassed)
            ->count();

        // Rank is the number of users with higher score + 1
        return $usersWithHigherScore + 1;
    }

    /**
     * Get reviews for a quiz (API endpoint)
     */
    public function getReviews($quizId)
    {
        try {
            $quiz = Quiz::find($quizId);
            if (!$quiz) {
                return response()->json(['success' => false, 'message' => 'Quiz not found'], 404);
            }

            $reviews = $quiz->ratings()
                ->with('user:id,name')
                ->orderBy('created_at', 'desc')
                ->get()
                ->map(function ($rating) {
                    return [
                        'id' => $rating->id,
                        'rating' => $rating->rating,
                        'review' => $rating->review,
                        'user_name' => $rating->user ? $rating->user->name : 'Anonymous',
                        'created_at' => $rating->created_at,
                    ];
                });

            return response()->json([
                'success' => true,
                'reviews' => $reviews,
                'average_rating' => (float) ($quiz->average_rating ?? 0),
                'total_ratings' => (int) ($quiz->total_ratings ?? 0),
            ]);

        } catch (\Exception $e) {
            \Log::error('Error fetching quiz reviews', [
                'quiz_id' => $quizId,
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to load reviews'
            ], 500);
        }
    }

    /**
     * Clear quiz-related caches (helper method for cache invalidation)
     */
    public function clearQuizCaches($quizId = null, $userId = null)
    {
        if ($quizId) {
            // Clear specific quiz cache
            Cache::forget("quiz.{$quizId}");
            
            // Also try to clear any cached encoded version just in case
            $encodedId = UrlObfuscator::encode($quizId);
            Cache::forget("quiz.{$encodedId}");

            if ($userId) {
                // Clear user-specific data for this quiz
                Cache::forget("quiz_user_data.{$userId}.{$quizId}");
                Cache::forget("quiz_user_data_v2.{$userId}.{$quizId}");
            }
        }

        // Clear all possible listing caches for common grade levels and contexts
        $gradeLevels = ['primary-lower', 'grade-1-3', 'grade-4-6', 'jhs', 'shs', 'tertiary', 'all'];
        $contexts = ['all', 'exam', 'practice', 'revision'];

        foreach ($gradeLevels as $level) {
            Cache::forget("quizzes.{$level}");
            foreach ($contexts as $ctx) {
                Cache::forget("quizzes_v2.{$level}.all.context.{$ctx}");
                Cache::forget("quizzes_v2.{$level}.all.context.{$ctx}.search.");
            }
        }
        
        Log::info('Quiz caches cleared', ['quiz_id' => $quizId]);
    }
}
