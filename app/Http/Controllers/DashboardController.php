<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Str;
use Carbon\Carbon;
use App\Models\SavedLesson;
use App\Models\VirtualClass;
use App\Models\Booking;
use App\Models\ClassroomParticipant;
use App\Services\ClassroomService;
use App\Models\Comment;
use App\Models\Video;
use App\Models\UserNote;
use App\Models\Course;
use App\Models\CommentUserLike;
use App\Models\CommentEdit;
use App\Models\LevelGroup;
use App\Models\ContentCategory;
use App\Models\Subject;
use App\Services\PlanChangeService;
use App\Services\RelatedLessonsService;
use App\Services\SubscriptionPreviewService;
use App\Services\SubscriptionAccessService;
use App\Services\UrlObfuscator;
use App\Events\CommentCreated;
use App\Models\PricingPlan;
use App\Models\UserEngagement;

class DashboardController extends Controller
{
    private $relatedLessonsService;
    private $subscriptionPreviewService;

    public function __construct(
        RelatedLessonsService $relatedLessonsService,
        SubscriptionPreviewService $subscriptionPreviewService
    ) {
        $this->relatedLessonsService = $relatedLessonsService;
        $this->subscriptionPreviewService = $subscriptionPreviewService;
    }

    public function index()
    {
        $user = Auth::user();
        $level = $user->level;
        $lessons = $this->getLessonsForLevel($level);

        return view('dashboard', compact('lessons', 'level'));
    }

    /**
     * Unified level selection method with enhanced subscription checks
     * Handles both initial level selection and level changes
     */
    public function levelSelection(Request $request)
    {
        $user = Auth::user();
        $isChanging = $request->get('changing', false) || $request->route()->getName() === 'dashboard.change-level';

        // Verify user authentication (unless in global Free Access Mode)
        $isFreeMode = !\App\Models\PlatformSetting::isSubscriptionEnabled();
        if (!$user && !$isFreeMode) {
            return redirect()->route('login');
        }

        // Get subscription details
        $currentSubscription = $user?->currentSubscription;
        $hasActiveSubscription = $currentSubscription && $currentSubscription->isActive();
        $isInTrial = $currentSubscription && $currentSubscription->isInTrial();
        $currentPlanName = $currentSubscription->pricingPlan->name ?? null;

        // Check if user is superuser (bypass all restrictions)
        $isSuperUser = (bool) ($user?->is_superuser);

        Log::channel('security')->info($isChanging ? 'change_level_accessed' : 'level_selection_accessed', [
            'user_id' => $user?->id ?? 'guest',
            'has_subscription' => $hasActiveSubscription,
            'is_trial' => $isInTrial,
            'is_superuser' => $isSuperUser,
            'is_free_mode' => $isFreeMode,
            'ip' => request()->ip(),
            'timestamp' => Carbon::now()->toISOString()
        ]);

        $levels = $this->getAvailableLevels();
        $pricingPlans = PricingPlan::active()->ordered()->get();

        // Check access for each level group with enhanced validation
        $accessInfo = [];
        foreach ($levels as $level) {
            $accessInfo[$level['id']] = $isFreeMode ? true : $this->hasEnhancedAccessToLevelGroup($user, $level['id'], $isSuperUser);
        }

        return view('dashboard.level-selection', compact('levels', 'hasActiveSubscription', 'isInTrial', 'accessInfo', 'isSuperUser', 'pricingPlans', 'currentPlanName'))->with('isChanging', $isChanging);
    }

    /**
     * Legacy method for backward compatibility - redirects to unified method
     */
    public function changeLevelSelection()
    {
        return $this->levelSelection(request()->merge(['changing' => true]));
    }

    /**
     * Enhanced access check method with superuser override
     */
    private function hasEnhancedAccessToLevelGroup($user, $groupId, $isSuperUser = null)
    {
        // Superuser override - always grant access
        if ($isSuperUser || ($user && $user->is_superuser)) {
            Log::info('Level group access granted: superuser override', [
                'user_id' => $user ? $user->id : null,
                'group_id' => $groupId,
                'timestamp' => now()->toISOString()
            ]);
            return true;
        }

        // Use existing access check method
        return $this->hasAccessToLevelGroup($user, $groupId);
    }

    /**
     * Handle level selection (updated to work with the new flow)
     */
    public function selectLevel(Request $request, $levelId)
    {
        $validLevels = [
            'primary-1',
            'primary-2',
            'primary-3',
            'primary-4',
            'primary-5',
            'primary-6',
            'jhs-1',
            'jhs-2',
            'jhs-3',
            'shs-1',
            'shs-2',
            'shs-3'
        ];

        if (!in_array($levelId, $validLevels)) {
            return redirect()->route('dashboard.level-selection')
                ->withErrors(['level' => 'Invalid level selected.']);
        }

        // Store selected level in session
        session(['selected_level' => $levelId]);

        // Log level selection
        Log::channel('security')->info('level_selected', [
            'user_id' => Auth::id(),
            'level' => $levelId,
            'subscription_status' => Auth::user()?->currentSubscription?->status ?? 'none',
            'ip' => request()->ip(),
            'timestamp' => Carbon::now()->toISOString()
        ]);

        return redirect()->route('dashboard.main')
            ->with('success', 'Level selected successfully!');
    }

    /**
     * Get related lessons API endpoint
     */
    public function getRelatedLessonsApi(Request $request, $lessonId)
    {
        $user = Auth::user();

        $currentLesson = Video::find($lessonId);
        if (!$currentLesson) {
            return response()->json(['error' => 'Lesson not found'], 404);
        }

        $filters = $request->validate([
            'sortBy' => 'sometimes|string|in:related_score,popularity,difficulty,instructor',
            'limit' => 'sometimes|integer|min:1|max:20'
        ]);

        $relatedLessons = $this->relatedLessonsService->getRelatedLessons(
            $currentLesson->toArray(),
            $user,
            array_merge($filters, ['limit' => $filters['limit'] ?? 12])
        );

        Log::channel('analytics')->info('Related lessons API accessed', [
            'user_id' => $user?->id ?? 'guest',
            'lesson_id' => $lessonId,
            'filters' => $filters,
            'result_count' => count($relatedLessons),
            'execution_time_ms' => (microtime(true) - LARAVEL_START) * 1000
        ]);

        return response()->json([
            'success' => true,
            'lessons' => $relatedLessons,
            'filters_applied' => $filters,
            'total' => count($relatedLessons)
        ]);
    }

    /**
     * Handle level group selection and redirect appropriately
     */
    public function selectLevelGroup(Request $request, $groupId)
    {
        $validGroups = ['primary-lower', 'primary-upper', 'jhs', 'shs', 'university'];

        if (!in_array($groupId, $validGroups)) {
            return redirect()->route('dashboard.level-selection')
                ->withErrors(['group' => 'Invalid level group selected.']);
        }

        $groupRecord = LevelGroup::where('slug', $groupId)->where('is_active', true)->first();
        if (!$groupRecord) {
            return redirect()->route('dashboard.level-selection')
                ->withErrors(['group' => 'This level group is currently unavailable.']);
        }

        $user = Auth::user();
        if (!$this->hasAccessToLevelGroup($user, $groupId)) {
            return redirect()->route('pricing')
                ->with('warning', 'Please upgrade your subscription to access this content.');
        }

        // Set the user's grade to the requested level or the lowest in the group
        $requestedGrade = $request->get('grade');
        $lowestGrade = $this->getLowestGradeForLevelGroup($groupId);

        // Validate requested grade belongs to the group using slugs
        $groupSlugs = $this->getGradeSlugsForLevelGroup($groupId);
        if ($requestedGrade && !in_array($requestedGrade, $groupSlugs)) {
            $requestedGrade = null; // Fallback to lowest if invalid
        }

        $gradeToSet = $requestedGrade ?: $lowestGrade;
        $gradeTitle = $this->convertLevelFormat($gradeToSet);

        // If guest user in Free Access Mode, store in session and redirect
        if (!$user) {
            session([
                'selected_level_group' => $groupId,
                'selected_grade' => $gradeToSet,
            ]);

            return redirect()->route('dashboard.digilearn', ['grade' => $gradeTitle])
                ->with('success', 'Level selected successfully!');
        }

        $user->update(['grade' => $gradeToSet]);

        // Deactivate previous active progress
        \App\Models\UserProgress::where('user_id', $user->id)
            ->where('is_active', true)
            ->update(['is_active' => false]);

        // Create or update new progress record
        $progress = \App\Models\UserProgress::updateOrCreate(
            [
                'user_id' => $user->id,
                'level_group' => $groupId,
                'current_level' => $gradeToSet
            ],
            [
                'is_active' => true,
                'last_accessed_at' => now(),
                'level_started_at' => now()
            ]
        );

        // Keep session for backward compatibility (optional)
        session(['selected_level_group' => $groupId]);

        // Log in LevelProgression model
        \App\Models\LevelProgression::create([
            'user_id' => $user->id,
            'from_level_group' => $user->activeProgress?->level_group ?? $groupId,
            'to_level_group' => $groupId,
            'from_level' => $user->activeProgress?->current_level ?? $gradeToSet,
            'to_level' => $gradeToSet,
            'final_score' => 0.00,
            'lessons_completed' => 0,
            'quizzes_passed' => 0,
            'average_quiz_score' => 0.00,
            'progression_criteria' => ['method' => 'user_selection'],
            'auto_progressed' => false,
            'progressed_at' => now()
        ]);

        Log::channel('security')->info('level_group_selected', [
            'user_id' => Auth::id(),
            'level_group' => $groupId,
            'subscription_plan' => $user->currentSubscription?->pricingPlan?->name ?? 'Free',
            'ip' => request()->ip(),
            'timestamp' => Carbon::now()->toISOString()
        ]);

        // For all levels including university, redirect to digilearn with the grade title for tab activation
        return redirect()->route('dashboard.digilearn', ['grade' => $gradeTitle])
            ->with('success', 'Level selected successfully!');
    }

    /**
     * Learning Hub landing page (accessible to guests and unsubscribed users).
     */
    public function main()
    {
        $user = Auth::user();
        $selectedLevelGroup = $user?->current_level_group ?? session('selected_level_group');

        if ($user?->current_level_group && !session('selected_level_group')) {
            session(['selected_level_group' => $user->current_level_group]);
        }

        // Get subscription info for authenticated user display
        $currentSubscription = $user?->currentSubscription;
        $subscriptionInfo = null;

        if ($currentSubscription) {
            $subscriptionInfo = [
                'plan_name' => $currentSubscription->pricingPlan->name,
                'status' => $currentSubscription->status,
                'days_remaining' => $currentSubscription->days_remaining,
                'trial_days_remaining' => $currentSubscription->trial_days_remaining,
                'is_trial' => $currentSubscription->isInTrial(),
                'is_active' => $currentSubscription->isActive(),
            ];
        }

        // Log dashboard access
        Log::channel('security')->info('dashboard_main_accessed', [
            'user_id' => $user?->id,
            'selected_level_group' => $selectedLevelGroup,
            'subscription_plan' => $currentSubscription?->pricingPlan?->name ?? ($user ? 'Free' : 'Guest'),
            'ip' => request()->ip(),
            'timestamp' => Carbon::now()->toISOString()
        ]);

        return view('dashboard.main', compact('selectedLevelGroup', 'subscriptionInfo'));
    }

    /**
     * Show DigiLearn page (updated to handle university structure)
     */
    public function digilearn(Request $request)
    {
        $user = Auth::user();
        $levelGroups = LevelGroup::active()->with('levels')->orderBy('display_order')->get();
        $context = $request->query('context', 'all');
        $selectedLevelGroup = $request->query('level_group', $user?->current_level_group);

        if (!$selectedLevelGroup) {
            // Fallback to session for backward compatibility
            $selectedLevelGroup = session('selected_level_group');
            
            // If still empty but a grade query parameter is passed (e.g. ?grade=Primary 1), infer level group from grade
            if (!$selectedLevelGroup && $request->filled('grade')) {
                $requestedGradeTitle = $request->query('grade');
                $matchingLevel = \App\Models\Level::where('title', $requestedGradeTitle)->first();
                if ($matchingLevel && $matchingLevel->levelGroup) {
                    $selectedLevelGroup = $matchingLevel->levelGroup->slug;
                    session(['selected_level_group' => $selectedLevelGroup]);
                }
            }

            if (!$selectedLevelGroup) {
                return redirect()->route('dashboard.level-selection');
            }
        }

        // --- Grade Unification & Locked Logic ---
        $group = LevelGroup::where('slug', $selectedLevelGroup)->where('is_active', true)->with('levels')->first();
        if (!$group) {
            session()->forget('selected_level_group');
            return redirect()->route('dashboard.level-selection')->withErrors(['group' => 'The selected level group is currently unavailable.']);
        }

        if (!$this->hasAccessToLevelGroup($user, $selectedLevelGroup)) {
            session()->forget('selected_level_group');
            return redirect()->route('pricing')->with('warning', 'Please upgrade your subscription to access this content.');
        }

        $canonicalGrades = $group->levels->pluck('title')->toArray();

        // Make all grades within the group accessible
        $unlockedGrades = $canonicalGrades;

        // Get selected grade from request
        $selectedGrade = $request->query('grade');
        $validSelectedGrade = null;

        if ($selectedGrade && strtolower($selectedGrade) !== 'all') {
            // Allow any valid grade within the group
            if (in_array($selectedGrade, $unlockedGrades)) {
                $validSelectedGrade = $selectedGrade;
            } else {
                session()->flash('warning', 'Invalid grade selected.');
            }
        }

        // Determine which lessons to show
        if ($validSelectedGrade) {
            // Convert "Grade X" back to internal variant like "primary-X" or similar if needed
            // Actually getLessonsForLevel handles conversion, but we need the internal key
            // We can find the key by looking at the levelGroups mapping
            $levelGroups = $this->getLevelGroups();
            $internalLevelKey = null;
            if (isset($levelGroups[$selectedLevelGroup]['levels'])) {
                foreach ($levelGroups[$selectedLevelGroup]['levels'] as $levelData) {
                    if ($levelData['title'] === $validSelectedGrade || str_contains($validSelectedGrade, $levelData['title'])) {
                        $internalLevelKey = $levelData['id'];
                        break;
                    }
                }
            }

            if ($internalLevelKey) {
                $lessons = $this->getLessonsForLevel($internalLevelKey, $context);
            } else {
                // Fallback to all if internal key not found (unlikely)
                $lessons = $this->getLessonsForLevelGroup($selectedLevelGroup, $context);
            }
        } else {
            // Default: Show all lessons for the level group (or we could default to user's current grade)
            $lessons = $this->getLessonsForLevelGroup($selectedLevelGroup, $context);
        }

        // --- End Grade Unification ---

        $categories = ContentCategory::orderBy('name')->get();

        if ($selectedLevelGroup === 'university') {
            $universityCourses = $this->getUniversityCourses();

            // AI-generated videos are excluded from the main digilearn index page
            // per request to keep it strictly admin-uploaded content.

            $universityCourses = $this->filterCoursesBySubscription($user, $universityCourses);
            $universityCourses = $this->subscriptionPreviewService->processRelatedLessons($universityCourses, $user);
            $subjects = $this->getSubjectsFromCourses($universityCourses);

            // Default initializations to prevent undefined variable errors in view
            $lessons = [];
            $totalLessons = count($universityCourses);

            return view('dashboard.digilearn', compact(
                'selectedLevelGroup',
                'universityCourses',
                'subjects',
                'canonicalGrades',
                'unlockedGrades',
                'validSelectedGrade',
                'lessons',
                'totalLessons',
                'levelGroups',
                'context',
                'categories'
            ));
        }

        $lessons = $this->filterLessonsBySubscription($user, $lessons);
        $lessons = $this->subscriptionPreviewService->processRelatedLessons($lessons, $user);

        $subjects = $this->getSubjectsFromLessons($lessons);

        // Paginate for initial load (show 12 lessons)
        $totalLessons = count($lessons);
        $lessons = array_slice($lessons, 0, 12);


        return view('dashboard.digilearn', compact(
            'selectedLevelGroup',
            'lessons',
            'subjects',
            'canonicalGrades',
            'unlockedGrades',
            'validSelectedGrade',
            'totalLessons',
            'levelGroups',
            'context',
            'categories'
        ));
    }

    /**
     * AJAX endpoint for loading more lessons (Infinite Scroll)
     */
    public function loadMoreLessons(Request $request)
    {
        $user = Auth::user();
        $page = $request->get('page', 2);
        $perPage = 12;
        $offset = ($page - 1) * $perPage;

        $selectedLevelGroup = $request->get('level_group', $user?->current_level_group ?? session('selected_level_group'));
        $selectedGrade = $request->get('grade');
        $subjectFilter = $request->get('subject');
        $context = $request->get('context', 'all');

        if (!$selectedLevelGroup) {
            return response()->json(['html' => '', 'hasMore' => false]);
        }

        // Fetch lessons based on grade if provided, else group
        if ($selectedGrade && strtolower($selectedGrade) !== 'all') {
            $levelGroups = $this->getLevelGroups();
            $internalLevelKey = null;
            if (isset($levelGroups[$selectedLevelGroup]['levels'])) {
                foreach ($levelGroups[$selectedLevelGroup]['levels'] as $levelData) {
                    if ($levelData['title'] === $selectedGrade || str_contains($selectedGrade, $levelData['title'])) {
                        $internalLevelKey = $levelData['id'];
                        break;
                    }
                }
            }
            $lessons = $internalLevelKey ? $this->getLessonsForLevel($internalLevelKey, $context) : $this->getLessonsForLevelGroup($selectedLevelGroup, $context);
        } else {
            $lessons = $this->getLessonsForLevelGroup($selectedLevelGroup, $context);
        }

        // Apply subscription filters
        $lessons = $this->filterLessonsBySubscription($user, $lessons);

        // Process for preview logic
        $lessons = $this->subscriptionPreviewService->processRelatedLessons($lessons, $user);

        // Apply subject filter if active
        if ($subjectFilter && $subjectFilter !== 'all') {
            $lessons = array_values(array_filter($lessons, function ($l) use ($subjectFilter) {
                return ($l['subject_slug'] ?? '') === $subjectFilter;
            }));
        }

        $totalCount = count($lessons);
        $paginatedLessons = array_slice($lessons, $offset, $perPage);
        $hasMore = $totalCount > ($offset + $perPage);

        $html = '';
        foreach ($paginatedLessons as $lesson) {
            $html .= view('dashboard.partials.video-card', compact('lesson'))->render();
        }

        return response()->json([
            'html' => $html,
            'hasMore' => $hasMore,
            'count' => count($paginatedLessons)
        ]);
    }

    /**
     * Update user's grade to the lowest grade in the selected group
     */
    public function updateGrade(Request $request)
    {
        $validated = $request->validate([
            'grade' => 'required|string|in:primary-1,primary-2,primary-3,primary-4,primary-5,primary-6,jhs-1,jhs-2,jhs-3,shs-1,shs-2,shs-3'
        ]);

        Auth::user()->update(['grade' => $validated['grade']]);

        return response()->json(['success' => true]);
    }

    /**
     * Handle joining a class or viewing available live classes & 1-on-1 tutor sessions.
     */
    public function joinClass(Request $request, ClassroomService $classroomService)
    {
        $user = Auth::user();
        $userGrade = $user->grade;

        $liveGradeClasses = collect();
        if ($user->is_superuser || !\App\Models\PlatformSetting::isSubscriptionEnabled() || $user->canJoinLiveClasses()) {
            $query = VirtualClass::with('tutor')
                ->whereNull('booking_id')
                ->where('is_active', true)
                ->whereIn('status', ['scheduled', 'active'])
                ->where(function ($q) {
                    $q->whereNull('end_time')->orWhere('end_time', '>=', now());
                });

            if (!$user->is_superuser && $userGrade) {
                $query->where(function ($q) use ($userGrade) {
                    $q->where('grade_level', $userGrade)
                      ->orWhere('grade_level', 'All Grades');
                });
            }

            $liveGradeClasses = $query->orderBy('start_time', 'asc')->get();
        }

        $tutorBookings = Booking::with(['tutor', 'subject', 'virtualClass'])
            ->where('student_id', $user->id)
            ->whereIn('status', ['scheduled', 'confirmed', 'pending_scheduling'])
            ->orderByRaw('start_time IS NULL, start_time ASC')
            ->get();

        foreach ($tutorBookings as $booking) {
            $classroomService->provisionForBooking($booking);
        }
        $tutorBookings->load('virtualClass');

        // Direct auto-redirect only when student has 1 live grade class and no separate sessions to pick from
        if ($liveGradeClasses->count() === 1 && $tutorBookings->isEmpty() && $request->boolean('direct')) {
            return redirect()->route('dashboard.classroom.show', $liveGradeClasses->first()->room_id);
        }

        return view('dashboard.classes', compact('user', 'liveGradeClasses', 'tutorBookings'));
    }

    /**
     * Show the virtual classroom page.
     */
    public function showClassroom(string $roomId, ClassroomService $classroomService)
    {
        $user = Auth::user();

        $virtualClass = $classroomService->resolveRoom($roomId);
        if (!$virtualClass) {
            abort(404, 'Classroom session not found.');
        }

        if (!$classroomService->canAccessRoom($virtualClass, $user, true)) {
            abort(403, 'You are not authorized to join this classroom session.');
        }

        $isHost = $virtualClass->isHost($user);

        if ($isHost && $virtualClass->status === 'scheduled') {
            $virtualClass->update([
                'status' => 'active',
                'is_active' => true,
                'started_at' => $virtualClass->started_at ?? now(),
            ]);
        }

        ClassroomParticipant::updateOrCreate(
            [
                'virtual_class_id' => $virtualClass->id,
                'user_id' => $user->id,
            ],
            [
                'role' => $isHost ? 'tutor' : ($user->role ?? ($user->tutorProfile ? 'tutor' : 'student')),
                'joined_at' => now(),
                'left_at' => null,
            ]
        );

        // Set user to this room and online
        $user->update([
            'current_room_id' => $roomId,
            'is_online' => true,
            'last_activity_at' => Carbon::now(),
        ]);

        Log::channel('security')->info('classroom_accessed', [
            'user_id' => Auth::id(),
            'room_id' => $roomId,
            'grade_level' => $virtualClass->grade_level,
            'subscription_plan' => $user->currentSubscription?->pricingPlan?->name ?? 'Free',
            'ip' => request()->ip(),
            'timestamp' => Carbon::now()->toISOString()
        ]);

        $initialMessages = $virtualClass->messages()
            ->latest('id')
            ->take(100)
            ->get()
            ->reverse()
            ->values()
            ->map(fn ($msg) => [
                'id' => (string) $msg->id,
                'user_id' => $msg->user_id,
                'user_name' => $msg->sender_name,
                'user_role' => $msg->sender_role,
                'avatar_initial' => strtoupper(substr($msg->sender_name, 0, 1)),
                'is_system' => (bool) $msg->is_system,
                'content' => $msg->content,
                'created_at' => $msg->created_at?->format('h:i A') ?? now()->format('h:i A'),
            ]);

        $iceServers = $classroomService->getIceServers();
        $initialMaterials = $virtualClass->materials ?? [];
        $whiteboardState = $virtualClass->whiteboard_state;

        return view('dashboard.classroom', compact(
            'virtualClass',
            'user',
            'isHost',
            'initialMessages',
            'initialMaterials',
            'whiteboardState',
            'iceServers'
        ));
    }

    /**
     * Check if user has access to a level group based on subscription
     */
    private function hasAccessToLevelGroup($user, $groupId)
    {
        // Free Access Mode bypass - all content is open to all users and guests
        if (!\App\Models\PlatformSetting::isSubscriptionEnabled()) {
            return true;
        }

        // Guest user in subscription mode cannot access
        if (!$user) {
            return false;
        }

        // Superuser has access to all groups
        if ($user->is_superuser) {
            Log::info('Level group access granted: superuser', [
                'user_id' => $user->id,
                'group_id' => $groupId,
                'timestamp' => now()->toISOString()
            ]);
            return true;
        }

        // Debug log
        Log::info('Access Check', [
            'user_id' => $user->id,
            'group_id' => $groupId,
            'subscription_exists' => $user->currentSubscription ? true : false,
            'subscription_details' => $user->currentSubscription ? [
                'status' => $user->currentSubscription->status,
                'expires_at' => $user->currentSubscription->expires_at,
                'trial_ends_at' => $user->currentSubscription->trial_ends_at,
                'is_active' => $user->currentSubscription->isActive(),
                'is_in_trial' => $user->currentSubscription->isInTrial(),
            ] : null,
        ]);

        // Use the subscription access service OR direct check
        try {
            $hasAccess = SubscriptionAccessService::canAccessLevelGroup($user, $groupId);
        } catch (\Exception $e) {
            Log::warning('SubscriptionAccessService failed, using fallback', [
                'user_id' => $user->id,
                'group_id' => $groupId,
                'error' => $e->getMessage()
            ]);
            $hasAccess = false;
        }

        // Fallback direct check if service fails
        if (!$hasAccess) {
            // Direct subscription check
            $subscription = $user->currentSubscription;
            if ($subscription && ($subscription->isActive() || $subscription->isInTrial())) {
                // Check if subscription plan has access to this level group
                $plan = $subscription->pricingPlan;
                if ($plan) {
                    // Assuming pricing plan has a method to check level group access
                    $hasAccess = $this->checkPlanAccess($plan, $groupId);
                }
            }
        }

        Log::info('Level group access check result', [
            'user_id' => $user->id,
            'group_id' => $groupId,
            'has_access' => $hasAccess,
            'subscription_plan' => $user->currentSubscription?->pricingPlan?->name ?? 'none',
            'timestamp' => now()->toISOString()
        ]);

        return $hasAccess;
    }

    /**
     * Check if a pricing plan has access to a level group
     * Now uses database configuration instead of hardcoded mapping
     */
    private function checkPlanAccess($plan, $groupId)
    {
        // Try using database relationship first
        if (method_exists($plan, 'canAccessLevelGroup')) {
            return $plan->canAccessLevelGroup($groupId);
        }

        // Fallback to slug-based mapping
        $planSlug = $plan->slug ?? strtolower(str_replace(' ', '-', $plan->name));

        $planAccessMap = [
            'essential' => ['primary-lower', 'primary-upper', 'jhs'],
            'home_school' => ['primary-lower', 'primary-upper', 'jhs', 'shs'],
            'extra_tuition' => ['primary-lower', 'primary-upper', 'jhs', 'shs', 'university'],
        ];

        return in_array($groupId, $planAccessMap[$planSlug] ?? []);
    }

    /**
     * Filter lessons based on user's subscription
     */
    private function filterLessonsBySubscription($user, $lessons)
    {
        // Global Free Access Mode: return all lessons for all users and guests
        if (!\App\Models\PlatformSetting::isSubscriptionEnabled()) {
            return $lessons;
        }

        // Superuser has access to all lessons
        if ($user && $user->is_superuser) {
            Log::info('Full lesson access granted for superuser', [
                'user_id' => $user->id,
                'total_lessons' => count($lessons),
                'timestamp' => now()->toISOString()
            ]);
            return $lessons;
        }

        // If user has unlimited content access, return all lessons
        if ($user && method_exists($user, 'hasUnlimitedContentAccess') && $user->hasUnlimitedContentAccess()) {
            Log::info('Full lesson access granted', [
                'user_id' => $user->id,
                'total_lessons' => count($lessons),
                'subscription_plan' => $user->currentSubscription?->pricingPlan?->name ?? 'none',
                'timestamp' => now()->toISOString()
            ]);
            return $lessons;
        }

        // Limit free or guest users to first 2 lessons
        $filteredLessons = array_slice($lessons, 0, 2);
        Log::info('Lessons filtered for limited user', [
            'user_id' => $user?->id ?? 'guest',
            'total_lessons' => count($lessons),
            'filtered_to' => count($filteredLessons),
            'subscription_plan' => $user?->currentSubscription?->pricingPlan?->name ?? 'none',
            'timestamp' => now()->toISOString()
        ]);
        return $filteredLessons;
    }

    /**
     * Filter courses based on user's subscription
     */
    private function filterCoursesBySubscription($user, $courses)
    {
        // Global Free Access Mode: return all courses
        if (!\App\Models\PlatformSetting::isSubscriptionEnabled()) {
            return $courses;
        }

        // Superuser has access to all courses
        if ($user && $user->is_superuser) {
            return $courses;
        }

        // If user has unlimited content access, return all courses
        if ($user && method_exists($user, 'hasUnlimitedContentAccess') && $user->hasUnlimitedContentAccess()) {
            return $courses;
        }

        // Limit free or guest users to first 2 courses
        return array_slice($courses, 0, 2);
    }

    /**
     * Get lessons for a specific level (grade level)
     */
    private function getLessonsForLevel($level, $categorySlug = null)
    {
        try {
            // Convert level format from "primary-1" to "Primary 1" to match database
            $dbLevel = $this->convertLevelFormat($level);

            $user = Auth::user();
            $schoolId = $user ? $user->school_id : null;

            // Query approved videos for the specific grade level,
            // with dynamic cross-level category fetching for BECE and WASSCE
            $query = Video::approved()
                ->distinct()
                ->where('video_source', '!=', 'none')
                ->where(function ($q) {
                    $q->whereNull('is_agent_generated')->orWhere('is_agent_generated', false);
                })
                ->where(function ($q) use ($schoolId) {
                    if ($schoolId) {
                        $q->whereNull('school_id')->orWhere('school_id', $schoolId);
                    } else {
                        $q->whereNull('school_id');
                    }
                })
                ->where(function ($q) use ($dbLevel, $categorySlug) {

                    // Base case: Videos specifically or co-assigned to this grade level
                    $q->forLevel($dbLevel);

                    // Dynamic cross-level category fetching logic
                    if ($categorySlug) {
                        $isShs = str_contains(strtoupper($dbLevel), 'SHS');

                        // If WASSCE category is selected, SHS students can see JHS content tagged WASSCE
                        if (($categorySlug === 'wassce' || $categorySlug === 'all') && $isShs) {
                            $q->orWhere(function ($subQ) {
                                $subQ->whereIn('grade_level', ['JHS 1', 'JHS 2', 'JHS 3'])
                                    ->whereHas('categories', function ($catQ) {
                                        $catQ->where('slug', 'wassce')
                                            ->orWhere('name', 'LIKE', '%WASSCE%');
                                    });
                            });
                        }


                    }
                });

            if ($categorySlug && $categorySlug !== 'all') {
                $query->whereHas('categories', function ($q) use ($categorySlug) {
                    $q->where('slug', $categorySlug);
                });
            }

            $videos = $query->with(['uploader', 'documents', 'quiz', 'subject', 'categories'])
                ->orderBy('created_at', 'desc')
                ->get();

            Log::info('DashboardController::getLessonsForLevel - Videos with documents', [
                'level' => $level,
                'videos_count' => $videos->count(),
                'videos_with_documents' => $videos->filter(function ($video) {
                    return $video->documents->count() > 0;
                })->map(function ($video) {
                    return [
                        'id' => $video->id,
                        'title' => $video->title,
                        'documents_count' => $video->documents->count(),
                        'documents' => $video->documents->pluck('title')->toArray()
                    ];
                })->toArray()
            ]);

            $lessons = [];
            foreach ($videos as $index => $video) {
                $subjectName = $video->subject ? $video->subject->name : $this->getSubjectFromLevel($level);
                $lesson = [
                    'id' => $video->id,
                    'video_id' => $video->id,
                    'title' => $video->title,
                    'description' => $video->description,
                    'duration' => $this->formatDuration($video->getDuration()),
                    'video_url' => $video->getVideoUrl(),
                    'thumbnail' => $video->getThumbnailUrl(),
                    'instructor' => $video->uploader ? $video->uploader->name : 'Unknown',
                    'subject' => $subjectName,
                    'subject_id' => $video->subject_id,
                    'subject_slug' => Str::slug($subjectName),
                    'year' => $video->created_at->format('Y'),
                    'created_at' => $video->created_at,
                    'level' => $level,
                    'level_display' => $this->getLevelDisplayName($level),
                    'grade_level' => $video->grade_level,
                    'video_source' => $video->video_source,
                    'vimeo_id' => $video->vimeo_id,
                    'external_video_id' => $video->external_video_id,
                    'mux_playback_id' => $video->mux_playback_id,
                    'categories' => $video->categories->map(function ($cat) {
                        return [
                            'id' => $cat->id,
                            'name' => $cat->name,
                            'slug' => $cat->slug
                        ];
                    })->toArray(),
                    'documents_count' => $video->documents->count(),
                    'documents' => $video->documents->map(function ($doc) {
                        return [
                            'id' => $doc->id,
                            'title' => $doc->title,
                            'file_path' => $doc->file_path,
                            'description' => $doc->description,
                            'uploaded_by' => $doc->uploader ? $doc->uploader->name : 'Unknown',
                            'views' => $doc->views ?? 0,
                        ];
                    }),
                    'has_quiz' => $video->quiz ? true : false,
                    'quiz_id' => $video->quiz ? $video->quiz->id : null,
                    'encoded_quiz_id' => $video->quiz ? UrlObfuscator::encode($video->quiz->id) : null,
                    'views' => $video->views ?? 0,
                    'is_featured' => $video->is_featured,
                    'is_agent_generated' => $video->is_agent_generated ?? false,
                ];

                $lessons[] = $lesson;
            }

            Log::info('getLessonsForLevel query results', [
                'level' => $level,
                'videos_found' => $videos->count(),
                'lessons_returned' => count($lessons),
                'timestamp' => now()->toISOString()
            ]);

            return $lessons;
        } catch (\Exception $e) {
            Log::error('getLessonsForLevel error', [
                'level' => $level,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            // Return empty array as fallback
            return [];
        }
    }

    /**
     * Convert level format from "primary-1" to "Primary 1" to match database
     */
    private function convertLevelFormat($level)
    {
        $levelMapping = [
            'primary-1' => 'Primary 1',
            'primary-2' => 'Primary 2',
            'primary-3' => 'Primary 3',
            'primary-4' => 'Primary 4',
            'primary-5' => 'Primary 5',
            'primary-6' => 'Primary 6',
            'jhs-1' => 'JHS 1',
            'jhs-2' => 'JHS 2',
            'jhs-3' => 'JHS 3',
            'shs-1' => 'SHS 1',
            'shs-2' => 'SHS 2',
            'shs-3' => 'SHS 3',
        ];

        return $levelMapping[$level] ?? ucwords(str_replace('-', ' ', $level));
    }

    /**
     * Get subject name from level (for display purposes)
     */
    private function getSubjectFromLevel($level)
    {
        $subjectMapping = [
            'primary-1' => 'Primary Education',
            'primary-2' => 'Primary Education',
            'primary-3' => 'Primary Education',
            'primary-4' => 'Primary Education',
            'primary-5' => 'Primary Education',
            'primary-6' => 'Primary Education',
            'jhs-1' => 'Junior High School',
            'jhs-2' => 'Junior High School',
            'jhs-3' => 'Junior High School',
            'shs-1' => 'Senior High School',
            'shs-2' => 'Senior High School',
            'shs-3' => 'Senior High School',
        ];

        return $subjectMapping[$level] ?? 'General Education';
    }

    /**
     * Get all university courses in a format similar to lessons
     */
    private function getUniversityCourses()
    {
        try {
            // Query published courses with their relationships
            $courses = Course::published()
                ->with(['creator', 'videos', 'documents', 'quizzes'])
                ->orderBy('created_at', 'desc')
                ->get();

            $formattedCourses = [];
            foreach ($courses as $course) {
                $stats = $course->getStats();

                $formattedCourse = [
                    'id' => $course->id,
                    'title' => $course->title,
                    'subject' => $course->subject,
                    'subject_slug' => Str::slug($course->subject ?? 'university'),
                    'duration' => $this->calculateCourseDuration($course),
                    'thumbnail' => $course->getThumbnailUrl(),
                    'video_url' => $this->getCourseIntroVideoUrl($course),
                    'instructor' => $course->creator ? $course->creator->name : 'Unknown',
                    'year' => $course->created_at->format('Y'),
                    'level_display' => $course->subject . ' ' . $course->id,
                    'description' => $course->description,
                    'credit_hours' => $stats['total_content'], // Using total content as credit hours approximation
                    'semester' => 1, // Default to semester 1
                    'lessons_count' => $stats['videos_count'],
                    'documents_count' => $stats['documents_count'],
                    'quizzes_count' => $stats['quizzes_count'],
                    'quizzes' => $course->quizzes->map(function ($quiz) {
                        return [
                            'id' => $quiz->id,
                            'title' => $quiz->title,
                        ];
                    }),
                    'total_content' => $stats['total_content'],
                    'first_lesson_id' => $this->getFirstLessonId($course),
                ];

                $formattedCourses[] = $formattedCourse;
            }

            Log::info('getUniversityCourses query results', [
                'courses_found' => $courses->count(),
                'courses_returned' => count($formattedCourses),
                'timestamp' => now()->toISOString()
            ]);

            return $formattedCourses;
        } catch (\Exception $e) {
            Log::error('getUniversityCourses error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            // Return empty array as fallback
            return [];
        }
    }

    /**
     * Format a standalone video as a university course for display
     */
    private function formatVideoAsUniversityCourse(Video $video)
    {
        $subject = $video->subject ? $video->subject->name : 'AI Lesson';
        return [
            'id' => $video->id,
            'is_standalone_video' => true, // Flag for view to handle differently if needed
            'title' => $video->title,
            'subject' => $subject,
            'subject_slug' => Str::slug($subject),
            'duration' => $this->formatDuration($video->getDuration()),
            'thumbnail' => $video->getThumbnailUrl(),
            'video_url' => $video->getVideoUrl(),
            'video_source' => $video->video_source,
            'vimeo_id' => $video->vimeo_id,
            'external_video_id' => $video->external_video_id,
            'mux_playback_id' => $video->mux_playback_id,
            'instructor' => $video->uploader ? $video->uploader->name : 'Unknown',
            'year' => $video->created_at->format('Y'),
            'level_display' => $video->grade_level,
            'description' => $video->description,
            'credit_hours' => 1,
            'semester' => 1,
            'lessons_count' => 1,
            'documents_count' => $video->documents->count(),
            'quizzes_count' => $video->quiz ? 1 : 0,
            'quizzes' => collect(),
            'total_content' => 1,
            'first_lesson_id' => $video->id,
            'is_agent_generated' => $video->is_agent_generated,
            'access_info' => [
                'level' => 'full',
                'upgrade_prompt' => null
            ]
        ];
    }

    /**
     * Calculate total duration for a course based on its videos
     */
    private function calculateCourseDuration($course)
    {
        $totalSeconds = $course->videos->sum('duration_seconds');
        return $this->formatDuration($totalSeconds);
    }

    /**
     * Get intro video URL for a course
     */
    private function getCourseIntroVideoUrl($course)
    {
        $firstVideo = $course->videos->first();
        return $firstVideo ? $firstVideo->getVideoUrl() : null;
    }

    /**
     * Get first lesson ID for a course
     */
    private function getFirstLessonId($course)
    {
        $firstVideo = $course->videos->first();
        return $firstVideo ? $firstVideo->id : null;
    }

    /**
     * Show personalized learning page
     */
    public function personalized()
    {
        if (!session('selected_level')) {
            return redirect()->route('dashboard.level-selection');
        }

        $selectedLevel = session('selected_level');
        $user = Auth::user();

        // Check if personalized learning is available in user's plan
        $hasPersonalizedAccess = $this->hasPersonalizedAccess($user);

        Log::channel('security')->info('personalized_learning_accessed', [
            'user_id' => Auth::id(),
            'selected_level' => $selectedLevel,
            'has_personalized_access' => $hasPersonalizedAccess,
            'subscription_plan' => $user->currentSubscription?->pricingPlan?->name ?? 'Free',
            'ip' => request()->ip(),
            'timestamp' => Carbon::now()->toISOString()
        ]);

        return view('dashboard.personalized', compact('selectedLevel', 'hasPersonalizedAccess'));
    }

    /**
     * Check if user has access to personalized learning
     */
    private function hasPersonalizedAccess($user)
    {
        return $user->hasPersonalizedLearningAccess();
    }

    /**
     * Show shop page
     */
    public function shop()
    {
        if (!session('selected_level')) {
            return redirect()->route('dashboard.level-selection');
        }

        $selectedLevel = session('selected_level');
        $user = Auth::user();

        Log::channel('security')->info('shop_accessed', [
            'user_id' => Auth::id(),
            'selected_level' => $selectedLevel,
            'subscription_plan' => $user->currentSubscription?->pricingPlan?->name ?? 'Free',
            'ip' => request()->ip(),
            'timestamp' => Carbon::now()->toISOString()
        ]);

        return view('dashboard.shop', compact('selectedLevel'));
    }


    /**
     * View specific lesson (updated to work with level groups and courses)
     */
    public function viewLesson($lessonId, Request $request)
    {
        // Note: The DecodeObfuscatedIds middleware has already decoded
        // the obfuscated lessonId to its raw database integer before
        // this controller method is reached. Invalid/guessed IDs are
        // rejected by the middleware with a 404 abort.

        $courseId = $request->query('course_id');
        $user = Auth::user();
        $selectedLevelGroup = $user?->current_level_group;

        Log::info('viewLesson entry', [
            'lessonId' => $lessonId,
            'courseId' => $courseId,
            'user' => Auth::id(),
            'selectedLevelGroup' => $selectedLevelGroup
        ]);

        if (!$selectedLevelGroup) {
            // Fallback to session for backward compatibility
            $selectedLevelGroup = session('selected_level_group');
            
            // If still empty, attempt to infer from the video's grade_level
            if (!$selectedLevelGroup && $lessonId) {
                $targetVideo = Video::find($lessonId);
                if ($targetVideo && $targetVideo->grade_level) {
                    $matchingLevel = \App\Models\Level::where('title', $targetVideo->grade_level)->first();
                    if ($matchingLevel && $matchingLevel->levelGroup) {
                        $selectedLevelGroup = $matchingLevel->levelGroup->slug;
                        session(['selected_level_group' => $selectedLevelGroup]);
                    }
                }
            }

            if (!$selectedLevelGroup) {
                return redirect()->route('dashboard.level-selection');
            }
        }

        // Check if this is a course view (when course_id is passed)
        if ($courseId) {
            // Load course content instead of individual lesson
            $course = Course::with([
                'creator',
                'videos' => function ($query) {
                    $query->orderBy('course_videos.order');
                },
                'documents' => function ($query) {
                    $query->orderBy('course_documents.order');
                },
                'quizzes' => function ($query) {
                    $query->orderBy('course_quizzes.order');
                }
            ])->find($courseId);

            if ($course) {
                // Check if course is published
                if (!$course->isPublished()) {
                    return redirect()->route('dashboard.digilearn')
                        ->withErrors(['course' => 'Course not available.']);
                }

                // Increment views for all videos in the course
                $course->videos()->increment('views');

                $stats = $course->getStats();

                Log::channel('security')->info('course_viewed_via_lesson', [
                    'user_id' => Auth::id(),
                    'course_id' => $courseId,
                    'course_title' => $course->title,
                    'subscription_plan' => $user?->currentSubscription?->pricingPlan?->name ?? ($user ? 'Free' : 'Guest'),
                    'ip' => request()->ip(),
                    'timestamp' => Carbon::now()->toISOString()
                ]);

                return view('dashboard.lesson-view', compact('course', 'selectedLevelGroup', 'stats'));
            } else {
                Log::warning('Course not found in viewLesson, falling back to lesson search', ['course_id' => $courseId]);
                // Clear courseId so it falls through to individual lesson loading
                $courseId = null;
            }
        }

        // Debug: Log lesson loading attempt
        Log::info('Lesson View Debug - Starting', [
            'lesson_id' => $lessonId,
            'selected_level_group' => $selectedLevelGroup,
            'user_id' => Auth::id(),
            'request_params' => $request->all()
        ]);

        $context = $this->resolveLessonContext($lessonId, $selectedLevelGroup, $user);

        if ($context['status'] === 'not_found') {
            return redirect()->route('dashboard.digilearn')
                ->withErrors(['lesson' => 'Lesson not found.']);
        }

        if ($context['status'] === 'restricted') {
            return redirect()->route('pricing')
                ->with('warning', 'Please upgrade your subscription to access this lesson.');
        }

        $lesson = $context['lesson'];
        $selectedLevelGroup = $context['selectedLevelGroup'];
        $relatedLessons = $context['relatedLessons'];
        $note = $context['note'];

        return view('dashboard.lesson-view', compact('lesson', 'selectedLevelGroup', 'relatedLessons', 'note'));
    }

    /**
     * Return full lesson payload as JSON for seamless in-page lesson switching.
     */
    public function getLessonDetails($lessonId, Request $request)
    {
        $user = Auth::user();
        $selectedLevelGroup = $user?->current_level_group ?? session('selected_level_group');

        if (!$selectedLevelGroup && $lessonId) {
            $targetVideo = Video::find($lessonId);
            if ($targetVideo && $targetVideo->grade_level) {
                $matchingLevel = \App\Models\Level::where('title', $targetVideo->grade_level)->first();
                if ($matchingLevel && $matchingLevel->levelGroup) {
                    $selectedLevelGroup = $matchingLevel->levelGroup->slug;
                    session(['selected_level_group' => $selectedLevelGroup]);
                }
            }
        }

        if (!$selectedLevelGroup) {
            return response()->json([
                'success' => false,
                'error' => 'level_required',
                'message' => 'Please select your grade level first.',
                'redirect_url' => route('dashboard.level-selection'),
            ], 422);
        }

        $context = $this->resolveLessonContext($lessonId, $selectedLevelGroup, $user);

        if ($context['status'] === 'not_found') {
            return response()->json([
                'success' => false,
                'message' => 'Lesson not found.',
            ], 404);
        }

        if ($context['status'] === 'restricted') {
            return response()->json([
                'success' => false,
                'restricted' => true,
                'message' => 'Please upgrade your subscription to access this lesson.',
                'pricing_url' => route('pricing'),
            ], 403);
        }

        $lesson = $context['lesson'];
        $video = $context['video'];
        $selectedLevelGroup = $context['selectedLevelGroup'];
        $relatedLessons = $context['relatedLessons'];
        $note = $context['note'];

        $encodedId = UrlObfuscator::encode($lesson['id']);
        $encodedQuizId = $lesson['encoded_quiz_id']
            ?? (!empty($lesson['quiz_id']) ? UrlObfuscator::encode($lesson['quiz_id']) : null);

        // Determine document availability directly from loaded video relationship
        $hasPdf = false;
        $hasPpt = false;
        if ($video) {
            $video->loadMissing('documents');
            foreach ($video->documents as $doc) {
                $ext = strtolower(pathinfo((string) $doc->file_path, PATHINFO_EXTENSION));
                $docType = $ext === 'pdf' ? 'pdf' : (in_array($ext, ['ppt', 'pptx'], true) ? 'ppt' : ($doc->file_type === 'pdf' ? 'pdf' : 'ppt'));
                if ($docType === 'pdf') {
                    $hasPdf = true;
                } elseif ($docType === 'ppt') {
                    $hasPpt = true;
                }
            }
        }

        $commentsPayload = $video
            ? $this->formatCommentsPayload($video, Auth::id())
            : ['comments' => [], 'total_count' => 0];

        $relatedHtml = '';
        if (count($relatedLessons) > 0) {
            foreach ($relatedLessons as $relatedLesson) {
                $relatedHtml .= view('dashboard.partials.related-lesson-card', [
                    'lesson' => $relatedLesson,
                    'selectedLevelGroup' => $selectedLevelGroup,
                ])->render();
            }
        }

        $badgeLevelDisplay = '';
        if (!empty($lesson['level_display'])) {
            $badgeLevelDisplay = $lesson['level_display'];
        } elseif (!empty($selectedLevelGroup)) {
            $badgeLevelDisplay = ucwords(str_replace('-', ' ', (string) $selectedLevelGroup));
        }

        return response()->json([
            'success' => true,
            'url' => route('dashboard.lesson.view', ['lessonId' => $encodedId]),
            'selected_level_group' => $selectedLevelGroup,
            'lesson' => [
                'id' => $lesson['id'],
                'encoded_id' => $encodedId,
                'title' => $lesson['title'] ?? 'Lesson',
                'slug' => Str::slug($lesson['title'] ?? 'notes'),
                'description' => $lesson['description'] ?? '',
                'duration' => $lesson['duration'] ?? '',
                'total_duration' => $lesson['total_duration'] ?? 300,
                'duration_seconds' => $lesson['duration_seconds'] ?? 300,
                'video_url' => $lesson['video_url'] ?? '',
                'thumbnail' => $lesson['thumbnail'] ?? '',
                'instructor' => $lesson['instructor'] ?? 'Unknown',
                'subject' => $lesson['subject'] ?? 'General',
                'year' => $lesson['year'] ?? date('Y'),
                'level' => $lesson['level'] ?? '',
                'level_display' => $lesson['level_display'] ?? '',
                'badge_level_display' => $badgeLevelDisplay,
                'level_group' => $lesson['level_group'] ?? $selectedLevelGroup,
                'video_source' => $lesson['video_source'] ?? 'local',
                'vimeo_id' => $lesson['vimeo_id'] ?? '',
                'external_video_id' => $lesson['external_video_id'] ?? '',
                'mux_playback_id' => $lesson['mux_playback_id'] ?? '',
                'is_agent_generated' => !empty($lesson['is_agent_generated']),
                'has_quiz' => !empty($lesson['has_quiz']),
                'quiz_id' => $lesson['quiz_id'] ?? null,
                'encoded_quiz_id' => $encodedQuizId,
                'quiz_url' => !empty($lesson['has_quiz']) && $encodedQuizId
                    ? route('quiz.instructions', ['quizId' => $encodedQuizId])
                    : route('quiz.index'),
            ],
            'documents' => [
                'has_pdf' => $hasPdf,
                'has_ppt' => $hasPpt,
                'pdf_url' => route('dashboard.lesson.document', ['lessonId' => $encodedId, 'type' => 'pdf']),
                'ppt_url' => route('dashboard.lesson.document', ['lessonId' => $encodedId, 'type' => 'ppt']),
            ],
            'note' => $note ? [
                'id' => $note->id,
                'title' => $note->title,
                'content' => $note->content,
                'updated_at' => $note->formatted_updated_at,
            ] : null,
            'is_saved' => Auth::id() ? SavedLesson::isSaved(Auth::id(), $lesson['id']) : false,
            'comments' => $commentsPayload['comments'],
            'comments_total' => $commentsPayload['total_count'],
            'related_lessons_html' => $relatedHtml,
        ]);
    }

    /**
     * Resolve lesson payload, access permission, related lessons, and user note for viewLesson & getLessonDetails.
     */
    private function resolveLessonContext($lessonId, string $selectedLevelGroup, $user): array
    {
        // University: search across all course lessons
        if ($selectedLevelGroup === 'university') {
            $allLessons = [];
            foreach (['computer-science', 'business-administration'] as $programKey) {
                $courses = $this->getCoursesForProgram($programKey);
                foreach ($courses as $course) {
                    $courseLessons = $this->getLessonsForCourse($course['id']);
                    foreach ($courseLessons as $ul) {
                        $ul['subject'] = $course['name'] ?? ($course['code'] ?? '');
                        $ul['instructor'] = $course['instructor'] ?? ($ul['instructor'] ?? '');
                        $video = Video::find($ul['video_id']);
                        $ul['year'] = $video ? $video->created_at->format('Y') : date('Y');
                        $ul['level_display'] = $course['code'] ?? ($course['id'] ?? '');
                        $allLessons[] = $ul;
                    }
                }
            }

            $lesson = null;
            foreach ($allLessons as $l) {
                if ($l['id'] == $lessonId) {
                    $lesson = $l;
                    break;
                }
            }

            if (!$lesson) {
                $video = Video::find($lessonId);
                if ($video && (str_contains(strtoupper((string) $video->grade_level), 'UNI') || $video->is_agent_generated)) {
                    $lesson = [
                        'id' => $video->id,
                        'video_id' => $video->id,
                        'title' => $video->title,
                        'description' => $video->description,
                        'duration' => $this->formatDuration($video->getDuration()),
                        'video_url' => $video->getVideoUrl(),
                        'thumbnail' => $video->getThumbnailUrl(),
                        'instructor' => $video->uploader ? $video->uploader->name : 'Unknown',
                        'subject' => $video->subject ? $video->subject->name : 'University Studies',
                        'year' => $video->created_at->format('Y'),
                        'level' => $this->convertLevelFormatBack($video->grade_level),
                        'level_display' => $video->grade_level,
                        'video_source' => $video->video_source,
                        'vimeo_id' => $video->vimeo_id,
                        'external_video_id' => $video->external_video_id,
                        'mux_playback_id' => $video->mux_playback_id,
                        'is_agent_generated' => (bool) $video->is_agent_generated,
                        'has_quiz' => $video->quiz ? true : false,
                        'quiz_id' => $video->quiz ? $video->quiz->id : null,
                        'encoded_quiz_id' => $video->quiz ? UrlObfuscator::encode($video->quiz->id) : null,
                    ];
                }
            }

            if (!$lesson) {
                return ['status' => 'not_found'];
            }

            $video = isset($lesson['id']) ? Video::with(['documents', 'quiz'])->find($lesson['id']) : null;
            $videoDuration = $video ? $video->getDuration() : null;
            $lesson['total_duration'] = $videoDuration ?: 300;
            $lesson['duration_seconds'] = $videoDuration ?: 300;
            $lesson['level_group'] = $this->getLevelGroup($lesson['level'] ?? 'primary-lower');

            if (!$this->hasLessonAccess($user, $lesson)) {
                return ['status' => 'restricted'];
            }

            if ($video) {
                $video->increment('views');
            }

            $relatedLessons = array_values(array_filter($allLessons, function ($l) use ($lessonId) {
                return $l['id'] != $lessonId;
            }));
            $relatedLessons = array_slice($relatedLessons, 0, 8);
            $relatedLessons = $this->subscriptionPreviewService->processRelatedLessons($relatedLessons, $user);

            Log::channel('security')->info('lesson_viewed', [
                'user_id' => Auth::id(),
                'lesson_id' => $lessonId,
                'selected_level_group' => $selectedLevelGroup,
                'lesson_level' => $lesson['level'] ?? null,
                'subscription_plan' => $user?->currentSubscription?->pricingPlan?->name ?? ($user ? 'Free' : 'Guest'),
                'ip' => request()->ip(),
                'timestamp' => Carbon::now()->toISOString()
            ]);

            $note = Auth::id() ? UserNote::forUserAndVideo(Auth::id(), $lesson['id'])->first() : null;

            return [
                'status' => 'ok',
                'lesson' => $lesson,
                'video' => $video,
                'selectedLevelGroup' => $selectedLevelGroup,
                'relatedLessons' => $relatedLessons,
                'note' => $note,
            ];
        }

        // Non-university path
        Log::info('Lesson View Debug - Non-University Path', [
            'lesson_id' => $lessonId,
            'selected_level_group' => $selectedLevelGroup
        ]);

        $allLessons = $this->getLessonsForLevelGroup($selectedLevelGroup);
        $lesson = null;
        foreach ($allLessons as $l) {
            if ($l['id'] == $lessonId) {
                $lesson = $l;
                break;
            }
        }

        if (!$lesson) {
            $video = Video::find($lessonId);

            if ($video) {
                $levelSlug = $this->convertLevelFormatBack($video->grade_level);
                $selectedLevelGroup = $this->getLevelGroup($levelSlug);

                if ($video->is_agent_generated) {
                    $subjectName = $video->subject ? $video->subject->name : 'AI Tutor';
                    $lesson = [
                        'id' => $video->id,
                        'video_id' => $video->id,
                        'title' => $video->title,
                        'description' => $video->description,
                        'duration' => $this->formatDuration($video->getDuration()),
                        'video_url' => $video->getVideoUrl(),
                        'thumbnail' => $video->getThumbnailUrl(),
                        'instructor' => $video->uploader ? $video->uploader->name : 'Unknown',
                        'subject' => $subjectName,
                        'subject_id' => $video->subject_id,
                        'subject_slug' => Str::slug($subjectName),
                        'year' => $video->created_at->format('Y'),
                        'level' => $levelSlug,
                        'level_display' => $this->getLevelDisplayName($levelSlug),
                        'grade_level' => $video->grade_level,
                        'video_source' => $video->video_source,
                        'vimeo_id' => $video->vimeo_id,
                        'external_video_id' => $video->external_video_id,
                        'mux_playback_id' => $video->mux_playback_id,
                        'is_agent_generated' => true,
                        'has_quiz' => $video->quiz ? true : false,
                        'quiz_id' => $video->quiz ? $video->quiz->id : null,
                        'encoded_quiz_id' => $video->quiz ? UrlObfuscator::encode($video->quiz->id) : null,
                    ];
                } else {
                    $levelLessons = $this->getLessonsForLevel($levelSlug);
                    foreach ($levelLessons as $l) {
                        if ($l['id'] == $lessonId) {
                            $lesson = $l;
                            break;
                        }
                    }
                }
            }
        }

        if (!$lesson) {
            Log::error('Lesson View Debug - Lesson Not Found in Level Group', [
                'lesson_id' => $lessonId,
                'level_group' => $selectedLevelGroup,
                'total_lessons_searched' => count($allLessons)
            ]);
            return ['status' => 'not_found'];
        }

        $video = isset($lesson['id']) ? Video::with(['documents', 'quiz'])->find($lesson['id']) : null;
        $videoDuration = $video ? $video->getDuration() : null;
        $lesson['total_duration'] = $videoDuration ?: 300;
        $lesson['duration_seconds'] = $videoDuration ?: 300;
        $lesson['level_group'] = $this->getLevelGroup($lesson['level'] ?? 'primary-lower');

        if (!$this->hasLessonAccess($user, $lesson)) {
            return ['status' => 'restricted'];
        }

        if ($video) {
            $video->increment('views');
        }

        $relatedLessons = $this->relatedLessonsService->getRelatedLessons(
            $lesson,
            $user,
            [
                'limit' => 12,
                'sort_by' => 'related_score'
            ]
        );
        $relatedLessons = $this->subscriptionPreviewService->processRelatedLessons($relatedLessons, $user);

        $note = Auth::id() ? UserNote::forUserAndVideo(Auth::id(), $lesson['id'])->first() : null;

        Log::channel('security')->info('lesson_viewed', [
            'user_id' => Auth::id(),
            'lesson_id' => $lessonId,
            'selected_level_group' => $selectedLevelGroup,
            'lesson_level' => $lesson['level'] ?? null,
            'subscription_plan' => $user?->currentSubscription?->pricingPlan?->name ?? ($user ? 'Free' : 'Guest'),
            'ip' => request()->ip(),
            'timestamp' => Carbon::now()->toISOString()
        ]);

        return [
            'status' => 'ok',
            'lesson' => $lesson,
            'video' => $video,
            'selectedLevelGroup' => $selectedLevelGroup,
            'relatedLessons' => $relatedLessons,
            'note' => $note,
        ];
    }

    /**
     * Check if user has access to a specific lesson
     */
    private function hasLessonAccess($user, $lesson)
    {
        // If a specific level (group) string like 'primary-lower' is passed directly
        if (isset($lesson['level']) && !isset($lesson['grade_level'])) {
            // Check if it's a known level group slug first (e.g. from the level selection)
            $validLevelGroups = ['primary-lower', 'primary-upper', 'jhs', 'shs', 'university'];
            if (in_array($lesson['level'], $validLevelGroups)) {
                return SubscriptionAccessService::canAccessLevelGroup($user, $lesson['level']);
            }
        }

        $gradeLevel = $lesson['grade_level'] ?? null;

        if (!$gradeLevel && isset($lesson['level'])) {
            $gradeLevel = $this->convertLevelFormat($lesson['level']);
        }

        // If we still don't have a grade level but we have an ID, check the video's grade_level directly first
        if (!$gradeLevel && isset($lesson['id'])) {
            $decodedId = UrlObfuscator::decode($lesson['id']) ?? $lesson['id'];
            $video = Video::find($decodedId);
            if ($video && !empty($video->grade_level)) {
                $gradeLevel = $video->grade_level;
            }
        }

        // Use the centralized subscription access service
        // This handles superuser bypass internally
        return SubscriptionAccessService::canAccessGradeLevel(
            $user,
            $gradeLevel ?? 'Primary 1'
        );
    }

    /**
     * Save lesson notes
     */
    public function saveNotes(Request $request, $lessonId)
    {
        $request->validate([
            'notes' => 'required|string|max:5000'
        ]);

        // Here you would save to database
        // For now, we'll just log it
        Log::info('lesson_notes_saved', [
            'user_id' => Auth::id(),
            'lesson_id' => $lessonId,
            'notes_length' => strlen($request->notes),
            'subscription_plan' => Auth::user()->currentSubscription?->pricingPlan?->name ?? 'Free',
            'timestamp' => Carbon::now()->toISOString()
        ]);

        return response()->json(['success' => true, 'message' => 'Notes saved successfully']);
    }

    /**
     * Post lesson comment
     */
    public function postComment(Request $request, $lessonId)
    {
        $request->validate([
            'comment' => 'required|string|max:1000',
            'parent_id' => 'nullable|exists:comments,id'
        ]);

        // Find the video associated with this lesson
        $video = $this->findVideoByLessonId($lessonId);
        if (!$video) {
            return response()->json(['success' => false, 'message' => 'Video not found'], 404);
        }

        // Check if user has access to comment
        if (!$this->hasLessonAccess(Auth::user(), ['id' => $lessonId])) {
            return response()->json(['success' => false, 'message' => 'Access denied'], 403);
        }

        try {
            $comment = Comment::create([
                'content' => $request->comment,
                'user_id' => Auth::id(),
                'video_id' => $video->id,
                'parent_id' => $request->parent_id,
                'is_approved' => true, // Auto-approve for now
            ]);

            // Load the user relationship for the response
            $comment->load('user');

            // Fire the event for real-time broadcasting
            broadcast(new CommentCreated($comment))->toOthers();

            Log::info('lesson_comment_posted', [
                'user_id' => Auth::id(),
                'lesson_id' => $lessonId,
                'video_id' => $video->id,
                'comment_id' => $comment->id,
                'parent_id' => $request->parent_id,
                'comment_length' => strlen($request->comment),
                'subscription_plan' => Auth::user()->currentSubscription?->pricingPlan?->name ?? 'Free',
                'timestamp' => Carbon::now()->toISOString()
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Comment posted successfully',
                'comment' => [
                    'id' => $comment->id,
                    'content' => $comment->content,
                    'user' => [
                        'name' => $comment->user->name,
                        'avatar' => $comment->user->avatar,
                    ],
                    'time_ago' => $comment->time_ago,
                    'likes_count' => $comment->likes_count,
                    'dislikes_count' => $comment->dislikes_count,
                ]
            ]);
        } catch (\Exception $e) {
            Log::error('comment_post_error', [
                'user_id' => Auth::id(),
                'lesson_id' => $lessonId,
                'error' => $e->getMessage()
            ]);

            return response()->json(['success' => false, 'message' => 'Failed to post comment'], 500);
        }
    }

    /**
     * Get comments for a lesson
     */
    public function getComments($lessonId)
    {
        // Find the video associated with this lesson
        $video = $this->findVideoByLessonId($lessonId);
        if (!$video) {
            return response()->json(['success' => false, 'message' => 'Video not found'], 404);
        }

        try {
            $payload = $this->formatCommentsPayload($video, Auth::id());

            return response()->json([
                'success' => true,
                'comments' => $payload['comments'],
                'total_count' => $payload['total_count'],
            ]);
        } catch (\Exception $e) {
            Log::error('get_comments_error', [
                'lesson_id' => $lessonId,
                'error' => $e->getMessage()
            ]);

            return response()->json(['success' => false, 'message' => 'Failed to load comments'], 500);
        }
    }

    /**
     * Format approved comments and nested replies for JSON responses.
     */
    private function formatCommentsPayload(Video $video, ?int $userId): array
    {
        $comments = Comment::forVideo($video->id)->approved()->get();

        $formattedComments = $comments->map(function ($comment) use ($userId) {
            $commentUser = $comment->user;

            return [
                'id' => $comment->id,
                'content' => $comment->content,
                'is_edited' => (bool) $comment->is_edited,
                'user' => [
                    'id' => $commentUser?->id,
                    'name' => $commentUser?->name ?? 'Deleted User',
                    'avatar' => $commentUser?->avatar_url ?? '',
                    'avatar_url' => $commentUser?->avatar_url ?? '',
                    'initials' => $commentUser?->initials ?? 'U',
                ],
                'time_ago' => $comment->time_ago,
                'likes_count' => $comment->likes_count,
                'dislikes_count' => $comment->dislikes_count,
                'user_action' => $this->getUserActionOnComment($comment->id, $userId),
                'replies' => $comment->replies->map(function ($reply) use ($userId) {
                    $replyUser = $reply->user;

                    return [
                        'id' => $reply->id,
                        'content' => $reply->content,
                        'is_edited' => (bool) $reply->is_edited,
                        'user' => [
                            'id' => $replyUser?->id,
                            'name' => $replyUser?->name ?? 'Deleted User',
                            'avatar' => $replyUser?->avatar_url ?? '',
                            'avatar_url' => $replyUser?->avatar_url ?? '',
                            'initials' => $replyUser?->initials ?? 'U',
                        ],
                        'time_ago' => $reply->time_ago,
                        'likes_count' => $reply->likes_count,
                        'dislikes_count' => $reply->dislikes_count,
                        'user_action' => $this->getUserActionOnComment($reply->id, $userId),
                    ];
                })->values(),
            ];
        })->values();

        return [
            'comments' => $formattedComments,
            'total_count' => $comments->count() + $comments->sum(function ($comment) {
                return $comment->replies->count();
            }),
        ];
    }

    /**
     * Update (edit) a comment
     */
    public function updateComment(Request $request, $commentId)
    {
        $newContent = trim($request->input('content', $request->input('comment', '')));

        if (empty($newContent)) {
            return response()->json(['success' => false, 'message' => 'Comment content cannot be empty'], 422);
        }

        if (mb_strlen($newContent) > 1000) {
            return response()->json(['success' => false, 'message' => 'Comment content cannot exceed 1000 characters'], 422);
        }

        try {
            $comment = Comment::findOrFail($commentId);

            // Only the comment author or admin can edit
            $isAuthor = (int) $comment->user_id === (int) Auth::id();
            $user = Auth::user();
            $isAdmin = $user && ($user->is_superuser || (method_exists($user, 'hasRole') && $user->hasRole('super-admin')));

            if (!$isAuthor && !$isAdmin) {
                return response()->json(['success' => false, 'message' => 'You can only edit your own comments'], 403);
            }

            $oldContent = $comment->content;

            // Don't save if nothing changed
            if ($oldContent === $newContent) {
                return response()->json([
                    'success' => true,
                    'message' => 'No changes made',
                    'comment' => [
                        'id' => $comment->id,
                        'content' => $comment->content,
                        'is_edited' => (bool) $comment->is_edited,
                    ]
                ]);
            }

            // Record edit history if table exists
            try {
                CommentEdit::create([
                    'comment_id' => $comment->id,
                    'user_id' => Auth::id(),
                    'old_content' => $oldContent,
                    'new_content' => $newContent,
                ]);
            } catch (\Exception $historyEx) {
                Log::warning('Failed to record comment edit history: ' . $historyEx->getMessage());
            }

            // Update and explicitly save the comment
            $comment->content = $newContent;
            $comment->is_edited = true;
            $comment->edited_at = now();
            $comment->save();

            Log::info('comment_edited', [
                'user_id' => Auth::id(),
                'comment_id' => $comment->id,
                'old_length' => strlen($oldContent),
                'new_length' => strlen($newContent),
                'timestamp' => Carbon::now()->toISOString()
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Comment updated successfully',
                'comment' => [
                    'id' => $comment->id,
                    'content' => $comment->content,
                    'is_edited' => true,
                ]
            ]);
        } catch (\Exception $e) {
            Log::error('comment_edit_error', [
                'user_id' => Auth::id(),
                'comment_id' => $commentId,
                'error' => $e->getMessage()
            ]);

            return response()->json(['success' => false, 'message' => 'Failed to update comment: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Like or dislike a comment
     */
    public function likeComment(Request $request, $commentId)
    {
        $request->validate([
            'action' => 'required|in:like,dislike'
        ]);

        try {
            $userId = Auth::id();
            $comment = Comment::findOrFail($commentId);

            // Check if user already has an interaction with this comment
            $existingInteraction = CommentUserLike::where('user_id', $userId)
                ->where('comment_id', $commentId)
                ->first();

            if ($existingInteraction) {
                // User has already interacted with this comment
                if ($existingInteraction->type === $request->action) {
                    // User is clicking the same action again - remove the interaction
                    $existingInteraction->delete();

                    // Decrement the appropriate count
                    if ($request->action === 'like') {
                        $comment->decrement('likes_count');
                    } else {
                        $comment->decrement('dislikes_count');
                    }
                } else {
                    // User is switching from like to dislike or vice versa
                    $existingInteraction->update(['type' => $request->action]);

                    // Update counts accordingly
                    if ($request->action === 'like') {
                        $comment->increment('likes_count');
                        $comment->decrement('dislikes_count');
                    } else {
                        $comment->increment('dislikes_count');
                        $comment->decrement('likes_count');
                    }
                }
            } else {
                // User hasn't interacted with this comment yet
                CommentUserLike::create([
                    'user_id' => $userId,
                    'comment_id' => $commentId,
                    'type' => $request->action
                ]);

                // Increment the appropriate count
                if ($request->action === 'like') {
                    $comment->increment('likes_count');
                } else {
                    $comment->increment('dislikes_count');
                }
            }

            return response()->json([
                'success' => true,
                'likes_count' => $comment->likes_count,
                'dislikes_count' => $comment->dislikes_count,
                'user_action' => $this->getUserActionOnComment($commentId, $userId)
            ]);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Failed to update comment'], 500);
        }
    }

    /**
     * Get the current user's action on a comment (like, dislike, or null)
     */
    private function getUserActionOnComment($commentId, $userId)
    {
        if (!$userId) {
            return null;
        }

        $interaction = CommentUserLike::where('user_id', $userId)
            ->where('comment_id', $commentId)
            ->first();

        return $interaction ? $interaction->type : null;
    }

    /**
     * Find video by lesson ID
     */
    private function findVideoByLessonId($lessonId)
    {
        $decodedId = UrlObfuscator::decode($lessonId) ?? $lessonId;

        if (is_numeric($decodedId)) {
            $directVideo = Video::approved()->find((int) $decodedId);
            if ($directVideo) {
                return $directVideo;
            }
        }

        // Fallback for non-numeric/university course-mapped lesson identifiers
        $selectedLevelGroup = Auth::user()?->current_level_group ?? session('selected_level_group');
        if ($selectedLevelGroup === 'university') {
            $allCourses = [];
            foreach (['computer-science', 'business-administration'] as $programKey) {
                $courses = $this->getCoursesForProgram($programKey);
                $allCourses = array_merge($allCourses, $courses);
            }

            foreach ($allCourses as $course) {
                $courseLessons = $this->getLessonsForCourse($course['id']);
                foreach ($courseLessons as $lesson) {
                    if ($lesson['id'] == $decodedId) {
                        return Video::find($lesson['video_id']);
                    }
                }
            }
        }

        return null;
    }

    /**
     * Get video title by video ID
     */
    private function getVideoTitle($videoId)
    {
        $video = Video::find($videoId);
        return $video ? $video->title : 'Notes';
    }

    /**
     * Show saved lessons page
     */
    public function savedLessons()
    {
        $savedLessons = SavedLesson::where('user_id', Auth::id())
            ->orderBy('saved_at', 'desc')
            ->get();

        // Because lesson_id in saved_lessons is an encoded string, the standard Eloquent 
        // relationship won't work automatically if it expects an integer ID.
        // We'll manually decode and fetch the videos.
        $decodedIds = $savedLessons->map(function ($sl) {
            return UrlObfuscator::decode($sl->lesson_id);
        })->filter()->unique()->toArray();

        $videos = Video::with('categories')->whereIn('id', $decodedIds)->get()->keyBy('id');

        // Populate the relation manually
        foreach ($savedLessons as $savedLesson) {
            $decodedId = UrlObfuscator::decode($savedLesson->lesson_id);
            if ($decodedId && isset($videos[$decodedId])) {
                $savedLesson->setRelation('video', $videos[$decodedId]);
            }
        }

        return view('dashboard.saved-lessons', compact('savedLessons'));
    }

    /**
     * Save a lesson
     */
    public function saveLesson(Request $request, $lessonId)
    {
        $user = Auth::user();

        // Check if user has access to this lesson before saving
        // This prevents users from saving premium content they aren't subscribed to
        if (!$this->hasLessonAccess($user, ['id' => $lessonId, 'level' => $request->selected_level])) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to save: please upgrade your current plan to save this lesson.',
                'saved' => false
            ], 403);
        }

        $request->validate([
            'lesson_title' => 'required|string|max:255',
            'lesson_subject' => 'required|string|max:100',
            'lesson_instructor' => 'required|string|max:100',
            'lesson_year' => 'required|string|max:4',
            'lesson_duration' => 'required|string|max:20',
            'lesson_thumbnail' => 'required|string|max:500',
            'lesson_video_url' => 'required|string|max:1000',
            'selected_level' => 'required|string|max:50',
        ]);

        try {
            // Log the incoming data for debugging
            Log::info('lesson_save_attempt', [
                'user_id' => Auth::id(),
                'lesson_id' => $lessonId,
                'data_lengths' => [
                    'title' => strlen($request->lesson_title ?? ''),
                    'subject' => strlen($request->lesson_subject ?? ''),
                    'instructor' => strlen($request->lesson_instructor ?? ''),
                    'year' => strlen($request->lesson_year ?? ''),
                    'duration' => strlen($request->lesson_duration ?? ''),
                    'thumbnail' => strlen($request->lesson_thumbnail ?? ''),
                    'video_url' => strlen($request->lesson_video_url ?? ''),
                    'selected_level' => strlen($request->selected_level ?? ''),
                ],
                'data_preview' => [
                    'title' => substr($request->lesson_title ?? '', 0, 50),
                    'video_url' => substr($request->lesson_video_url ?? '', 0, 100),
                ]
            ]);

            SavedLesson::create([
                'user_id' => Auth::id(),
                'lesson_id' => $lessonId,
                'lesson_title' => $request->lesson_title,
                'lesson_subject' => $request->lesson_subject,
                'lesson_instructor' => $request->lesson_instructor,
                'lesson_year' => $request->lesson_year,
                'lesson_duration' => $request->lesson_duration,
                'lesson_thumbnail' => $request->lesson_thumbnail,
                'lesson_video_url' => $request->lesson_video_url,
                'selected_level' => $request->selected_level,
                'saved_at' => now(),
            ]);

            Log::info('lesson_saved_success', [
                'user_id' => Auth::id(),
                'lesson_id' => $lessonId,
                'subscription_plan' => Auth::user()->currentSubscription?->pricingPlan?->name ?? 'Free',
                'timestamp' => now()->toISOString()
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Lesson saved successfully!',
                'saved' => true
            ]);
        } catch (ValidationException $e) {
            Log::warning('lesson_save_validation_error', [
                'user_id' => Auth::id(),
                'lesson_id' => $lessonId,
                'errors' => $e->errors(),
                'data' => $request->all()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Invalid data provided. Please refresh the page and try again.',
                'saved' => false
            ], 422);
        } catch (\Exception $e) {
            if ($e->getCode() === '23000') { // Duplicate entry
                Log::info('lesson_save_duplicate', [
                    'user_id' => Auth::id(),
                    'lesson_id' => $lessonId,
                    'error' => $e->getMessage()
                ]);

                return response()->json([
                    'success' => false,
                    'message' => 'Lesson is already saved!',
                    'saved' => true
                ]);
            }

            Log::error('lesson_save_error', [
                'user_id' => Auth::id(),
                'lesson_id' => $lessonId,
                'error' => $e->getMessage(),
                'error_code' => $e->getCode(),
                'trace' => $e->getTraceAsString(),
                'data' => $request->all()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to save lesson. Please try again.',
                'saved' => false
            ], 500);
        }
    }

    /**
     * Unsave a lesson
     */
    public function unsaveLesson($lessonId)
    {
        try {
            $deleted = SavedLesson::where('user_id', Auth::id())
                ->where('lesson_id', $lessonId)
                ->delete();

            if ($deleted) {
                Log::info('lesson_unsaved', [
                    'user_id' => Auth::id(),
                    'lesson_id' => $lessonId,
                    'subscription_plan' => Auth::user()->currentSubscription?->pricingPlan?->name ?? 'Free',
                    'timestamp' => now()->toISOString()
                ]);

                return response()->json([
                    'success' => true,
                    'message' => 'Lesson removed from saved lessons!',
                    'saved' => false
                ]);
            } else {
                return response()->json([
                    'success' => false,
                    'message' => 'Lesson was not found in saved lessons.',
                    'saved' => false
                ]);
            }
        } catch (\Exception $e) {
            Log::error('lesson_unsave_error', [
                'user_id' => Auth::id(),
                'lesson_id' => $lessonId,
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to remove lesson. Please try again.',
                'saved' => true
            ], 500);
        }
    }

    /**
     * Check if lesson is saved
     */
    public function checkLessonSaved($lessonId)
    {
        $isSaved = SavedLesson::isSaved(Auth::id(), $lessonId);

        return response()->json([
            'saved' => $isSaved
        ]);
    }

    /**
     * Show University Years Selection (Uni-1, Uni-2, etc.)
     */
    public function universityYears()
    {
        $selectedLevelGroup = Auth::user()?->current_level_group ?? session('selected_level_group');
        if ($selectedLevelGroup !== 'university') {
            return redirect()->route('dashboard.level-selection');
        }

        $user = Auth::user();
        $universityYears = $this->getUniversityYears();

        Log::channel('security')->info('university_years_accessed', [
            'user_id' => Auth::id(),
            'subscription_plan' => $user?->currentSubscription?->pricingPlan?->name ?? ($user ? 'Free' : 'Guest'),
            'ip' => request()->ip(),
            'timestamp' => Carbon::now()->toISOString()
        ]);

        return view('dashboard.university.years', compact('universityYears'));
    }

    /**
     * Handle University Year Selection
     */
    public function selectUniversityYear($yearId)
    {
        $selectedLevelGroup = Auth::user()?->current_level_group ?? session('selected_level_group');
        if ($selectedLevelGroup !== 'university') {
            return redirect()->route('dashboard.level-selection');
        }

        $validYears = ['uni-1', 'uni-2', 'uni-3', 'uni-4'];

        if (!in_array($yearId, $validYears)) {
            return redirect()->route('dashboard.university.years')
                ->withErrors(['year' => 'Invalid university year selected.']);
        }

        session(['selected_university_year' => $yearId]);

        return redirect()->route('dashboard.university.programs', $yearId)
            ->with('success', 'University year selected successfully!');
    }

    /**
     * Show University Programs for Selected Year
     */
    public function universityPrograms($yearId)
    {
        if (session('selected_level_group') !== 'university' || session('selected_university_year') !== $yearId) {
            return redirect()->route('dashboard.university.years');
        }

        $user = Auth::user();
        $programs = $this->getUniversityPrograms($yearId);
        $yearInfo = $this->getUniversityYearInfo($yearId);

        Log::channel('security')->info('university_programs_accessed', [
            'user_id' => Auth::id(),
            'university_year' => $yearId,
            'subscription_plan' => $user?->currentSubscription?->pricingPlan?->name ?? ($user ? 'Free' : 'Guest'),
            'ip' => request()->ip(),
            'timestamp' => Carbon::now()->toISOString()
        ]);

        return view('dashboard.university.programs', compact('programs', 'yearInfo', 'yearId'));
    }

    /**
     * Show Program Courses (DigiLearn Style)
     */
    public function programCourses($yearId, $programId)
    {
        if (session('selected_level_group') !== 'university' || session('selected_university_year') !== $yearId) {
            return redirect()->route('dashboard.university.years');
        }

        $user = Auth::user();
        $program = $this->getProgramById($programId);

        if (!$program) {
            return redirect()->route('dashboard.university.programs', $yearId)
                ->withErrors(['program' => 'Program not found.']);
        }

        $courses = $this->getCoursesForProgram($programId);
        session(['selected_program' => $programId]);

        Log::channel('security')->info('program_courses_accessed', [
            'user_id' => Auth::id(),
            'university_year' => $yearId,
            'program_id' => $programId,
            'subscription_plan' => $user?->currentSubscription?->pricingPlan?->name ?? ($user ? 'Free' : 'Guest'),
            'ip' => request()->ip(),
            'timestamp' => Carbon::now()->toISOString()
        ]);

        return view('dashboard.university.courses-digilearn', compact('program', 'courses', 'yearId', 'programId'));
    }

    /**
     * Show Course Lessons (Individual Lesson View)
     */
    public function courseLessons($yearId, $programId, $courseId)
    {
        if (session('selected_level_group') !== 'university' || session('selected_university_year') !== $yearId) {
            return redirect()->route('dashboard.university.years');
        }

        $user = Auth::user();
        $course = $this->getCourseById($courseId);

        if (!$course) {
            return redirect()->route('dashboard.university.program.courses', [$yearId, $programId])
                ->withErrors(['course' => 'Course not found.']);
        }

        $lessons = $this->getLessonsForCourse($courseId);
        session(['selected_course' => $courseId]);

        Log::channel('security')->info('course_lessons_accessed', [
            'user_id' => Auth::id(),
            'university_year' => $yearId,
            'program_id' => $programId,
            'course_id' => $courseId,
            'subscription_plan' => $user?->currentSubscription?->pricingPlan?->name ?? ($user ? 'Free' : 'Guest'),
            'ip' => request()->ip(),
            'timestamp' => Carbon::now()->toISOString()
        ]);

        return view('dashboard.university.lessons', compact('course', 'lessons', 'yearId', 'programId', 'courseId'));
    }

    /**
     * Show Course Lessons by Course ID only (direct from DigiLearn university view)
     */
    public function courseLessonsById($courseId)
    {
        // Ensure user selected university level group
        $selectedLevelGroup = Auth::user()?->current_level_group ?? session('selected_level_group');
        if ($selectedLevelGroup !== 'university') {
            return redirect()->route('dashboard.level-selection');
        }

        $user = Auth::user();

        // Find the course by ID across all years/programs
        $course = $this->getCourseById($courseId);
        if (!$course) {
            return redirect()->route('dashboard.digilearn')
                ->withErrors(['course' => 'Course not found.']);
        }

        // Get lessons for the course
        $lessons = $this->getLessonsForCourse($courseId);

        Log::channel('security')->info('course_lessons_accessed_by_id', [
            'user_id' => Auth::id(),
            'course_id' => $courseId,
            'subscription_plan' => $user?->currentSubscription?->pricingPlan?->name ?? ($user ? 'Free' : 'Guest'),
            'ip' => request()->ip(),
            'timestamp' => Carbon::now()->toISOString()
        ]);

        // Note: university/lessons view only relies on $course and $lessons
        return view('dashboard.university.lessons', compact('course', 'lessons'));
    }

    /**
     * Get University Years
     */
    private function getUniversityYears()
    {
        $group = LevelGroup::where('slug', 'university')->first();
        if (!$group)
            return [];

        return $group->levels->map(function ($level, $index) {
            return [
                'id' => $level->slug,
                'name' => $level->title, // Keep for legacy
                'title' => $level->title,
                'description' => $level->description,
                'programs_count' => 0, // Logic for this can be added later
                'thumbnail' => "images/university/year" . ($index + 1) . ".jpg",
                'level' => 'Undergraduate',
                'year_number' => $index + 1
            ];
        })->toArray();
    }

    /**
     * Get University Year Info
     */
    private function getUniversityYearInfo($yearId)
    {
        $years = $this->getUniversityYears();
        return collect($years)->firstWhere('id', $yearId);
    }

    /**
     * Get University Programs for specific year
     */
    private function getUniversityPrograms($yearId)
    {
        $allPrograms = [
            'uni-1' => [
                [
                    'id' => 'computer-science-1',
                    'name' => 'Computer Science Fundamentals',
                    'description' => 'Introduction to programming, algorithms, and computer systems',
                    'duration' => '1 Year',
                    'courses_count' => 8,
                    'thumbnail' => 'images/programs/cs-year1.jpg',
                    'level' => 'Year 1',
                    'department' => 'Engineering & Technology'
                ],
                [
                    'id' => 'business-admin-1',
                    'name' => 'Business Fundamentals',
                    'description' => 'Basic business principles, accounting, and management',
                    'duration' => '1 Year',
                    'courses_count' => 6,
                    'thumbnail' => 'images/programs/business-year1.jpg',
                    'level' => 'Year 1',
                    'department' => 'Business & Economics'
                ],
                [
                    'id' => 'medicine-1',
                    'name' => 'Pre-Medical Sciences',
                    'description' => 'Biology, chemistry, and basic medical terminology',
                    'duration' => '1 Year',
                    'courses_count' => 10,
                    'thumbnail' => 'images/programs/medicine-year1.jpg',
                    'level' => 'Year 1',
                    'department' => 'Health Sciences'
                ]
            ],
            'uni-2' => [
                [
                    'id' => 'computer-science-2',
                    'name' => 'Advanced Programming',
                    'description' => 'Data structures, object-oriented programming, and databases',
                    'duration' => '1 Year',
                    'courses_count' => 10,
                    'thumbnail' => 'images/programs/cs-year2.jpg',
                    'level' => 'Year 2',
                    'department' => 'Engineering & Technology'
                ],
                [
                    'id' => 'business-admin-2',
                    'name' => 'Business Analytics',
                    'description' => 'Statistics, market research, and business intelligence',
                    'duration' => '1 Year',
                    'courses_count' => 8,
                    'thumbnail' => 'images/programs/business-year2.jpg',
                    'level' => 'Year 2',
                    'department' => 'Business & Economics'
                ]
            ],
            'uni-3' => [
                [
                    'id' => 'computer-science-3',
                    'name' => 'Software Engineering',
                    'description' => 'Software design, testing, and project management',
                    'duration' => '1 Year',
                    'courses_count' => 12,
                    'thumbnail' => 'images/programs/cs-year3.jpg',
                    'level' => 'Year 3',
                    'department' => 'Engineering & Technology'
                ]
            ],
            'uni-4' => [
                [
                    'id' => 'computer-science-4',
                    'name' => 'Advanced Computer Science',
                    'description' => 'Capstone projects, internships, and specialization',
                    'duration' => '1 Year',
                    'courses_count' => 6,
                    'thumbnail' => 'images/programs/cs-year4.jpg',
                    'level' => 'Year 4',
                    'department' => 'Engineering & Technology'
                ]
            ]
        ];

        return $allPrograms[$yearId] ?? [];
    }

    /**
     * Get Program by ID
     */
    private function getProgramById($programId)
    {
        $allPrograms = [];
        $years = $this->getUniversityYears();

        foreach ($years as $year) {
            $programs = $this->getUniversityPrograms($year['id']);
            $allPrograms = array_merge($allPrograms, $programs);
        }

        return collect($allPrograms)->firstWhere('id', $programId);
    }

    /**
     * Get Courses for Program
     */
    private function getCoursesForProgram($programId)
    {
        try {
            // Map program IDs to subject filters
            $subjectMapping = [
                'computer-science' => 'Computer Science',
                'computer-science-1' => 'Computer Science',
                'computer-science-2' => 'Computer Science',
                'computer-science-3' => 'Computer Science',
                'computer-science-4' => 'Computer Science',
                'business-admin' => 'Business Administration',
                'business-admin-1' => 'Business Administration',
                'business-admin-2' => 'Business Administration',
                'medicine-1' => 'Medicine',
            ];

            $subject = $subjectMapping[$programId] ?? null;

            if (!$subject) {
                Log::warning('getCoursesForProgram: Unknown program ID', [
                    'program_id' => $programId,
                    'timestamp' => now()->toISOString()
                ]);
                return [];
            }

            // Query courses by subject and published status
            $courses = Course::published()
                ->where('subject', $subject)
                ->with(['creator', 'videos', 'documents', 'quizzes'])
                ->orderBy('created_at', 'desc')
                ->get();

            $formattedCourses = [];
            foreach ($courses as $course) {
                $stats = $course->getStats();

                $formattedCourses[] = [
                    'id' => $course->id,
                    'name' => $course->title,
                    'code' => $course->subject . ' ' . $course->id,
                    'description' => $course->description,
                    'credit_hours' => $stats['total_content'],
                    'semester' => 1, // Default to semester 1
                    'year' => 1, // Default to year 1
                    'lessons_count' => $stats['videos_count'],
                    'thumbnail' => $course->getThumbnailUrl(),
                    'instructor' => $course->creator ? $course->creator->name : 'Unknown',
                    'videos_count' => $stats['videos_count'],
                    'documents_count' => $stats['documents_count'],
                    'quizzes_count' => $stats['quizzes_count'],
                    'total_content' => $stats['total_content'],
                ];
            }

            Log::info('getCoursesForProgram query results', [
                'program_id' => $programId,
                'subject' => $subject,
                'courses_found' => $courses->count(),
                'courses_returned' => count($formattedCourses),
                'timestamp' => now()->toISOString()
            ]);

            return $formattedCourses;
        } catch (\Exception $e) {
            Log::error('getCoursesForProgram error', [
                'program_id' => $programId,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            // Return empty array as fallback
            return [];
        }
    }

    /**
     * Get Course by ID
     */
    private function getCourseById($courseId)
    {
        // Aggregate across known program keys (aligns with getCoursesForProgram keys)
        $allCourses = [];
        foreach (['computer-science', 'business-administration'] as $programKey) {
            $courses = $this->getCoursesForProgram($programKey);
            $allCourses = array_merge($allCourses, $courses);
        }

        return collect($allCourses)->firstWhere('id', $courseId);
    }

    /**
     * Get Lessons for Course
     */
    private function getLessonsForCourse($courseId)
    {
        try {
            // Find the course first
            $course = Course::find($courseId);
            if (!$course) {
                Log::warning('getLessonsForCourse: Course not found', [
                    'course_id' => $courseId,
                    'timestamp' => now()->toISOString()
                ]);
                return [];
            }

            // Get videos for this course with their relationships
            $videos = $course->videos()
                ->with(['documents', 'quiz', 'uploader'])
                ->orderBy('course_videos.order')
                ->get();

            $lessons = [];
            foreach ($videos as $index => $video) {
                $lesson = [
                    'id' => $video->id,
                    'video_id' => $video->id,
                    'title' => $video->title,
                    'description' => $video->description,
                    'duration' => $this->formatDuration($video->getDuration()),
                    'video_url' => $video->getVideoUrl(),
                    'thumbnail' => $video->getThumbnailUrl(),
                    'instructor' => $video->uploader ? $video->uploader->name : 'Unknown',
                    'week' => ceil(($index + 1) / 3), // Assuming 3 lessons per week
                    'order' => $index + 1,
                    'video_source' => $video->video_source,
                    'vimeo_id' => $video->vimeo_id,
                    'external_video_id' => $video->external_video_id,
                    'mux_playback_id' => $video->mux_playback_id,
                    'documents_count' => $video->documents->count(),
                    'documents' => $video->documents->map(function ($doc) {
                        return [
                            'id' => $doc->id,
                            'title' => $doc->title,
                            'file_path' => $doc->file_path,
                            'description' => $doc->description,
                            'uploaded_by' => $doc->uploader ? $doc->uploader->name : 'Unknown',
                            'views' => $doc->views ?? 0,
                        ];
                    }),
                    'has_quiz' => $video->quiz ? true : false,
                    'quiz_id' => $video->quiz ? $video->quiz->id : null,
                    'encoded_quiz_id' => $video->quiz ? UrlObfuscator::encode($video->quiz->id) : null,
                ];

                $lessons[] = $lesson;
            }

            Log::info('getLessonsForCourse query results', [
                'course_id' => $courseId,
                'course_title' => $course->title,
                'videos_found' => $videos->count(),
                'lessons_returned' => count($lessons),
                'documents_loaded' => collect($lessons)->sum(function ($lesson) {
                    return count($lesson['documents'] ?? []);
                }),
                'timestamp' => now()->toISOString()
            ]);

            return $lessons;
        } catch (\Exception $e) {
            Log::error('getLessonsForCourse error', [
                'course_id' => $courseId,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            // Return empty array as fallback
            return [];
        }
    }

    /**
     * Update getAvailableLevels to use the new structure
     */
    private function getAvailableLevels()
    {
        return LevelGroup::active()
            ->orderBy('display_order')
            ->get()
            ->map(function ($group) {
                return [
                    'id' => $group->slug,
                    'title' => $group->title,
                    'description' => $group->description,
                    'has_illustration' => $group->has_illustration,
                    'levels' => $group->levels->map(function ($level) {
                        return [
                            'id' => $level->slug,
                            'title' => $level->title,
                        ];
                    })->toArray()
                ];
            })
            ->toArray();
    }

    public function showLevelGroup($groupId)
    {
        $levelGroups = $this->getLevelGroups();

        if (!isset($levelGroups[$groupId])) {
            return redirect()->route('dashboard.level-selection')
                ->withErrors(['group' => 'Invalid level group selected.']);
        }

        $group = $levelGroups[$groupId];

        // Log group selection access
        Log::channel('security')->info('level_group_accessed', [
            'user_id' => Auth::id(),
            'group_id' => $groupId,
            'subscription_plan' => Auth::user()->currentSubscription?->pricingPlan?->name ?? 'Free',
            'ip' => request()->ip(),
            'timestamp' => Carbon::now()->toISOString()
        ]);

        return view('dashboard.level-group-selection', compact('group', 'groupId'));
    }

    /**
     * Get lessons for a level group (combines all levels in the group)
     */
    private function getLessonsForLevelGroup($groupId, $categorySlug = null)
    {
        $levelGroups = $this->getLevelGroups();

        if (!isset($levelGroups[$groupId])) {
            return [];
        }

        $allLessons = [];
        $levels = $levelGroups[$groupId]['levels'] ?? $levelGroups[$groupId]['years'] ?? [];

        if (empty($levels)) {
            return [];
        }

        // Get lessons from all individual levels in the group
        foreach ($levels as $levelData) {
            $levelId = $levelData['id'];
            $levelLessons = $this->getLessonsForLevel($levelId, $categorySlug);

            // Add level information to each lesson
            foreach ($levelLessons as &$lesson) {
                $lesson['level'] = $levelId;
                $lesson['level_display'] = $this->getLevelDisplayName($levelId);
            }

            $allLessons = array_merge($allLessons, $levelLessons);
        }

        // Unique by ID to prevent duplicates from cross-level fetching logic,
        // then stably sort by recency and id so "All" shows a deterministic feed across all grades
        return collect($allLessons)
            ->unique('id')
            ->sort(function ($a, $b) {
                $timeA = isset($a['created_at']) ? strtotime((string)$a['created_at']) : 0;
                $timeB = isset($b['created_at']) ? strtotime((string)$b['created_at']) : 0;
                if ($timeA === $timeB) {
                    return ($b['id'] ?? 0) <=> ($a['id'] ?? 0);
                }
                return $timeB <=> $timeA;
            })
            ->values()
            ->all();
    }

    /**
     * Get display name for level
     */
    private function getLevelDisplayName($level)
    {
        $displayNames = [
            'primary-1' => 'Primary 1',
            'primary-2' => 'Primary 2',
            'primary-3' => 'Primary 3',
            'primary-4' => 'Primary 4',
            'primary-5' => 'Primary 5',
            'primary-6' => 'Primary 6',
            'jhs-1' => 'JHS 1',
            'jhs-2' => 'JHS 2',
            'jhs-3' => 'JHS 3',
            'shs-1' => 'SHS 1',
            'shs-2' => 'SHS 2',
            'shs-3' => 'SHS 3',
            'uni-1' => 'University Year 1',
            'uni-2' => 'University Year 2',
            'uni-3' => 'University Year 3',
            'uni-4' => 'University Year 4',
            'uni-5' => 'University Year 5',
            'uni-6' => 'University Year 6',
        ];

        return $displayNames[$level] ?? ucwords(str_replace('-', ' ', $level));
    }

    /**
     * Get level groups for the two-step selection process
     */
    public function getLevelGroups()
    {
        return LevelGroup::active()
            ->with('levels')
            ->orderBy('display_order')
            ->get()
            ->keyBy('slug')
            ->map(function ($group) {
                $data = [
                    'id' => $group->slug,
                    'title' => $group->title,
                    'description' => $group->description,
                    'has_illustration' => $group->has_illustration,
                ];

                if ($group->slug === 'university') {
                    $data['years'] = $group->levels->map(function ($level) {
                        return [
                            'id' => $level->slug,
                            'title' => $level->title,
                            'description' => $level->description,
                        ];
                    })->toArray();
                } else {
                    $data['levels'] = $group->levels->map(function ($level) {
                        return [
                            'id' => $level->slug,
                            'title' => $level->title,
                        ];
                    })->toArray();
                }

                return $data;
            })
            ->toArray();
    }

    /**
     * Initialize user progress for the selected level group
     */
    private function initializeUserProgressForLevelGroup($user, $levelGroup)
    {
        try {
            // Check if user already has progress for this level group
            $existingProgress = \App\Models\UserProgress::where('user_id', $user->id)
                ->where('level_group', $levelGroup)
                ->first();

            if (!$existingProgress) {
                // Get grade levels for this level group
                $gradeLevels = $this->getGradeLevelsForLevelGroup($levelGroup);

                $schoolId = $user ? $user->school_id : null;

                // Get actual counts from database for this level group
                $totalLessonsQuery = Video::approved()
                    ->whereIn('grade_level', $gradeLevels)
                    ->where(function ($q) use ($schoolId) {
                        if ($schoolId) {
                            $q->whereNull('school_id')->orWhere('school_id', $schoolId);
                        } else {
                            $q->whereNull('school_id');
                        }
                    });
                $totalLessons = $totalLessonsQuery->count();

                $totalQuizzes = \App\Models\Quiz::published()->whereIn('grade_level', $gradeLevels)
                    ->count();

                // Create progress record for the selected level group
                \App\Models\UserProgress::create([
                    'user_id' => $user->id,
                    'current_level' => $levelGroup,
                    'level_group' => $levelGroup,
                    'total_lessons_in_level' => $totalLessons,
                    'completed_lessons' => 0,
                    'total_quizzes_in_level' => $totalQuizzes,
                    'completed_quizzes' => 0,
                    'average_quiz_score' => 0,
                    'completion_percentage' => 0,
                    'level_started_at' => now(),
                    'is_active' => true, // Set as active for the selected group
                    'last_accessed_at' => now(),
                ]);

                Log::info('Initialized user progress for level group', [
                    'user_id' => $user->id,
                    'email' => $user->email,
                    'level_group' => $levelGroup,
                    'total_lessons' => $totalLessons,
                    'total_quizzes' => $totalQuizzes
                ]);
            } else {
                // If exists, ensure it's active
                $existingProgress->update(['is_active' => true, 'last_accessed_at' => now()]);
            }
        } catch (\Exception $e) {
            Log::error('Failed to initialize user progress for level group', [
                'user_id' => $user->id,
                'level_group' => $levelGroup,
                'error' => $e->getMessage()
            ]);
        }
    }

    /**
     * Get grade levels for a level group
     */
    private function getGradeLevelsForLevelGroup($levelGroupSlug)
    {
        $group = LevelGroup::where('slug', $levelGroupSlug)->first();

        if (!$group) {
            return [];
        }

        return $group->levels->pluck('title')->toArray();
    }

    /**
     * Get grade slugs for a level group
     */
    private function getGradeSlugsForLevelGroup($levelGroupSlug)
    {
        $group = LevelGroup::where('slug', $levelGroupSlug)->first();

        if (!$group) {
            return [];
        }

        return $group->levels->pluck('slug')->toArray();
    }

    private function getLowestGradeForLevelGroup($levelGroupSlug)
    {
        $group = LevelGroup::where('slug', $levelGroupSlug)->first();

        if (!$group) {
            return null;
        }

        return $group->levels()->orderBy('rank')->first()?->slug;
    }

    /**
     * Format duration from seconds to human readable format
     */
    private function formatDuration($seconds)
    {
        if (!$seconds)
            return 'Unknown';

        $hours = floor($seconds / 3600);
        $minutes = floor(($seconds % 3600) / 60);
        $remainingSeconds = $seconds % 60;

        if ($hours > 0) {
            return sprintf('%dh %dm', $hours, $minutes);
        } elseif ($minutes > 0) {
            return sprintf('%d min', $minutes);
        } else {
            return sprintf('%d sec', $remainingSeconds);
        }
    }

    /**
     * Track level activity and update time spent
     */
    public function trackLevelActivity($levelGroup = null, $level = null)
    {
        $user = Auth::user();
        $levelGroup = $levelGroup ?? $user->current_level_group;
        $level = $level ?? $user->current_level;

        if ($levelGroup && $level) {
            \App\Models\UserProgress::where('user_id', $user->id)
                ->where('level_group', $levelGroup)
                ->where('current_level', $level)
                ->increment('time_spent_seconds', 60); // Increment by 1 minute

            // Also update last_accessed_at
            \App\Models\UserProgress::where('user_id', $user->id)
                ->where('level_group', $levelGroup)
                ->where('current_level', $level)
                ->update(['last_accessed_at' => now()]);
        }
    }

    /**
     * Check and auto-progress user based on completion criteria
     */
    public function checkAndProgressUser($userId)
    {
        $user = \App\Models\User::with('activeProgress')->find($userId);
        $currentProgress = $user->activeProgress;

        if (!$currentProgress)
            return;

        // Calculate completion metrics
        $completionRate = $this->getTotalLessonsInLevel($currentProgress->current_level) > 0
            ? ($currentProgress->completed_lessons / $this->getTotalLessonsInLevel($currentProgress->current_level)) * 100
            : 0;
        $quizPerformance = $currentProgress->average_quiz_score ?? 0;

        // Check progression criteria (example thresholds)
        if ($completionRate >= 80 && $quizPerformance >= 70) {
            $nextLevel = $this->getNextLevel($currentProgress->level_group, $currentProgress->current_level);

            if ($nextLevel) {
                // Record progression
                \App\Models\LevelProgression::create([
                    'user_id' => $user->id,
                    'from_level' => $currentProgress->current_level,
                    'to_level' => $nextLevel,
                    'from_level_group' => $currentProgress->level_group,
                    'to_level_group' => $currentProgress->level_group,
                    'final_score' => $quizPerformance,
                    'lessons_completed' => $currentProgress->completed_lessons,
                    'quizzes_passed' => $currentProgress->completed_quizzes,
                    'average_quiz_score' => $quizPerformance,
                    'progression_criteria' => [
                        'completion_rate' => $completionRate,
                        'quiz_performance' => $quizPerformance,
                        'auto_progressed' => true
                    ],
                    'auto_progressed' => true,
                    'progressed_at' => now()
                ]);

                // Update user's level
                $this->updateUserLevel($user, $nextLevel);
            }
        }
    }

    /**
     * Get total lessons in a level
     */
    private function getTotalLessonsInLevel($level)
    {
        return Video::approved()->forLevel($level)->count();
    }

    /**
     * Get next level in progression
     */
    private function getNextLevel($levelGroup, $currentLevel)
    {
        $progression = [
            'primary-lower' => ['Primary 1' => 'Primary 2', 'Primary 2' => 'Primary 3'],
            'primary-upper' => ['Primary 4' => 'Primary 5', 'Primary 5' => 'Primary 6'],
            'jhs' => ['JHS 1' => 'JHS 2', 'JHS 2' => 'JHS 3'],
            'shs' => ['SHS 1' => 'SHS 2', 'SHS 2' => 'SHS 3'],
        ];

        return $progression[$levelGroup][$currentLevel] ?? null;
    }

    /**
     * Update user's level and progress
     */
    private function updateUserLevel($user, $newLevel)
    {
        $user->update(['grade' => $newLevel]);

        // Update active progress
        $user->activeProgress->update([
            'current_level' => $newLevel,
            'last_accessed_at' => now()
        ]);
    }


    /**
     * Get lesson by ID
     */
    private function getLessonById($lessonId, $level)
    {
        $lessons = $this->getLessonsForLevel($level);

        foreach ($lessons as $lesson) {
            if ($lesson['id'] == $lessonId) {
                return $lesson;
            }
        }

        return null;
    }

    /**
     * Get comments for a lesson
     */
    private function getCommentsForLesson($lessonId)
    {
        return [
            [
                'id' => 1,
                'author' => 'einana kojo',
                'avatar' => 'E',
                'time' => '3 hours ago',
                'text' => 'very interesting and helpful lesson please add more to it. this time make it more easy.',
                'likes' => 22,
                'dislikes' => 1
            ],
            [
                'id' => 2,
                'author' => 'kwame asante',
                'avatar' => 'K',
                'time' => '5 hours ago',
                'text' => 'Great explanation! This helped me understand the concept better.',
                'likes' => 15,
                'dislikes' => 0
            ],
        ];
    }


    /**
     * Get class forum data based on user's grade.
     * In a real application, this would fetch from a database.
     */
    private function getClassForumData($grade)
    {
        $forumTopics = [
            '1' => [
                ['id' => 1, 'title' => 'Welcome to Primary 1 Class!', 'author' => 'Admin', 'posts' => 5, 'last_post' => '2 hours ago'],
                ['id' => 2, 'title' => 'Help with Basic Counting', 'author' => 'Student A', 'posts' => 3, 'last_post' => '1 day ago'],
            ],
            '2' => [
                ['id' => 3, 'title' => 'Discussion: Simple Addition', 'author' => 'Teacher B', 'posts' => 8, 'last_post' => '4 hours ago'],
            ],
            '3' => [
                ['id' => 4, 'title' => 'Understanding Multiplication', 'author' => 'Student C', 'posts' => 10, 'last_post' => '30 mins ago'],
            ],
            '4' => [
                ['id' => 5, 'title' => 'Fractions Explained', 'author' => 'Teacher D', 'posts' => 12, 'last_post' => '1 hour ago'],
            ],
            '5' => [
                ['id' => 6, 'title' => 'Preparing for Junior High', 'author' => 'Admin', 'posts' => 7, 'last_post' => '5 hours ago'],
            ],
            '6' => [
                ['id' => 7, 'title' => 'BECE Math Strategies', 'author' => 'Teacher E', 'posts' => 15, 'last_post' => '10 mins ago'],
            ],
            '7' => [ // JHS 1
                ['id' => 8, 'title' => 'Algebraic Expressions', 'author' => 'Teacher F', 'posts' => 20, 'last_post' => '1 hour ago'],
                ['id' => 9, 'title' => 'English Grammar Challenges', 'author' => 'Student D', 'posts' => 18, 'last_post' => '2 hours ago'],
            ],
            '8' => [ // JHS 2
                ['id' => 10, 'title' => 'Geometry Problems', 'author' => 'Teacher G', 'posts' => 25, 'last_post' => '3 hours ago'],
                ['id' => 11, 'title' => 'Science Project Ideas', 'author' => 'Student E', 'posts' => 22, 'last_post' => '4 hours ago'],
            ],
            '9' => [ // JHS 3
                ['id' => 12, 'title' => 'BECE Science Revision', 'author' => 'Teacher H', 'posts' => 30, 'last_post' => '15 mins ago'],
            ],
            'shs-1' => [
                ['id' => 13, 'title' => 'Advanced Math Concepts', 'author' => 'Teacher I', 'posts' => 35, 'last_post' => '1 hour ago'],
            ],
            'shs-2' => [
                ['id' => 14, 'title' => 'Literature Deep Dive', 'author' => 'Teacher J', 'posts' => 40, 'last_post' => '2 hours ago'],
            ],
            'shs-3' => [
                ['id' => 15, 'title' => 'WASSCE Exam Tips', 'author' => 'Teacher K', 'posts' => 45, 'last_post' => '30 mins ago'],
            ],
        ];

        return $forumTopics[$grade] ?? [];
    }

    /**
     * Save user notes for a video
     */
    public function saveUserNotes(Request $request, $videoId)
    {
        try {
            $userId = Auth::id();

            // Custom validation for title
            $title = trim($request->input('title', ''));
            $errors = [];

            // Title validation rules
            if (empty($title)) {
                // If no title provided, use slug fallback
                $title = Str::slug($this->getVideoTitle($videoId));
            } else {
                // Check minimum length
                if (strlen($title) < 3) {
                    $errors['title'] = 'Title must be at least 3 characters long.';
                }
                // Check maximum length
                elseif (strlen($title) > 100) {
                    $errors['title'] = 'Title cannot exceed 100 characters.';
                }
                // Check uniqueness per user
                else {
                    $existingTitle = UserNote::where('user_id', $userId)
                        ->where('title', $title)
                        ->where('video_id', '!=', $videoId) // Allow same title for same video
                        ->exists();

                    if ($existingTitle) {
                        $errors['title'] = 'You already have a note with this title. Please choose a different title.';
                    }
                }
            }

            // Validate other fields
            $request->validate([
                'content' => 'required|string|max:1000',
                'update_mode' => 'nullable|in:replace,append',
            ]);

            // If there are title validation errors, return them
            if (!empty($errors)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation failed.',
                    'errors' => $errors
                ], 422);
            }

            $mode = $request->input('update_mode', 'replace');

            // Check if notes already exist for this user and video
            $existingNote = UserNote::forUserAndVideo($userId, $videoId)->first();

            if ($existingNote) {
                // Update existing note based on mode
                $content = match ($mode) {
                    'append' => trim($existingNote->content . "\n\n" . $request->content),
                    default => $request->content, // replace
                };

                $existingNote->update([
                    'title' => $title,
                    'content' => $content,
                ]);

                return response()->json([
                    'success' => true,
                    'message' => $mode === 'append'
                        ? 'Notes updated (content appended).'
                        : 'Notes replaced successfully.',
                    'action' => 'updated',
                    'mode' => $mode
                ]);
            } else {
                // Create new note
                UserNote::create([
                    'user_id' => $userId,
                    'video_id' => $videoId,
                    'title' => $title,
                    'content' => $request->content,
                ]);

                return response()->json([
                    'success' => true,
                    'message' => 'Notes saved successfully!',
                    'action' => 'created'
                ]);
            }
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed.',
                'errors' => $e->errors()
            ], 422);
        } catch (\Exception $e) {
            Log::error('save_user_notes_error', [
                'user_id' => Auth::id(),
                'video_id' => $videoId,
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to save notes. Please try again.'
            ], 500);
        }
    }

    /**
     * Load user notes for a video
     */
    public function loadUserNotes($videoId)
    {
        try {
            $userId = Auth::id();

            $note = UserNote::forUserAndVideo($userId, $videoId)->first();

            if ($note) {
                return response()->json([
                    'success' => true,
                    'note' => [
                        'id' => $note->id,
                        'title' => $note->title,
                        'content' => $note->content,
                        'created_at' => $note->formatted_created_at,
                        'updated_at' => $note->formatted_updated_at,
                    ]
                ]);
            } else {
                return response()->json([
                    'success' => true,
                    'note' => null
                ]);
            }
        } catch (\Exception $e) {
            Log::error('load_user_notes_error', [
                'user_id' => Auth::id(),
                'video_id' => $videoId,
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to load notes.'
            ], 500);
        }
    }

    /**
     * Delete user notes for a video
     */
    public function deleteUserNotes($videoId)
    {
        try {
            $userId = Auth::id();

            $note = UserNote::forUserAndVideo($userId, $videoId)->first();

            if ($note) {
                $note->delete();

                return response()->json([
                    'success' => true,
                    'message' => 'Notes deleted successfully!'
                ]);
            } else {
                return response()->json([
                    'success' => false,
                    'message' => 'No notes found to delete.'
                ], 404);
            }
        } catch (\Exception $e) {
            Log::error('delete_user_notes_error', [
                'user_id' => Auth::id(),
                'video_id' => $videoId,
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to delete notes. Please try again.'
            ], 500);
        }
    }

    /**
     * Get all user notes (for a dashboard or overview)
     */
    public function getAllUserNotes()
    {
        try {
            $userId = Auth::id();

            $notes = UserNote::where('user_id', $userId)
                ->with('video')
                ->orderBy('updated_at', 'desc')
                ->get()
                ->map(function ($note) {
                    return [
                        'id' => $note->id,
                        'video_id' => $note->video_id,
                        'title' => $note->title ?: 'Untitled Notes',
                        'content_preview' => substr(strip_tags($note->content), 0, 100) . '...',
                        'updated_at' => $note->formatted_updated_at,
                        'video_title' => $note->video ? $note->video->title : 'Unknown Video',
                    ];
                });

            return response()->json([
                'success' => true,
                'notes' => $notes
            ]);
        } catch (\Exception $e) {
            Log::error('get_all_user_notes_error', [
                'user_id' => Auth::id(),
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to load notes.'
            ], 500);
        }
    }

    /**
     * Search lessons within user's level group (YouTube-like search)
     */
    public function searchLessons(Request $request)
    {
        $query = $request->get('q', '');
        $levelGroup = $request->get('level_group', session('selected_level_group'));

        if (!$levelGroup) {
            return response()->json(['success' => false, 'message' => 'No level group selected'], 400);
        }

        $user = Auth::user();
        $gradeLevels = $this->getGradeLevelsForLevelGroup($levelGroup);

        $schoolId = $user ? $user->school_id : null;

        try {
            // YouTube-like search: split query into words and search each word
            $videos = Video::approved()
                ->whereIn('grade_level', $gradeLevels)
                ->where(function ($q) use ($schoolId) {
                    if ($schoolId) {
                        $q->whereNull('school_id')->orWhere('school_id', $schoolId);
                    } else {
                        $q->whereNull('school_id');
                    }
                })
                ->where(function ($q) use ($query) {
                    if (empty($query)) {
                        return; // Return all if no query
                    }

                    $words = explode(' ', trim($query));
                    foreach ($words as $word) {
                        if (!empty(trim($word))) {
                            $q->where(function ($subQ) use ($word) {
                                $subQ->where('title', 'LIKE', "%{$word}%")
                                    ->orWhere('description', 'LIKE', "%{$word}%");
                            });
                        }
                    }
                })
                ->with(['uploader', 'documents', 'quiz'])
                ->orderBy('created_at', 'desc')
                ->limit(50) // Limit for performance
                ->get();

            // Format results like getLessonsForLevel
            $lessons = [];
            foreach ($videos as $video) {
                $lesson = [
                    'id' => $video->id,
                    'encoded_id' => UrlObfuscator::encode($video->id),
                    'video_id' => $video->id,
                    'title' => $video->title,
                    'description' => $video->description,
                    'duration' => $this->formatDuration($video->getDuration()),
                    'video_url' => $video->getVideoUrl(),
                    'thumbnail' => $video->getThumbnailUrl(),
                    'instructor' => $video->uploader ? $video->uploader->name : 'Unknown',
                    'subject' => $this->getSubjectFromLevel($this->convertLevelFormatBack($video->grade_level)),
                    'year' => $video->created_at->format('Y'),
                    'level' => $this->convertLevelFormatBack($video->grade_level),
                    'level_display' => $this->getLevelDisplayName($this->convertLevelFormatBack($video->grade_level)),
                    'video_source' => $video->video_source,
                    'vimeo_id' => $video->vimeo_id,
                    'external_video_id' => $video->external_video_id,
                    'mux_playback_id' => $video->mux_playback_id,
                    'documents_count' => $video->documents->count(),
                    'documents' => $video->documents->map(function ($doc) {
                        return [
                            'id' => $doc->id,
                            'title' => $doc->title,
                            'file_path' => $doc->file_path,
                            'description' => $doc->description,
                            'uploaded_by' => $doc->uploader ? $doc->uploader->name : 'Unknown',
                            'views' => $doc->views ?? 0,
                        ];
                    }),
                    'has_quiz' => $video->quiz ? true : false,
                    'quiz_id' => $video->quiz ? $video->quiz->id : null,
                    'encoded_quiz_id' => $video->quiz ? UrlObfuscator::encode($video->quiz->id) : null,
                    'views' => $video->views ?? 0,
                    'is_featured' => $video->is_featured,
                ];

                $lessons[] = $lesson;
            }

            // Apply subscription filtering
            $filteredLessons = $this->filterLessonsBySubscription($user, $lessons);

            // Process for preview logic
            $filteredLessons = $this->subscriptionPreviewService->processRelatedLessons($filteredLessons, $user);

            Log::info('search_lessons_executed', [
                'user_id' => Auth::id(),
                'query' => $query,
                'level_group' => $levelGroup,
                'grade_levels' => $gradeLevels,
                'total_videos_found' => $videos->count(),
                'filtered_lessons_returned' => count($filteredLessons),
                'timestamp' => now()->toISOString()
            ]);

            return response()->json([
                'success' => true,
                'lessons' => $filteredLessons,
                'query' => $query,
                'level_group' => $levelGroup,
                'total_results' => count($filteredLessons)
            ]);

        } catch (\Exception $e) {
            Log::error('search_lessons_error', [
                'user_id' => Auth::id(),
                'query' => $query,
                'level_group' => $levelGroup,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Search failed. Please try again.',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Convert grade level back to level format (e.g., "Primary 1" -> "primary-1")
     */
    private function convertLevelFormatBack($gradeLevel)
    {
        $levelMapping = [
            'Primary 1' => 'primary-1',
            'Primary 2' => 'primary-2',
            'Primary 3' => 'primary-3',
            'Primary 4' => 'primary-4',
            'Primary 5' => 'primary-5',
            'Primary 6' => 'primary-6',
            'JHS 1' => 'jhs-1',
            'JHS 2' => 'jhs-2',
            'JHS 3' => 'jhs-3',
            'SHS 1' => 'shs-1',
            'SHS 2' => 'shs-2',
            'SHS 3' => 'shs-3',
        ];

        return $levelMapping[$gradeLevel] ?? strtolower(str_replace(' ', '-', $gradeLevel));
    }

    /**
     * Get level group for a given level
     */
    private function getLevelGroup($level)
    {
        $mappings = [
            'primary-1' => 'primary-lower',
            'primary-2' => 'primary-lower',
            'primary-3' => 'primary-lower',
            'primary-4' => 'primary-upper',
            'primary-5' => 'primary-upper',
            'primary-6' => 'primary-upper',
            'jhs-1' => 'jhs',
            'jhs-2' => 'jhs',
            'jhs-3' => 'jhs',
            'shs-1' => 'shs',
            'shs-2' => 'shs',
            'shs-3' => 'shs',
            'university' => 'university',
        ];
        return $mappings[$level] ?? 'primary-lower';
    }

    /**
     * Get subjects from lessons array (now from subjects table)
     */
    private function getSubjectsFromLessons($lessons)
    {
        $subjects = [];
        $allSubjects = Subject::approved()->get();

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

        foreach ($allSubjects as $subject) {
            $count = collect($lessons)->where('subject_id', $subject->id)->count();
            if ($count > 0) {
                $subjects[] = [
                    'name' => $subject->name,
                    'slug' => Str::slug($subject->name),
                    'icon' => $subjectIcons[$subject->name] ?? 'fas fa-book-open',
                    'count' => $count
                ];
            }
        }

        // Add 'All' subject at the beginning
        array_unshift($subjects, [
            'name' => 'All',
            'slug' => 'all',
            'icon' => '<svg class="subject-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/></svg>',
            'count' => count($lessons)
        ]);

        return $subjects;
    }

    /**
     * Get subjects from courses array
     */
    private function getSubjectsFromCourses($courses)
    {
        $subjects = [];
        $allSubjects = Subject::approved()->get();

        $subjectIcons = [
            'Computer Science' => 'fas fa-laptop-code',
            'Business Administration' => 'fas fa-briefcase',
            'Medicine' => 'fas fa-stethoscope',
            'Mathematics' => 'fas fa-calculator',
            'English' => 'fas fa-book',
            // Add more as needed
        ];

        foreach ($allSubjects as $subject) {
            $count = collect($courses)->where('subject', $subject->name)->count();
            if ($count > 0) {
                $subjects[] = [
                    'name' => $subject->name,
                    'slug' => Str::slug($subject->name),
                    'icon' => $subjectIcons[$subject->name] ?? 'fas fa-book-open',
                    'count' => $count
                ];
            }
        }

        // Add 'All' subject at the beginning
        array_unshift($subjects, [
            'name' => 'All',
            'slug' => 'all',
            'icon' => '<svg class="subject-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/></svg>',
            'count' => count($courses)
        ]);

        return $subjects;
    }

    /**
     * Handle plan change for a user (upgrade/downgrade)
     */
    public function changePlan(Request $request)
    {
        $request->validate([
            'new_plan_id' => 'required|exists:pricing_plans,id'
        ]);

        $user = Auth::user();
        $newPlanId = $request->new_plan_id;

        try {
            $planChangeService = new PlanChangeService();
            $result = $planChangeService->changeUserPlan($user, $newPlanId);

            if ($result['success']) {
                // Log the plan change
                Log::channel('security')->info('plan_changed', [
                    'user_id' => $user->id,
                    'old_plan' => $result['old_plan'],
                    'new_plan' => $result['new_plan'],
                    'type' => $result['type'],
                    'ip' => request()->ip(),
                    'timestamp' => Carbon::now()->toISOString()
                ]);

                return response()->json([
                    'success' => true,
                    'message' => 'Plan changed successfully!',
                    'data' => $result
                ]);
            } else {
                return response()->json([
                    'success' => false,
                    'message' => 'Failed to change plan.'
                ], 400);
            }

        } catch (\Exception $e) {
            Log::error('plan_change_error', [
                'user_id' => $user->id,
                'new_plan_id' => $newPlanId,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'An error occurred while changing the plan. Please try again.'
            ], 500);
        }
    }
    /**
     * Track user engagement analytics for lessons
     */
    public function trackAnalytics(Request $request)
    {
        $request->validate([
            'lesson_id' => 'required|integer|exists:videos,id',
            'event_type' => 'required|string',
            'duration' => 'sometimes|integer',
            'metadata' => 'sometimes|array'
        ]);

        $user = Auth::user();

        try {
            UserEngagement::record(
                $user->id,
                'video',
                $request->lesson_id,
                $request->event_type,
                $request->duration ?? 0,
                $request->metadata ?? []
            );

            return response()->json(['success' => true]);
        } catch (\Exception $e) {
            Log::error('analytics_track_error', [
                'user_id' => $user->id,
                'lesson_id' => $request->lesson_id,
                'error' => $e->getMessage()
            ]);
            return response()->json(['success' => false], 500);
        }
    }
}
