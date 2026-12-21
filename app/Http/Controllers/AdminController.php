<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Pagination\Paginator;
use Illuminate\Pagination\LengthAwarePaginator;
use App\Http\Requests\ChunkedVideoUploadRequest;
use App\Models\Level;
use App\Notifications\StorageAlertNotification;
use App\Models\StorageMonitoringSetting;
use App\Models\StorageAlert;
use App\Models\SuperuserRecoveryCode;
use App\Models\RevenueSummary;
use App\Models\User;
use App\Models\TutorProfile;
use App\Models\WebsiteLockSetting;
use App\Models\CookieConsent;
use App\Models\LevelGroup;
use App\Models\ContentCategory;
use App\Models\LevelProgression;
use App\Models\VirtualClass; // Import VirtualClass model
use App\Services\TutorAccountService;
use App\Notifications\ClassStartedNotification; // Import notification
use Illuminate\Support\Facades\Notification; // Import Notification facade
use Illuminate\Support\Facades\Hash;
use Carbon\Carbon;
use Illuminate\Support\Str;
use App\Http\Controllers\DashboardController; // Import DashboardController to access getLevelGroups
use App\Models\Video; // Import the Video model
use App\Models\Quiz; // Import the Quiz model
use App\Models\Document; // Import the Document model
use App\Models\ActivityLog;
use App\Models\Payment;
use App\Models\Feedback;
use Illuminate\Support\Facades\Password;
use App\Models\UserSubscription; // Import the UserSubscription model
use App\Models\PricingPlan; // Import the PricingPlan model
use App\Models\ProgressionStandard; // Import the ProgressionStandard model
use App\Models\UserProgress; // Import the UserProgress model
use App\Models\QuizAttempt; // Import the QuizAttempt model
use App\Models\QuizRating; // Import the QuizRating model
use App\Models\Subject;
use App\Models\UserEngagement;
use App\Models\LessonCompletion;
use App\Models\Comment;
use Illuminate\Support\Facades\Storage; // For file uploads
use App\Services\NotificationService;
use App\Services\ImageOptimizerService;
use App\Services\UserActivityService;
use App\Services\VimeoService;
use App\Services\VideoSourceService;
use App\Services\YouTubeService;
use App\Services\AiContentService;
use App\Services\BulkContentActionService;
use App\Http\Requests\Admin\AdminInviteRequest;
use App\Notifications\AdminNotification;
use App\Models\UploadTask;
use App\Jobs\ProcessVideoUploadJob;
use App\Jobs\ProcessDocumentBatchJob;

class AdminController extends Controller
{
    protected NotificationService $notificationService;
    protected ImageOptimizerService $imageOptimizer;

    public function __construct(
        NotificationService $notificationService,
        ImageOptimizerService $imageOptimizer
    ) {
        $this->notificationService = $notificationService;
        $this->imageOptimizer = $imageOptimizer;
    }
    public function toggleLock(Request $request)
    {
        // Check recovery codes before locking
        if (!$request->has('confirm_lock')) {
            $superusers = User::where('is_superuser', true)->get();
            $hasValidRecoveryCodes = false;

            foreach ($superusers as $superuser) {
                $recoveryCodesCount = SuperuserRecoveryCode::where('user_id', $superuser->id)->count();
                if ($recoveryCodesCount > 0) {
                    $hasValidRecoveryCodes = true;
                    break;
                }
            }

            if (!$hasValidRecoveryCodes) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cannot lock website: No valid recovery codes found for superusers. Please generate recovery codes first.',
                    'requires_recovery_codes' => true
                ], 400);
            }
        }

        $lockSetting = WebsiteLockSetting::firstOrCreate();
        $lockSetting->is_locked = !$lockSetting->is_locked;
        $lockSetting->save();

        Log::channel('security')->info('website_lock_toggled', [
            'admin_id' => Auth::id(),
            'locked' => $lockSetting->is_locked,
            'ip' => get_client_ip(),
            'user_agent' => $request->userAgent(),
            'timestamp' => now()->toISOString()
        ]);

        return response()->json([
            'locked' => $lockSetting->is_locked,
            'message' => $lockSetting->is_locked
                ? 'Website locked successfully'
                : 'Website unlocked successfully'
        ]);
    }

    public function markInviteNoticeSeen(Request $request)
    {
        try {
            if (!Auth::user()->hasRole('super-admin') && !Auth::user()->is_superuser) {
                return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
            }
            Cache::forever('admin_invite_notice_seen_' . Auth::id(), true);
            return response()->json(['success' => true]);
        } catch (\Exception $e) {
            Log::error('mark_invite_notice_seen_error', [
                'error' => $e->getMessage(),
                'admin_id' => Auth::id()
            ]);
            return response()->json(['success' => false], 500);
        }
    }

    /**
     * Show the admin dashboard
     */
    public function dashboard()
    {
        Log::info('Admin dashboard accessed', [
            'user_id' => Auth::id(),
            'timestamp' => now()->toISOString()
        ]);

        // Get dashboard statistics
        $stats = $this->getDashboardStats();

        // Get recent activities (only for super-admins or own activities for restricted)
        $recentActivities = $this->getRecentActivities();

        // Initialize sensitive data variables as empty if restricted
        $revenueData = [];
        $revenueTrends = [];
        $topPlans = [];
        $subscriptionAnalytics = [];
        $systemHealth = [];
        $popularLessons = [];
        $b2bSchools = [];

        if (Auth::user()->hasRole('super-admin')) {
            $systemHealth = $this->getSystemHealth();
            $popularLessons = $this->getPopularLessons();
            $revenueData = $this->getRevenueData();
            $revenueTrends = $this->getRevenueTrends();
            $topPlans = $this->getTopPerformingPlans();
            $subscriptionAnalytics = $this->getSubscriptionAnalytics();
            $b2bSchools = \App\Models\School::withCount('users')->orderBy('created_at', 'desc')->take(5)->get();
        }

        // Check if website is locked
        $websiteLocked = WebsiteLockSetting::first()->is_locked ?? false;

        Log::channel('security')->info('admin_dashboard_accessed', [
            'admin_id' => Auth::id(),
            'role' => Auth::user()->getRoleNames(),
            'ip' => get_client_ip(),
            'user_agent' => request()->userAgent(),
            'timestamp' => now()->toISOString()
        ]);

        return view('admin.dashboard', compact(
            'stats',
            'recentActivities',
            'systemHealth',
            'popularLessons',
            'revenueData',
            'revenueTrends',
            'topPlans',
            'subscriptionAnalytics',
            'websiteLocked',
            'b2bSchools'
        ));
    }

    /**
     * Get dashboard statistics via AJAX
     */
    public function getDashboardStatsAjax()
    {
        try {
            $stats = $this->getDashboardStats();

            return response()->json([
                'success' => true,
                'stats' => $stats,
                'timestamp' => now()->toISOString()
            ]);
        } catch (\Exception $e) {
            Log::error('Dashboard stats AJAX error', [
                'error' => $e->getMessage(),
                'admin_id' => Auth::id(),
                'ip' => get_client_ip()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to load dashboard statistics'
            ], 500);
        }
    }

    /**
     * Show users management page
     */
    public function users(Request $request)
    {
        // Load users with their current subscription and pricing plan
        $query = User::with(['currentSubscription.pricingPlan']);

        // Search functionality with improved sanitization
        if ($request->filled('search')) {
            $search = trim($request->search);
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        // Filter by subscription status with more granular options
        if ($request->filled('subscription_status')) {
            switch ($request->subscription_status) {
                case 'subscribed':
                    $query->whereHas('currentSubscription', function ($q) {
                        $q->whereIn('status', ['active', 'trial']);
                    });
                    break;
                case 'not_subscribed':
                    $query->whereDoesntHave('currentSubscription', function ($q) {
                        $q->whereIn('status', ['active', 'trial']);
                    });
                    break;
                case 'trial':
                    $query->whereHas('currentSubscription', function ($q) {
                        $q->where('status', 'trial');
                    });
                    break;
                case 'active':
                    $query->whereHas('currentSubscription', function ($q) {
                        $q->where('status', 'active');
                    });
                    break;
                case 'expired':
                    $query->whereHas('currentSubscription', function ($q) {
                        $q->where('status', 'expired');
                    });
                    break;
                case 'cancelled':
                    $query->whereHas('currentSubscription', function ($q) {
                        $q->where('status', 'cancelled');
                    });
                    break;
            }
        }

        // Filter by plan type with partial matching
        if ($request->filled('plan_type') && $request->plan_type !== 'all') {
            $query->whereHas('currentSubscription', function ($q) use ($request) {
                $q->whereHas('pricingPlan', function ($p) use ($request) {
                    $p->where('name', 'like', "%{$request->plan_type}%");
                });
            });
        }

        // Additional filters for status and level
        if ($request->filled('status')) {
            switch ($request->status) {
                case 'active':
                    $query->whereNull('suspended_at');
                    break;
                case 'suspended':
                    $query->whereNotNull('suspended_at');
                    break;
                case 'verified':
                    $query->whereNotNull('email_verified_at');
                    break;
            }
        }

        if ($request->filled('level') && $request->level !== 'all') {
            $query->where('grade', $request->level);
        }

        $users = $query->orderBy('created_at', 'desc')->paginate(20)->withQueryString();

        // Get user statistics including subscription stats with caching for performance
        $userStats = cache()->remember('user_stats', 300, function () {
            return [
                'total' => User::count(),
                'active' => User::whereNull('suspended_at')->count(),
                'suspended' => User::whereNotNull('suspended_at')->count(),
                'verified' => User::whereNotNull('email_verified_at')->count(),
                'new_today' => User::whereDate('created_at', today())->count(),
                'new_this_week' => User::whereBetween('created_at', [now()->startOfWeek(), now()->endOfWeek()])->count(),
                'subscribed' => User::whereHas('currentSubscription', function ($q) {
                    $q->whereIn('status', ['active', 'trial']);
                })->count(),
                'on_trial' => User::whereHas('currentSubscription', function ($q) {
                    $q->where('status', 'trial');
                })->count(),
                'expired' => User::whereHas('currentSubscription', function ($q) {
                    $q->where('status', 'expired');
                })->count(),
            ];
        });

        // Get distinct plans and levels for filters
        $plans = PricingPlan::active()->ordered()->pluck('name')->toArray();
        $levels = User::distinct('grade')->pluck('grade')->filter()->toArray();

        // Get user growth statistics for charts
        $userGrowthData = $this->getUserGrowthStats();

        return view('admin.users.index', compact('users', 'userStats', 'levels', 'plans', 'userGrowthData'));
    }

    /**
     * Get user growth statistics for charts
     */
    private function getUserGrowthStats()
    {
        // Monthly Growth (Last 12 months)
        $months = [];
        $monthlyCounts = [];
        for ($i = 11; $i >= 0; $i--) {
            $date = now()->subMonths($i);
            $monthLabel = $date->format('M Y');
            $months[] = $monthLabel;
            
            $count = User::whereYear('created_at', $date->year)
                ->whereMonth('created_at', $date->month)
                ->count();
            $monthlyCounts[] = $count;
        }

        // Quarterly Growth (Last 8 quarters)
        $quarters = [];
        $quarterlyCounts = [];
        for ($i = 7; $i >= 0; $i--) {
            $date = now()->subMonths($i * 3);
            $quarter = ceil($date->month / 3);
            $quarterLabel = "Q{$quarter} {$date->year}";
            $quarters[] = $quarterLabel;

            $startOfQuarter = $date->copy()->startOfQuarter();
            $endOfQuarter = $date->copy()->endOfQuarter();
            
            $count = User::whereBetween('created_at', [$startOfQuarter, $endOfQuarter])->count();
            $quarterlyCounts[] = $count;
        }

        // Annual Growth (Last 5 years)
        $years = [];
        $annualCounts = [];
        for ($i = 4; $i >= 0; $i--) {
            $year = now()->subYears($i)->year;
            $years[] = (string)$year;
            
            $count = User::whereYear('created_at', $year)->count();
            $annualCounts[] = $count;
        }

        return [
            'monthly' => [
                'labels' => $months,
                'series' => [[
                    'name' => 'New Users',
                    'data' => $monthlyCounts
                ]]
            ],
            'quarterly' => [
                'labels' => $quarters,
                'series' => [[
                    'name' => 'New Users',
                    'data' => $quarterlyCounts
                ]]
            ],
            'annual' => [
                'labels' => $years,
                'series' => [[
                    'name' => 'New Users',
                    'data' => $annualCounts
                ]]
            ]
        ];
    }

    /**
     * Show specific user details
     */
    public function showUser($id)
    {
        $user = User::findOrFail($id);

        // Get user activity logs
        $activities = $this->getUserActivities($user->id);

        // Get user lesson progress
        $lessonProgress = $this->getUserLessonProgress($user->id);

        // Get login history
        $loginHistory = \App\Models\UserActivity::where('user_id', $user->id)
            ->where('type', 'user_login')
            ->latest()
            ->limit(20)
            ->get();

        return view('admin.users.show', compact('user', 'activities', 'lessonProgress', 'loginHistory'));
    }

    /**
     * Show detailed user activity (videos, comments, quizzes)
     */
    public function showUserActivity($id)
    {
        $user = User::findOrFail($id);

        // 1. Videos Watched — use LessonCompletion as the authoritative source
        $videosWatched = LessonCompletion::where('user_id', $user->id)
            ->orderBy('last_watched_at', 'desc')
            ->paginate(15, ['*'], 'videos_page');

        // Attach the actual Video models via lesson_id
        $videoIds = $videosWatched->pluck('lesson_id')->unique();
        $videos = Video::whereIn('id', $videoIds)->get()->keyBy('id');

        $videosWatched->getCollection()->transform(function ($completion) use ($videos) {
            $completion->video = $videos->get($completion->lesson_id);
            return $completion;
        });

        // 2. Comments (with edit history)
        $comments = Comment::where('user_id', $user->id)
            ->with(['edits', 'video'])
            ->orderBy('created_at', 'desc')
            ->paginate(15, ['*'], 'comments_page');

        // 3. Quiz Attempts
        $quizAttempts = QuizAttempt::where('user_id', $user->id)
            ->with('quiz')
            ->orderBy('created_at', 'desc')
            ->paginate(15, ['*'], 'quizzes_page');

        return view('admin.users.activity', compact('user', 'videosWatched', 'comments', 'quizAttempts'));
    }

    /**
     * Suspend a user
     */
    public function suspendUser(Request $request, $id)
    {
        $user = User::findOrFail($id);
        $reason = $request->input('reason', 'No reason provided');

        $user->update([
            'suspended_at' => now(),
            'suspension_reason' => $reason
        ]);

        Log::channel('security')->warning('user_suspended', [
            'admin_id' => Auth::id(),
            'user_id' => $user->id,
            'user_email' => $user->email,
            'reason' => $reason,
            'ip' => get_client_ip(),
            'user_agent' => $request->userAgent(),
            'timestamp' => now()->toISOString()
        ]);

        return redirect()->back()->with('success', 'User suspended successfully.');
    }

    /**
     * Unsuspend a user
     */
    public function unsuspendUser($id)
    {
        $user = User::findOrFail($id);

        $user->update([
            'suspended_at' => null,
            'suspension_reason' => null
        ]);

        Log::channel('security')->info('user_unsuspended', [
            'admin_id' => Auth::id(),
            'user_id' => $user->id,
            'user_email' => $user->email,
            'ip' => get_client_ip(),
            'user_agent' => request()->userAgent(),
            'timestamp' => now()->toISOString()
        ]);

        return redirect()->back()->with('success', 'User unsuspended successfully.');
    }

    /**
     * Toggle user status (suspend/unsuspend) via AJAX
     */
    public function toggleUserStatus(Request $request, $id)
    {
        try {
            $user = User::findOrFail($id);
            $reason = $request->input('reason');

            // Log the attempt
            Log::info('Toggle user status attempt', [
                'admin_id' => Auth::id(),
                'target_user_id' => $user->id,
                'target_user_email' => $user->email,
                'current_status' => $user->isSuspended() ? 'suspended' : 'active',
                'action' => $user->isSuspended() ? 'unsuspend' : 'suspend',
                'reason' => $reason,
                'ip' => get_client_ip(),
                'timestamp' => now()->toISOString()
            ]);

            if ($user->isSuspended()) {
                // Unsuspend the user
                $user->update([
                    'suspended_at' => null,
                    'suspension_reason' => null
                ]);

                Log::channel('security')->info('user_unsuspended_via_toggle', [
                    'admin_id' => Auth::id(),
                    'user_id' => $user->id,
                    'user_email' => $user->email,
                    'ip' => get_client_ip(),
                    'user_agent' => $request->userAgent(),
                    'timestamp' => now()->toISOString()
                ]);

                return response()->json([
                    'success' => true,
                    'message' => 'User unsuspended successfully.',
                    'action' => 'unsuspended'
                ]);
            } else {
                // Suspend the user
                $user->update([
                    'suspended_at' => now(),
                    'suspension_reason' => $reason ?: 'Suspended by admin'
                ]);

                Log::channel('security')->warning('user_suspended_via_toggle', [
                    'admin_id' => Auth::id(),
                    'user_id' => $user->id,
                    'user_email' => $user->email,
                    'reason' => $reason ?: 'Suspended by admin',
                    'ip' => get_client_ip(),
                    'user_agent' => $request->userAgent(),
                    'timestamp' => now()->toISOString()
                ]);

                return response()->json([
                    'success' => true,
                    'message' => 'User suspended successfully.',
                    'action' => 'suspended'
                ]);
            }
        } catch (\Exception $e) {
            Log::error('toggle_user_status_error', [
                'admin_id' => Auth::id(),
                'user_id' => $id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'ip' => get_client_ip(),
                'timestamp' => now()->toISOString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'An error occurred while updating user status: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Demote an admin user by removing their administrative role
     */
    public function demoteAdmin(Request $request, $id)
    {
        try {
            // 1. Check if the current user is a Super-Admin
            if (!Auth::user()->hasRole('super-admin')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized. Only Super-Admins can demote other admins.'
                ], 403);
            }

            // 2. Find the target user
            $targetUser = User::findOrFail($id);

            // 3. Prevent a Super-Admin from demoting themselves
            if (Auth::id() === (int) $id) {
                return response()->json([
                    'success' => false,
                    'message' => 'You cannot demote yourself!'
                ], 400);
            }

            // 4. Strip the administrative role
            // We strip 'restricted-admin' as that's the role we assign in the invitation system
            if ($targetUser->hasRole('restricted-admin')) {
                $targetUser->removeRole('restricted-admin');
            }

            // Handle legacy is_admin flag
            $targetUser->is_admin = false;
            $targetUser->save();

            // Log the action
            Log::channel('security')->info('admin_demoted', [
                'admin_id' => Auth::id(),
                'target_user_id' => $targetUser->id,
                'target_user_email' => $targetUser->email,
                'ip' => $request->ip(),
                'timestamp' => now()->toISOString()
            ]);

            return response()->json([
                'success' => true,
                'message' => "{$targetUser->name} has been demoted successfully."
            ]);
        } catch (\Exception $e) {
            Log::error('demote_admin_error', [
                'admin_id' => Auth::id(),
                'user_id' => $id,
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'An error occurred while demoting the user.'
            ], 500);
        }
    }

    /**
     * Bulk user operations
     */
    public function bulkUserAction(Request $request)
    {
        $request->validate([
            'action' => 'required|in:suspend,unsuspend,verify,delete',
            'user_ids' => 'required|array|min:1',
            'user_ids.*' => 'exists:users,id'
        ]);

        $userIds = array_unique($request->user_ids);
        $action = $request->action;
        $currentUserId = Auth::id();

        // Prevent self-suspension or self-deletion
        if (in_array($action, ['suspend', 'delete'])) {
            $userIds = array_values(array_filter($userIds, function ($id) use ($currentUserId) {
                return (int)$id !== (int)$currentUserId;
            }));
        }

        if (empty($userIds)) {
            $msg = 'No eligible users targeted for this action.';
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => $msg], 422);
            }
            return redirect()->back()->with('error', $msg);
        }

        $affectedCount = 0;

        switch ($action) {
            case 'suspend':
                $affectedCount = User::whereIn('id', $userIds)
                    ->where('id', '!=', $currentUserId)
                    ->update([
                        'suspended_at' => now(),
                        'suspension_reason' => 'Bulk suspension by administrator'
                    ]);
                break;

            case 'unsuspend':
                $affectedCount = User::whereIn('id', $userIds)->update([
                    'suspended_at' => null,
                    'suspension_reason' => null
                ]);
                break;

            case 'verify':
                $affectedCount = User::whereIn('id', $userIds)->update([
                    'email_verified_at' => now()
                ]);
                break;

            case 'delete':
                $affectedCount = User::whereIn('id', $userIds)
                    ->where('id', '!=', $currentUserId)
                    ->delete();
                break;
        }

        Log::channel('security')->warning('bulk_user_action', [
            'admin_id' => Auth::id(),
            'action' => $action,
            'affected_users' => $userIds,
            'affected_count' => $affectedCount,
            'ip' => get_client_ip(),
            'user_agent' => $request->userAgent(),
            'timestamp' => now()->toISOString()
        ]);

        $message = "Bulk {$action} action completed successfully. {$affectedCount} user account(s) updated.";

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'affected_count' => $affectedCount
            ]);
        }

        return redirect()->back()->with('success', $message);
    }

    /**
     * Show the form for inviting a new admin
     */
    public function inviteAdmin()
    {
        return view('admin.users.invite');
    }

    /**
     * Store the admin invitation and send reset link
     */
    public function storeAdminInvite(AdminInviteRequest $request)
    {
        try {
            DB::beginTransaction();

            $user = User::where('email', $request->email)->first();
            $isNewUser = !$user;

            if ($isNewUser) {
                $user = User::create([
                    'name' => $request->name,
                    'email' => $request->email,
                    'password' => Hash::make(Str::random(16)), // Temporary password
                    'is_admin' => true,
                    'is_superuser' => false,
                ]);
            } else {
                $user->update(['is_admin' => true]);
            }

            // Assign the restricted role if they don't have it
            if (!$user->hasRole('restricted-admin') && !$user->hasRole('super-admin')) {
                $user->assignRole('restricted-admin');

                // Send in-app notification
                $this->notificationService->sendToUser($user, new AdminNotification(
                    'Admin Access Granted',
                    'You have been assigned the Restricted Admin role. You now have access to the admin dashboard.',
                    route('admin.dashboard')
                ));
            }

            if ($isNewUser) {
                // Send invitation (password reset link) for new users
                $token = Password::getRepository()->create($user);
                $user->sendPasswordResetNotification($token);
                $message = "Admin invited successfully. An email has been sent to {$user->email} to set their password.";
            } else {
                $message = "User already exists. The 'Restricted Admin' role has been assigned to {$user->email}.";
            }

            DB::commit();

            Log::channel('security')->info($isNewUser ? 'admin_invited' : 'admin_role_assigned_to_existing_user', [
                'admin_id' => Auth::id(),
                'target_user_id' => $user->id,
                'target_user_email' => $user->email,
                'is_new' => $isNewUser,
                'ip' => get_client_ip(),
                'timestamp' => now()->toISOString()
            ]);

            return redirect()->route('admin.users')->with('success', $message);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('admin_invite_error', [
                'error' => $e->getMessage(),
                'admin_id' => Auth::id(),
                'ip' => get_client_ip()
            ]);

            return redirect()->back()->with('error', 'Failed to handle admin invitation: ' . $e->getMessage())->withInput();
        }
    }

    /**
     * Show content management page
     */
    public function content()
    {
        // Get lesson statistics
        $contentStats = $this->getContentStats();

        // Get recent content activities
        $recentContent = $this->getRecentContentActivities();

        return view('admin.content.index', compact('contentStats', 'recentContent'));
    }

    /**
     * Show analytics page
     */
    public function analytics(Request $request)
    {
        $activeTab = $request->get('tab', 'report'); // Default to report tab

        // Get analytics data
        $analyticsData = $this->getAnalyticsData();

        // Get feedback data if feedback tab is active
        $feedbacks = null;
        $feedbackStats = null;
        if ($activeTab === 'feedbacks') {
            $feedbacks = Feedback::with('user')
                ->latest()
                ->paginate(15);
            $feedbackStats = $this->getFeedbackStats();
        }

        return view('admin.analytics.index', compact('analyticsData', 'activeTab', 'feedbacks', 'feedbackStats'));
    }

    /**
     * Show subscriber analytics page
     */
    public function subscriberAnalytics()
    {
        // Total Subscribers
        $totalSubscribers = User::whereHas('subscriptions', function ($q) {
            $q->whereIn('status', ['active', 'trial']);
        })->count();

        // Monthly Recurring Revenue (MRR)
        $mrr = UserSubscription::whereIn('status', ['active', 'trial'])->sum('amount_paid');

        // Churn Rate - Simple calculation for last 30 days
        $thirtyDaysAgo = now()->subDays(30);
        $expiredCount = UserSubscription::where('status', 'expired')
            ->where('updated_at', '>=', $thirtyDaysAgo)
            ->count();
        $totalAtStart = UserSubscription::where('started_at', '<=', $thirtyDaysAgo)
            ->count() ?: 1;
        $churnRate = ($expiredCount / $totalAtStart) * 100;

        // Avg Revenue Per User (ARPU)
        $arpu = $totalSubscribers > 0 ? $mrr / $totalSubscribers : 0;

        // Subscriber Growth Trend (Last 12 Months)
        $growthData = [];
        for ($i = 11; $i >= 0; $i--) {
            $monthStart = now()->subMonths($i)->startOfMonth();
            $monthEnd = now()->subMonths($i)->endOfMonth();
            $count = UserSubscription::where('started_at', '<=', $monthEnd)->count();
            $growthData[] = [
                'month' => $monthStart->format('M'),
                'count' => $count
            ];
        }

        // Subscription Plans Distribution
        $planDistribution = UserSubscription::whereIn('status', ['active', 'trial'])
            ->with('pricingPlan')
            ->get()
            ->groupBy('pricing_plan_id')
            ->map(function ($subs, $planId) use ($totalSubscribers) {
                $plan = $subs->first()->pricingPlan;
                return [
                    'name' => $plan ? $plan->name : 'N/A',
                    'count' => $subs->count(),
                    'percentage' => $totalSubscribers > 0 ? round(($subs->count() / $totalSubscribers) * 100) : 0
                ];
            })->values()->toArray();

        // Recent Subscriber Activity
        $recentActivity = UserSubscription::with(['user', 'pricingPlan'])
            ->orderBy('created_at', 'desc')
            ->limit(10)
            ->get();

        return view('admin.subscriber-analytics', compact(
            'totalSubscribers',
            'mrr',
            'churnRate',
            'arpu',
            'growthData',
            'planDistribution',
            'recentActivity'
        ));
    }

    /**
     * Show security monitoring page
     */
    public function security()
    {
        // Get security logs
        $securityLogs = $this->getSecurityLogs();

        // Get failed login attempts
        $failedLogins = $this->getFailedLoginAttempts();

        // Get suspicious activities
        $suspiciousActivities = $this->getSuspiciousActivities();

        return view('admin.security.index', compact('securityLogs', 'failedLogins', 'suspiciousActivities'));
    }

    /**
     * Show user activities page
     */
    public function activities()
    {
        return view('admin.activities.index');
    }

    /**
     * Get security data via AJAX
     */
    public function getSecurityDataAjax()
    {
        try {
            // Get security logs
            $securityLogs = $this->getSecurityLogs();

            // Get failed login attempts
            $failedLogins = $this->getFailedLoginAttempts();

            // Get suspicious activities
            $suspiciousActivities = $this->getSuspiciousActivities();

            // Get statistics
            $stats = [
                'total_activities' => is_array($securityLogs) ? count($securityLogs) : $securityLogs->count(),
                'failed_logins' => is_array($failedLogins) ? count($failedLogins) : $failedLogins->count(),
                'suspicious_activities' => is_array($suspiciousActivities) ? count($suspiciousActivities) : $suspiciousActivities->count(),
                'active_threats' => is_array($suspiciousActivities)
                    ? collect($suspiciousActivities)->whereIn('risk', ['high', 'critical'])->count()
                    : $suspiciousActivities->whereIn('risk', ['high', 'critical'])->count(),
            ];

            return response()->json([
                'success' => true,
                'data' => [
                    'securityLogs' => $securityLogs,
                    'failedLogins' => $failedLogins,
                    'suspiciousActivities' => $suspiciousActivities,
                    'stats' => $stats,
                ],
                'timestamp' => now()->toISOString(),
                'formatted_timestamp' => now()->format('M d, Y H:i')
            ]);
        } catch (\Exception $e) {
            Log::error('Security data AJAX error', [
                'error' => $e->getMessage(),
                'admin_id' => Auth::id(),
                'ip' => get_client_ip()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to load security data'
            ], 500);
        }
    }

    /**
     * Show system settings page
     */
    public function settings()
    {
        // Get current system settings
        $settings = $this->getSystemSettings();

        return view('admin.settings.index', compact('settings'));
    }

    /**
     * Update system settings
     */
    public function updateSettings(Request $request)
    {
        $request->validate([
            'site_name' => 'required|string|max:255',
            'maintenance_mode' => 'boolean',
            'registration_enabled' => 'boolean',
            'max_login_attempts' => 'required|integer|min:1|max:10',
        ]);

        // Update settings (you might want to store these in a settings table or config)
        $settings = $request->only(['site_name', 'maintenance_mode', 'registration_enabled', 'max_login_attempts']);

        foreach ($settings as $key => $value) {
            Cache::put("setting.{$key}", $value, now()->addDays(30));
        }

        Log::channel('security')->info('system_settings_updated', [
            'admin_id' => Auth::id(),
            'updated_settings' => array_keys($settings),
            'ip' => get_client_ip(),
            'user_agent' => $request->userAgent(),
            'timestamp' => now()->toISOString()
        ]);

        return redirect()->back()->with('success', 'Settings updated successfully.');
    }

    /**
     * Export users data
     */
    public function exportUsers(Request $request)
    {
        $format = $request->input('format', 'csv');

        $users = User::select('id', 'name', 'email', 'phone', 'created_at', 'email_verified_at', 'suspended_at')
            ->get();

        Log::channel('security')->info('users_data_exported', [
            'admin_id' => Auth::id(),
            'format' => $format,
            'user_count' => $users->count(),
            'ip' => get_client_ip(),
            'user_agent' => $request->userAgent(),
            'timestamp' => now()->toISOString()
        ]);

        if ($format === 'csv') {
            return $this->exportToCsv($users, 'users');
        }

        return $this->exportToJson($users, 'users');
    }

    /**
     * Show the form for creating a new virtual class.
     */
    public function showCreateClassForm()
    {
        // Get available grade levels from DashboardController's private method
        $dashboardController = new DashboardController();
        $levelGroups = $dashboardController->getLevelGroups();
        $gradeLevels = [];
        foreach ($levelGroups as $group) {
            // Handle different group structures (levels vs years)
            if (isset($group['levels'])) {
                foreach ($group['levels'] as $key => $level) {
                    $gradeLevels[$key] = $level['title'];
                }
            } elseif (isset($group['years'])) {
                foreach ($group['years'] as $year) {
                    $gradeLevels[$year['id']] = $year['name'];
                }
            }
        }

        return view('admin.classes.create', compact('gradeLevels'));
    }

    /**
     * Store a newly created virtual class in storage.
     */
    public function createClass(Request $request)
    {
        $request->validate([
            'grade_level' => 'required|string|max:50',
            'topic' => 'nullable|string|max:255',
            'start_time' => 'required|date_format:Y-m-d\TH:i|after_or_equal:now', // Make start_time mandatory and in future/now
            'duration_minutes' => 'required|integer|min:10|max:240', // Make duration mandatory
        ]);

        $roomId = Str::random(10); // Generate unique room ID
        $startTime = Carbon::parse($request->start_time);
        $endTime = $startTime->copy()->addMinutes($request->duration_minutes);

        try {
            $virtualClass = VirtualClass::create([
                'tutor_id' => Auth::id(),
                'grade_level' => $request->grade_level,
                'room_id' => $roomId,
                'topic' => $request->topic,
                'start_time' => $startTime,
                'end_time' => $endTime,
                'is_active' => true, // Set to true, status will be managed by start/end times
                'status' => 'scheduled', // Default status
            ]);

            // Notify students in the specified grade level
            $students = User::where('grade', $request->grade_level)->get();
            Notification::send($students, new ClassStartedNotification($virtualClass));

            Log::channel('security')->info('virtual_class_created', [
                'admin_id' => Auth::id(),
                'room_id' => $roomId,
                'grade_level' => $request->grade_level,
                'topic' => $request->topic,
                'start_time' => $startTime->toDateTimeString(),
                'end_time' => $endTime->toDateTimeString(),
                'ip' => get_client_ip(),
                'user_agent' => $request->userAgent(),
                'timestamp' => now()->toISOString()
            ]);

            return redirect()->route('admin.dashboard')->with('success', 'Virtual class created successfully! Students have been notified.');

        } catch (\Exception $e) {
            Log::error('virtual_class_creation_error', [
                'admin_id' => Auth::id(),
                'error' => $e->getMessage(),
                'request_data' => $request->all(),
                'ip' => get_client_ip(),
                'user_agent' => $request->userAgent(),
                'timestamp' => now()->toISOString()
            ]);
            return back()->with('error', 'Failed to create virtual class. Please try again.')->withInput();
        }
    }

    /**
     * Get dashboard statistics
     */
    private function getDashboardStats()
    {
        // Count online users using Redis, cross-checked against existing non-deleted users
        $onlineUsers = 0;
        try {
            if (class_exists('\Illuminate\Support\Facades\Redis')) {
                $keys = Redis::keys('user:*:last_seen');
                $onlineUserIds = collect($keys)
                    ->map(function ($key) {
                        return preg_match('/user:(\d+):last_seen$/', (string) $key, $matches)
                            ? (int) $matches[1]
                            : null;
                    })
                    ->filter()
                    ->unique()
                    ->values()
                    ->all();

                $onlineUsers = empty($onlineUserIds)
                    ? 0
                    : User::whereIn('id', $onlineUserIds)->count();
            } else {
                throw new \Exception('Redis facade not available');
            }
        } catch (\Exception $e) {
            // Fallback to database if Redis fails
            $onlineUsers = User::where('last_activity_at', '>=', now()->subMinutes(5))->count();
        }

        return [
            'total_users' => User::count(),
            'active_users' => User::whereNull('suspended_at')->count(),
            'online_users' => $onlineUsers,
            'new_users_today' => User::whereDate('created_at', today())->count(),
            'new_users_this_week' => User::whereBetween('created_at', [now()->startOfWeek(), now()->endOfWeek()])->count(),
            'verified_users' => User::whereNotNull('email_verified_at')->count(),
            'suspended_users' => User::whereNotNull('suspended_at')->count(),
            'total_lessons' => Video::count(), // Should be replaced with actual query
            'total_subjects' => Subject::count(),  // Should be replaced with actual query
            'subscription_plans' => $this->getSubscriptionPlansData(),
            'cookie_consents' => $this->getCookieConsentStats(),
        ];
    }

    /**
     * Get subscription plans data for dashboard badges
     */
    private function getSubscriptionPlansData()
    {
        $plans = PricingPlan::active()->whereNotIn('slug', ['school-pro', 'enterprise'])->ordered()->get();

        if ($plans->isEmpty()) {
            // Return sample data if no plans exist in database
            return [
                [
                    'name' => 'Essential',
                    'subscribers' => 180,
                    'revenue' => 9000.00,
                    'color' => 'blue'
                ],
                [
                    'name' => 'Extra Tuition',
                    'subscribers' => 200,
                    'revenue' => 40000.00,
                    'color' => 'green'
                ],
                [
                    'name' => 'Home School',
                    'subscribers' => 70,
                    'revenue' => 14000.00,
                    'color' => 'purple'
                ]
            ];
        }

        $colors = ['blue', 'green', 'purple', 'red', 'yellow', 'indigo', 'pink'];

        return $plans->map(function ($plan, $index) use ($colors) {
            $activeSubscriptions = $plan->activeSubscriptions()->count();
            $totalRevenue = $plan->subscriptions()
                ->where('status', 'active')
                ->sum('amount_paid');

            return [
                'name' => $plan->name,
                'subscribers' => $activeSubscriptions,
                'revenue' => (float) $totalRevenue,
                'color' => $colors[$index % count($colors)]
            ];
        })->toArray();
    }

    /**
     * Get cookie consent statistics for dashboard
     */
    private function getCookieConsentStats()
    {
        try {
            $cookieStats = CookieConsent::getConsentStats();

            return [
                'total_consents' => $cookieStats['total_consents'] ?? 0,
                'recent_consents' => $cookieStats['recent_consents'] ?? 0,
                'unique_ips' => $cookieStats['unique_ips'] ?? 0,
                'analytics_accepted' => ($cookieStats['consent_types']['analytics'] ?? 0),
                'consent_rate' => $cookieStats['total_consents'] > 0
                    ? round(($cookieStats['total_consents'] / User::count()) * 100, 1)
                    : 0,
            ];
        } catch (\Exception $e) {
            // Return default values if there's an error
            return [
                'total_consents' => 0,
                'recent_consents' => 0,
                'unique_ips' => 0,
                'analytics_accepted' => 0,
                'consent_rate' => 0,
            ];
        }
    }

    /**
     * Get recent activities
     */
    private function getRecentActivities()
    {
        return UserActivityService::getRecentActivities(10);
    }

    /**
     * API endpoint for paginated user activities
     */
    public function getUserActivitiesApi(Request $request)
    {
        $request->validate([
            'per_page' => 'nullable|integer|min:10|max:100',
            'user_id' => 'nullable|exists:users,id',
            'type' => 'nullable|string|max:255',
            'ip_address' => 'nullable|ip',
            'date_from' => 'nullable|date',
            'date_to' => 'nullable|date|after_or_equal:date_from',
            'search' => 'nullable|string|max:255',
        ]);

        $filters = $request->only([
            'user_id',
            'type',
            'ip_address',
            'date_from',
            'date_to',
            'search'
        ]);

        $perPage = $request->input('per_page', 20);

        try {
            $activities = UserActivityService::getPaginatedActivities($filters, $perPage);

            // Add formatted timestamps and user info
            $activities->getCollection()->transform(function ($activity) {
                $activity->formatted_created_at = $activity->created_at->format('M d, Y H:i:s');
                $activity->time_ago = $activity->created_at->diffForHumans();
                $activity->user_name = $activity->user->name ?? 'Unknown';
                $activity->user_email = $activity->user->email ?? '';
                return $activity;
            });

            return response()->json([
                'success' => true,
                'data' => $activities,
                'stats' => UserActivityService::getActivityStats(
                    $filters['user_id'] ?? null,
                    30 // Last 30 days
                ),
            ]);

        } catch (\Exception $e) {
            Log::error('User activities API error', [
                'error' => $e->getMessage(),
                'filters' => $filters,
                'admin_id' => Auth::id(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to load user activities',
                'error' => config('app.debug') ? $e->getMessage() : null,
            ], 500);
        }
    }

    /**
     * Get activity statistics for dashboard
     */
    public function getActivityStatsApi(Request $request)
    {
        $request->validate([
            'user_id' => 'nullable|exists:users,id',
            'days' => 'nullable|integer|min:1|max:365',
        ]);

        $userId = $request->input('user_id');
        $days = $request->input('days', 30);

        try {
            $stats = UserActivityService::getActivityStats($userId, $days);

            return response()->json([
                'success' => true,
                'stats' => $stats,
            ]);

        } catch (\Exception $e) {
            Log::error('Activity stats API error', [
                'error' => $e->getMessage(),
                'user_id' => $userId,
                'days' => $days,
                'admin_id' => Auth::id(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to load activity statistics',
            ], 500);
        }
    }

    /**
     * Get system health status
     */
    private function getSystemHealth()
    {
        return [
            'server_status' => 'healthy', // This could be more detailed
            'database_status' => $this->checkDatabaseHealth(),
            'cache_status' => $this->checkCacheHealth(),
            'storage_usage' => $this->checkStorageHealth(),
            'memory_usage' => $this->getMemoryUsage(),
            'cpu_usage' => $this->getCpuUsage(),
            'uptime' => $this->getUptime(),
            'last_backup' => $this->getLastBackup(),
            'queue' => $this->checkQueueHealth(),
        ];
    }

    /**
     * Get popular lessons
     */
    private function getPopularLessons()
    {
        // This would typically come from lesson view tracking
        return [
            ['title' => 'Basic Mathematics', 'views' => 1250, 'level' => 'Primary 1'],
            ['title' => 'English Alphabet', 'views' => 980, 'level' => 'Primary 1'],
            ['title' => 'Algebra Basics', 'views' => 750, 'level' => 'JHS 1'],
            ['title' => 'Grammar Rules', 'views' => 650, 'level' => 'JHS 1'],
        ];
    }

    /**
     * Get user activities
     */
    private function getUserActivities($userId)
    {
        return UserActivityService::getActivitiesByUser($userId, 10);
    }

    /**
     * Get user lesson progress
     */
    private function getUserLessonProgress($userId)
    {
        $allProgress = UserProgress::where('user_id', $userId)->get();

        if ($allProgress->isEmpty()) {
            return [
                'completed_lessons' => 0,
                'total_lessons' => 0,
                'completion_rate' => 0,
                'favorite_subject' => 'N/A',
                'total_watch_time' => '0 minutes'
            ];
        }

        $totalCompleted = $allProgress->sum('completed_lessons');
        $totalLessonsInLevels = $allProgress->sum('total_lessons_in_level');
        $totalSeconds = $allProgress->sum('total_time_spent_seconds');

        // Use weighted average for completion rate or just the overall average
        $avgCompletionRate = $totalLessonsInLevels > 0
            ? round(($totalCompleted / $totalLessonsInLevels) * 100, 1)
            : $allProgress->avg('completion_percentage');

        // Find favorite subject from the most active progress record
        $mostActive = $allProgress->sortByDesc('completed_lessons')->first();
        $favoriteSubject = $mostActive->metadata['favorite_subject'] ?? 'N/A';

        // If still N/A, try to guess from metadata of other records
        if ($favoriteSubject === 'N/A') {
            foreach ($allProgress as $p) {
                if (isset($p->metadata['favorite_subject']) && $p->metadata['favorite_subject'] !== 'N/A') {
                    $favoriteSubject = $p->metadata['favorite_subject'];
                    break;
                }
            }
        }

        // Calculate watch time from seconds
        $hours = floor($totalSeconds / 3600);
        $minutes = floor(($totalSeconds % 3600) / 60);
        $watchTime = $hours > 0 ? "{$hours} hours {$minutes} minutes" : "{$minutes} minutes";

        return [
            'completed_lessons' => $totalCompleted,
            'total_lessons' => $totalLessonsInLevels,
            'completion_rate' => round($avgCompletionRate, 1),
            'favorite_subject' => $favoriteSubject,
            'total_watch_time' => $watchTime
        ];
    }

    /**
     * Get content statistics
     */
    private function getContentStats()
    {
        // This would come from your lessons/content tables
        return [
            'total_lessons' => 150,
            'total_subjects' => 8,
            'total_instructors' => 12,
            'total_watch_time' => '2,500 hours',
            'most_popular_subject' => 'Mathematics',
            'newest_lessons' => 5,
        ];
    }

    /**
     * Get recent content activities
     */
    private function getRecentContentActivities()
    {
        return [
            ['action' => 'lesson_added', 'title' => 'Advanced Calculus', 'instructor' => 'Dr. Frimpong', 'time' => '1 hour ago'],
            ['action' => 'lesson_updated', 'title' => 'Basic Mathematics', 'instructor' => 'Mrs. Asante', 'time' => '3 hours ago'],
            ['action' => 'instructor_added', 'title' => 'New instructor: Prof. Adjei', 'instructor' => 'System', 'time' => '1 day ago'],
        ];
    }

    private function getAnalyticsData()
    {
        return [
            'user_registrations' => $this->getUserRegistrationData(),
            'active_users' => $this->getActiveUserTrendData(),
            'lesson_views' => $this->getLessonViewData(),
            'popular_subjects' => $this->getPopularSubjectsData(),
            'user_engagement' => $this->getUserEngagementData(),
            'ai_tutor_engagement' => $this->getAITutorEngagementData(),
        ];
    }

    /**
     * Get AI Tutor engagement data
     */
    private function getAITutorEngagementData()
    {
        $totalRequests = \App\Models\AgentRequest::count();
        $successfulRequests = \App\Models\AgentRequest::whereIn('status', ['created', 'found_existing'])->count();
        
        $popularTopics = \App\Models\SearchAnalytic::where('domain', 'agent')
            ->orderByDesc('hits')
            ->limit(5)
            ->get()
            ->map(function($analytic) {
                return [
                    'query' => $analytic->query,
                    'hits' => $analytic->hits
                ];
            })
            ->toArray();

        return [
            'total_requests' => $totalRequests,
            'success_rate' => $totalRequests > 0 ? round(($successfulRequests / $totalRequests) * 100) : 0,
            'popular_topics' => $popularTopics,
            'requests_trend' => $this->getAITutorTrendData()
        ];
    }

    /**
     * Get AI Tutor request trend data (last 30 days)
     */
    private function getAITutorTrendData()
    {
        $data = [];
        for ($i = 29; $i >= 0; $i--) {
            $date = now()->subDays($i);
            $count = \App\Models\AgentRequest::whereDate('created_at', $date)->count();
            $data[] = [
                'date' => $date->format('M d'),
                'count' => $count
            ];
        }
        return $data;
    }

    /**
     * Get statistics for feedback submissions
     */
    private function getFeedbackStats()
    {
        return [
            'total' => Feedback::count(),
            'sent' => Feedback::where('status', 'sent')->count(),
            'failed' => Feedback::where('status', 'failed')->count(),
            'pending' => Feedback::where('status', 'pending')->count(),
            'contact_type' => Feedback::where('type', 'contact')->count(),
            'feedback_type' => Feedback::where('type', 'feedback')->count(),
        ];
    }

    /**
     * Get user registration data for charts
     */
    private function getUserRegistrationData()
    {
        $data = [];
        for ($i = 29; $i >= 0; $i--) {
            $date = now()->subDays($i);
            $count = User::whereDate('created_at', $date)->count();
            $data[] = [
                'date' => $date->format('M d'),
                'count' => $count
            ];
        }
        return $data;
    }

    /**
     * Get active user trend data (DAU)
     */
    private function getActiveUserTrendData()
    {
        $data = [];
        for ($i = 29; $i >= 0; $i--) {
            $date = now()->subDays($i);
            $count = UserEngagement::whereDate('created_at', $date)
                ->distinct('user_id')
                ->count();
            $data[] = [
                'date' => $date->format('M d'),
                'count' => $count
            ];
        }
        return $data;
    }

    /**
     * Get lesson view data
     */
    private function getLessonViewData()
    {
        // Get top 5 subjects by video views
        return Subject::withSum('primaryVideos as total_views', 'views')
            ->orderByDesc('total_views')
            ->limit(5)
            ->get()
            ->map(function ($subject) {
                return [
                    'subject' => $subject->name,
                    'views' => $subject->total_views ?? 0
                ];
            })
            ->toArray();
    }

    /**
     * Get popular subjects data
     */
    private function getPopularSubjectsData()
    {
        $subjects = Subject::withSum('primaryVideos as total_views', 'views')
            ->orderByDesc('total_views')
            ->get();

        $grandTotalViews = $subjects->sum('total_views');

        if ($grandTotalViews <= 0) {
            return [
                ['name' => 'General', 'percentage' => 100]
            ];
        }

        return $subjects->take(4)->map(function ($subject) use ($grandTotalViews) {
            return [
                'name' => $subject->name,
                'percentage' => round(($subject->total_views / $grandTotalViews) * 100)
            ];
        })->toArray();
    }

    /**
     * Get user engagement data
     */
    private function getUserEngagementData()
    {
        $totalUsers = User::count();
        if ($totalUsers <= 0) {
            $totalUsers = 1;
        }

        // DAU: Active in last 24h
        $dau = UserEngagement::where('created_at', '>=', now()->subDay())
            ->distinct('user_id')
            ->count();

        // WAU: Active in last 7 days
        $wau = UserEngagement::where('created_at', '>=', now()->subDays(7))
            ->distinct('user_id')
            ->count();

        // Lesson Completion Rate
        $totalLessonsStarted = LessonCompletion::count();
        $lessonsCompleted = LessonCompletion::where('fully_completed', true)->count();
        $completionRate = $totalLessonsStarted > 0 ? ($lessonsCompleted / $totalLessonsStarted) * 100 : 0;

        // Quiz Pass Rate
        $totalQuizAttempts = QuizAttempt::count();
        $quizzesPassed = QuizAttempt::where('passed', true)->count();
        $passRate = $totalQuizAttempts > 0 ? ($quizzesPassed / $totalQuizAttempts) * 100 : 0;

        return [
            ['label' => 'Daily Active Users', 'value' => round(($dau / $totalUsers) * 100)],
            ['label' => 'Weekly Active Users', 'value' => round(($wau / $totalUsers) * 100)],
            ['label' => 'Lesson Completion Rate', 'value' => round($completionRate)],
            ['label' => 'Quiz Pass Rate', 'value' => round($passRate)],
        ];
    }

    /**
     * Get security logs
     */
    private function getSecurityLogs()
    {
        // Get real activity logs from database
        $logs = ActivityLog::with('user')
            ->orderBy('created_at', 'desc')
            ->limit(50)
            ->get();

        return $logs->map(function ($log) {
            return [
                'level' => $log->level,
                'message' => $log->description,
                'ip' => $log->ip_address,
                'time' => $log->created_at->diffForHumans(),
                'user' => $log->user ? $log->user->name : 'System',
                'action' => $log->action,
            ];
        })->toArray();
    }

    /**
     * Get failed login attempts
     */
    private function getFailedLoginAttempts()
    {
        return ActivityLog::whereIn('action', [
                'failed_login', 
                'user_not_found', 
                'rate_limit_exceeded', 
                'login_rate_limit_exceeded'
            ])
            ->where('created_at', '>=', now()->subDays(7))
            ->selectRaw('user_email as email, ip_address as ip, COUNT(*) as attempts, MAX(created_at) as last_attempt')
            ->groupBy('user_email', 'ip_address')
            ->orderByDesc('last_attempt')
            ->limit(10)
            ->get()
            ->map(function ($attempt) {
                return [
                    'email' => $attempt->email ?? 'Unknown',
                    'ip' => $attempt->ip,
                    'attempts' => $attempt->attempts,
                    'last_attempt' => Carbon::parse($attempt->last_attempt)->diffForHumans()
                ];
            })
            ->toArray();
    }

    /**
     * Get suspicious activities
     */
    private function getSuspiciousActivities()
    {
        $suspiciousActivities = [];

        // Check for users with multiple IP addresses in short time
        $multiIpUsers = ActivityLog::where('action', 'login')
            ->where('created_at', '>=', now()->subHours(24))
            ->selectRaw('user_id, user_email, COUNT(DISTINCT ip_address) as ip_count')
            ->groupBy('user_id', 'user_email')
            ->having('ip_count', '>', 2)
            ->get();

        foreach ($multiIpUsers as $user) {
            $suspiciousActivities[] = [
                'type' => 'Multiple IPs',
                'user' => $user->user_email ?? 'Unknown',
                'description' => "Login from {$user->ip_count} different IP addresses in 24 hours",
                'risk' => 'high',
            ];
        }

        // Check for rapid failed login attempts
        $rapidAttempts = ActivityLog::where('action', 'failed_login')
            ->where('created_at', '>=', now()->subHours(1))
            ->selectRaw('ip_address, COUNT(*) as attempt_count, MIN(created_at) as first_attempt, MAX(created_at) as last_attempt')
            ->groupBy('ip_address')
            ->having('attempt_count', '>', 10)
            ->get();

        foreach ($rapidAttempts as $attempt) {
            $duration = $attempt->first_attempt->diffInMinutes($attempt->last_attempt);
            $rate = $duration > 0 ? $attempt->attempt_count / $duration : $attempt->attempt_count;

            if ($rate > 5) { // More than 5 attempts per minute
                $suspiciousActivities[] = [
                    'type' => 'Rapid Failed Logins',
                    'user' => $attempt->ip_address,
                    'description' => "{$attempt->attempt_count} failed login attempts in {$duration} minutes",
                    'risk' => 'high',
                ];
            }
        }

        // Check for unusual login times (if we had user timezone data)
        // This would require additional user profile data

        return array_slice($suspiciousActivities, 0, 10); // Limit to 10 most recent
    }

    /**
     * Get system settings
     */
    private function getSystemSettings()
    {
        return [
            'site_name' => Cache::get('setting.site_name', 'DigiLearn'),
            'maintenance_mode' => Cache::get('setting.maintenance_mode', false),
            'registration_enabled' => Cache::get('setting.registration_enabled', true),
            'max_login_attempts' => Cache::get('setting.max_login_attempts', 5),
        ];
    }

    /**
     * Check database health
     */
    private function checkDatabaseHealth()
    {
        try {
            DB::connection()->getPdo();
            return ['status' => 'healthy', 'message' => 'Database connection successful'];
        } catch (\Exception $e) {
            return ['status' => 'error', 'message' => 'Database connection failed'];
        }
    }

    /**
     * Check cache health
     */
    private function checkCacheHealth()
    {
        try {
            Cache::put('health_check', 'test', 60);
            $value = Cache::get('health_check');
            return ['status' => $value === 'test' ? 'healthy' : 'error', 'message' => 'Cache is working'];
        } catch (\Exception $e) {
            return ['status' => 'error', 'message' => 'Cache connection failed'];
        }
    }

    /**
     * Check storage health
     */
    private function checkStorageHealth()
    {
        try {
            // Get default storage monitoring settings
            $settings = StorageMonitoringSetting::active()->default()->first();

            if (!$settings) {
                // Fallback to basic check if no settings configured
                return $this->basicStorageCheck();
            }

            $monitoredPaths = $settings->monitored_paths ?? [storage_path()];
            $totalUsage = 0;
            $totalCapacity = 0;
            $issues = [];

            foreach ($monitoredPaths as $path) {
                $storageInfo = $this->getStorageInfo($path);

                if ($storageInfo) {
                    $totalUsage += $storageInfo['used_space_bytes'];
                    $totalCapacity += $storageInfo['total_space_bytes'];

                    // Check for alerts
                    $alertType = $settings->getAlertLevel($storageInfo['usage_percentage']);
                    if ($alertType) {
                        // Check throttling
                        if (!$settings->shouldThrottleAlert($alertType, $path)) {
                            $this->sendStorageAlert($settings, $alertType, $path, $storageInfo);
                            $issues[] = "Path {$path}: {$alertType} alert triggered";
                        }
                    }
                }
            }

            if ($totalCapacity > 0) {
                $overallUsage = round(($totalUsage / $totalCapacity) * 100, 2);
                $status = $this->getStorageStatus($overallUsage);

                return [
                    'status' => $status,
                    'used_percentage' => $overallUsage . '%',
                    'message' => "Storage {$overallUsage}% used" . (!empty($issues) ? ' - ' . implode(', ', $issues) : ''),
                    'total_used' => $this->formatBytes($totalUsage),
                    'total_capacity' => $this->formatBytes($totalCapacity),
                    'issues' => $issues
                ];
            }

            return $this->basicStorageCheck();

        } catch (\Exception $e) {
            Log::error('Storage health check failed', ['error' => $e->getMessage()]);
            return [
                'status' => 'error',
                'used_percentage' => 'N/A',
                'message' => 'Unable to check storage health'
            ];
        }
    }

    /**
     * Basic storage check fallback
     */
    private function basicStorageCheck()
    {
        $freeSpace = disk_free_space(storage_path());
        $totalSpace = disk_total_space(storage_path());
        $usedPercentage = (($totalSpace - $freeSpace) / $totalSpace) * 100;
        $usedPercentage = round($usedPercentage, 2);

        // Legacy alert check
        if ($usedPercentage >= 85) {
            $this->sendStorageAlertNotification($usedPercentage, $this->formatBytes($totalSpace - $freeSpace), $this->formatBytes($totalSpace));
        }

        return [
            'status' => $usedPercentage < 90 ? 'healthy' : 'warning',
            'used_percentage' => $usedPercentage . '%',
            'message' => "Storage {$usedPercentage}% used"
        ];
    }

    /**
     * Get storage information for a path
     */
    private function getStorageInfo(string $path): ?array
    {
        try {
            $totalSpace = disk_total_space($path);
            $freeSpace = disk_free_space($path);

            if ($totalSpace === false || $freeSpace === false || $totalSpace == 0) {
                return null;
            }

            $usedSpace = $totalSpace - $freeSpace;
            $usagePercentage = round(($usedSpace / $totalSpace) * 100, 2);

            return [
                'total_space_bytes' => $totalSpace,
                'used_space_bytes' => $usedSpace,
                'free_space_bytes' => $freeSpace,
                'usage_percentage' => $usagePercentage
            ];
        } catch (\Exception $e) {
            return null;
        }
    }

    /**
     * Get storage status based on usage percentage
     */
    private function getStorageStatus(float $percentage): string
    {
        if ($percentage >= 98)
            return 'critical';
        if ($percentage >= 95)
            return 'warning';
        if ($percentage >= 90)
            return 'caution';
        return 'healthy';
    }

    /**
     * Send storage alert using new system
     */
    private function sendStorageAlert(StorageMonitoringSetting $settings, string $alertType, string $path, array $storageInfo)
    {
        try {
            $adminUsers = User::where('is_admin', true)->get();

            if ($adminUsers->isEmpty()) {
                Log::warning('No admin users found to send storage alert');
                return;
            }

            $notification = new StorageAlertNotification(
                $storageInfo['usage_percentage'],
                $this->formatBytes($storageInfo['used_space_bytes']),
                $this->formatBytes($storageInfo['total_space_bytes']),
                $alertType,
                $path
            );

            $this->notificationService->sendToUsers($adminUsers, $notification, ['database', 'mail']);

            // Record the alert
            StorageAlert::create([
                'alert_type' => $alertType,
                'path' => $path,
                'usage_percentage' => $storageInfo['usage_percentage'],
                'used_space_bytes' => $storageInfo['used_space_bytes'],
                'total_space_bytes' => $storageInfo['total_space_bytes'],
                'admin_users_notified' => $adminUsers->pluck('id')->toArray(),
                'alert_sent_at' => now()
            ]);

            Log::info("Storage alert sent: {$alertType} for {$path}", [
                'usage_percentage' => $storageInfo['usage_percentage'],
                'admin_count' => $adminUsers->count()
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to send storage alert', [
                'alert_type' => $alertType,
                'path' => $path,
                'error' => $e->getMessage()
            ]);
        }
    }

    /**
     * Check queue health
     */
    private function checkQueueHealth()
    {
        // This is a basic check - you might want to implement more sophisticated queue monitoring
        return ['status' => 'healthy', 'message' => 'Queue system operational'];
    }

    /**
     * Send storage alert notification to all admin users
     */
    private function sendStorageAlertNotification(float $usagePercentage, string $usedSpace, string $totalSpace)
    {
        try {
            // Get all admin users
            $adminUsers = User::where('is_admin', true)->get();

            if ($adminUsers->isEmpty()) {
                Log::warning('No admin users found to send storage alert notification');
                return;
            }

            // Create and send notification
            $notification = new StorageAlertNotification(
                $usagePercentage,
                $usedSpace,
                $totalSpace
            );

            $this->notificationService->sendToUsers($adminUsers, $notification, ['database', 'mail']);

            Log::info('Storage alert notification sent', [
                'usage_percentage' => $usagePercentage,
                'used_space' => $usedSpace,
                'total_space' => $totalSpace,
                'admin_count' => $adminUsers->count()
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to send storage alert notification', [
                'error' => $e->getMessage(),
                'usage_percentage' => $usagePercentage
            ]);
        }
    }

    /**
     * Format bytes into human readable format
     */
    private function formatBytes($bytes)
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $bytes = max($bytes, 0);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);
        $bytes /= (1 << (10 * $pow));

        return round($bytes, 2) . ' ' . $units[$pow];
    }

    /**
     * Export data to CSV
     */
    private function exportToCsv($data, $filename)
    {
        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => "attachment; filename=\"{$filename}_" . date('Y-m-d') . ".csv\"",
        ];

        $callback = function () use ($data) {
            $file = fopen('php://output', 'w');

            if ($data->isNotEmpty()) {
                $first = $data->first();
                // If it's an object with toArray, call it; otherwise it might already be an array
                $firstRow = is_object($first) && method_exists($first, 'toArray') ? $first->toArray() : (array) $first;
                fputcsv($file, array_keys($firstRow));

                foreach ($data as $row) {
                    $rowArr = is_object($row) && method_exists($row, 'toArray') ? $row->toArray() : (array) $row;
                    fputcsv($file, $rowArr);
                }
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Export data to JSON
     */
    private function exportToJson($data, $filename)
    {
        $headers = [
            'Content-Type' => 'application/json',
            'Content-Disposition' => "attachment; filename=\"{$filename}_" . date('Y-m-d') . ".json\"",
        ];

        return response()->json($data, 200, $headers);
    }

    /**
     * Get memory usage percentage
     */
    private function getMemoryUsage()
    {
        // Linux only: get memory info from /proc/meminfo
        if (file_exists('/proc/meminfo')) {
            $meminfo = file_get_contents('/proc/meminfo');
            preg_match('/MemTotal:\s+(\d+) kB/', $meminfo, $total);
            preg_match('/MemAvailable:\s+(\d+) kB/', $meminfo, $available);

            if ($total && $available) {
                $used = $total[1] - $available[1];
                $percent = ($used / $total[1]) * 100;
                return round($percent, 2) . '%';
            }
        }
        return 'N/A';
    }

    /**
     * Get CPU usage percentage
     */
    private function getCpuUsage()
    {
        $stat1 = file_get_contents('/proc/stat');
        usleep(100000); // 0.1 second
        $stat2 = file_get_contents('/proc/stat');

        $cpu1 = explode(" ", preg_replace("!cpu +!", "", explode("\n", $stat1)[0]));
        $cpu2 = explode(" ", preg_replace("!cpu +!", "", explode("\n", $stat2)[0]));

        $dif = array_map(function ($a, $b) {
            return $b - $a;
        }, $cpu1, $cpu2);
        $total = array_sum($dif);
        $cpu = $total > 0 ? (1 - ($dif[3] / $total)) * 100 : 0;

        return round($cpu, 2) . '%';
    }

    /**
     * Get system uptime
     */
    private function getUptime()
    {
        if (file_exists('/proc/uptime')) {
            $uptime = (int) explode(' ', file_get_contents('/proc/uptime'))[0];
            $days = floor($uptime / 86400);
            $hours = floor(($uptime % 86400) / 3600);
            $minutes = floor(($uptime % 3600) / 60);
            return "{$days}d {$hours}h {$minutes}m";
        }
        return 'N/A';
    }

    /**
     * Get last backup time
     */
    private function getLastBackup()
    {
        $backupDir = storage_path('app/backups');
        if (is_dir($backupDir)) {
            $files = glob($backupDir . '/*');
            if ($files) {
                $lastBackup = max(array_map('filemtime', $files));
                return date('Y-m-d H:i:s', $lastBackup);
            }
        }
        return 'No backup found';
    }

    public function showCredentials()
    {
        $recoveryCodes = SuperuserRecoveryCode::where('user_id', Auth::id())
            ->get()
            ->pluck('code');

        return view('admin.credentials', [
            'recoveryCodes' => $recoveryCodes
        ]);
    }

    public function updateCredentials(Request $request)
    {
        $user = User::find(Auth::id());
        $data = $request->validate([
            'email' => 'nullable|email|unique:users,email,' . $user->id,
            'current_password' => 'required_with:new_password',
            'new_password' => 'nullable|min:8|confirmed'
        ]);

        // Validate current password
        if (
            $request->has('current_password') &&
            !Hash::check($request->current_password, $user->password)
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Current password is incorrect'
            ]);
        }

        // Update email if provided
        if ($request->filled('email')) {
            $user->email = $request->email;
        }

        // Update password if provided
        if ($request->filled('new_password')) {
            $user->password = Hash::make($request->new_password);
        }

        $user->save();

        return response()->json([
            'success' => true,
            'new_email' => $user->email
        ]);
    }

    public function generateRecoveryCodes()
    {
        $user = Auth::user();

        // Delete old codes
        SuperuserRecoveryCode::where('user_id', $user->id)->delete();

        // Generate new codes
        $codes = [];
        for ($i = 0; $i < 8; $i++) {
            $code = Str::random(8) . '-' . Str::random(8);
            SuperuserRecoveryCode::create([
                'user_id' => $user->id,
                'code' => $code
            ]);
            $codes[] = $code;
        }

        return response()->json(['success' => true]);
    }

    // Content Management - Videos
    public function indexVideos(Request $request)
    {
        $query = Video::with(['uploader:id,name,email,avatar']);

        if ($request->has('search')) {
            $query->where('title', 'like', '%' . $request->search . '%')
                ->orWhere('description', 'like', '%' . $request->search . '%');
        }

        if ($request->has('grade_level') && $request->grade_level != '') {
            $query->where('grade_level', $request->grade_level);
        }

        if ($request->has('difficulty_level') && $request->difficulty_level != '') {
            $query->where('difficulty_level', $request->difficulty_level);
        }

        if ($request->has('is_featured') && $request->is_featured != '') {
            $query->where('is_featured', filter_var($request->is_featured, FILTER_VALIDATE_BOOLEAN));
        }

        if ($request->has('upload_date') && $request->upload_date != '') {
            $query->whereDate('created_at', $request->upload_date);
        }

        $videos = $query->orderBy('created_at', 'desc')->paginate(10);

        $gradeLevels = Level::orderBy('id')->pluck('title')->toArray(); // Example grades
        $quizzes = Quiz::all(); // For associating quizzes

        // Get pending videos for review section
        $pendingVideos = Video::pending()
            ->with(['uploader:id,name,email'])
            ->orderBy('created_at', 'asc')
            ->get();

        // Video statistics
        $totalVideos = Video::count();
        $pendingCount = Video::pending()->count();
        $approvedCount = Video::approved()->count();
        $rejectedCount = Video::where('status', 'rejected')->count();
        $mostWatchedVideo = Video::orderBy('views', 'desc')->first();
        $averageDurationSeconds = Video::avg('duration_seconds');
        $averageDuration = $averageDurationSeconds ? gmdate("H:i:s", $averageDurationSeconds) : '00:00:00';

        // Check for expired temp files
        $expiredVideos = Video::where('temp_expires_at', '<', now())
            ->whereNotNull('temp_file_path')
            ->count();

        return view('admin.content.videos.index', compact(
            'videos',
            'pendingVideos',
            'gradeLevels',
            'totalVideos',
            'pendingCount',
            'approvedCount',
            'rejectedCount',
            'expiredVideos',
            'mostWatchedVideo',
            'averageDuration',
            'quizzes'
        ));
    }

    public function storeVideo(Request $request)
    {
        // Check temporary video limit
        $pendingCount = Video::pending()->count();
        $maxTempVideos = (int) config('services.vimeo.max_temp_videos', 10);

        if ($pendingCount >= $maxTempVideos) {
            return back()->withErrors([
                'video_file' => "Maximum number of pending videos ({$maxTempVideos}) reached. Please review existing videos first."
            ]);
        }

        $request->validate([
            'title' => 'required|string|max:255',
            'video_file' => 'required|file|mimes:mp4,mov,avi,wmv|max:600000', // Max 600MB
            'thumbnail_file' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048', // Max 2MB
            'document_file' => 'nullable|file|mimes:pdf,doc,docx,ppt,pptx|max:10240', // Max 10MB
            'grade_level' => 'nullable|string|max:255',
            'subject_id' => 'nullable|exists:subjects,id',
            'description' => 'nullable|string',
            'is_featured' => 'boolean',
        ]);

        // Store video temporarily
        $tempVideoPath = $request->file('video_file')->store('temp_videos', 'public');
        $thumbnailPath = null;
        if ($request->hasFile('thumbnail_file')) {
            $thumbnailPath = $this->imageOptimizer->storeThumbnail($request->file('thumbnail_file'));
        }

        // Get file size
        $fileSize = $request->file('video_file')->getSize();

        // Calculate expiry time
        $expiryHours = (int) config('services.vimeo.temp_expiry_hours', 72);
        $tempExpiresAt = now()->addHours($expiryHours);

        // Get the absolute path for FFmpeg
        $absolutePath = Storage::disk('public')->path($tempVideoPath);

        // Calculate real duration using VideoDurationService
        $durationService = app(\App\Services\VideoDurationService::class);
        $durationSeconds = $durationService->getDuration($absolutePath);

        // Handle document upload
        $documentPath = null;
        if ($request->hasFile('document_file')) {
            $documentPath = $request->file('document_file')->store('documents', 'public');
        }

        $video = Video::create([
            'title' => $request->title,
            'video_path' => null, // Will be set after Vimeo upload
            'temp_file_path' => $tempVideoPath,
            'temp_expires_at' => $tempExpiresAt,
            'thumbnail_path' => $thumbnailPath,
            'grade_level' => $request->grade_level,
            'subject_id' => $request->subject_id,
            'duration_seconds' => $durationSeconds,
            'file_size_bytes' => $fileSize,
            'description' => $request->description,
            'is_featured' => $request->has('is_featured'),
            'status' => 'pending', // Set to pending for review
            'uploaded_by' => Auth::id(),
            'uploader_ip' => get_client_ip(),
            'uploader_user_agent' => $request->userAgent(),
            'views' => 0,
            'document_path' => $documentPath,
        ]);

        // Sync levels
        if ($request->has('level_ids')) {
            $video->syncLevels((array) $request->input('level_ids'));
        } elseif ($request->filled('grade_level')) {
            $matchedLvl = Level::where('title', $request->grade_level)->orWhere('slug', $request->grade_level)->first();
            if ($matchedLvl) {
                $video->syncLevels([$matchedLvl->id]);
            }
        }

        // Handle quiz association
        if ($request->filled('quiz_id')) {
            $video->quiz_id = $request->quiz_id;
            $video->save();
        }

        // Save document path and create synced Document record if uploaded
        if ($documentPath) {
            $video->document_path = $documentPath;
            $video->save();

            $fileExtension = strtolower(pathinfo($documentPath, PATHINFO_EXTENSION));
            $docRecord = Document::updateOrCreate(
                ['video_id' => $video->id],
                [
                    'title' => $video->title . ' Slides',
                    'file_path' => $documentPath,
                    'grade_level' => $video->grade_level,
                    'description' => 'Presentation slides for ' . $video->title,
                    'uploaded_by' => Auth::id(),
                    'file_type' => in_array($fileExtension, ['ppt', 'pptx']) ? 'ppt' : 'pdf',
                    'file_size_bytes' => Storage::disk('public')->size($documentPath),
                ]
            );

            if ($video->levels()->exists()) {
                $docRecord->syncLevels($video->levels()->pluck('levels.id')->toArray());
            }
        }

        return redirect()->route('admin.contents.index')->with('success', 'Video uploaded successfully and is pending review!');
    }

    public function editVideo(Video $video)
    {
        $gradeLevels = Level::orderBy('id')->pluck('title')->toArray();
        $video->setAttribute('seo_url', $video->seo_url); // Ensure seo_url is included in the JSON response
        return response()->json($video); // Return JSON for modal
    }

    public function updateVideo(Request $request, Video $video)
    {
        $request->validate([
            'title' => 'required|string|max:255',
            'video_file' => 'nullable|file|mimes:mp4,mov,avi,wmv|max:600000',
            'thumbnail_file' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
            'document_file' => 'nullable|file|mimes:pdf,doc,docx,ppt,pptx|max:10240', // Max 10MB
            'grade_level' => 'nullable|string|max:255',
            'description' => 'nullable|string',
            'is_featured' => 'boolean',
        ]);

        if ($request->hasFile('video_file')) {
            if ($video->video_path) {
                Storage::disk('public')->delete($video->video_path);
            }
            $video->video_path = $request->file('video_file')->store('videos', 'public');
        }

        if ($request->hasFile('thumbnail_file')) {
            if ($video->thumbnail_path) {
                Storage::disk('public')->delete($video->thumbnail_path);
            }
            $video->thumbnail_path = $this->imageOptimizer->storeThumbnail($request->file('thumbnail_file'));
        }

        // Handle document/slides upload
        if ($request->hasFile('document_file')) {
            // Delete old slides file from storage if it exists
            if ($video->document_path && Storage::disk('public')->exists($video->document_path)) {
                Storage::disk('public')->delete($video->document_path);
            }
            $video->document_path = $request->file('document_file')->store('documents', 'public');
        } elseif ($request->boolean('delete_document')) {
            // Delete slides file and clean path
            if ($video->document_path && Storage::disk('public')->exists($video->document_path)) {
                Storage::disk('public')->delete($video->document_path);
            }
            $video->document_path = null;
        }

        // Handle quiz association
        if ($request->filled('quiz_id')) {
            $video->quiz_id = $request->quiz_id;
        } else {
            $video->quiz_id = null;
        }

        $video->title = $request->title;
        $video->grade_level = $request->grade_level;
        $video->description = $request->description;
        $video->is_featured = $request->has('is_featured');
        $video->save();

        // Sync levels
        if ($request->has('level_ids')) {
            $video->syncLevels((array) $request->input('level_ids'));
        } elseif ($request->filled('grade_level')) {
            $matchedLvl = Level::where('title', $request->grade_level)->orWhere('slug', $request->grade_level)->first();
            if ($matchedLvl) {
                $video->syncLevels([$matchedLvl->id]);
            }
        }

        // Sync corresponding Document model record
        if ($video->document_path) {
            $fileExtension = strtolower(pathinfo($video->document_path, PATHINFO_EXTENSION));
            Document::updateOrCreate(
                ['video_id' => $video->id],
                [
                    'title' => $video->title . ' Slides',
                    'file_path' => $video->document_path,
                    'grade_level' => $video->grade_level,
                    'description' => 'Presentation slides for ' . $video->title,
                    'uploaded_by' => Auth::id(),
                    'file_type' => in_array($fileExtension, ['ppt', 'pptx']) ? 'ppt' : 'pdf',
                    'file_size_bytes' => Storage::disk('public')->exists($video->document_path)
                        ? Storage::disk('public')->size($video->document_path)
                        : 0,
                ]
            );
        } else {
            // If slides were removed or not present, clean up the Document table record
            Document::where('video_id', $video->id)->delete();
        }

        return redirect()->route('admin.contents.index')->with('success', 'Video updated successfully!');
    }

    public function destroyVideo(Video $video, $deleteRelated = true)
    {
        // Delete from Vimeo if the source is Vimeo
        if ($video->video_source === 'vimeo' && $video->vimeo_id) {
            try {
                $vimeoService = new \App\Services\VimeoService();
                $vimeoService->deleteVideo($video->vimeo_id);
                Log::info('Successfully deleted video from Vimeo during destroyVideo', [
                    'video_id' => $video->id,
                    'vimeo_id' => $video->vimeo_id
                ]);
            } catch (\Exception $e) {
                Log::error('Failed to delete video from Vimeo during destroyVideo', [
                    'video_id' => $video->id,
                    'vimeo_id' => $video->vimeo_id,
                    'error' => $e->getMessage()
                ]);
            }
        }

        if ($deleteRelated) {
            // Delete related documents and their files
            foreach ($video->documents as $document) {
                if ($document->file_path && Storage::disk('public')->exists($document->file_path)) {
                    Storage::disk('public')->delete($document->file_path);
                }
                $document->delete();
            }

            // Delete related quizzes
            foreach ($video->quizzes as $quiz) {
                $quiz->delete();
            }

            // Handle single standalone quiz if attached
            if ($video->quiz) {
                $video->quiz->delete();
            }

            // Safely delete all associated files for the video itself
            $video->deleteFiles();
            $video->delete();
        } else {
            // Only delete video files/urls, keep as video-less lesson
            $disk = Storage::disk('public');
            if ($video->video_path && $disk->exists($video->video_path)) {
                $disk->delete($video->video_path);
            }
            if ($video->temp_file_path && $disk->exists($video->temp_file_path)) {
                $disk->delete($video->temp_file_path);
            }
            $video->video_path = null;
            $video->temp_file_path = null;
            $video->video_source = 'none';
            $video->vimeo_id = null;
            $video->external_video_id = null;
            $video->mux_playback_id = null;
            $video->mux_asset_id = null;
            $video->duration = 0;
            $video->duration_formatted = '00:00:00';
            $video->save();
        }

        return redirect()->route('admin.contents.index')->with('success', 'Video deleted successfully!');
    }

    public function toggleVideoFeature(Video $video)
    {
        $video->is_featured = !$video->is_featured;
        $video->save();

        return back()->with('success', 'Video feature status updated.');
    }

    /**
     * Approve video and upload to Vimeo
     */
    public function approveVideo(Request $request, $id)
    {
        $video = Video::findOrFail($id);

        if ($video->status === 'approved') {
            Log::warning('Video approval attempted on already approved video', ['video_id' => $video->id, 'status' => $video->status]);
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'error' => 'Video is already approved.'], 400);
            }
            return back()->withErrors(['error' => 'Video is already approved.']);
        }

        try {
            Log::info('Starting video approval process', ['video_id' => $video->id, 'title' => $video->title]);

            // Set status to processing
            $video->update([
                'status' => 'processing',
                'reviewed_by' => Auth::id(),
                'reviewed_at' => now(),
                'review_notes' => $request->input('review_notes')
            ]);

            // Resolve temporary file path
            $tempFilePath = null;
            if ($video->temp_file_path) {
                $checkPath1 = storage_path('app/public/' . ltrim($video->temp_file_path, '/'));
                $checkPath2 = storage_path('app/' . ltrim($video->temp_file_path, '/'));
                if (file_exists($checkPath1)) {
                    $tempFilePath = $checkPath1;
                } elseif (file_exists($checkPath2)) {
                    $tempFilePath = $checkPath2;
                }
            }

            // Check if temporary file exists
            if (!$tempFilePath) {
                Log::error('Temporary file issue', [
                    'video_id' => $video->id,
                    'temp_file_path' => $video->temp_file_path,
                ]);

                $video->update([
                    'status' => 'rejected',
                    'review_notes' => 'Temporary video file not found on server'
                ]);
                if ($request->expectsJson()) {
                    return response()->json(['success' => false, 'error' => 'Temporary video file not found on server. Please re-upload the video.'], 400);
                }
                return back()->withErrors(['error' => 'Temporary video file not found on server. Please re-upload the video.']);
            }

            // Check file size and permissions
            $fileSize = filesize($tempFilePath);
            Log::info('File details', [
                'video_id' => $video->id,
                'file_size' => $fileSize,
                'is_readable' => is_readable($tempFilePath)
            ]);

            // Determine upload destination based on video_source or upload_destination
            $uploadDestination = $video->video_source ?? 'mux'; // Default to Mux if not specified

            Log::info('Video upload destination determined', [
                'video_id' => $video->id,
                'upload_destination' => $uploadDestination
            ]);

            if ($uploadDestination === 'vimeo') {
                // Upload to Vimeo
                $vimeoService = new VimeoService();

                Log::info('Calling VimeoService uploadVideo', [
                    'video_id' => $video->id,
                    'file_path' => $video->temp_file_path,
                    'title' => $video->title
                ]);

                $result = $vimeoService->uploadVideo(
                    $video->temp_file_path,
                    $video->title,
                    $video->description,
                    Auth::id(),
                    'video_' . $video->id
                );

                Log::info('Vimeo upload result', ['video_id' => $video->id, 'result' => $result]);

                if ($result['success']) {
                    // Update video with Vimeo information
                    $video->update([
                        'video_source' => 'vimeo',
                        'vimeo_id' => $result['video_id'],
                        'vimeo_embed_url' => $result['embed_url'],
                        'status' => 'approved',
                        'video_path' => null, // Clear local path since it's now on Vimeo
                    ]);

                    // Clean up temporary file
                    if ($video->temp_file_path) {
                        Storage::disk('public')->delete($video->temp_file_path);
                        $video->update(['temp_file_path' => null, 'temp_expires_at' => null]);
                    }

                    Log::info('Video approved and uploaded to Vimeo successfully', [
                        'video_id' => $video->id,
                        'vimeo_id' => $result['video_id']
                    ]);

                    if ($request->expectsJson()) {
                        return response()->json(['success' => true, 'message' => 'Video approved and uploaded to Vimeo successfully!']);
                    }
                    return back()->with('success', 'Video approved and uploaded to Vimeo successfully!');
                } else {
                    Log::error('Vimeo upload failed', [
                        'video_id' => $video->id,
                        'error' => $result['error'] ?? 'Unknown error'
                    ]);

                    $video->update(['status' => 'pending']);
                    if ($request->expectsJson()) {
                        return response()->json(['success' => false, 'error' => 'Failed to upload to Vimeo: ' . ($result['error'] ?? 'Unknown error')], 500);
                    }
                    return back()->withErrors(['error' => 'Failed to upload to Vimeo: ' . ($result['error'] ?? 'Unknown error')]);
                }
            } else {
                // Upload to Mux (existing logic)
                $muxService = new \App\Services\MuxService();

                Log::info('Calling MuxService uploadVideo', [
                    'video_id' => $video->id,
                    'file_path' => $video->temp_file_path,
                    'title' => $video->title
                ]);

                $result = $muxService->uploadVideo(
                    $video->temp_file_path,
                    $video->title,
                    $video->description
                );

                Log::info('Mux upload result', ['video_id' => $video->id, 'result' => $result]);

                if ($result['success']) {
                    // Update video with Mux information
                    $video->update([
                        'mux_asset_id' => $result['asset_id'] ?? null,
                        'mux_playback_id' => $result['playback_id'] ?? null,
                        'status' => 'approved',
                        'video_path' => null, // Clear local path since it's now on Mux
                    ]);

                    // Clean up temporary file
                    if ($video->temp_file_path) {
                        Storage::disk('public')->delete($video->temp_file_path);
                        $video->update(['temp_file_path' => null, 'temp_expires_at' => null]);
                    }

                    Log::info('Video approved and uploaded to Mux successfully', [
                        'video_id' => $video->id,
                        'mux_asset_id' => $result['asset_id'] ?? null
                    ]);

                    // Send notification to all users about new video
                    try {
                        $this->notificationService->notifyNewVideo($video);
                    } catch (\Exception $e) {
                        Log::error('Failed to send new video notification', [
                            'video_id' => $video->id,
                            'error' => $e->getMessage()
                        ]);
                    }

                    if ($request->expectsJson()) {
                        return response()->json(['success' => true, 'message' => 'Video approved and uploaded to Mux successfully!']);
                    }
                    return back()->with('success', 'Video approved and uploaded to Mux successfully!');
                } else {
                    Log::error('Mux upload failed', [
                        'video_id' => $video->id,
                        'error' => $result['error'] ?? 'Unknown error'
                    ]);

                    $video->update(['status' => 'pending']);
                    if ($request->expectsJson()) {
                        return response()->json(['success' => false, 'error' => 'Failed to upload to Mux: ' . ($result['error'] ?? 'Unknown error')], 500);
                    }
                    return back()->withErrors(['error' => 'Failed to upload to Mux: ' . ($result['error'] ?? 'Unknown error')]);
                }
            }

        } catch (\Exception $e) {
            Log::error('Video approval failed with exception', [
                'video_id' => $video->id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            $video->update(['status' => 'pending']);
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'error' => 'An error occurred while approving the video: ' . $e->getMessage()], 500);
            }
            return back()->withErrors(['error' => 'An error occurred while approving the video: ' . $e->getMessage()]);
        }
    }

    /**
     * Reject video and clean up temporary files
     */
    public function rejectVideo(Request $request, $id)
    {
        $video = Video::findOrFail($id);

        if (!$video->isPending()) {
            Log::warning('Video rejection attempted on non-pending video', ['video_id' => $video->id, 'status' => $video->status]);
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'error' => 'Video is not pending approval.'], 400);
            }
            return back()->withErrors(['error' => 'Video is not pending approval.']);
        }

        try {
            Log::info('Starting video rejection process', ['video_id' => $video->id, 'title' => $video->title]);

            // Update video status to rejected
            $video->update([
                'status' => 'rejected',
                'reviewed_by' => Auth::id(),
                'reviewed_at' => now(),
                'review_notes' => $request->input('review_notes')
            ]);

            // Clean up temporary file if it exists
            if ($video->temp_file_path) {
                $tempFilePath = storage_path('app/public/' . $video->temp_file_path);
                if (file_exists($tempFilePath)) {
                    Storage::disk('public')->delete($video->temp_file_path);
                    Log::info('Temporary video file deleted during rejection', ['video_id' => $video->id, 'file_path' => $video->temp_file_path]);
                }
                $video->update(['temp_file_path' => null, 'temp_expires_at' => null]);
            }

            // Clean up thumbnail if it exists and was temporary
            if ($video->thumbnail_path && !preg_match('/^https?:\/\//', $video->thumbnail_path)) {
                $thumbnailPath = storage_path('app/public/' . $video->thumbnail_path);
                if (file_exists($thumbnailPath)) {
                    Storage::disk('public')->delete($video->thumbnail_path);
                    Log::info('Thumbnail file deleted during rejection', ['video_id' => $video->id, 'thumbnail_path' => $video->thumbnail_path]);
                }
                $video->update(['thumbnail_path' => null]);
            }

            Log::info('Video rejected successfully', [
                'video_id' => $video->id,
                'reviewed_by' => Auth::id(),
                'review_notes' => $request->input('review_notes')
            ]);

            if ($request->expectsJson()) {
                return response()->json(['success' => true, 'message' => 'Video rejected successfully!']);
            }
            return back()->with('success', 'Video rejected successfully!');

        } catch (\Exception $e) {
            Log::error('Video rejection failed with exception', [
                'video_id' => $video->id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            $video->update(['status' => 'pending']);
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'error' => 'An error occurred while rejecting the video: ' . $e->getMessage()], 500);
            }
            return back()->withErrors(['error' => 'An error occurred while rejecting the video: ' . $e->getMessage()]);
        }
    }


    /**
     * Get video for preview (AJAX)
     */
    public function previewVideo(Video $video)
    {
        return response()->json([
            'id' => $video->id,
            'title' => $video->title,
            'description' => $video->description,
            'grade_level' => $video->grade_level,
            'duration' => $video->duration_seconds,
            'file_size' => $video->getFormattedFileSize(),
            'video_url' => $video->getVideoUrl(),
            'status' => $video->status,
            'uploaded_by' => $video->uploader->name,
            'uploaded_at' => $video->created_at->format('M d, Y H:i'),
            'expires_at' => $video->temp_expires_at ? $video->temp_expires_at->format('M d, Y H:i') : null,
        ]);
    }

    /**
     * Verify video upload status (Mux or Vimeo)
     */
    public function verifyVideoUpload(Request $request, Video $video)
    {
        try {
            if ($video->video_source === 'vimeo') {
                // Verify Vimeo upload
                $vimeoService = new VimeoService();

                if (!$video->vimeo_id) {
                    return response()->json([
                        'success' => false,
                        'message' => 'No Vimeo video ID found for this video'
                    ]);
                }

                $videoInfo = $vimeoService->getVideoInfo($video->vimeo_id);

                if ($videoInfo) {
                    // Update video status based on Vimeo status
                    $vimeoStatus = $videoInfo['status'] ?? 'unknown';
                    $newStatus = in_array($vimeoStatus, ['available', 'ready']) ? 'approved' : 'processing';

                    $video->update(['status' => $newStatus]);

                    return response()->json([
                        'success' => true,
                        'status' => $newStatus,
                        'vimeo_status' => $vimeoStatus,
                        'message' => 'Video is ' . $vimeoStatus . ' on Vimeo'
                    ]);
                } else {
                    // Video doesn't exist on Vimeo
                    $video->update(['status' => 'rejected']);

                    return response()->json([
                        'success' => false,
                        'message' => 'Video not found on Vimeo'
                    ]);
                }
            } else {
                // Verify Mux upload
                $muxService = new \App\Services\MuxService();

                if (!$video->mux_asset_id) {
                    return response()->json([
                        'success' => false,
                        'message' => 'No Mux asset ID found for this video'
                    ]);
                }

                $assetInfo = $muxService->getAsset($video->mux_asset_id);

                if ($assetInfo['success']) {
                    // Update video status based on Mux status
                    $muxStatus = $assetInfo['status'];
                    $newStatus = $muxStatus === 'ready' ? 'approved' : 'processing';

                    $video->update(['status' => $newStatus]);

                    return response()->json([
                        'success' => true,
                        'status' => $newStatus,
                        'mux_status' => $muxStatus,
                        'message' => 'Video is ' . $muxStatus . ' on Mux'
                    ]);
                } else {
                    // Asset doesn't exist on Mux
                    $video->update(['status' => 'rejected']);

                    return response()->json([
                        'success' => false,
                        'message' => 'Video not found on Mux'
                    ]);
                }
            }
        } catch (\Exception $e) {
            Log::error('Video verification failed', [
                'video_id' => $video->id,
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Verification failed: ' . $e->getMessage()
            ]);
        }
    }

    // Content Management - Quizzes
    public function indexQuizzes(Request $request)
    {
        $query = Quiz::with('uploader', 'video');

        if ($request->has('search')) {
            $query->where('title', 'like', '%' . $request->search . '%')
                ->orWhereHas('subject', function ($q) use ($request) {
                    $q->where('name', 'like', '%' . $request->search . '%');
                });
        }

        if ($request->has('grade_level') && $request->grade_level != '') {
            $query->where('grade_level', $request->grade_level);
        }

        if ($request->has('video_id') && $request->video_id != '') {
            $query->where('video_id', $request->video_id);
        }

        if ($request->has('uploaded_by') && $request->uploaded_by != '') {
            $query->where('uploaded_by', $request->uploaded_by);
        }

        if ($request->has('is_featured') && $request->is_featured != '') {
            $query->where('is_featured', filter_var($request->is_featured, FILTER_VALIDATE_BOOLEAN));
        }

        if ($request->has('upload_date') && $request->upload_date != '') {
            $query->whereDate('created_at', $request->upload_date);
        }

        $quizzes = $query->orderBy('created_at', 'desc')->paginate(10);

        $gradeLevels = Level::orderBy('id')->pluck('title')->toArray();
        $videos = Video::select('id', 'title')->get(); // For video course filter
        $uploaders = User::whereHas('quizzes')->select('id', 'name')->get(); // Users who have uploaded quizzes
        $subjects = Subject::select('id', 'name', DB::raw('COUNT(quizzes.id) as count'))
            ->leftJoin('quizzes', 'subjects.id', '=', 'quizzes.subject_id')
            ->groupBy('subjects.id', 'subjects.name')
            ->orderBy('subjects.name')
            ->get();

        return view('admin.content.quizzes.index', compact('quizzes', 'gradeLevels', 'videos', 'uploaders', 'subjects'));
    }

    public function storeQuiz(Request $request)
    {
        $request->validate([
            'title' => 'required|string|max:255',
            'subject_id' => 'nullable|exists:subjects,id',
            'video_id' => 'nullable|exists:videos,id',
            'grade_level' => 'nullable|string|max:255',
            'quiz_data' => 'nullable|string', // Or 'json' if you enforce JSON structure
            'is_featured' => 'boolean',
            'shuffle_questions' => 'boolean',
        ]);

        $quiz = Quiz::create([
            'title' => $request->title,
            'subject_id' => $request->subject_id,
            'video_id' => $request->video_id,
            'grade_level' => $request->grade_level,
            'uploaded_by' => Auth::id(),
            'quiz_data' => $request->quiz_data,
            'is_featured' => $request->has('is_featured'),
            'shuffle_questions' => $request->boolean('shuffle_questions'),
        ]);

        if ($request->has('level_ids')) {
            $quiz->syncLevels((array) $request->input('level_ids'));
        } elseif ($request->filled('grade_level')) {
            $matchedLvl = Level::where('title', $request->grade_level)->orWhere('slug', $request->grade_level)->first();
            if ($matchedLvl) {
                $quiz->syncLevels([$matchedLvl->id]);
            }
        }

        return redirect()->route('admin.contents.index')->with('success', 'Quiz uploaded successfully!');
    }

    public function editQuiz(Quiz $quiz)
    {
        $gradeLevels = Level::orderBy('id')->pluck('title')->toArray();
        $videos = Video::select('id', 'title')->get();
        return view('admin.content.quizzes.edit', compact('quiz', 'gradeLevels', 'videos'));
    }

    public function updateQuiz(Request $request, Quiz $quiz)
    {
        $request->validate([
            'title' => 'required|string|max:255',
            'subject_id' => 'nullable|exists:subjects,id',
            'video_id' => 'nullable|exists:videos,id',
            'grade_level' => 'nullable|string|max:255',
            'quiz_data' => 'nullable|string',
            'is_featured' => 'boolean',
            'shuffle_questions' => 'boolean',
        ]);

        $quizData = $request->quiz_data;
        if ($request->filled('quiz_data')) {
            $decoded = json_decode($quizData, true);
            if (isset($decoded['_shuffled_seed'])) {
                unset($decoded['_shuffled_seed']);
                $quizData = json_encode($decoded);
            }
        }

        $quiz->update([
            'title' => $request->title,
            'subject_id' => $request->subject_id,
            'video_id' => $request->video_id,
            'grade_level' => $request->grade_level,
            'quiz_data' => $quizData,
            'is_featured' => $request->has('is_featured'),
            'shuffle_questions' => $request->boolean('shuffle_questions'),
        ]);

        if ($request->has('level_ids')) {
            $quiz->syncLevels((array) $request->input('level_ids'));
        } elseif ($request->filled('grade_level')) {
            $matchedLvl = Level::where('title', $request->grade_level)->orWhere('slug', $request->grade_level)->first();
            if ($matchedLvl) {
                $quiz->syncLevels([$matchedLvl->id]);
            }
        }

        return redirect()->route('admin.contents.index')->with('success', 'Quiz updated successfully!');
    }

    public function destroyQuiz(Quiz $quiz)
    {
        $quiz->delete();
        if (request()->wantsJson() || request()->ajax()) {
            return response()->json(['success' => true, 'message' => 'Quiz deleted successfully!']);
        }
        return redirect()->route('admin.contents.index')->with('success', 'Quiz deleted successfully!');
    }

    public function toggleQuizFeature(Quiz $quiz)
    {
        $quiz->is_featured = !$quiz->is_featured;
        $quiz->save();

        return back()->with('success', 'Quiz feature status updated.');
    }

    public function generateAiQuestions(Request $request, \App\Services\LearningAgentService $agentService)
    {
        $request->validate([
            'topic' => 'required|string|max:255',
            'grade_level' => 'required|string|max:50',
            'quiz_type' => 'required|in:mcq,essay,mixed',
            'count' => 'required|integer|min:1|max:50',
            'ai_model' => 'nullable|string|in:gpt-4o,gpt-4o-mini,gemini',
            'use_kuulchat' => 'nullable|boolean',
            'use_kuulchat_year' => 'nullable|string|max:4',
            'source_material' => 'nullable|string',
        ]);

        try {
            $quizData = $agentService->generateAdminQuestions(
                $request->topic,
                $request->grade_level,
                $request->quiz_type,
                $request->count,
                $request->boolean('use_kuulchat'),
                $request->input('use_kuulchat_year'),
                $request->input('ai_model', 'gemini'),
                $request->input('source_material')
            );

            if (!$quizData || empty($quizData['questions'])) {
                return response()->json([
                    'success' => false,
                    'message' => 'Failed to generate questions. The AI returned an empty response. Please try modifying your instructions or reducing the question count.',
                ], 400);
            }

            return response()->json([
                'success' => true,
                'questions' => $quizData['questions'],
            ]);

        } catch (\Exception $e) {
            $errorMessage = $e->getMessage();
            $userMessage = 'An unexpected error occurred while contacting the AI server.';
            $requestedModel = $request->input('ai_model', 'gemini');

            if (str_contains($errorMessage, '503') || str_contains(strtolower($errorMessage), 'high demand') || str_contains($errorMessage, 'UNAVAILABLE')) {
                $userMessage = "The selected model ({$requestedModel}) is currently experiencing high demand and is unavailable. Please try a different model from the dropdown.";
            } elseif (str_contains($errorMessage, 'cURL error 28') || str_contains(strtolower($errorMessage), 'timed out')) {
                $userMessage = "The AI generation timed out for {$requestedModel}. Generating full papers can take time. Please try asking for fewer questions or try a faster model like GPT-4o-mini.";
            } elseif (str_contains($errorMessage, '429') || str_contains(strtolower($errorMessage), 'quota')) {
                $userMessage = "The API quota or rate limit has been exceeded for {$requestedModel}. Please select a different AI model (like GPT-4o-mini) and try again.";
            } else {
                $userMessage = "AI Error ({$requestedModel}): " . $errorMessage;
            }

            \Illuminate\Support\Facades\Log::error('Admin AI Generation Exception', ['error' => $errorMessage, 'model' => $requestedModel]);

            return response()->json([
                'success' => false,
                'message' => $userMessage,
            ], 500);
        }
    }

    // Content Management - Documents
    public function indexDocuments(Request $request)
    {
        $query = Document::with('uploader');

        if ($request->has('search')) {
            $query->where('title', 'like', '%' . $request->search . '%')
                ->orWhere('description', 'like', '%' . $request->search . '%');
        }

        if ($request->has('grade_level') && $request->grade_level != '') {
            $query->where('grade_level', $request->grade_level);
        }

        if ($request->has('uploaded_by') && $request->uploaded_by != '') {
            $query->where('uploaded_by', $request->uploaded_by);
        }

        if ($request->has('is_featured') && $request->is_featured != '') {
            $query->where('is_featured', filter_var($request->is_featured, FILTER_VALIDATE_BOOLEAN));
        }

        if ($request->has('upload_date') && $request->upload_date != '') {
            $query->whereDate('created_at', $request->upload_date);
        }

        $documents = $query->orderBy('created_at', 'desc')->paginate(10);

        $gradeLevels = Level::orderBy('id')->pluck('title')->toArray();
        $uploaders = User::whereHas('documents')->select('id', 'name')->get(); // Users who have uploaded documents

        return view('admin.content.documents.index', compact('documents', 'gradeLevels', 'uploaders'));
    }

    public function storeDocument(Request $request)
    {
        $request->validate([
            'title' => 'required|string|max:255',
            'document_file' => 'required|file|mimes:pdf,doc,docx,xls,xlsx|max:20480', // Max 20MB
            'grade_level' => 'nullable|string|max:255',
            'description' => 'nullable|string',
            'is_featured' => 'boolean',
        ]);

        $filePath = $request->file('document_file')->store('documents', 'public');

        $document = Document::create([
            'title' => $request->title,
            'file_path' => $filePath,
            'grade_level' => $request->grade_level,
            'description' => $request->description,
            'uploaded_by' => Auth::id(),
            'is_featured' => $request->has('is_featured'),
        ]);

        if ($request->has('level_ids')) {
            $document->syncLevels((array) $request->input('level_ids'));
        } elseif ($request->filled('grade_level')) {
            $matchedLvl = Level::where('title', $request->grade_level)->orWhere('slug', $request->grade_level)->first();
            if ($matchedLvl) {
                $document->syncLevels([$matchedLvl->id]);
            }
        }

        \App\Jobs\ProcessDocumentSq3rJob::dispatch($document->id);

        $this->notificationService->notifyNewDocument($document);

        return redirect()->route('admin.contents.index')->with('success', 'Document uploaded successfully!');
    }

    public function editDocument(Document $document)
    {
        $gradeLevels = Level::orderBy('id')->pluck('title')->toArray();
        return view('admin.content.documents.edit', compact('document', 'gradeLevels'));
    }

    public function updateDocument(Request $request, Document $document)
    {
        $request->validate([
            'title' => 'required|string|max:255',
            'grade_level' => 'nullable|string|max:255',
            'description' => 'nullable|string',
            'is_featured' => 'boolean',
            'document_file' => 'nullable|file|mimes:pdf,doc,docx,ppt,pptx,txt|max:10240',
        ]);

        if ($request->hasFile('document_file')) {
            // Delete old file
            if ($document->file_path) {
                Storage::disk('public')->delete($document->file_path);
            }

            $file = $request->file('document_file');
            $path = $file->store('documents', 'public');

            $document->file_path = $path;
            $document->file_type = $file->getClientOriginalExtension();
            $document->file_size_bytes = $file->getSize();
        }

        $document->update([
            'title' => $request->title,
            'grade_level' => $request->grade_level,
            'description' => $request->description,
            'is_featured' => $request->has('is_featured'),
        ]);

        if ($request->has('level_ids')) {
            $document->syncLevels((array) $request->input('level_ids'));
        } elseif ($request->filled('grade_level')) {
            $matchedLvl = Level::where('title', $request->grade_level)->orWhere('slug', $request->grade_level)->first();
            if ($matchedLvl) {
                $document->syncLevels([$matchedLvl->id]);
            }
        }

        return redirect()->route('admin.contents.index')->with('success', 'Document updated successfully!');
    }

    public function destroyDocument(Document $document)
    {
        if ($document->file_path) {
            Storage::disk('public')->delete($document->file_path);
        }
        $document->delete();

        if (request()->wantsJson() || request()->ajax()) {
            return response()->json(['success' => true, 'message' => 'Document deleted successfully!']);
        }

        return redirect()->route('admin.contents.index')->with('success', 'Document deleted successfully!');
    }

    public function toggleDocumentFeature(Document $document)
    {
        $document->is_featured = !$document->is_featured;
        $document->save();

        return back()->with('success', 'Document feature status updated.');
    }

    /**
     * Update user avatar from admin panel
     */
    public function updateUserAvatar(Request $request, $userId)
    {
        $user = User::findOrFail($userId);

        $request->validate([
            'avatar' => 'required|image|mimes:jpeg,png,jpg,gif|max:2048',
        ]);

        try {
            // Delete old avatar if it exists and is a local file
            if ($user->avatar && !preg_match('/^https?:\/\//', $user->avatar) && Storage::disk('public')->exists($user->avatar)) {
                Storage::disk('public')->delete($user->avatar);
            }

            // Store the new avatar
            $path = $this->imageOptimizer->storeAvatar($request->file('avatar'));
            $user->avatar = $path;
            $user->save();

            Log::channel('security')->info('admin_updated_user_avatar', [
                'admin_id' => Auth::id(),
                'user_id' => $user->id,
                'user_email' => $user->email,
                'ip' => get_client_ip(),
                'user_agent' => $request->userAgent(),
                'timestamp' => now()->toISOString()
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Avatar updated successfully!',
                'avatar_url' => $user->avatar_url
            ]);

        } catch (\Exception $e) {
            Log::error('admin_avatar_update_error', [
                'admin_id' => Auth::id(),
                'user_id' => $user->id,
                'error' => $e->getMessage(),
                'ip' => get_client_ip(),
                'timestamp' => now()->toISOString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to update avatar. Please try again.'
            ], 500);
        }
    }

    /**
     * Delete user avatar from admin panel
     */
    public function deleteUserAvatar($userId)
    {
        $user = User::findOrFail($userId);

        try {
            // Delete avatar if it exists and is a local file
            if ($user->avatar && !preg_match('/^https?:\/\//', $user->avatar) && Storage::disk('public')->exists($user->avatar)) {
                Storage::disk('public')->delete($user->avatar);
            }

            $user->avatar = null;
            $user->save();

            Log::channel('security')->info('admin_deleted_user_avatar', [
                'admin_id' => Auth::id(),
                'user_id' => $user->id,
                'user_email' => $user->email,
                'ip' => get_client_ip(),
                'user_agent' => request()->userAgent(),
                'timestamp' => now()->toISOString()
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Avatar deleted successfully!'
            ]);

        } catch (\Exception $e) {
            Log::error('admin_avatar_delete_error', [
                'admin_id' => Auth::id(),
                'user_id' => $user->id,
                'error' => $e->getMessage(),
                'ip' => get_client_ip(),
                'timestamp' => now()->toISOString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to delete avatar. Please try again.'
            ], 500);
        }
    }

    /**
     * Show revenue analytics page
     */
    public function revenue(Request $request)
    {
        $activeTab = $request->get('tab', 'revenue'); // Default to revenue tab
        $selectedYear = $request->get('year', (string) now()->year); // Default to current year e.g. 2026, or 'all', or 'rolling_12'

        // Determine available years from payments history
        $oldestPayment = Payment::min('paid_at') ?? Payment::min('created_at');
        $startYear = $oldestPayment ? (int) \Carbon\Carbon::parse($oldestPayment)->year : (int) now()->year;
        $currentYear = (int) now()->year;
        $availableYears = range($currentYear, min($startYear, $currentYear));

        // Get revenue data for selected timeframe
        $revenueData = $this->getRevenueData($selectedYear);

        // Get subscription analytics
        $subscriptionAnalytics = $this->getSubscriptionAnalytics($selectedYear);

        // Get revenue trends
        $revenueTrends = $this->getRevenueTrends($selectedYear, $availableYears);

        // Get top performing plans
        $topPlans = $this->getTopPerformingPlans($selectedYear);

        // Get payment analytics if payments tab is active
        $paymentAnalytics = null;
        if ($activeTab === 'payments') {
            $paymentAnalytics = $this->getPaymentAnalytics($request, $selectedYear, $availableYears);
        }

        // Get summary reports and charts data if that tab is active
        $summaryReports = null;
        $summaryCharts = null;
        if ($activeTab === 'summary') {
            $summaryReports = $this->getSummaryReports($request);
            $summaryCharts = [
                'annual' => RevenueSummary::annual()->orderBy('period_date', 'asc')->get()->map(fn($s) => ['label' => $s->period_date->format('Y'), 'revenue' => (float) $s->revenue]),
                'monthly' => RevenueSummary::monthly()->orderBy('period_date', 'asc')->limit(24)->get()->map(fn($s) => ['label' => $s->period_date->format('M Y'), 'revenue' => (float) $s->revenue]),
                'weekly' => RevenueSummary::weekly()->orderBy('period_date', 'asc')->limit(20)->get()->map(fn($s) => ['label' => $s->period_date->format('M d'), 'revenue' => (float) $s->revenue]),
            ];
        }

        Log::channel('security')->info('revenue_analytics_accessed', [
            'admin_id' => Auth::id(),
            'ip' => get_client_ip(),
            'user_agent' => request()->header('User-Agent'),
            'timestamp' => now()->toISOString(),
            'active_tab' => $activeTab,
            'selected_year' => $selectedYear,
        ]);

        return view('admin.revenue.index', compact(
            'revenueData',
            'subscriptionAnalytics',
            'revenueTrends',
            'topPlans',
            'paymentAnalytics',
            'summaryReports',
            'summaryCharts',
            'activeTab',
            'selectedYear',
            'availableYears'
        ));
    }

    /**
     * Get revenue data for analytics
     */
    private function getRevenueData(string $selectedYear = 'all')
    {
        // Lifetime gross totals
        $lifetimeRevenue = Payment::where('status', 'success')->sum('amount');
        $lifetimeTransactions = Payment::where('status', 'success')->count();
        $lifetimeAllPayments = Payment::count();
        $lifetimeSuccessRate = $lifetimeAllPayments > 0 ? round(($lifetimeTransactions / $lifetimeAllPayments) * 100, 1) : 0;

        // Base query filtered by selected timeframe
        $revenueQuery = Payment::where('status', 'success');
        $isSpecificYear = is_numeric($selectedYear);

        if ($isSpecificYear) {
            $yearInt = (int) $selectedYear;
            $periodRevenue = (clone $revenueQuery)->whereYear('paid_at', $yearInt)->sum('amount');
            $periodTransactions = (clone $revenueQuery)->whereYear('paid_at', $yearInt)->count();

            // Previous year comparison for YoY Growth
            $prevYearRevenue = Payment::where('status', 'success')->whereYear('paid_at', $yearInt - 1)->sum('amount');
            $yoyGrowth = $prevYearRevenue > 0
                ? round((($periodRevenue - $prevYearRevenue) / $prevYearRevenue) * 100, 1)
                : ($periodRevenue > 0 ? 100.0 : 0.0);
            $growthLabel = 'vs ' . ($yearInt - 1);
        } elseif ($selectedYear === 'rolling_12') {
            $periodRevenue = (clone $revenueQuery)->where('paid_at', '>=', now()->subMonths(12))->sum('amount');
            $periodTransactions = (clone $revenueQuery)->where('paid_at', '>=', now()->subMonths(12))->count();
            $prevPeriodRevenue = Payment::where('status', 'success')
                ->whereBetween('paid_at', [now()->subMonths(24), now()->subMonths(12)])
                ->sum('amount');
            $yoyGrowth = $prevPeriodRevenue > 0
                ? round((($periodRevenue - $prevPeriodRevenue) / $prevPeriodRevenue) * 100, 1)
                : ($periodRevenue > 0 ? 100.0 : 0.0);
            $growthLabel = 'vs Prev 12M';
        } else {
            // Lifetime / All Time
            $periodRevenue = $lifetimeRevenue;
            $periodTransactions = $lifetimeTransactions;
            $prevYearRevenue = Payment::where('status', 'success')->whereYear('paid_at', now()->year - 1)->sum('amount');
            $currYearRevenue = Payment::where('status', 'success')->whereYear('paid_at', now()->year)->sum('amount');
            $yoyGrowth = $prevYearRevenue > 0
                ? round((($currYearRevenue - $prevYearRevenue) / $prevYearRevenue) * 100, 1)
                : 0;
            $growthLabel = 'Current Year YoY';
        }

        // Current month revenue
        $monthlyRevenue = Payment::where('status', 'success')
            ->whereYear('paid_at', now()->year)
            ->whereMonth('paid_at', now()->month)
            ->sum('amount');

        // Current week revenue
        $weeklyRevenue = Payment::where('status', 'success')
            ->whereBetween('paid_at', [now()->startOfWeek(), now()->endOfWeek()])
            ->sum('amount');

        // Today's revenue
        $dailyRevenue = Payment::where('status', 'success')
            ->whereDate('paid_at', today())
            ->sum('amount');

        // Active subscriptions
        $activeSubscriptions = UserSubscription::active()->count();
        $newSubscriptionsToday = UserSubscription::whereDate('created_at', today())->count();

        // Churn rate
        $expiredSubscriptionsLastMonth = UserSubscription::where('status', 'expired')
            ->where('expires_at', '>=', now()->subMonth())
            ->where('expires_at', '<=', now())
            ->count();

        $churnRate = $activeSubscriptions > 0
            ? ($expiredSubscriptionsLastMonth / ($activeSubscriptions + $expiredSubscriptionsLastMonth)) * 100
            : 0;

        // Average revenue per user
        $usersWithPayments = Payment::where('status', 'success')->distinct('user_id')->count('user_id');
        $averageRevenuePerUser = $usersWithPayments > 0 ? $lifetimeRevenue / $usersWithPayments : 0;

        return [
            'total_revenue' => (float) $periodRevenue,
            'lifetime_revenue' => (float) $lifetimeRevenue,
            'lifetime_transactions' => $lifetimeTransactions,
            'lifetime_success_rate' => $lifetimeSuccessRate,
            'period_transactions' => $periodTransactions,
            'monthly_revenue' => (float) $monthlyRevenue,
            'weekly_revenue' => (float) $weeklyRevenue,
            'daily_revenue' => (float) $dailyRevenue,
            'revenue_growth' => $yoyGrowth,
            'growth_label' => $growthLabel,
            'active_subscriptions' => $activeSubscriptions,
            'new_subscriptions_today' => $newSubscriptionsToday,
            'churn_rate' => round($churnRate, 1),
            'average_revenue_per_user' => round($averageRevenuePerUser, 2),
            'selected_year' => $selectedYear,
        ];
    }

    /**
     * Get subscription analytics
     */
    private function getSubscriptionAnalytics(string $selectedYear = 'all')
    {
        $plans = PricingPlan::active()->ordered()->get();
        $totalRevenue = Payment::where('status', 'success')
            ->when(is_numeric($selectedYear), function ($q) use ($selectedYear) {
                $q->whereYear('paid_at', (int) $selectedYear);
            })
            ->when($selectedYear === 'rolling_12', function ($q) {
                $q->where('paid_at', '>=', now()->subMonths(12));
            })
            ->sum('amount');

        $analytics = [];
        foreach ($plans as $plan) {
            $activeSubscribers = $plan->activeSubscriptions()->count();
            $planRevenue = $plan->subscriptions()
                ->where('status', 'active')
                ->sum('amount_paid');

            $percentage = $totalRevenue > 0 ? ($planRevenue / $totalRevenue) * 100 : 0;

            $analytics[$plan->slug] = [
                'name' => $plan->name,
                'subscribers' => $activeSubscribers,
                'revenue' => (float) $planRevenue,
                'percentage' => round($percentage, 1)
            ];
        }

        return $analytics;
    }

    /**
     * Get paginated summary reports
     */
    private function getSummaryReports(Request $request): array
    {
        return [
            'annual' => RevenueSummary::annual()->orderBy('period_date', 'desc')->paginate(5, ['*'], 'annual_page')->appends($request->all()),
            'monthly' => RevenueSummary::monthly()->orderBy('period_date', 'desc')->paginate(12, ['*'], 'monthly_page')->appends($request->all()),
            'weekly' => RevenueSummary::weekly()->orderBy('period_date', 'desc')->paginate(10, ['*'], 'weekly_page')->appends($request->all()),
        ];
    }

    /**
     * Get revenue trends for charts (Lifetime, Specific Year, or Rolling 12M)
     */
    private function getRevenueTrends(string $selectedYear = 'all', array $availableYears = [])
    {
        $trends = [];

        if (is_numeric($selectedYear)) {
            $yearInt = (int) $selectedYear;
            // 12 calendar months for that specific year (Jan to Dec)
            for ($m = 1; $m <= 12; $m++) {
                $date = \Carbon\Carbon::createFromDate($yearInt, $m, 1);
                $revenue = Payment::where('status', 'success')
                    ->whereYear('paid_at', $yearInt)
                    ->whereMonth('paid_at', $m)
                    ->sum('amount');
                $count = Payment::where('status', 'success')
                    ->whereYear('paid_at', $yearInt)
                    ->whereMonth('paid_at', $m)
                    ->count();

                $trends[] = [
                    'month' => $date->format('M'),
                    'full_label' => $date->format('M Y'),
                    'revenue' => (float) $revenue,
                    'amount' => (float) $revenue,
                    'subscriptions' => $count,
                    'count' => $count,
                ];
            }
        } elseif ($selectedYear === 'rolling_12') {
            // Trailing 12 months
            for ($i = 11; $i >= 0; $i--) {
                $date = now()->subMonths($i);
                $revenue = Payment::where('status', 'success')
                    ->whereYear('paid_at', $date->year)
                    ->whereMonth('paid_at', $date->month)
                    ->sum('amount');
                $count = Payment::where('status', 'success')
                    ->whereYear('paid_at', $date->year)
                    ->whereMonth('paid_at', $date->month)
                    ->count();

                $trends[] = [
                    'month' => $date->format('M y'),
                    'full_label' => $date->format('M Y'),
                    'revenue' => (float) $revenue,
                    'amount' => (float) $revenue,
                    'subscriptions' => $count,
                    'count' => $count,
                ];
            }
        } else {
            // All-Time / Lifetime: Year-by-Year breakdown
            $yearsToLoop = !empty($availableYears) ? array_reverse($availableYears) : [now()->year];
            foreach ($yearsToLoop as $yr) {
                $revenue = Payment::where('status', 'success')
                    ->whereYear('paid_at', $yr)
                    ->sum('amount');
                $count = Payment::where('status', 'success')
                    ->whereYear('paid_at', $yr)
                    ->count();

                $trends[] = [
                    'month' => (string) $yr,
                    'full_label' => 'Year ' . $yr,
                    'revenue' => (float) $revenue,
                    'amount' => (float) $revenue,
                    'subscriptions' => $count,
                    'count' => $count,
                ];
            }
        }

        return $trends;
    }

    /**
     * Get top performing plans
     */
    private function getTopPerformingPlans(string $selectedYear = 'all')
    {
        $plans = PricingPlan::active()->with([
            'subscriptions' => function ($query) {
                $query->where('status', 'active');
            }
        ])->get();

        $planData = [];
        foreach ($plans as $plan) {
            $currentRevenue = $plan->subscriptions->sum('amount_paid');

            // Calculate growth (compare current month to previous month revenue for this plan)
            $currentMonthRevenue = $plan->subscriptions()
                ->where('status', 'active')
                ->whereYear('created_at', now()->year)
                ->whereMonth('created_at', now()->month)
                ->sum('amount_paid');

            $previousMonthRevenue = $plan->subscriptions()
                ->where('status', 'active')
                ->whereYear('created_at', now()->subMonth()->year)
                ->whereMonth('created_at', now()->subMonth()->month)
                ->sum('amount_paid');

            $growth = $previousMonthRevenue > 0
                ? (($currentMonthRevenue - $previousMonthRevenue) / $previousMonthRevenue) * 100
                : 0;

            $planData[] = [
                'plan' => $plan->name,
                'subscribers' => $plan->subscriptions->count(),
                'revenue' => (float) $currentRevenue,
                'growth' => round($growth, 1)
            ];
        }

        // Sort by revenue descending and return top 3
        usort($planData, function ($a, $b) {
            return $b['revenue'] <=> $a['revenue'];
        });

        return array_slice($planData, 0, 3);
    }

    /**
     * Get payment analytics data
     */
    private function getPaymentAnalytics(Request $request, string $selectedYear = 'all', array $availableYears = [])
    {
        $query = Payment::query();
        if (is_numeric($selectedYear)) {
            $query->whereYear('created_at', (int) $selectedYear);
        } elseif ($selectedYear === 'rolling_12') {
            $query->where('created_at', '>=', now()->subMonths(12));
        }

        // Payment status distribution for the timeframe
        $statusDistribution = (clone $query)
            ->selectRaw('status, COUNT(*) as count')
            ->groupBy('status')
            ->pluck('count', 'status')
            ->toArray();

        $totalPayments = array_sum($statusDistribution);
        $successfulPayments = $statusDistribution['success'] ?? 0;
        $successRate = $totalPayments > 0 ? round(($successfulPayments / $totalPayments) * 100, 1) : 0;

        // Average payment amount
        $averageAmount = (clone $query)->where('status', 'success')->avg('amount') ?? 0;
        $totalValue = (clone $query)->where('status', 'success')->sum('amount') ?? 0;

        // Payment trends for the selected timeframe
        $paymentTrends = $this->getRevenueTrends($selectedYear, $availableYears);

        // Payment metadata analytics
        $metadataAnalytics = $this->getPaymentMetadataAnalytics();

        // Recent payments with pagination
        $recentPayments = Payment::with(['user:id,name,email,avatar,google_avatar,phone', 'pricingPlan:id,name'])
            ->when(is_numeric($selectedYear), function ($q) use ($selectedYear) {
                $q->whereYear('created_at', (int) $selectedYear);
            })
            ->when($selectedYear === 'rolling_12', function ($q) {
                $q->where('created_at', '>=', now()->subMonths(12));
            })
            ->orderBy('created_at', 'desc')
            ->paginate(20)
            ->through(function ($payment) {
                return [
                    'id' => $payment->id,
                    'user_id' => $payment->user_id,
                    'user_name' => $payment->user->name ?? 'Unknown',
                    'user_email' => $payment->user->email ?? '',
                    'user_phone' => $payment->user->phone ?? ($payment->metadata['customer_phone'] ?? 'N/A'),
                    'user_avatar_url' => $payment->user ? $payment->user->avatar_url : null,
                    'user_initials' => $payment->user ? $payment->user->initials : 'U',
                    'plan_name' => $payment->pricingPlan->name ?? ($payment->metadata['plan_name'] ?? 'Unknown'),
                    'amount' => (float) $payment->amount,
                    'currency' => $payment->currency,
                    'status' => $payment->status,
                    'duration' => $this->getReadableDuration($payment->metadata['duration'] ?? 'N/A'),
                    'reference' => $payment->reference,
                    'transaction_id' => $payment->transaction_id ?? 'N/A',
                    'payment_provider' => $payment->payment_provider ?? ($payment->metadata['channel'] ?? 'Paystack'),
                    'gateway_response' => $payment->metadata['gateway_response'] ?? ($payment->status === 'success' ? 'Successful' : ($payment->status === 'pending' ? 'Pending customer authorization' : 'Transaction failed')),
                    'verified_via_sync' => !empty($payment->metadata['verified_via_sync']),
                    'created_at' => $payment->created_at->format('M d, Y H:i'),
                    'paid_at' => $payment->paid_at ? $payment->paid_at->format('M d, Y H:i') : null,
                ];
            });

        // Ensure pagination links use the correct tab and other query params
        $recentPayments->appends($request->all());

        // Top paying users
        $topPayingUsers = Payment::where('status', 'success')
            ->when(is_numeric($selectedYear), function ($q) use ($selectedYear) {
                $q->whereYear('paid_at', (int) $selectedYear);
            })
            ->when($selectedYear === 'rolling_12', function ($q) {
                $q->where('paid_at', '>=', now()->subMonths(12));
            })
            ->with('user:id,name,email,avatar,google_avatar')
            ->selectRaw('user_id, COUNT(*) as payment_count, SUM(amount) as total_amount')
            ->groupBy('user_id')
            ->orderBy('total_amount', 'desc')
            ->limit(10)
            ->get()
            ->map(function ($payment) {
                return [
                    'user_name' => $payment->user->name ?? 'Unknown',
                    'user_email' => $payment->user->email ?? '',
                    'user_avatar_url' => $payment->user ? $payment->user->avatar_url : null,
                    'user_initials' => $payment->user ? $payment->user->initials : 'U',
                    'payment_count' => $payment->payment_count,
                    'total_amount' => (float) $payment->total_amount,
                ];
            });

        return [
            'status_distribution' => $statusDistribution,
            'total_payments' => $totalPayments,
            'successful_payments' => $successfulPayments,
            'success_rate' => $successRate,
            'average_amount' => round($averageAmount, 2),
            'total_value' => $totalValue,
            'trends' => $paymentTrends,
            'metadata' => $metadataAnalytics,
            'recent_payments' => $recentPayments,
            'top_users' => $topPayingUsers,
        ];
    }

    /**
     * Get payment metadata analytics (durations, plan names)
     */
    private function getPaymentMetadataAnalytics()
    {
        $payments = Payment::whereNotNull('metadata')->get();

        $durations = [];
        $planNames = [];

        foreach ($payments as $payment) {
            $metadata = $payment->metadata;

            // Count durations with readable labels
            if (isset($metadata['duration'])) {
                $duration = $metadata['duration'];
                $readableDuration = $this->getReadableDuration($duration);
                $durations[$readableDuration] = ($durations[$readableDuration] ?? 0) + 1;
            }

            // Count plan names
            if (isset($metadata['plan_name'])) {
                $planName = $metadata['plan_name'];
                $planNames[$planName] = ($planNames[$planName] ?? 0) + 1;
            }
        }

        return [
            'durations' => $durations,
            'plan_names' => $planNames,
        ];
    }

    /**
     * Manually trigger revenue aggregation
     */
    public function aggregateRevenue(Request $request)
    {
        try {
            // Run the aggregation for the last year to be safe
            Artisan::call('app:aggregate-revenue', ['--back' => 365]);

            return back()->with('success', 'Revenue summaries recalculated successfully.');
        } catch (\Exception $e) {
            Log::error('failed_to_aggregate_revenue', [
                'admin_id' => Auth::id(),
                'error' => $e->getMessage()
            ]);

            return back()->with('error', 'Failed to recalculate summaries: ' . $e->getMessage());
        }
    }

    /**
     * Convert duration codes to readable labels
     */
    private function getReadableDuration(string $duration): string
    {
        return match ($duration) {
            'month' => 'Monthly',
            '3month' => 'Quarterly',
            '6month' => 'Semi-Annual',
            '12month' => 'Yearly',
            'trial' => 'Trial',
            default => ucfirst($duration)
        };
    }

    /**
     * Export payments data
     */
    public function exportPayments(Request $request)
    {
        $format = $request->get('format', 'csv');

        $payments = Payment::with(['user:id,name,email', 'pricingPlan:id,name'])
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(function ($payment) {
                return [
                    'ID' => $payment->id,
                    'User Name' => $payment->user->name ?? 'Unknown',
                    'User Email' => $payment->user->email ?? '',
                    'Plan Name' => $payment->pricingPlan->name ?? 'Unknown',
                    'Amount' => $payment->amount,
                    'Currency' => $payment->currency,
                    'Status' => $payment->status,
                    'Duration' => $payment->metadata['duration'] ?? 'N/A',
                    'Reference' => $payment->reference,
                    'Transaction ID' => $payment->transaction_id,
                    'Payment Provider' => $payment->payment_provider,
                    'Created At' => $payment->created_at->format('Y-m-d H:i:s'),
                    'Paid At' => $payment->paid_at ? $payment->paid_at->format('Y-m-d H:i:s') : null,
                ];
            });

        Log::channel('security')->info('payments_data_exported', [
            'admin_id' => Auth::id(),
            'format' => $format,
            'payment_count' => $payments->count(),
            'ip' => get_client_ip(),
            'user_agent' => $request->userAgent(),
            'timestamp' => now()->toISOString()
        ]);

        if ($format === 'csv') {
            return $this->exportToCsv($payments, 'payments');
        }

        return $this->exportToJson($payments, 'payments');
    }

    /**
     * Verify a single payment with Paystack
     */
    public function verifyPayment(Request $request, Payment $payment)
    {
        $paymentController = app(PaymentController::class);
        $result = $paymentController->verifyAndSyncPayment($payment);

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json($result);
        }

        if ($result['success']) {
            return back()->with('success', $result['message']);
        }

        return back()->with('error', $result['message']);
    }

    /**
     * Batch verify all pending payments
     */
    public function syncPendingPayments(Request $request)
    {
        $paymentController = app(PaymentController::class);
        $pendingPayments = Payment::where('status', 'pending')
            ->where('created_at', '>=', now()->subDays(30))
            ->get();

        $successCount = 0;
        $failedCount = 0;
        $stillPendingCount = 0;

        foreach ($pendingPayments as $payment) {
            $result = $paymentController->verifyAndSyncPayment($payment);
            if ($result['success'] && ($result['status'] ?? '') === 'success') {
                $successCount++;
            } elseif (($result['status'] ?? '') === 'failed' || ($result['status'] ?? '') === 'abandoned') {
                $failedCount++;
            } else {
                $stillPendingCount++;
            }
        }

        $message = "Sync complete. {$successCount} payment(s) marked successful and activated, {$failedCount} marked failed, {$stillPendingCount} still pending.";

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'stats' => [
                    'activated' => $successCount,
                    'failed' => $failedCount,
                    'still_pending' => $stillPendingCount,
                    'total_checked' => $pendingPayments->count(),
                ],
            ]);
        }

        return back()->with('success', $message);
    }

    /**
     * Show unified contents management page (YouTube-style dashboard)
     */
    public function contents(Request $request)
    {
        $query = $request->get('q', '');
        $type = $request->get('type', 'all'); // all, videos, documents, quizzes
        $sort = $request->get('sort', 'newest'); // newest, oldest, most_viewed, most_liked
        $levelGroup = $request->get('level_group', '');
        $context = $request->get('context', '');

        // Get all content with unified structure
        $allContents = $this->getUnifiedContents($query, $type, $sort, $levelGroup, $context);

        // Paginate the collection manually
        $page = Paginator::resolveCurrentPage() ?: 1;
        $perPage = 15;
        $contents = new LengthAwarePaginator(
            $allContents->forPage($page, $perPage),
            $allContents->count(),
            $perPage,
            $page,
            ['path' => Paginator::resolveCurrentPath()]
        );
        $contents->appends($request->all());

        // Get content statistics from unified collection (accounts for reclassified content types)
        $allUnified = $this->getUnifiedContents('', 'all', 'newest', '', '');
        $draftUnified = $this->getUnifiedContents('', 'drafts', 'newest', '', '');
        $stats = [
            'total_videos' => $allUnified->where('content_type', 'video')->count(),
            'total_documents' => $allUnified->where('content_type', 'document')->count(),
            'total_quizzes' => $allUnified->where('content_type', 'quiz')->count(),
            'total_views' => $allUnified->sum('views'),
            'pending_reviews' => $allUnified->where('status', 'pending')->count(),
            'total_drafts' => $draftUnified->count(),
        ];

        // Get level groups for filters
        $levelGroups = LevelGroup::with('levels')->orderBy('display_order')->get();
        // Get subjects for the upload modal
        $subjects = Subject::approved()->orderBy('name')->get();
        // Get categories for filters
        $categories = ContentCategory::orderBy('name')->get();

        return view('admin.contents.index', compact('contents', 'stats', 'query', 'type', 'sort', 'subjects', 'levelGroups', 'context', 'categories'));
    }

    /**
     * Show dedicated AI Generated Contents page
     */
    public function aiContents(Request $request, AiContentService $aiContentService)
    {
        $query = (string) ($request->get('q') ?? '');
        $type = (string) ($request->get('type') ?? 'all');
        $sort = (string) ($request->get('sort') ?? 'newest');
        $levelGroup = (string) ($request->get('level_group') ?? '');
        $context = (string) ($request->get('context') ?? '');

        // Get AI generated contents
        $allContents = $aiContentService->getAiContents($query, $type, $sort, $levelGroup, $context);

        // Paginate the collection manually
        $page = Paginator::resolveCurrentPage() ?: 1;
        $perPage = 15;
        $contents = new LengthAwarePaginator(
            $allContents->forPage($page, $perPage),
            $allContents->count(),
            $perPage,
            $page,
            ['path' => Paginator::resolveCurrentPath()]
        );
        $contents->appends($request->all());

        // Get AI stats
        $stats = $aiContentService->getAiStats();

        // Get filter options
        $levelGroups = LevelGroup::with('levels')->orderBy('display_order')->get();
        $subjects = Subject::approved()->orderBy('name')->get();
        $categories = ContentCategory::orderBy('name')->get();

        return view('admin.ai_contents.index', compact('contents', 'stats', 'query', 'type', 'sort', 'subjects', 'levelGroups', 'context', 'categories'));
    }

    /**
     * Show detailed view of a specific AI generated content
     */
    public function showAiContent(Request $request, $id, AiContentService $aiContentService)
    {
        $type = $request->get('type', 'video');
        $content = $aiContentService->findAiContent((int) $id, $type);

        if (!$content) {
            return redirect()->route('admin.ai-contents.index')->with('error', 'AI content not found.');
        }

        return view('admin.ai_contents.show', compact('content'));
    }

    /**
     * Get unified contents from all sources (Video, Document, Quiz)
     */
    private function getUnifiedContents($query = '', $type = 'all', $sort = 'newest', $levelGroupSlug = '', $contextSlug = '')
    {
        $contents = collect();

        // Get videos and content packages
        if (in_array($type, ['all', 'videos', 'quizzes', 'documents', 'pending', 'drafts', 'draft', 'agent'])) {
            $videoQuery = Video::with(['uploader:id,name,email,avatar,google_avatar', 'subject:id,name', 'documents', 'quizzes', 'categories', 'levels'])
                ->when($query, function ($q) use ($query) {
                    $q->where('title', 'like', "%{$query}%")
                        ->orWhere('description', 'like', "%{$query}%");
                });

            // Filter for pending videos if type is 'pending'
            if ($type === 'pending') {
                $videoQuery->where('status', 'pending');
            } elseif ($type === 'drafts' || $type === 'draft') {
                $videoQuery->where(function ($q) {
                    $q->where('status', 'draft')
                        ->orWhere(function ($sub) {
                            $sub->where('video_source', 'none')
                                ->whereHas('quizzes', function ($quizQ) {
                                    $quizQ->where('status', 'draft');
                                });
                        });
                });
            }

            // Filter for agent-generated videos if type is 'agent'
            if ($type === 'agent') {
                $videoQuery->where('is_agent_generated', true);
            } else {
                $videoQuery->where(function ($q) {
                    $q->whereNull('is_agent_generated')->orWhere('is_agent_generated', false);
                });
            }

            // Filter by level group
            if ($levelGroupSlug) {
                $levelGroup = LevelGroup::where('slug', $levelGroupSlug)->with('levels')->first();
                if ($levelGroup) {
                    $levelTitles = $levelGroup->levels->pluck('title')->toArray();
                    $levelIds = $levelGroup->levels->pluck('id')->toArray();
                    $videoQuery->where(function ($q) use ($levelTitles, $levelIds) {
                        $q->whereHas('levels', function ($lq) use ($levelIds) {
                            $lq->whereIn('levels.id', $levelIds);
                        })->orWhereIn('grade_level', $levelTitles);
                    });
                }
            }

            // Filter by category (context)
            if ($contextSlug) {
                $videoQuery->whereHas('categories', function ($catQ) use ($contextSlug) {
                    $catQ->where('slug', $contextSlug);
                });
            }

            $videos = $videoQuery->select([
                'id',
                'title',
                'description',
                'thumbnail_path',
                'video_source',
                'vimeo_id',
                'external_video_id',
                'mux_playback_id',
                'video_path',
                'temp_file_path',
                'views',
                'comments_count',
                'created_at',
                'uploaded_by',
                'status',
                'grade_level',
                'duration_seconds',
                'document_path',
                'quiz_id',
                'subject_id',
                'is_agent_generated',
                DB::raw("'video' as content_type"),
                DB::raw('0 as likes'),
                DB::raw('0 as dislikes')
            ]);

            $contents = $contents->merge($videos->get()->map(function ($item) {
                $item->published_date = $item->created_at->format('M d, Y');
                $item->uploader_name = $item->uploader->name ?? 'Unknown';
                $item->uploader_email = $item->uploader->email ?? '';
                $item->duration_formatted = $item->duration_seconds ? gmdate('H:i:s', $item->duration_seconds) : '00:00:00';
                $item->subject_name = $item->subject->name ?? null;
                $item->thumbnail_url = $item->getThumbnailUrl();
                // Add counts manually
                $item->documents_count = $item->documents->count();
                $item->quizzes_count = $item->quizzes->count();

                // If video_source is 'none' or no video media exists, classify based on attached content
                $hasVideoMedia = !empty($item->video_path) || !empty($item->external_video_id) || !empty($item->vimeo_id) || !empty($item->mux_playback_id) || !empty($item->temp_file_path);
                if ($item->video_source === 'none' || !$hasVideoMedia) {
                    if ($item->quizzes_count > 0 || !empty($item->quiz_id)) {
                        $item->content_type = 'quiz';
                        $item->thumbnail_url = null;
                        $attachedQuiz = $item->quizzes->first() ?? ($item->quiz_id ? Quiz::find($item->quiz_id) : null);
                        if ($attachedQuiz) {
                            $item->real_content_id = $attachedQuiz->id;
                            $item->parent_video_id = $item->id;
                            if ($attachedQuiz->status) {
                                $item->status = $attachedQuiz->status;
                            }
                        }
                    } elseif ($item->documents_count > 0 || !empty($item->document_path)) {
                        $item->content_type = 'document';
                        $attachedDoc = $item->documents->first();
                        if ($attachedDoc) {
                            $item->real_content_id = $attachedDoc->id;
                            $item->parent_video_id = $item->id;
                        }
                        $docFilePath = $attachedDoc->file_path ?? $item->document_path;
                        $item->thumbnail_url = $docFilePath ? \App\Services\PdfParser::getCoverThumbnailUrl($docFilePath) : null;
                    }
                }

                return $item;
            }));
        }

        // Get standalone documents (when specifically filtering for documents OR when 'all' is selected)
        if ($type === 'all' || $type === 'documents') {
            $documentsQuery = Document::with(['uploader:id,name,email,avatar,google_avatar', 'levels'])
                ->whereNull('video_id') // Only standalone in view to avoid duplicates
                ->when($query, function ($q) use ($query) {
                    $q->where('title', 'like', "%{$query}%")
                        ->orWhere('description', 'like', "%{$query}%");
                })
                ->when($levelGroupSlug, function ($q) use ($levelGroupSlug) {
                    $levelGroup = LevelGroup::where('slug', $levelGroupSlug)->with('levels')->first();
                    if ($levelGroup) {
                        $levelTitles = $levelGroup->levels->pluck('title')->toArray();
                        $levelIds = $levelGroup->levels->pluck('id')->toArray();
                        $q->where(function ($sub) use ($levelTitles, $levelIds) {
                            $sub->whereHas('levels', function ($lq) use ($levelIds) {
                                $lq->whereIn('levels.id', $levelIds);
                            })->orWhereIn('grade_level', $levelTitles);
                        });
                    }
                })
                ->when($contextSlug, function ($q) use ($contextSlug) {
                    $q->whereHas('categories', function ($catQ) use ($contextSlug) {
                        $catQ->where('slug', $contextSlug);
                    });
                });

            $documents = $documentsQuery->select([
                'id',
                'title',
                'description',
                'file_path',
                'file_type',
                'views',
                'created_at',
                'uploaded_by',
                'grade_level',
                DB::raw("'document' as content_type"),
                DB::raw('0 as likes'),
                DB::raw('0 as dislikes'),
                DB::raw('0 as comments_count'),
                DB::raw('NULL as duration_seconds')
            ]);

            $contents = $contents->merge($documents->get()->map(function ($item) {
                $item->published_date = $item->created_at->format('M d, Y');
                $item->uploader_name = $item->uploader->name ?? 'Unknown';
                $item->uploader_email = $item->uploader->email ?? '';
                $item->thumbnail_url = $item->file_path ? \App\Services\PdfParser::getCoverThumbnailUrl($item->file_path) : null;
                $item->thumbnail_path = null;
                $item->status = 'published';
                $item->duration_formatted = 'N/A';
                return $item;
            }));
        }

        // Get quizzes (when specifically filtering for quizzes OR when 'all' / 'drafts' is selected)
        if ($type === 'all' || $type === 'quizzes' || $type === 'drafts' || $type === 'draft') {
            $quizzesQuery = Quiz::with(['uploader:id,name,email,avatar,google_avatar', 'ratings', 'subject:id,name', 'levels'])
                ->whereNull('video_id') // Only standalone in view to avoid duplicates across all tabs
                ->when($type === 'drafts' || $type === 'draft', function ($q) {
                    $q->where('status', 'draft');
                })
                ->when($type !== 'agent', function ($q) {
                    $q->where(function ($sub) {
                        $sub->whereNull('is_agent_generated')->orWhere('is_agent_generated', false);
                    });
                })
                ->when($query, function ($q) use ($query) {
                    $q->where('title', 'like', "%{$query}%")
                        ->orWhereHas('subject', function ($subQ) use ($query) {
                            $subQ->where('name', 'like', "%{$query}%");
                        });
                })
                ->when($levelGroupSlug, function ($q) use ($levelGroupSlug) {
                    $levelGroup = LevelGroup::where('slug', $levelGroupSlug)->with('levels')->first();
                    if ($levelGroup) {
                        $levelTitles = $levelGroup->levels->pluck('title')->toArray();
                        $levelIds = $levelGroup->levels->pluck('id')->toArray();
                        $q->where(function ($sub) use ($levelTitles, $levelIds) {
                            $sub->whereHas('levels', function ($lq) use ($levelIds) {
                                $lq->whereIn('levels.id', $levelIds);
                            })->orWhereIn('grade_level', $levelTitles);
                        });
                    }
                })
                ->when($contextSlug, function ($q) use ($contextSlug) {
                    $q->whereHas('categories', function ($catQ) use ($contextSlug) {
                        $catQ->where('slug', $contextSlug);
                    });
                });

            $quizzes = $quizzesQuery->select([
                'id',
                'title',
                'created_at',
                'uploaded_by',
                'grade_level',
                'is_featured',
                'subject_id',
                'video_id',
                'status',
                DB::raw("'quiz' as content_type"),
                DB::raw('attempts_count as views'), // Use attempts_count for sorting by views
                DB::raw('0 as likes'),
                DB::raw('0 as dislikes'),
                DB::raw('0 as comments_count'),
                DB::raw('NULL as duration_seconds')
            ]);

            $contents = $contents->merge($quizzes->get()->map(function ($item) {
                $item->published_date = $item->created_at->format('M d, Y');
                $item->uploader_name = $item->uploader->name ?? 'Unknown';
                $item->uploader_email = $item->uploader->email ?? '';
                $item->thumbnail_path = null;
                $item->status = $item->status ?: 'published';
                $item->duration_formatted = 'N/A';
                $item->description = $item->subject->name ?? 'No Subject';
                $item->subject_name = $item->subject->name ?? null;

                // Add quiz ratings data
                $ratings = $item->ratings;
                $item->average_rating = $ratings->count() > 0 ? round($ratings->avg('rating'), 1) : null;
                $item->total_ratings = $ratings->count();

                return $item;
            }));
        }

        // Filter collection by active type tab if specific tab selected
        $typeMap = [
            'videos' => 'video',
            'quizzes' => 'quiz',
            'documents' => 'document',
        ];
        if (isset($typeMap[$type])) {
            $targetType = $typeMap[$type];
            $contents = $contents->filter(function ($item) use ($targetType) {
                return ($item->content_type ?? 'video') === $targetType;
            });
        } elseif ($type === 'drafts' || $type === 'draft') {
            $contents = $contents->filter(function ($item) {
                return ($item->status ?? '') === 'draft';
            });
        }

        // Sort contents
        switch ($sort) {
            case 'oldest':
                $contents = $contents->sortBy('created_at');
                break;
            case 'most_viewed':
                $contents = $contents->sortByDesc('views');
                break;
            case 'most_liked':
                $contents = $contents->sortByDesc('likes');
                break;
            case 'newest':
            default:
                $contents = $contents->sortByDesc('created_at');
                break;
        }

        return $contents;
    }

    /**
     * Store a complete content package (video + documents + quiz)
     */
    public function storeContentPackage(Request $request)
    {
        try {
            DB::beginTransaction();

            $responseData = [
                'video_id' => null,
                'documents_count' => 0,
                'quiz_id' => null,
                'questions_count' => 0
            ];

            // Step 1: Upload and store the video (only if video data or title/metadata is provided)
            $video = null;
            if ($request->hasFile('video_file') || $request->filled('external_video_url') || $request->filled('vimeo_url') || $request->filled('title')) {
                $videoData = [
                    'title' => $request->title,
                    'subject_id' => $request->subject_id,
                    'description' => $request->description,
                    'grade_level' => $request->grade_level,
                    'uploaded_by' => Auth::id(),
                    'video_source' => $request->video_source ?? 'local',
                    'status' => 'pending' // Videos need approval by default
                ];

                // If no video content is actually provided, mark source 'none' and align status
                if (!$request->hasFile('video_file') && !$request->filled('external_video_url') && !$request->filled('vimeo_url')) {
                    $targetStatus = $request->input('status', 'published');
                    $videoData['status'] = $targetStatus === 'draft' ? 'draft' : 'approved';
                    $videoData['video_source'] = 'none';
                }

                // Handle Vimeo URL input (when Vimeo upload is selected)
                if ($request->filled('vimeo_url') && $request->video_source === 'vimeo') {
                    $parsed = VideoSourceService::parseVideoUrl($request->vimeo_url, 'vimeo');
                    if ($parsed && $parsed['source'] === 'vimeo') {
                        $videoData['external_video_id'] = $parsed['video_id'];
                        $videoData['external_video_url'] = $parsed['embed_url'];
                        $videoData['video_source'] = 'vimeo';
                        $videoData['vimeo_id'] = $parsed['video_id'];
                        $videoData['vimeo_embed_url'] = $parsed['embed_url'];
                        $videoData['status'] = 'approved'; // Vimeo URLs are auto-approved
                    } else {
                        throw new \Exception('Invalid Vimeo URL provided');
                    }
                }
                // Handle external video URL (YouTube, Mux)
                elseif ($request->filled('external_video_url')) {
                    $parsed = VideoSourceService::parseVideoUrl($request->external_video_url, $request->video_source);
                    if ($parsed) {
                        $videoData['external_video_id'] = $parsed['video_id'];
                        $videoData['external_video_url'] = $parsed['embed_url'];
                        $videoData['video_source'] = $parsed['source'];
                        $videoData['status'] = 'approved'; // External videos are auto-approved

                        if ($parsed['source'] === 'mux') {
                            $videoData['mux_playback_id'] = $parsed['video_id'];
                        } elseif ($parsed['source'] === 'youtube') {
                            try {
                                if (config('services.youtube.api_key')) {
                                    $youtubeService = new YouTubeService();
                                    $videoData['duration_seconds'] = $youtubeService->getVideoDuration($parsed['video_id']);
                                }
                            } catch (\Throwable $ytEx) {
                                Log::warning('Optional YouTube metadata lookup skipped', ['error' => $ytEx->getMessage()]);
                            }
                        }
                    } else {
                        throw new \Exception('Invalid video URL provided');
                    }
                }

                $video = Video::create($videoData);
                $responseData['video_id'] = $video->id;

                // Sync levels if provided
                if ($request->has('level_ids')) {
                    $video->syncLevels((array) $request->input('level_ids'));
                } elseif ($request->filled('grade_level')) {
                    $matchedLvl = Level::where('title', $request->grade_level)->orWhere('slug', $request->grade_level)->first();
                    if ($matchedLvl) {
                        $video->syncLevels([$matchedLvl->id]);
                    }
                }

                // Sync categories if provided
                if ($request->has('category_ids')) {
                    $video->categories()->sync($request->category_ids);
                }

                // Handle local video file upload (for Vimeo upload or local storage)
                if ($request->hasFile('video_file')) {
                    $videoFile = $request->file('video_file');
                    $filename = time() . '_' . $video->id . '.' . $videoFile->getClientOriginalExtension();
                    $tempPath = $videoFile->storeAs('temp_videos', $filename, 'public');
                    $video->update(['temp_file_path' => $tempPath]);

                    // If upload destination is specified, set video_source accordingly
                    if ($request->filled('upload_destination')) {
                        $video->update(['video_source' => $request->upload_destination]);

                        // If uploading to Vimeo, do it immediately
                        if ($request->upload_destination === 'vimeo') {
                            try {
                                Log::info('Starting immediate Vimeo upload', ['video_id' => $video->id]);

                                $vimeoService = new VimeoService();
                                $uploadId = 'video_' . $video->id . '_' . time();
                                $result = $vimeoService->uploadVideo($tempPath, $video->title, $video->description, Auth::id(), $uploadId);

                                if ($result['success']) {
                                    $video->update([
                                        'vimeo_id' => $result['video_id'],
                                        'vimeo_embed_url' => $result['embed_url'],
                                        'status' => 'approved',
                                        'temp_file_path' => null, // Clear temp file path
                                        'temp_expires_at' => null
                                    ]);

                                    // Clean up temporary file
                                    Storage::disk('public')->delete($tempPath);

                                    Log::info('Immediate Vimeo upload successful', ['video_id' => $video->id, 'vimeo_id' => $result['video_id']]);
                                } else {
                                    Log::error('Immediate Vimeo upload failed', ['video_id' => $video->id, 'error' => $result['error']]);
                                    $video->update(['status' => 'rejected']);
                                    throw new \Exception('Failed to upload to Vimeo: ' . ($result['error'] ?? 'Unknown error'));
                                }
                            } catch (\Exception $e) {
                                Log::error('Exception during immediate Vimeo upload', [
                                    'video_id' => $video->id,
                                    'error' => $e->getMessage()
                                ]);
                                $video->update(['status' => 'rejected']);
                                throw $e;
                            }
                        }
                    }
                }

                // Handle thumbnail upload
                if ($request->hasFile('thumbnail_file')) {
                    $thumbnailPath = $this->imageOptimizer->storeThumbnail(
                        $request->file('thumbnail_file'),
                        'thumbnails',
                        time() . '_thumb_' . $video->id
                    );
                    $video->update(['thumbnail_path' => $thumbnailPath]);
                }

                // Notify if video is approved immediately (e.g. external URL)
                if ($video->status === 'approved') {
                    $this->notificationService->notifyNewVideo($video);
                }
            }

            // Step 2: Upload documents (optional) - only if documents are provided and video_id is set
            $documents = [];
            if ($request->hasFile('documents') && $video) {
                foreach ($request->file('documents') as $docFile) {
                    // Handle document file upload first
                    $filename = time() . '_' . uniqid() . '.' . $docFile->getClientOriginalExtension();
                    $path = $docFile->storeAs('documents', $filename, 'public');

                    $docData = [
                        'title' => pathinfo($docFile->getClientOriginalName(), PATHINFO_FILENAME),
                        'file_path' => $path,
                        'description' => 'Related document for video: ' . ($video ? $video->title : 'Unknown'),
                        'uploaded_by' => Auth::id(),
                        'video_id' => $video ? $video->id : null,
                        'grade_level' => $request->grade_level
                    ];

                    $document = Document::create($docData);

                    // Inherit categories and levels from parent video
                    if ($video && $video->categories()->count() > 0) {
                        $document->categories()->sync($video->categories()->pluck('content_categories.id')->toArray());
                    }
                    if ($video && $video->levels()->exists()) {
                        $document->syncLevels($video->levels()->pluck('levels.id')->toArray());
                    } elseif ($request->has('level_ids')) {
                        $document->syncLevels((array) $request->input('level_ids'));
                    }

                    $documents[] = $document;
                    $this->notificationService->notifyNewDocument($document);
                }
                $responseData['documents_count'] = count($documents);
            }

            // Step 3: Create quiz (optional) - only if quiz data is provided and video_id is set
            $quiz = null;
            if ($request->filled('quiz_data') && $video) {
                $quizData = json_decode($request->quiz_data, true);

                if (!empty($quizData['questions'])) {
                    // Use the subject associated with the video
                    $subject = Subject::find($video->subject_id);

                    $quizStatus = $request->input('status', 'published');
                    $quizDataToCreate = [
                        'title' => $request->filled('quiz_title') ? $request->quiz_title : $video->title,
                        'subject_id' => $subject->id,
                        'uploaded_by' => Auth::id(),
                        'grade_level' => $request->grade_level,
                        'video_id' => $video->id,
                        'status' => $quizStatus,
                        'quiz_data' => json_encode($quizData),
                        'shuffle_questions' => $request->boolean('shuffle_questions'),
                        'is_featured' => false
                    ];

                    $quiz = Quiz::create($quizDataToCreate);

                    // Inherit categories and levels from parent video
                    if ($video && $video->categories()->count() > 0) {
                        $quiz->categories()->sync($video->categories()->pluck('content_categories.id')->toArray());
                    }
                    if ($video && $video->levels()->exists()) {
                        $quiz->syncLevels($video->levels()->pluck('levels.id')->toArray());
                    } elseif ($request->has('level_ids')) {
                        $quiz->syncLevels((array) $request->input('level_ids'));
                    }

                    // Update video's quiz_id for consistency
                    $video->quiz_id = $quiz->id;
                    $video->save();

                    $responseData['quiz_id'] = $quiz->id;
                    $responseData['questions_count'] = $quiz->questions()->count();
                    $this->notificationService->notifyNewQuiz($quiz);
                }
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Content package uploaded successfully!',
                'data' => $responseData
            ]);

        } catch (\Exception $e) {
            DB::rollBack();

            Log::error('Content package upload failed', [
                'error' => $e->getMessage(),
                'user_id' => Auth::id(),
                'request_data' => $request->all()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Upload failed: ' . $e->getMessage()
            ], 500);
        }
    }

    // Progress Management - Admin
    public function progressOverview(Request $request)
    {
        $query = UserProgress::with(['user:id,name,email,grade']);

        // Filter by level group
        if ($request->has('level_group') && $request->level_group != '') {
            $query->where('level_group', $request->level_group);
        }

        // Filter by eligibility status
        if ($request->has('eligibility') && $request->eligibility != '') {
            $query->where('eligible_for_next_level', $request->eligibility === 'eligible');
        }

        // Search by user name or email
        if ($request->has('search') && $request->search != '') {
            $search = $request->search;
            $query->whereHas('user', function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        $progressRecords = $query->orderBy('updated_at', 'desc')->paginate(20);

        $levelGroups = [
            'primary-lower' => 'Primary Lower (P1-P3)',
            'primary-upper' => 'Primary Upper (P4-P6)',
            'jhs' => 'Junior High School (JHS 1-3)',
            'shs' => 'Senior High School (SHS 1-3)',
        ];

        // Progress statistics
        $stats = [
            'total_students' => UserProgress::count(),
            'eligible_students' => UserProgress::where('eligible_for_next_level', true)->count(),
            'completed_levels' => UserProgress::where('level_completed', true)->count(),
            'active_students' => UserProgress::where('last_activity_at', '>=', now()->subDays(7))->count(),
        ];

        return view('admin.progress.overview', compact('progressRecords', 'levelGroups', 'stats'));
    }

    public function userProgressDetail($userId)
    {
        $user = User::findOrFail($userId);
        $progressRecords = UserProgress::where('user_id', $userId)
            ->orderBy('created_at', 'desc')
            ->get();

        $currentProgress = $progressRecords->first();
        $analytics = $currentProgress ? $currentProgress->getDetailedAnalytics() : null;

        // Get progression history
        $progressionHistory = LevelProgression::where('user_id', $userId)
            ->orderBy('progressed_at', 'desc')
            ->get();

        return view('admin.progress.user-detail', compact(
            'user',
            'progressRecords',
            'currentProgress',
            'analytics',
            'progressionHistory'
        ));
    }

    public function progressionStandards()
    {
        $standards = ProgressionStandard::orderBy('level_group')->get();
        $levelGroups = [
            'primary-lower' => 'Primary Lower (P1-P3)',
            'primary-upper' => 'Primary Upper (P4-P6)',
            'jhs' => 'Junior High School (JHS 1-3)',
            'shs' => 'Senior High School (SHS 1-3)',
        ];

        return view('admin.progress.standards', compact('standards', 'levelGroups'));
    }

    public function storeProgressionStandard(Request $request)
    {
        $request->validate([
            'level_group' => 'required|string',
            'required_lesson_completion_percentage' => 'required|numeric|min:0|max:100',
            'required_quiz_completion_percentage' => 'required|numeric|min:0|max:100',
            'required_average_quiz_score' => 'required|numeric|min:0|max:100',
            'minimum_quiz_score' => 'required|numeric|min:0|max:100',
            'lesson_watch_threshold_percentage' => 'required|numeric|min:0|max:100',
            'individual_level_lesson_threshold' => 'required|numeric|min:0|max:100',
            'individual_level_quiz_threshold' => 'required|numeric|min:0|max:100',
            'individual_level_score_threshold' => 'required|numeric|min:0|max:100',
            'required_number_of_lessons_individual' => 'required|integer|min:1',
            'required_number_of_quizzes_individual' => 'required|integer|min:1',
            'required_number_of_lessons_group' => 'required|integer|min:1',
            'required_number_of_quizzes_group' => 'required|integer|min:1',
        ]);

        // Deactivate existing standard for this level group
        ProgressionStandard::where('level_group', $request->level_group)
            ->update(['is_active' => false]);

        // Create new standard
        ProgressionStandard::create([
            'level_group' => $request->level_group,
            'required_lesson_completion_percentage' => $request->required_lesson_completion_percentage,
            'required_quiz_completion_percentage' => $request->required_quiz_completion_percentage,
            'required_average_quiz_score' => $request->required_average_quiz_score,
            'minimum_quiz_score' => $request->minimum_quiz_score,
            'lesson_watch_threshold_percentage' => $request->lesson_watch_threshold_percentage,
            'individual_level_lesson_threshold' => $request->individual_level_lesson_threshold,
            'individual_level_quiz_threshold' => $request->individual_level_quiz_threshold,
            'individual_level_score_threshold' => $request->individual_level_score_threshold,
            'required_number_of_lessons_individual' => $request->required_number_of_lessons_individual,
            'required_number_of_quizzes_individual' => $request->required_number_of_quizzes_individual,
            'required_number_of_lessons_group' => $request->required_number_of_lessons_group,
            'required_number_of_quizzes_group' => $request->required_number_of_quizzes_group,
            'is_active' => true,
        ]);

        return redirect()->back()->with('success', 'Progression standards updated successfully!');
    }

    public function updateProgressionStandard(Request $request, ProgressionStandard $standard)
    {
        $request->validate([
            'required_lesson_completion_percentage' => 'required|numeric|min:0|max:100',
            'required_quiz_completion_percentage' => 'required|numeric|min:0|max:100',
            'required_average_quiz_score' => 'required|numeric|min:0|max:100',
            'minimum_quiz_score' => 'required|numeric|min:0|max:100',
            'lesson_watch_threshold_percentage' => 'required|numeric|min:0|max:100',
            'individual_level_lesson_threshold' => 'required|numeric|min:0|max:100',
            'individual_level_quiz_threshold' => 'required|numeric|min:0|max:100',
            'individual_level_score_threshold' => 'required|numeric|min:0|max:100',
            'required_number_of_lessons_individual' => 'required|integer|min:1',
            'required_number_of_quizzes_individual' => 'required|integer|min:1',
            'required_number_of_lessons_group' => 'required|integer|min:1',
            'required_number_of_quizzes_group' => 'required|integer|min:1',
        ]);

        $standard->update($request->only([
            'required_lesson_completion_percentage',
            'required_quiz_completion_percentage',
            'required_average_quiz_score',
            'minimum_quiz_score',
            'lesson_watch_threshold_percentage',
            'individual_level_lesson_threshold',
            'individual_level_quiz_threshold',
            'individual_level_score_threshold',
            'required_number_of_lessons_individual',
            'required_number_of_quizzes_individual',
            'required_number_of_lessons_group',
            'required_number_of_quizzes_group',
        ]));

        return redirect()->back()->with('success', 'Progression standard updated successfully!');
    }

    public function toggleStandardStatus(ProgressionStandard $standard)
    {
        // If activating, deactivate others for same level group
        if (!$standard->is_active) {
            ProgressionStandard::where('level_group', $standard->level_group)
                ->update(['is_active' => false]);
        }

        $standard->update(['is_active' => !$standard->is_active]);

        return redirect()->back()->with('success', 'Standard status updated successfully!');
    }

    public function manualProgressUser(Request $request, $userId)
    {
        $request->validate([
            'from_level' => 'required|string',
            'to_level' => 'required|string',
            'reason' => 'nullable|string',
        ]);

        $user = User::findOrFail($userId);

        // Use the existing manual progression method from ProgressController
        $progressController = new \App\Http\Controllers\ProgressController();
        $result = $progressController->manualProgression($request, $userId, $request->to_level);

        if ($result->getData()->success) {
            return redirect()->back()->with('success', 'User progressed successfully!');
        }

        return redirect()->back()->with('error', 'Failed to progress user.');
    }

    /**
     * Show detailed inspection of content
     */
    public function showContent(Request $request, $contentId)
    {
        $content = null;
        $contentType = $request->query('type');

        // Look up by explicitly requested type first
        if ($contentType === 'quiz') {
            $content = Quiz::with(['uploader:id,name,email,avatar,google_avatar', 'subject', 'categories', 'ratings'])->find($contentId);
            // If not found or if contentId was actually a reclassified Video container ID
            if (!$content) {
                $containerVideo = Video::with([
                    'uploader:id,name,email,avatar,google_avatar',
                    'subject',
                    'documents.uploader',
                    'quiz.uploader',
                    'quizzes',
                    'categories'
                ])->find($contentId);
                if ($containerVideo && ($containerVideo->quiz_id || $containerVideo->quizzes->count() > 0)) {
                    $attachedQuizId = $containerVideo->quiz_id ?: $containerVideo->quizzes->first()->id;
                    $content = Quiz::with(['uploader:id,name,email,avatar,google_avatar', 'subject', 'categories', 'ratings'])->find($attachedQuizId);
                    if (!$content) {
                        $content = $containerVideo;
                        $contentType = 'video';
                    }
                }
            }
        } elseif ($contentType === 'document') {
            $content = Document::with(['uploader:id,name,email,avatar,google_avatar', 'categories'])->find($contentId);
            if (!$content) {
                $containerVideo = Video::with([
                    'uploader:id,name,email,avatar,google_avatar',
                    'subject',
                    'documents.uploader',
                    'quiz.uploader',
                    'quizzes',
                    'categories'
                ])->find($contentId);
                if ($containerVideo && ($containerVideo->documents->count() > 0 || !empty($containerVideo->document_path))) {
                    $attachedDoc = $containerVideo->documents->first();
                    $content = $attachedDoc ?: $containerVideo;
                    if (!$attachedDoc) $contentType = 'video';
                }
            }
        } elseif ($contentType === 'video') {
            $content = Video::with([
                'uploader:id,name,email,avatar,google_avatar',
                'subject',
                'documents.uploader',
                'quiz.uploader',
                'quizzes',
                'categories'
            ])->find($contentId);
        }

        // Fallback: if type was not supplied or not found under requested type, search across models
        if (!$content) {
            if ($content = Quiz::with(['uploader:id,name,email,avatar,google_avatar', 'subject', 'categories', 'ratings'])->find($contentId)) {
                $contentType = 'quiz';
            } elseif ($content = Document::with(['uploader:id,name,email,avatar,google_avatar', 'categories'])->find($contentId)) {
                $contentType = 'document';
            } elseif ($content = Video::with([
                'uploader:id,name,email,avatar,google_avatar',
                'subject',
                'documents.uploader',
                'quiz.uploader',
                'quizzes',
                'categories'
            ])->find($contentId)) {
                $contentType = 'video';
            }
        }

        if (!$content) {
            return redirect()->route('admin.contents.index')->withErrors(['content' => 'Content not found.']);
        }

        // Resolve Level Group hierarchy
        $levelGroup = null;
        if (!empty($content->grade_level)) {
            $level = Level::where('title', $content->grade_level)->with('levelGroup')->first();
            $levelGroup = $level ? $level->levelGroup : null;
        }

        // Resolve Quiz info & parsed questions
        $quizModel = null;
        $quizData = null;
        if ($contentType === 'quiz') {
            $quizModel = $content;
        } elseif (!empty($content->quiz_id) && $content->quiz) {
            $quizModel = $content->quiz;
        } elseif ($content->quizzes && $content->quizzes->count() > 0) {
            $quizModel = $content->quizzes->first();
        }

        if ($quizModel && !empty($quizModel->quiz_data)) {
            $quizData = is_string($quizModel->quiz_data) ? json_decode($quizModel->quiz_data, true) : $quizModel->quiz_data;
        }

        return view('admin.contents.show', compact('content', 'contentType', 'levelGroup', 'quizModel', 'quizData'));
    }

    /**
     * Edit content from unified contents page
     */
    public function editContent(Request $request, $contentId)
    {
        $content = null;
        $contentType = $request->query('type') ?: $request->input('type');

        if ($contentType === 'quiz') {
            $content = Quiz::with(['subject', 'categories', 'uploader'])->find($contentId);
            // If not found or if contentId was a Video ID that holds the quiz
            if (!$content) {
                $containerVideo = Video::with(['subject', 'documents', 'quiz', 'quizzes', 'categories'])->find($contentId);
                if ($containerVideo && ($containerVideo->quiz_id || $containerVideo->quizzes->count() > 0)) {
                    $attachedQuizId = $containerVideo->quiz_id ?: $containerVideo->quizzes->first()->id;
                    $content = Quiz::with(['subject', 'categories', 'uploader'])->find($attachedQuizId);
                    if (!$content) {
                        $content = $containerVideo;
                        $contentType = 'video';
                    }
                }
            }
        } elseif ($contentType === 'document') {
            $content = Document::with(['categories', 'uploader'])->find($contentId);
            if (!$content) {
                $containerVideo = Video::with(['subject', 'documents', 'quiz', 'quizzes', 'categories'])->find($contentId);
                if ($containerVideo && ($containerVideo->documents->count() > 0 || !empty($containerVideo->document_path))) {
                    $attachedDoc = $containerVideo->documents->first();
                    $content = $attachedDoc ?: $containerVideo;
                    if (!$attachedDoc) $contentType = 'video';
                }
            }
        } elseif ($contentType === 'video') {
            $content = Video::with(['subject', 'documents', 'quiz', 'quizzes', 'categories'])->find($contentId);
        }

        if (!$content) {
            if ($content = Quiz::with(['subject', 'categories', 'uploader'])->find($contentId)) {
                $contentType = 'quiz';
            } elseif ($content = Document::with(['categories', 'uploader'])->find($contentId)) {
                $contentType = 'document';
            } elseif ($content = Video::with(['subject', 'documents', 'quiz', 'quizzes', 'categories'])->find($contentId)) {
                $contentType = 'video';
            }
        }

        if (!$content) {
            return redirect()->route('admin.contents.index')->withErrors(['content' => 'Content not found.']);
        }

        $subjects = Subject::approved()->orderBy('name')->get();
        $levelGroups = LevelGroup::with('levels')->orderBy('display_order')->get();
        $categories = ContentCategory::orderBy('name')->get();

        if ($contentType === 'video') {
            $availableQuizzes = Quiz::with('subject')->where(function($q) use ($contentId) {
                $q->whereNull('video_id')->orWhere('video_id', $contentId);
            })->latest()->get();
            $availableDocuments = Document::with('uploader')->latest()->get();
        } else {
            $availableQuizzes = collect();
            $availableDocuments = collect();
        }

        return view('admin.contents.edit', compact('content', 'contentType', 'subjects', 'availableQuizzes', 'availableDocuments', 'levelGroups', 'categories'));
    }

    /**
     * Update content from unified contents page
     */
    public function updateContent(Request $request, $contentId)
    {
        $request->validate([
            'title' => 'required|string|max:255',
            'quiz_title' => 'nullable|string|max:255',
            'description' => 'nullable|string',
            'subject_id' => 'required|exists:subjects,id',
            'grade_level' => 'nullable|string',
            'level_ids' => 'nullable|array',
            'level_ids.*' => 'exists:levels,id',
            'quiz_id' => 'nullable|exists:quizzes,id', // For video associations
            'document_ids' => 'nullable|array',
            'document_ids.*' => 'exists:documents,id',
            'new_documents' => 'nullable|array',
            'new_documents.*' => 'file|mimes:pdf,ppt,pptx|max:51200',
            'is_featured' => 'boolean',
            'category_ids' => 'nullable|array',
            'category_ids.*' => 'exists:content_categories,id',
            'quiz_data' => 'nullable|string', // JSON string from builder
            'quiz_difficulty' => 'nullable|string',
            'quiz_time_limit' => 'nullable|integer',
            'shuffle_questions' => 'boolean',
            'status' => 'nullable|string|in:draft,published',
            'thumbnail' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|max:5120',
            'thumbnail_file' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|max:5120',
            'remove_thumbnail' => 'nullable|boolean',
        ]);

        // Resolve the target status from the form (empty = keep current)
        $newStatus = $request->filled('status') ? $request->input('status') : null;

        // Find the content with explicit type priority
        $contentType = $request->input('content_type') ?: $request->input('type') ?: $request->query('type');
        $content = null;

        if ($contentType === 'quiz') {
            $content = Quiz::find($contentId);
            if (!$content) {
                $containerVideo = Video::find($contentId);
                if ($containerVideo && ($containerVideo->quiz_id || $containerVideo->quizzes()->exists())) {
                    $attachedQuizId = $containerVideo->quiz_id ?: $containerVideo->quizzes()->first()->id;
                    $content = Quiz::find($attachedQuizId);
                    if (!$content) {
                        $content = $containerVideo;
                        $contentType = 'video';
                    }
                }
            }
        } elseif ($contentType === 'document') {
            $content = Document::find($contentId);
            if (!$content) {
                $containerVideo = Video::find($contentId);
                if ($containerVideo && ($containerVideo->documents()->exists() || !empty($containerVideo->document_path))) {
                    $attachedDoc = $containerVideo->documents()->first();
                    $content = $attachedDoc ?: $containerVideo;
                    if (!$attachedDoc) $contentType = 'video';
                }
            }
        } elseif ($contentType === 'video') {
            $content = Video::find($contentId);
        }

        if (!$content) {
            if ($content = Quiz::find($contentId)) {
                $contentType = 'quiz';
            } elseif ($content = Document::find($contentId)) {
                $contentType = 'document';
            } elseif ($content = Video::find($contentId)) {
                $contentType = 'video';
            }
        }

        if (!$content) {
            return redirect()->route('admin.contents.index')->withErrors(['content' => 'Content not found.']);
        }

        try {
            DB::beginTransaction();

            if ($contentType === 'video') {
                // Update video info
                $videoUpdateData = [
                    'title' => $request->title,
                    'description' => $request->description,
                    'subject_id' => $request->subject_id,
                    'grade_level' => $request->grade_level,
                    'is_featured' => $request->has('is_featured'),
                    'quiz_id' => $request->filled('quiz_id') ? $request->quiz_id : null,
                ];
                if ($newStatus) {
                    $videoUpdateData['status'] = $newStatus === 'published' ? 'approved' : 'draft';
                }
                $content->update($videoUpdateData);

                // Handle custom thumbnail upload or reset
                if ($request->boolean('remove_thumbnail')) {
                    if ($content->thumbnail_path && Storage::disk('public')->exists($content->thumbnail_path)) {
                        Storage::disk('public')->delete($content->thumbnail_path);
                    }
                    $content->update(['thumbnail_path' => null]);
                } elseif ($request->hasFile('thumbnail') || $request->hasFile('thumbnail_file')) {
                    $thumbFile = $request->file('thumbnail') ?: $request->file('thumbnail_file');
                    if ($thumbFile->isValid()) {
                        if ($content->thumbnail_path && Storage::disk('public')->exists($content->thumbnail_path)) {
                            Storage::disk('public')->delete($content->thumbnail_path);
                        }
                        $newThumbPath = $this->imageOptimizer->storeThumbnail(
                            $thumbFile,
                            'thumbnails',
                            time() . '_thumb_' . $content->id
                        );
                        $content->update(['thumbnail_path' => $newThumbPath]);
                    }
                }

                if ($request->filled('quiz_id')) {
                    Quiz::where('id', $request->quiz_id)->update(['video_id' => $content->id]);
                    Quiz::where('video_id', $content->id)->where('id', '!=', $request->quiz_id)->update(['video_id' => null]);
                } else {
                    Quiz::where('video_id', $content->id)->update(['video_id' => null]);
                }

                // Update existing document associations
                if ($request->has('document_ids') && is_array($request->document_ids) && count($request->document_ids) > 0) {
                    Document::where('video_id', $content->id)->whereNotIn('id', $request->document_ids)->update(['video_id' => null]);
                    Document::whereIn('id', $request->document_ids)->update(['video_id' => $content->id]);
                } else {
                    Document::where('video_id', $content->id)->update(['video_id' => null]);
                    $content->update(['document_path' => null]);
                }

                // Handle new document file uploads
                if ($request->hasFile('new_documents')) {
                    foreach ($request->file('new_documents') as $docFile) {
                        if ($docFile->isValid()) {
                            $filename = time() . '_' . uniqid() . '.' . $docFile->getClientOriginalExtension();
                            $path = $docFile->storeAs('documents', $filename, 'public');

                            $newDoc = Document::create([
                                'title' => pathinfo($docFile->getClientOriginalName(), PATHINFO_FILENAME),
                                'file_path' => $path,
                                'file_type' => $docFile->getClientOriginalExtension(),
                                'file_size_bytes' => $docFile->getSize(),
                                'description' => 'Related document for video: ' . $content->title,
                                'uploaded_by' => Auth::id(),
                                'video_id' => $content->id,
                                'grade_level' => $content->grade_level,
                                'school_id' => $content->school_id,
                            ]);

                            // Inherit categories from parent video
                            $categoryIds = $content->categories()->pluck('content_categories.id')->toArray();
                            if (!empty($categoryIds)) {
                                $newDoc->categories()->sync($categoryIds);
                            }
                        }
                    }
                }

                // If quiz_data is provided, update or create the associated quiz content
                if ($request->filled('quiz_data')) {
                    $quiz = null;
                    if ($content->quiz_id) {
                        $quiz = Quiz::find($content->quiz_id);
                    }

                    // If quiz_data was submitted but no quiz exists yet, create a new Quiz record
                    if (!$quiz) {
                        $quiz = Quiz::create([
                            'title' => $request->filled('quiz_title') ? $request->quiz_title : $request->title,
                            'subject_id' => $request->subject_id,
                            'grade_level' => $request->grade_level,
                            'video_id' => $content->id,
                            'uploaded_by' => Auth::id(),
                            'status' => $newStatus ?? 'published',
                            'difficulty_level' => $request->quiz_difficulty ?? 'medium',
                            'time_limit_minutes' => $request->quiz_time_limit ?? 30,
                            'shuffle_questions' => $request->boolean('shuffle_questions'),
                            'quiz_data' => json_encode(['questions' => []]),
                        ]);
                        $content->update(['quiz_id' => $quiz->id]);
                    }

                    if ($quiz) {
                        $quizData = json_decode($request->quiz_data, true);
                        $quizData = $this->processQuizImages($quizData, $request);

                        // Strip internal shuffle flags to prevent double-shuffling bugs
                        if (isset($quizData['_shuffled_seed'])) {
                            unset($quizData['_shuffled_seed']);
                        }

                        $quizUpdateData = [
                            'title' => $request->filled('quiz_title') ? $request->quiz_title : $request->title,
                            'quiz_data' => json_encode($quizData),
                            'difficulty_level' => $request->quiz_difficulty ?? $quiz->difficulty_level,
                            'time_limit_minutes' => $request->quiz_time_limit ?? $quiz->time_limit_minutes,
                            'shuffle_questions' => $request->boolean('shuffle_questions'),
                        ];
                        if ($newStatus) {
                            $quizUpdateData['status'] = $newStatus;
                        }
                        $quiz->update($quizUpdateData);

                        // Clear comprehensive caches to reflect updates immediately
                        try {
                            $quizController = new \App\Http\Controllers\Quiz\QuizController();
                            $quizController->clearQuizCaches($quiz->id);
                        } catch (\Exception $e) {
                            Log::warning('Could not clear comprehensive quiz cache', ['error' => $e->getMessage()]);
                            Cache::forget("quiz.{$quiz->id}");
                        }

                        // Send notification when transitioning draft → published
                        $wasQuizDraft = ($quiz->getOriginal('status') ?? 'published') === 'draft';
                        if ($wasQuizDraft && $newStatus === 'published') {
                            $this->notificationService->notifyNewQuiz($quiz);
                        }
                    }
                }
                // Update associated quiz status even when quiz_data wasn't edited
                elseif ($newStatus && $content->quiz_id) {
                    $quiz = Quiz::find($content->quiz_id);
                    if ($quiz) {
                        $wasQuizDraft = ($quiz->status ?? 'published') === 'draft';
                        $quiz->update(['status' => $newStatus]);

                        if ($wasQuizDraft && $newStatus === 'published') {
                            $this->notificationService->notifyNewQuiz($quiz);
                        }

                        try {
                            $quizController = new \App\Http\Controllers\Quiz\QuizController();
                            $quizController->clearQuizCaches($quiz->id);
                        } catch (\Exception $e) {
                            Cache::forget("quiz.{$quiz->id}");
                        }
                    }
                }
                if ($newStatus) {
                    Quiz::where('video_id', $content->id)->update(['status' => $newStatus]);
                }
            } elseif ($contentType === 'quiz') {
                // Update standalone quiz info
                $quizData = [];
                if ($request->filled('quiz_data')) {
                    $quizData = json_decode($request->quiz_data, true);
                    $quizData = $this->processQuizImages($quizData, $request);

                    // Strip internal shuffle flags to prevent double-shuffling bugs
                    if (isset($quizData['_shuffled_seed'])) {
                        unset($quizData['_shuffled_seed']);
                    }
                }

                $wasStandaloneDraft = ($content->status ?? 'published') === 'draft';
                $standaloneUpdateData = [
                    'title' => $request->title,
                    'subject_id' => $request->subject_id,
                    'grade_level' => $request->grade_level,
                    'difficulty_level' => $request->quiz_difficulty,
                    'time_limit_minutes' => $request->quiz_time_limit,
                    'quiz_data' => !empty($quizData) ? json_encode($quizData) : $content->quiz_data,
                    'shuffle_questions' => $request->boolean('shuffle_questions'),
                ];
                if ($newStatus) {
                    $standaloneUpdateData['status'] = $newStatus;
                }
                $content->update($standaloneUpdateData);

                // Send notification when transitioning draft → published
                if ($wasStandaloneDraft && $newStatus === 'published') {
                    $this->notificationService->notifyNewQuiz($content);
                }

                // Clear comprehensive caches for standalone quiz
                try {
                    $quizController = new \App\Http\Controllers\Quiz\QuizController();
                    $quizController->clearQuizCaches($contentId);
                } catch (\Exception $e) {
                    Log::warning('Could not clear comprehensive quiz cache', ['error' => $e->getMessage()]);
                    Cache::forget("quiz.{$contentId}");
                }

                // Update description and status in the associated video container if it exists
                if ($content->video_id) {
                    $videoUpdateData = [
                        'description' => $request->description,
                    ];
                    if ($newStatus) {
                        $videoUpdateData['status'] = $newStatus === 'published' ? 'approved' : 'draft';
                    }
                    Video::where('id', $content->video_id)->update($videoUpdateData);
                }
            } elseif ($contentType === 'document') {
                // Update standalone document info
                $content->update([
                    'title' => $request->title,
                    'description' => $request->description,
                    'grade_level' => $request->grade_level,
                    'is_featured' => $request->has('is_featured'),
                ]);
            }

            // Sync levels (common for all content types)
            if ($request->has('level_ids')) {
                $levelIds = (array) $request->input('level_ids');
                $content->syncLevels($levelIds);
                if ($contentType === 'video') {
                    foreach ($content->documents as $doc) {
                        $doc->syncLevels($levelIds);
                    }
                    foreach ($content->quizzes as $q) {
                        $q->syncLevels($levelIds);
                    }
                }
            } elseif ($request->filled('grade_level')) {
                $matchedLvl = Level::where('title', $request->grade_level)->orWhere('slug', $request->grade_level)->first();
                if ($matchedLvl) {
                    $content->syncLevels([$matchedLvl->id]);
                }
            }

            // Sync categories (common for all content types)
            if ($request->has('category_ids')) {
                $content->categories()->sync($request->category_ids);
            } else {
                $content->categories()->detach();
            }

            DB::commit();

            // Build a user-friendly success message based on what happened
            $statusMessage = 'Content updated successfully!';
            if ($newStatus === 'published') {
                $statusMessage = 'Content published successfully!';
            } elseif ($newStatus === 'draft') {
                $statusMessage = 'Content saved as draft.';
            }

            return redirect()->route('admin.contents.index')->with('success', $statusMessage);

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Content update failed', [
                'content_id' => $contentId,
                'type' => $contentType,
                'error' => $e->getMessage()
            ]);
            return back()->withErrors(['error' => 'Update failed: ' . $e->getMessage()])->withInput();
        }
    }

    /**
     * AJAX endpoint to quickly assign/reassign levels to any content (Video, Document, Quiz)
     */
    public function updateContentLevels(Request $request)
    {
        $request->validate([
            'content_type' => 'required|string|in:video,document,quiz',
            'content_id' => 'required|integer',
            'level_ids' => 'nullable|array',
            'level_ids.*' => 'exists:levels,id',
        ]);

        $type = $request->content_type;
        $id = $request->content_id;
        $levelIds = array_values(array_filter(array_map('intval', (array) $request->input('level_ids', []))));

        $model = match($type) {
            'video' => Video::with(['documents', 'quizzes'])->findOrFail($id),
            'document' => Document::findOrFail($id),
            'quiz' => Quiz::findOrFail($id),
        };

        $model->syncLevels($levelIds);

        // If video, propagate to child documents and quizzes
        if ($type === 'video') {
            foreach ($model->documents as $doc) {
                $doc->syncLevels($levelIds);
            }
            foreach ($model->quizzes as $q) {
                $q->syncLevels($levelIds);
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Level assignments updated successfully!',
            'assigned_levels' => $model->fresh()->assigned_levels_list,
            'level_ids' => $model->fresh()->assigned_level_ids,
        ]);
    }


    /**
     * Delete content from unified contents page
     */
    public function destroyContent(Request $request, $contentId)
    {
        $requestedType = $request->input('type') ?: $request->query('type');
        $content = null;
        $contentType = $requestedType;

        // Look up by explicitly requested type first
        if ($contentType === 'quiz') {
            $content = Quiz::find($contentId);
            if (!$content) {
                $containerVideo = Video::find($contentId);
                if ($containerVideo && ($containerVideo->quiz_id || $containerVideo->quizzes()->exists())) {
                    $attachedQuizId = $containerVideo->quiz_id ?: $containerVideo->quizzes()->first()->id;
                    $content = Quiz::find($attachedQuizId);
                    if (!$content) {
                        $content = $containerVideo;
                        $contentType = 'video';
                    }
                }
            }
        } elseif ($contentType === 'document') {
            $content = Document::find($contentId);
            if (!$content) {
                $containerVideo = Video::find($contentId);
                if ($containerVideo && ($containerVideo->documents()->exists() || !empty($containerVideo->document_path))) {
                    $attachedDoc = $containerVideo->documents()->first();
                    $content = $attachedDoc ?: $containerVideo;
                    if (!$attachedDoc) $contentType = 'video';
                }
            }
        } elseif ($contentType === 'video') {
            $content = Video::find($contentId);
        }

        // Fallback: search models if type was not provided
        if (!$content) {
            if ($content = Quiz::find($contentId)) {
                $contentType = 'quiz';
            } elseif ($content = Document::find($contentId)) {
                $contentType = 'document';
            } elseif ($content = Video::find($contentId)) {
                $contentType = 'video';
            }
        }

        if (!$content) {
            return response()->json(['success' => false, 'message' => 'Content not found.'], 404);
        }

        try {
            $vimeoDeletionSuccess = true;
            $vimeoDeletionError = null;

            // Special handling for video deletion based on source
            if ($contentType === 'video') {
                // For Vimeo videos, delete from both database and Vimeo
                if ($content->video_source === 'vimeo' && $content->vimeo_id) {
                    Log::info('Preparing to delete Vimeo video from both database and Vimeo', [
                        'video_id' => $content->id,
                        'vimeo_id' => $content->vimeo_id,
                        'admin_id' => Auth::id()
                    ]);

                    // Attempt to delete from Vimeo first
                    try {
                        $vimeoService = new VimeoService();
                        $vimeoDeletionSuccess = $vimeoService->deleteVideo($content->vimeo_id);

                        if ($vimeoDeletionSuccess) {
                            Log::info('Successfully deleted video from Vimeo', [
                                'video_id' => $content->id,
                                'vimeo_id' => $content->vimeo_id,
                                'admin_id' => Auth::id()
                            ]);
                        } else {
                            Log::warning('Failed to delete video from Vimeo, but proceeding with database deletion', [
                                'video_id' => $content->id,
                                'vimeo_id' => $content->vimeo_id,
                                'admin_id' => Auth::id()
                            ]);
                            $vimeoDeletionError = 'Failed to delete from Vimeo, but video removed from database';
                        }
                    } catch (\Exception $e) {
                        Log::error('Exception deleting video from Vimeo, proceeding with database deletion', [
                            'video_id' => $content->id,
                            'vimeo_id' => $content->vimeo_id,
                            'admin_id' => Auth::id(),
                            'error' => $e->getMessage()
                        ]);
                        $vimeoDeletionSuccess = false;
                        $vimeoDeletionError = 'Error deleting from Vimeo: ' . $e->getMessage() . ', but video removed from database';
                    }
                }
                // For YouTube videos, we only delete from database (as requested)
                elseif ($content->video_source === 'youtube') {
                    Log::info('Deleting YouTube video from database only', [
                        'video_id' => $content->id,
                        'youtube_video_id' => $content->external_video_id,
                        'admin_id' => Auth::id()
                    ]);
                }
            }

            $deleteRelated = $request->input('delete_related', true);

            // Delete the content from database
            switch ($contentType) {
                case 'video':
                    $this->destroyVideo($content, $deleteRelated);
                    break;
                case 'document':
                    if ($content->file_path && Storage::disk('public')->exists($content->file_path)) {
                        Storage::disk('public')->delete($content->file_path);
                    }
                    $content->delete();
                    break;
                case 'quiz':
                    $content->delete();
                    break;
                default:
                    return response()->json(['success' => false, 'message' => 'Unknown content type.'], 400);
            }

            // Prepare response message based on deletion results
            if ($contentType === 'video' && $content->video_source === 'vimeo') {
                if ($vimeoDeletionSuccess) {
                    $message = $deleteRelated ? 'Video and related content deleted fully!' : 'Video media deleted successfully. Related content preserved.';
                } else {
                    $message = $vimeoDeletionError ?: 'Video removed in database, but Vimeo deletion might have failed.';
                }
            } elseif ($contentType === 'video' && $content->video_source === 'youtube') {
                $message = $deleteRelated ? 'Video (from db) and related content deleted fully!' : 'Video media info cleared. Related content preserved.';
            } elseif ($contentType === 'video') {
                $message = $deleteRelated ? 'Content package deleted successfully!' : 'Video media deleted successfully. Related content preserved.';
            } else {
                $message = ucfirst($contentType) . ' deleted successfully!';
            }

            return response()->json([
                'success' => true,
                'message' => $message,
                'vimeo_deletion_success' => $contentType === 'video' && $content->video_source === 'vimeo' ? $vimeoDeletionSuccess : null
            ]);

        } catch (\Exception $e) {
            Log::error('Content deletion failed', [
                'content_id' => $contentId,
                'content_type' => $contentType,
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to delete content: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Handle bulk actions (delete, approve, categorize) on contents
     */
    public function bulkAction(Request $request, BulkContentActionService $bulkService)
    {
        $request->validate([
            'action' => 'required|string|in:delete,approve,categorize',
            'items' => 'required|array|min:1',
            'category_id' => 'nullable|integer|exists:content_categories,id',
            'delete_related' => 'nullable|boolean',
        ]);

        $action = $request->input('action');
        $items = $request->input('items', []);
        $deleteRelated = $request->boolean('delete_related', true);
        $categoryId = $request->input('category_id');

        try {
            switch ($action) {
                case 'delete':
                    $result = $bulkService->bulkDelete($items, $deleteRelated);
                    break;
                case 'approve':
                    $result = $bulkService->bulkApprove($items);
                    break;
                case 'categorize':
                    if (!$categoryId) {
                        return response()->json(['success' => false, 'message' => 'Category is required for bulk categorization.'], 422);
                    }
                    $result = $bulkService->bulkCategorize($items, $categoryId);
                    break;
                default:
                    return response()->json(['success' => false, 'message' => 'Invalid bulk action.'], 400);
            }

            Log::channel('security')->info('contents_bulk_action_executed', [
                'admin_id' => Auth::id(),
                'action' => $action,
                'items_count' => count($items),
                'result' => $result,
                'ip' => get_client_ip(),
                'timestamp' => now()->toISOString()
            ]);

            return response()->json($result);
        } catch (\Exception $e) {
            Log::error('Bulk content action failed', [
                'admin_id' => Auth::id(),
                'action' => $action,
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Bulk action failed: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Fix Vimeo video privacy settings for embedding
     */
    public function fixVimeoPrivacy(Request $request)
    {
        try {
            $vimeoService = new VimeoService();
            $result = $vimeoService->fixAllVimeoVideoPrivacy();

            if ($result['success']) {
                Log::channel('security')->info('vimeo_privacy_fix_completed', [
                    'admin_id' => Auth::id(),
                    'updated_videos' => $result['updated'],
                    'failed_videos' => $result['failed'],
                    'ip' => get_client_ip(),
                    'user_agent' => $request->userAgent(),
                    'timestamp' => now()->toISOString()
                ]);

                return response()->json([
                    'success' => true,
                    'message' => $result['message'],
                    'updated' => $result['updated'],
                    'failed' => $result['failed']
                ]);
            } else {
                return response()->json([
                    'success' => false,
                    'message' => 'Failed to fix Vimeo privacy settings: ' . ($result['error'] ?? 'Unknown error')
                ], 500);
            }

        } catch (\Exception $e) {
            Log::error('vimeo_privacy_fix_failed', [
                'admin_id' => Auth::id(),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'ip' => get_client_ip(),
                'timestamp' => now()->toISOString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to fix Vimeo privacy settings: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Upload video component only
     */
    public function uploadVideoComponent(Request $request)
    {
        try {
            // Log all request inputs for debugging
            Log::info('Video upload component request received', [
                'has_upload_id' => $request->filled('upload_id'),
                'has_title' => $request->filled('title'),
                'has_subject_id' => $request->filled('subject_id'),
                'has_description' => $request->filled('description'),
                'has_grade_level' => $request->filled('grade_level'),
                'has_video_source' => $request->filled('video_source'),
                'all_params' => array_keys($request->all())
            ]);

            // Manually load config if not cached
            $uploadConfig = config('uploads');
            if (!$uploadConfig) {
                Log::warning('Config cache missing, reloading from file');
                // Force reload from file
                $uploadConfig = include config_path('uploads.php');
            }

            if (!$uploadConfig || !is_array($uploadConfig)) {
                Log::error('Upload config invalid', ['config_value' => $uploadConfig, 'config_type' => gettype($uploadConfig)]);
                throw new \Exception('Upload configuration not found or invalid');
            }

            // Ensure required config keys exist
            if (empty($uploadConfig['video']) || empty($uploadConfig['thumbnail'])) {
                throw new \Exception('Upload configuration missing required keys (video, thumbnail)');
            }

            $videoMaxSize = ($uploadConfig['video']['max_size'] ?? 32212254720) / 1024;
            $thumbnailMaxSize = ($uploadConfig['thumbnail']['max_size'] ?? 5242880) / 1024;

            // Log config loaded successfully
            Log::info('Upload config loaded successfully', [
                'has_video_config' => !empty($uploadConfig['video']),
                'has_thumbnail_config' => !empty($uploadConfig['thumbnail']),
                'video_max_size' => $videoMaxSize
            ]);

            // Determine if this is a chunked upload or direct file upload
            $isChunkedUpload = $request->filled('upload_id');
            $videoSource = strtolower(trim((string) $request->input('video_source', 'local')));
            $vimeoUrlInput = $request->input('vimeo_url') ?: ($videoSource === 'vimeo' ? $request->input('external_video_url') : null);
            $hasExternalUrl = $request->filled('external_video_url') || $request->filled('vimeo_url');

            $validationRules = [
                'title' => 'required|string|max:255',
                'subject_id' => 'required|exists:subjects,id',
                'description' => 'nullable|string',
                'grade_level' => 'nullable|string',
                'level_ids' => 'nullable|array',
                'level_ids.*' => 'exists:levels,id',
                'video_source' => 'required|in:local,youtube,vimeo,mux,none',
                'thumbnail_file' => 'nullable|image|mimes:' . implode(',', $uploadConfig['thumbnail']['mimes']) . '|max:' . $thumbnailMaxSize,
                'external_video_url' => ($videoSource === 'youtube' || $videoSource === 'mux' ? 'required' : 'nullable') . '|string|max:1000',
                'vimeo_url' => 'nullable|string|max:1000',
                'upload_destination' => 'nullable|string'
            ];

            if (!$isChunkedUpload) {
                $requiresFile = ($videoSource === 'local') || ($videoSource === 'vimeo' && !$hasExternalUrl);
                $validationRules['video_file'] = ($requiresFile ? 'required' : 'nullable') . '|file|mimes:' . implode(',', $uploadConfig['video']['mimes']) . '|max:' . $videoMaxSize;
            } else {
                $validationRules['upload_id'] = 'required|string';
            }

            $request->validate($validationRules, [
                'external_video_url.required' => $videoSource === 'mux'
                    ? 'Please enter a Mux stream URL or Playback ID.'
                    : 'Please enter a valid video URL.',
                'video_file.required' => 'Please select a video file to upload, or switch Video Source to YouTube / Vimeo / Mux.',
                'video_file.max' => 'Video file size cannot exceed ' . $uploadConfig['video']['max_size_display'] . '.',
                'video_file.mimes' => 'Invalid video format. Accepted formats: ' . implode(', ', array_map('strtoupper', $uploadConfig['video']['mimes'])) . '. Please ensure the file is a video file, not a document, image, or GIF.',
                'video_file.file' => 'The uploaded file is not a valid video file.',
                'thumbnail_file.max' => 'Thumbnail size cannot exceed ' . $uploadConfig['thumbnail']['max_size_display'] . '.',
                'thumbnail_file.mimes' => 'Thumbnail must be one of: ' . implode(', ', $uploadConfig['thumbnail']['mimes']) . '.',
                'thumbnail_file.image' => 'Thumbnail must be a valid image file.',
            ]);

            Log::info('Video upload validation passed', [
                'title' => $request->title,
                'subject_id' => $request->subject_id,
                'grade_level' => $request->grade_level,
                'video_source' => $videoSource,
                'is_chunked' => $isChunkedUpload
            ]);

            DB::beginTransaction();

            $hasFileUpload = $isChunkedUpload || $request->hasFile('video_file');
            $hasVideoContent = $hasFileUpload || $hasExternalUrl;

            $videoData = [
                'title' => $request->title,
                'subject_id' => $request->subject_id,
                'description' => $request->description,
                'grade_level' => $request->grade_level,
                'uploaded_by' => Auth::id(),
                'video_source' => $hasVideoContent ? ($videoSource !== '' ? $videoSource : 'local') : 'none',
                'status' => $hasFileUpload ? 'processing' : 'approved',
            ];

            // Handle URL-based video sources synchronously (no background file processing needed)
            if (!$hasFileUpload && $videoSource === 'vimeo' && !empty($vimeoUrlInput)) {
                $parsed = VideoSourceService::parseVideoUrl($vimeoUrlInput, 'vimeo');
                if ($parsed && $parsed['source'] === 'vimeo') {
                    $videoData['external_video_id'] = $parsed['video_id'];
                    $videoData['external_video_url'] = $parsed['embed_url'];
                    $videoData['vimeo_id'] = $parsed['video_id'];
                    $videoData['vimeo_embed_url'] = $parsed['embed_url'];
                    $videoData['video_source'] = 'vimeo';
                    $videoData['status'] = 'approved';
                } else {
                    throw new \InvalidArgumentException('Please enter a valid Vimeo URL (e.g. https://vimeo.com/123456789).');
                }
            } elseif (!$hasFileUpload && in_array($videoSource, ['youtube', 'mux'], true)) {
                $parsed = VideoSourceService::parseVideoUrl($request->external_video_url, $videoSource);
                if ($parsed && $parsed['source'] === $videoSource) {
                    $videoData['external_video_id'] = $parsed['video_id'];
                    $videoData['external_video_url'] = $parsed['embed_url'];
                    $videoData['video_source'] = $parsed['source'];
                    $videoData['status'] = 'approved';

                    if ($parsed['source'] === 'mux') {
                        $videoData['mux_playback_id'] = $parsed['video_id'];
                    } elseif ($parsed['source'] === 'youtube') {
                        try {
                            if (config('services.youtube.api_key')) {
                                $youtubeService = new YouTubeService();
                                $durationSeconds = $youtubeService->getVideoDuration($parsed['video_id']);
                                if ($durationSeconds) {
                                    $videoData['duration_seconds'] = $durationSeconds;
                                }
                            }
                        } catch (\Throwable $ytEx) {
                            Log::warning('Optional YouTube metadata lookup skipped', ['error' => $ytEx->getMessage()]);
                        }
                    }
                } else {
                    throw new \InvalidArgumentException(
                        $videoSource === 'youtube'
                            ? 'Please enter a valid YouTube URL (watch, youtu.be, shorts, or embed).'
                            : 'Please enter a valid Mux stream URL or Playback ID.'
                    );
                }
            } elseif (!$hasFileUpload && $request->filled('external_video_url')) {
                $parsed = VideoSourceService::parseVideoUrl($request->external_video_url);
                if ($parsed) {
                    $videoData['external_video_id'] = $parsed['video_id'];
                    $videoData['external_video_url'] = $parsed['embed_url'];
                    $videoData['video_source'] = $parsed['source'];
                    $videoData['status'] = 'approved';
                    if ($parsed['source'] === 'mux') {
                        $videoData['mux_playback_id'] = $parsed['video_id'];
                    }
                } else {
                    throw new \InvalidArgumentException('Invalid video URL provided.');
                }
            }

            $video = Video::create($videoData);

            // Sync levels if provided
            if ($request->has('level_ids')) {
                $video->syncLevels((array) $request->input('level_ids'));
            } elseif ($request->filled('grade_level')) {
                $matchedLvl = Level::where('title', $request->grade_level)->orWhere('slug', $request->grade_level)->first();
                if ($matchedLvl) {
                    $video->syncLevels([$matchedLvl->id]);
                }
            }

            // Sync categories if provided
            if ($request->has('category_ids')) {
                $video->categories()->sync($request->category_ids);
                Log::info('Video categories synced', [
                    'video_id' => $video->id,
                    'category_ids' => $request->category_ids
                ]);
            }

            // Notify if video is approved immediately (e.g. external URL)
            if ($video->status === 'approved') {
                $this->notificationService->notifyNewVideo($video);
            }

            // Create or update the background UploadTask
            $taskId = $request->input('task_id') ?: (string) Str::uuid();
            $uploadTask = UploadTask::updateOrCreate(
                ['id' => $taskId],
                [
                    'user_id' => Auth::id(),
                    'title' => $video->title,
                    'content_type' => 'video',
                    'related_video_id' => $video->id,
                    'status' => 'queued',
                    'progress' => 85,
                    'step_description' => 'Queued for background processing...',
                    'metadata' => [
                        'video_source' => $video->video_source,
                        'upload_destination' => $request->input('upload_destination'),
                    ]
                ]
            );

            // Handle file upload - either chunked or direct; URL/no-video skips background job & completes immediately
            $requiresProcessing = false;
            if ($isChunkedUpload) {
                $uploadId = $request->input('upload_id');
                $chunkFilename = $request->input('filename', 'video');
                $tempFilename = $uploadId . '_' . $chunkFilename;
                $tempPath = 'temp_videos/' . $tempFilename;

                if (!Storage::disk('public')->exists($tempPath)) {
                    throw new \Exception('Reassembled file not found. Upload may have failed.');
                }

                $video->update(['temp_file_path' => $tempPath]);
                if ($request->filled('upload_destination')) {
                    $video->update(['video_source' => $request->upload_destination]);
                }

                $requiresProcessing = true;
                if (app()->environment('local') && config('queue.default') === 'database') {
                    ProcessVideoUploadJob::dispatchAfterResponse($video->id, $uploadTask->id, $request->input('upload_destination'));
                } else {
                    ProcessVideoUploadJob::dispatch($video->id, $uploadTask->id, $request->input('upload_destination'));
                }

            } elseif ($request->hasFile('video_file')) {
                $videoFile = $request->file('video_file');
                $filename = time() . '_' . $video->id . '.' . $videoFile->getClientOriginalExtension();
                $tempPath = $videoFile->storeAs('temp_videos', $filename, 'public');
                $video->update(['temp_file_path' => $tempPath]);

                if ($request->filled('upload_destination')) {
                    $video->update(['video_source' => $request->upload_destination]);
                }

                $requiresProcessing = true;
                if (app()->environment('local') && config('queue.default') === 'database') {
                    ProcessVideoUploadJob::dispatchAfterResponse($video->id, $uploadTask->id, $request->input('upload_destination'));
                } else {
                    ProcessVideoUploadJob::dispatch($video->id, $uploadTask->id, $request->input('upload_destination'));
                }

            } else {
                // URL-based (YouTube, Vimeo URL, Mux) or No-Video: ready immediately with zero background queue delay
                $uploadTask->markCompleted('Saved and ready!');
            }

            // Handle thumbnail
            if ($request->hasFile('thumbnail_file')) {
                $thumbnailPath = $this->imageOptimizer->storeThumbnail(
                    $request->file('thumbnail_file'),
                    'thumbnails',
                    time() . '_thumb_' . $video->id
                );
                $video->update(['thumbnail_path' => $thumbnailPath]);
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => $requiresProcessing
                    ? 'Video uploaded and queued for background processing'
                    : 'Content saved and ready immediately!',
                'data' => [
                    'video_id' => $video->id,
                    'task_id' => $uploadTask->id,
                    'status' => $uploadTask->status,
                    'requires_processing' => $requiresProcessing,
                ]
            ]);

        } catch (\Illuminate\Validation\ValidationException $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => $e->validator->errors()->first(),
                'errors' => $e->errors(),
            ], 422);
        } catch (\InvalidArgumentException $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        } catch (\Exception $e) {
            DB::rollBack();

            Log::error('Video upload failed', [
                'error' => $e->getMessage(),
                'trace' => $e->getFile() . ':' . $e->getLine(),
                'request_data' => [
                    'title' => $request->input('title'),
                    'subject_id' => $request->input('subject_id'),
                    'has_upload_id' => $request->filled('upload_id'),
                    'has_video_file' => $request->hasFile('video_file')
                ]
            ]);
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * Get the live progress and status of a background upload task.
     */
    public function getUploadTaskStatus($taskId)
    {
        $task = UploadTask::where('id', $taskId)
            ->where('user_id', Auth::id())
            ->first();

        if (!$task) {
            return response()->json([
                'success' => false,
                'message' => 'Upload task not found'
            ], 404);
        }

        return response()->json([
            'success' => true,
            'task' => [
                'id' => $task->id,
                'title' => $task->title,
                'content_type' => $task->content_type,
                'status' => $task->status,
                'progress' => $task->progress,
                'step_description' => $task->step_description,
                'error_message' => $task->error_message,
                'related_video_id' => $task->related_video_id,
                'updated_at' => $task->updated_at->toIso8601String(),
            ]
        ]);
    }

    /**
     * Get genuinely active background upload tasks for the current user (never resurrect old finished tasks).
     */
    public function getActiveUploadTasks()
    {
        $tasks = UploadTask::where('user_id', Auth::id())
            ->whereIn('status', ['uploading', 'queued', 'processing'])
            ->where('created_at', '>=', now()->subHours(12))
            ->orderBy('created_at', 'desc')
            ->limit(10)
            ->get()
            ->map(function ($task) {
                return [
                    'id' => $task->id,
                    'title' => $task->title,
                    'content_type' => $task->content_type,
                    'status' => $task->status,
                    'progress' => $task->progress,
                    'step_description' => $task->step_description,
                    'error_message' => $task->error_message,
                    'related_video_id' => $task->related_video_id,
                    'created_at' => $task->created_at->toIso8601String(),
                ];
            });

        return response()->json([
            'success' => true,
            'tasks' => $tasks
        ]);
    }

    /**
     * Cancel an active upload task and purge any leftover chunk files.
     */
    public function cancelUploadTask($taskId)
    {
        $task = UploadTask::where('id', $taskId)
            ->where('user_id', Auth::id())
            ->first();

        if ($task) {
            $task->markCancelled();

            // Purge any temporary chunk directories matching this taskId
            $chunkDir = storage_path('app/public/temp_chunks/' . $taskId);
            if (file_exists($chunkDir)) {
                array_map('unlink', glob("{$chunkDir}/*.*"));
                @rmdir($chunkDir);
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Upload task cancelled'
        ]);
    }

    /**
     * Upload documents component only
     */
    public function uploadDocumentsComponent(Request $request)
    {
        try {
            Log::info('Documents upload component request received', [
                'has_video_id' => $request->filled('video_id'),
                'video_id' => $request->input('video_id'),
                'has_documents' => $request->hasFile('documents'),
                'all_params' => array_keys($request->all())
            ]);

            // Manually load config if not cached
            $uploadConfig = config('uploads');
            if (!$uploadConfig) {
                Log::warning('Config cache missing, reloading from file');
                $uploadConfig = include config_path('uploads.php');
            }

            if (!$uploadConfig || !is_array($uploadConfig)) {
                throw new \Exception('Upload configuration not found or invalid');
            }

            // Ensure required config keys exist
            if (empty($uploadConfig['document'])) {
                throw new \Exception('Upload configuration missing document config');
            }

            $documentMaxSize = ($uploadConfig['document']['max_size'] ?? 10485760) / 1024; // Convert bytes to KB

            Log::info('Documents config loaded', [
                'has_document_config' => !empty($uploadConfig['document']),
                'document_max_size' => $documentMaxSize
            ]);

            $request->validate([
                'video_id' => 'required|exists:videos,id',
                'documents' => 'required|array',
                'documents.*' => 'file|mimes:' . implode(',', $uploadConfig['document']['mimes']) . '|max:' . $documentMaxSize
            ], [
                'documents.*.max' => 'Each document cannot exceed ' . $uploadConfig['document']['max_size_display'] . '.',
                'documents.*.mimes' => 'Documents must be one of: ' . implode(', ', $uploadConfig['document']['mimes']) . '.',
            ]);

            Log::info('Documents upload validation passed', [
                'video_id' => $request->video_id,
                'documents_count' => count($request->file('documents'))
            ]);

            $video = Video::findOrFail($request->video_id);
            $documents = [];

            foreach ($request->file('documents') as $docFile) {
                $filename = time() . '_' . uniqid() . '.' . $docFile->getClientOriginalExtension();
                $path = $docFile->storeAs('documents', $filename, 'public');

                $docData = [
                    'title' => pathinfo($docFile->getClientOriginalName(), PATHINFO_FILENAME),
                    'file_path' => $path,
                    'description' => 'Related document for video: ' . $video->title,
                    'uploaded_by' => Auth::id(),
                    'video_id' => $video->id,
                    'grade_level' => $video->grade_level
                ];

                $document = Document::create($docData);

                // Inherit categories and levels from parent video
                $categoryIds = $video->categories()->pluck('content_categories.id')->toArray();
                if (!empty($categoryIds)) {
                    $document->categories()->sync($categoryIds);
                }
                if ($video->levels()->exists()) {
                    $document->syncLevels($video->levels()->pluck('levels.id')->toArray());
                } elseif ($request->has('level_ids')) {
                    $document->syncLevels((array) $request->input('level_ids'));
                }

                $documents[] = $document;
            }

            // Dispatch background SQ3R & AI processing job
            if (!empty($documents)) {
                $docIds = array_map(fn($d) => $d->id, $documents);
                $taskId = $request->input('task_id');
                if (app()->environment('local') && config('queue.default') === 'database') {
                    ProcessDocumentBatchJob::dispatchAfterResponse($docIds, $taskId);
                } else {
                    ProcessDocumentBatchJob::dispatch($docIds, $taskId);
                }
            }

            return response()->json([
                'success' => true,
                'message' => count($documents) . ' documents uploaded successfully',
                'data' => ['documents_count' => count($documents)]
            ]);

        } catch (\Exception $e) {
            Log::error('Documents upload failed', [
                'error' => $e->getMessage(),
                'trace' => $e->getFile() . ':' . $e->getLine(),
                'request_data' => [
                    'video_id' => $request->input('video_id'),
                    'has_documents' => $request->hasFile('documents')
                ]
            ]);
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * Upload quiz component only
     */
    public function uploadQuizComponent(Request $request)
    {
        try {
            $isDraft = $request->input('status') === 'draft';

            Log::info('Quiz upload component request received', [
                'has_video_id' => $request->filled('video_id'),
                'video_id' => $request->input('video_id'),
                'has_quiz_data' => $request->filled('quiz_data'),
                'is_draft' => $isDraft,
                'all_params' => array_keys($request->all())
            ]);

            // Use relaxed validation for drafts, strict for publishing
            if ($isDraft) {
                $request->validate([
                    'video_id' => 'required|exists:videos,id',
                    'quiz_data' => 'nullable|string',
                    'difficulty_level' => 'nullable|string',
                    'time_limit_minutes' => 'nullable|integer|min:0'
                ]);
            } else {
                $request->validate([
                    'video_id' => 'required|exists:videos,id',
                    'quiz_data' => 'required|string',
                    'difficulty_level' => 'required|string',
                    'time_limit_minutes' => 'required|integer|min:1'
                ]);
            }

            Log::info('Quiz upload validation passed', [
                'video_id' => $request->video_id,
                'difficulty_level' => $request->difficulty_level,
                'time_limit_minutes' => $request->time_limit_minutes,
                'status' => $isDraft ? 'draft' : 'published'
            ]);

            $video = Video::findOrFail($request->video_id);
            $quizData = json_decode($request->quiz_data ?? '{"questions":[]}', true);

            // Only enforce non-empty questions for published quizzes
            if (!$isDraft && empty($quizData['questions'])) {
                throw new \Exception('No questions found in quiz data');
            }

            // Use the subject associated with the video
            $subject = Subject::find($video->subject_id);

            // Handle quiz image uploads before creating the quiz record
            if ($request->hasFile('question_images')) {
                $quizData = $this->processQuizImageFiles($quizData, $request);

                // Also process any base64 images that might be present
                $quizData = $this->processQuizImages($quizData, $request);
            } else {
                // If no files, still check for base64 images
                $quizData = $this->processQuizImages($quizData, $request);
            }

            $quizDataToCreate = [
                'title' => $request->filled('quiz_title') ? $request->quiz_title : $video->title,
                'subject_id' => $subject->id,
                'uploaded_by' => Auth::id(),
                'grade_level' => $video->grade_level,
                'video_id' => $video->id,
                'quiz_data' => json_encode($quizData),
                'shuffle_questions' => $request->boolean('shuffle_questions'),
                'is_featured' => false,
                'status' => $isDraft ? 'draft' : 'published',
            ];

            $quiz = Quiz::create($quizDataToCreate);

            // Inherit categories and levels from parent video
            $categoryIds = $video->categories()->pluck('content_categories.id')->toArray();
            if (!empty($categoryIds)) {
                $quiz->categories()->sync($categoryIds);
            }
            if ($video->levels()->exists()) {
                $quiz->syncLevels($video->levels()->pluck('levels.id')->toArray());
            } elseif ($request->has('level_ids')) {
                $quiz->syncLevels((array) $request->input('level_ids'));
            }

            // Update video's quiz_id for consistency
            $video->quiz_id = $quiz->id;
            $video->save();

            // Only send notifications for published quizzes
            if (!$isDraft) {
                $this->notificationService->notifyNewQuiz($quiz);
            }

            $statusLabel = $isDraft ? 'saved as draft' : 'uploaded successfully';

            return response()->json([
                'success' => true,
                'message' => "Quiz {$statusLabel}",
                'data' => [
                    'quiz_id' => $quiz->id,
                    'questions_count' => $quiz->questions()->count(),
                    'status' => $isDraft ? 'draft' : 'published'
                ]
            ]);

        } catch (\Exception $e) {
            Log::error('Quiz upload failed', [
                'error' => $e->getMessage(),
                'trace' => $e->getFile() . ':' . $e->getLine(),
                'request_data' => [
                    'video_id' => $request->input('video_id'),
                    'has_quiz_data' => $request->filled('quiz_data')
                ]
            ]);
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * Process quiz images - convert base64 to files or handle file uploads
     */
    private function processQuizImages(array $quizData, Request $request): array
    {
        // Create directory for quiz images
        $quizImagesDir = 'quiz_images/' . date('Y/m');
        Storage::disk('public')->makeDirectory($quizImagesDir);

        // Process each question
        foreach ($quizData['questions'] as &$question) {
            // Handle question image
            if (!empty($question['image']) && strpos($question['image'], 'data:image') === 0) {
                // Base64 image - convert to file
                $question['image'] = $this->saveBase64Image($question['image'], $quizImagesDir);
            }

            // Handle sub-questions (specifically for essay questions)
            if (!empty($question['sub_questions'])) {
                foreach ($question['sub_questions'] as &$sub) {
                    if (!empty($sub['image']) && strpos($sub['image'], 'data:image') === 0) {
                        // Base64 image - convert to file
                        $sub['image'] = $this->saveBase64Image($sub['image'], $quizImagesDir);
                    }
                    // Handle nested sub_parts (roman numeral parts)
                    if (!empty($sub['has_sub_parts']) && !empty($sub['sub_parts'])) {
                        foreach ($sub['sub_parts'] as &$sp) {
                            if (!empty($sp['image']) && strpos($sp['image'], 'data:image') === 0) {
                                $sp['image'] = $this->saveBase64Image($sp['image'], $quizImagesDir);
                            }
                        }
                    }
                }
            }

            // Process options images
            if (!empty($question['options'])) {
                foreach ($question['options'] as &$option) {
                    if (!empty($option['image']) && strpos($option['image'], 'data:image') === 0) {
                        // Base64 image - convert to file
                        $option['image'] = $this->saveBase64Image($option['image'], $quizImagesDir);
                    }
                }
            }
        }

        return $quizData;
    }

    /**
     * Save quiz images uploaded with the quiz
     */
    private function saveQuizImages(array $quizData, Request $request, $quizId)
    {
        $uploadedImages = [];

        if ($request->hasFile('question_images')) {
            foreach ($request->file('question_images') as $index => $imageFile) {
                if ($imageFile && $imageFile->isValid()) {
                    // Store in quiz_images/{quiz_id} directory
                    $path = $imageFile->storeAs(
                        "quiz_images/{$quizId}",
                        "{$index}." . $imageFile->getClientOriginalExtension(),
                        'public'
                    );

                    $uploadedImages[$index] = $path;

                    Log::info('Quiz image saved', [
                        'quiz_id' => $quizId,
                        'image_index' => $index,
                        'file_path' => $path
                    ]);
                }
            }
        }

        return $uploadedImages;
    }

    /**
     * Process uploaded quiz image files
     */
    private function processQuizImageFiles(array $quizData, Request $request): array
    {
        // Create directory for quiz images
        $quizImagesDir = 'quiz_images/' . date('Y/m');
        Storage::disk('public')->makeDirectory($quizImagesDir);

        // Get all uploaded question images
        $questionImages = $request->file('question_images', []);

        // Process each question
        foreach ($quizData['questions'] as &$question) {
            // Handle uploaded question image
            if (!empty($question['has_image']) && isset($question['image_index'])) {
                $imageIndex = $question['image_index'];

                if (isset($questionImages[$imageIndex]) && $questionImages[$imageIndex]->isValid()) {
                    $imageFile = $questionImages[$imageIndex];
                    $filename = uniqid() . '_' . time() . '.' . $imageFile->getClientOriginalExtension();
                    $filePath = $imageFile->storeAs($quizImagesDir, $filename, 'public');

                    // Update question with the image URL
                    $question['image'] = asset('storage/' . $filePath);

                    // Remove the has_image and image_index as they're no longer needed
                    unset($question['has_image']);
                    unset($question['image_index']);

                    Log::info('Quiz image processed', [
                        'question_id' => $question['id'],
                        'image_index' => $imageIndex,
                        'file_path' => $filePath,
                        'image_url' => $question['image']
                    ]);
                } else {
                    Log::warning('Quiz image file not found or invalid', [
                        'question_id' => $question['id'],
                        'image_index' => $imageIndex,
                        'available_files' => array_keys($questionImages)
                    ]);
                }
            }

            // Process options images (if any)
            if (!empty($question['options'])) {
                foreach ($question['options'] as &$option) {
                    // Handle uploaded option images if needed
                    // (Currently not implemented in frontend, but structure is ready)
                }
            }
        }

        return $quizData;
    }

    /**
     * Save base64 image to file
     */
    private function saveBase64Image(string $base64Image, string $directory): string
    {
        $imageData = explode(',', $base64Image);
        $imageInfo = explode(';', $imageData[0]);
        $mimeType = explode(':', $imageInfo[0])[1];
        $extension = explode('/', $mimeType)[1];

        // Decode base64 image
        $imageContent = base64_decode($imageData[1]);

        // Generate unique filename
        $filename = uniqid() . '_' . time() . '.' . $extension;
        $filePath = $directory . '/' . $filename;

        // Save to storage
        Storage::disk('public')->put($filePath, $imageContent);

        // Return the public URL
        return asset('storage/' . $filePath);
    }

    /**
     * Delete video from Vimeo only (called after database deletion)
     */
    public function destroyVimeoVideo(Request $request)
    {
        $request->validate([
            'vimeo_id' => 'required|string',
            'video_id' => 'required|integer'
        ]);

        $vimeoId = $request->vimeo_id;
        $videoId = $request->video_id;

        try {
            Log::info('Attempting to delete video from Vimeo only', [
                'video_id' => $videoId,
                'vimeo_id' => $vimeoId,
                'admin_id' => Auth::id()
            ]);

            $vimeoService = new VimeoService();
            $deletionSuccess = $vimeoService->deleteVideo($vimeoId);

            if ($deletionSuccess) {
                Log::info('Successfully deleted video from Vimeo', [
                    'video_id' => $videoId,
                    'vimeo_id' => $vimeoId,
                    'admin_id' => Auth::id()
                ]);

                return response()->json([
                    'success' => true,
                    'message' => 'Video successfully deleted from Vimeo!'
                ]);
            } else {
                Log::warning('Failed to delete video from Vimeo', [
                    'video_id' => $videoId,
                    'vimeo_id' => $vimeoId,
                    'admin_id' => Auth::id()
                ]);

                return response()->json([
                    'success' => false,
                    'message' => 'Failed to delete video from Vimeo. It may have already been deleted or you may not have permission.'
                ], 500);
            }

        } catch (\Exception $e) {
            Log::error('Exception deleting video from Vimeo', [
                'video_id' => $videoId,
                'vimeo_id' => $vimeoId,
                'admin_id' => Auth::id(),
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'An error occurred while deleting from Vimeo: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Delete YouTube content and all related data
     */
    public function destroyYouTubeContent(Request $request, $contentId)
    {
        try {
            DB::beginTransaction();

            // Find the video content
            $video = Video::findOrFail($contentId);

            // Verify it's YouTube content
            if ($video->video_source !== 'youtube') {
                return response()->json([
                    'success' => false,
                    'message' => 'This content is not a YouTube video.'
                ], 400);
            }

            // Log the deletion action
            Log::channel('security')->info('youtube_content_deletion_started', [
                'admin_id' => Auth::id(),
                'video_id' => $video->id,
                'video_title' => $video->title,
                'youtube_video_id' => $video->external_video_id,
                'ip' => get_client_ip(),
                'user_agent' => $request->userAgent(),
                'timestamp' => now()->toISOString()
            ]);

            // Delete related comments
            $commentsCount = Comment::where('video_id', $video->id)->count();
            Comment::where('video_id', $video->id)->delete();

            // Delete related documents
            $documentsCount = Document::where('video_id', $video->id)->count();
            $documents = Document::where('video_id', $video->id)->get();
            foreach ($documents as $document) {
                if ($document->file_path) {
                    Storage::disk('public')->delete($document->file_path);
                }
                $document->delete();
            }

            // Delete related quizzes and their attempts/ratings
            $quizzesCount = Quiz::where('video_id', $video->id)->count();
            $quizzes = Quiz::where('video_id', $video->id)->get();
            foreach ($quizzes as $quiz) {
                // Delete quiz attempts
                QuizAttempt::where('quiz_id', $quiz->id)->delete();
                // Delete quiz ratings
                QuizRating::where('quiz_id', $quiz->id)->delete();
                // Delete the quiz
                $quiz->delete();
            }

            // Delete the video itself (this will also delete any associated files via the model's deleteFiles method)
            $video->deleteFiles();
            $video->delete();

            DB::commit();

            Log::channel('security')->info('youtube_content_deletion_completed', [
                'admin_id' => Auth::id(),
                'video_id' => $video->id,
                'video_title' => $video->title,
                'deleted_comments' => $commentsCount,
                'deleted_documents' => $documentsCount,
                'deleted_quizzes' => $quizzesCount,
                'ip' => get_client_ip(),
                'user_agent' => $request->userAgent(),
                'timestamp' => now()->toISOString()
            ]);

            return response()->json([
                'success' => true,
                'message' => 'YouTube content and all related data deleted successfully.',
                'deleted_items' => [
                    'comments' => $commentsCount,
                    'documents' => $documentsCount,
                    'quizzes' => $quizzesCount
                ]
            ]);

        } catch (\Exception $e) {
            DB::rollBack();

            Log::error('youtube_content_deletion_failed', [
                'admin_id' => Auth::id(),
                'video_id' => $contentId,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'ip' => get_client_ip(),
                'timestamp' => now()->toISOString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to delete YouTube content: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Handle chunked video upload (for large files)
     * Uploads video in chunks to overcome server size limits
     */
    public function uploadVideoChunk(ChunkedVideoUploadRequest $request)
    {
        try {
            $uploadConfig = config('uploads');
            $uploadId = $request->input('upload_id');
            $chunkIndex = (int) $request->input('chunk_index', 0);
            $totalChunks = (int) $request->input('total_chunks', 0);
            $filename = $request->input('filename');

            // Validate inputs
            if (empty($uploadId) || empty($filename) || $totalChunks <= 0) {
                throw new \Exception('Missing required fields: upload_id, filename, or total_chunks');
            }

            // Create temporary storage directory for chunks using public disk
            $tempChunksDir = storage_path('app/public/temp_chunks/' . $uploadId);
            if (!file_exists($tempChunksDir)) {
                mkdir($tempChunksDir, 0755, true);
            }

            // Store the chunk
            $chunkFile = $request->file('chunk');
            if (!$chunkFile) {
                throw new \Exception('No chunk file provided');
            }

            $chunkPath = $tempChunksDir . '/chunk_' . $chunkIndex;
            $chunkFile->move($tempChunksDir, 'chunk_' . $chunkIndex);

            // Check if all chunks are uploaded
            $uploadedChunks = count(glob($tempChunksDir . '/chunk_*'));

            if ($uploadedChunks === $totalChunks) {
                // All chunks uploaded, reassemble the file
                $tempVideosDir = storage_path('app/public/temp_videos');
                if (!file_exists($tempVideosDir)) {
                    mkdir($tempVideosDir, 0755, true);
                }
                $finalPath = $tempVideosDir . '/' . $uploadId . '_' . $filename;
                $finalDir = dirname($finalPath);

                if (!file_exists($finalDir)) {
                    mkdir($finalDir, 0755, true);
                }

                $finalFile = fopen($finalPath, 'wb');

                if (!$finalFile) {
                    throw new \Exception('Could not create final video file');
                }

                // Reassemble chunks in order
                for ($i = 0; $i < $totalChunks; $i++) {
                    $chunkPath = $tempChunksDir . '/chunk_' . $i;
                    if (!file_exists($chunkPath)) {
                        throw new \Exception('Missing chunk ' . $i);
                    }

                    $chunkContent = file_get_contents($chunkPath);
                    fwrite($finalFile, $chunkContent);
                    unlink($chunkPath); // Delete chunk after writing
                }

                fclose($finalFile);

                // Clean up temp directory
                if (file_exists($tempChunksDir)) {
                    rmdir($tempChunksDir);
                }

                return response()->json([
                    'success' => true,
                    'message' => 'All chunks uploaded successfully',
                    'data' => [
                        'upload_id' => $uploadId,
                        'completed' => true,
                        'temp_path' => 'temp_videos/' . $uploadId . '_' . $filename
                    ]
                ]);
            }

            return response()->json([
                'success' => true,
                'message' => 'Chunk ' . $chunkIndex . ' uploaded successfully',
                'data' => [
                    'upload_id' => $uploadId,
                    'chunk_index' => $chunkIndex,
                    'uploaded_chunks' => $uploadedChunks,
                    'total_chunks' => $totalChunks,
                    'completed' => false
                ]
            ]);

        } catch (\Exception $e) {
            Log::error('Chunked video upload failed', [
                'error' => $e->getMessage(),
                'upload_id' => $request->input('upload_id') ?? 'unknown'
            ]);

            return response()->json([
                'success' => false,
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Export revenue trends to CSV
     */
    public function exportRevenueTrends()
    {
        $trends = RevenueSummary::monthly()
            ->orderBy('period_date', 'asc')
            ->limit(12)
            ->get()
            ->map(fn($t) => [
                'Month' => $t->period_date->format('M Y'),
                'Revenue' => (float) $t->revenue,
                'Payments' => $t->payments_count,
                'Subscriptions' => $t->subscriptions_count
            ]);

        return $this->exportToCsv($trends, 'revenue_trends');
    }

    /**
     * Export revenue summary data to CSV
     */
    public function exportRevenueSummary($type)
    {
        $validTypes = ['annual', 'monthly', 'weekly'];
        if (!in_array($type, $validTypes)) {
            return redirect()->back()->with('error', 'Invalid export type.');
        }

        $summaries = RevenueSummary::where('period_type', $type)
            ->orderBy('period_date', 'desc')
            ->get();

        $filename = "revenue_summary_{$type}_" . now()->format('Y-m-d') . ".csv";

        $headers = [
            "Content-type" => "text/csv",
            "Content-Disposition" => "attachment; filename=$filename",
            "Pragma" => "no-cache",
            "Cache-Control" => "must-revalidate, post-check=0, pre-check=0",
            "Expires" => "0"
        ];

        $columns = ['Period', 'Revenue (GH₵)', 'Payments Count', 'Subscriptions Count'];

        $callback = function () use ($summaries, $columns, $type) {
            $file = fopen('php://output', 'w');
            fputcsv($file, $columns);

            foreach ($summaries as $report) {
                $period = $report->period_date ? $report->period_date->format($type === 'annual' ? 'Y' : ($type === 'monthly' ? 'M Y' : 'M d, Y')) : 'N/A';
                fputcsv($file, [
                    $period,
                    (float) $report->revenue,
                    $report->payments_count,
                    $report->subscriptions_count
                ]);
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Upload image from Quill editor
     */
    public function uploadImage(Request $request)
    {
        $request->validate([
            'image' => 'required|image|mimes:jpeg,png,jpg,gif,svg,webp|max:5120', // 5MB max
        ]);

        try {
            $path = $request->file('image')->store('content-images', 'public');
            return response()->json([
                'success' => true,
                'url' => asset('storage/' . $path)
            ]);
        } catch (\Exception $e) {
            Log::error('Image upload failed: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Image upload failed'
            ], 500);
        }
    }

    /**
     * Display listing of tutor applications for admin verification.
     */
    public function tutors(Request $request)
    {
        $query = TutorProfile::with(['user', 'tutorSubjects.subject']);

        if ($request->filled('status')) {
            if ($request->status === 'approved') {
                $query->where('is_approved', true);
            } elseif ($request->status === 'pending') {
                $query->where('is_approved', false);
            }
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->whereHas('user', function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%");
            });
        }

        $tutors = $query->latest()->paginate(15);
        $pendingCount = TutorProfile::where('is_approved', false)->count();
        $approvedCount = TutorProfile::where('is_approved', true)->count();

        return view('admin.tutors.index', compact('tutors', 'pendingCount', 'approvedCount'));
    }

    /**
     * Show tutor application detail view for verification.
     */
    public function showTutor($id)
    {
        $tutorProfile = TutorProfile::with(['user', 'tutorSubjects.subject'])->findOrFail($id);
        return view('admin.tutors.show', compact('tutorProfile'));
    }

    /**
     * Approve tutor application.
     */
    public function approveTutor($id)
    {
        $tutorProfile = TutorProfile::with('user')->findOrFail($id);
        $tutorProfile->update([
            'is_approved' => true,
            'is_verified' => true,
        ]);

        // Auto-approve any pending custom subjects requested by this tutor
        $tutorSubjectIds = \App\Models\TutorSubject::where('user_id', $tutorProfile->user_id)->pluck('subject_id');
        if ($tutorSubjectIds->isNotEmpty()) {
            \App\Models\Subject::whereIn('id', $tutorSubjectIds)
                ->where('status', \App\Models\Subject::STATUS_PENDING)
                ->update(['status' => \App\Models\Subject::STATUS_APPROVED]);
        }

        return redirect()->route('admin.tutors.index')
            ->with('success', "Tutor application for {$tutorProfile->user->name} has been approved successfully.");
    }

    /**
     * Reject tutor application.
     */
    public function rejectTutor(Request $request, $id)
    {
        $tutorProfile = TutorProfile::with('user')->findOrFail($id);
        $tutorProfile->update([
            'is_approved' => false,
        ]);

        return redirect()->route('admin.tutors.index')
            ->with('info', "Tutor application for {$tutorProfile->user->name} has been set to unapproved.");
    }

    /**
     * Delete a tutor's tutor profile while keeping their underlying DigiLearn user account.
     */
    public function destroyTutorProfile(Request $request, $id, TutorAccountService $tutorAccountService)
    {
        $tutorProfile = TutorProfile::with('user')->findOrFail($id);
        $actor = Auth::user();

        if ((int) $tutorProfile->user_id === (int) $actor->id) {
            return back()->with('error', 'You cannot delete your own tutor profile from the admin panel.');
        }

        $tutorName = $tutorProfile->user->name ?? 'Tutor';
        $tutorAccountService->deleteTutorProfile($tutorProfile, true, $actor->id);

        return redirect()->route('admin.tutors.index')
            ->with('success', "Tutor profile for {$tutorName} has been deleted.");
    }

    /**
     * Soft-delete a tutor's entire DigiLearn user account and remove their tutor profile (super-admin only).
     */
    public function destroyTutorAccount(Request $request, $id, TutorAccountService $tutorAccountService)
    {
        $actor = Auth::user();

        if (!($actor->is_superuser || $actor->hasRole('super-admin'))) {
            abort(403, 'Only super administrators can permanently delete user accounts.');
        }

        if (!$tutorAccountService->verifySuperAdminAuthorization($request, $actor)) {
            return back()->with('error', 'Incorrect super-admin password or recovery code. Full account deletion was cancelled.');
        }

        $tutorProfile = TutorProfile::with('user')->findOrFail($id);
        $targetUser = $tutorProfile->user;

        if (!$targetUser) {
            $tutorAccountService->deleteTutorProfile($tutorProfile, true, $actor->id);

            return redirect()->route('admin.tutors.index')
                ->with('success', 'Orphaned tutor profile has been removed.');
        }

        if ((int) $targetUser->id === (int) $actor->id) {
            return back()->with('error', 'You cannot delete your own administrator account.');
        }

        $tutorName = $targetUser->name;
        $tutorAccountService->deleteFullUserAccount($targetUser, true, $actor->id);

        return redirect()->route('admin.tutors.index')
            ->with('success', "Account and tutor profile for {$tutorName} have been deleted.");
    }

    /**
     * List submitted account/data deletion requests for super-admin review.
     */
    public function accountDeletionRequests()
    {
        $requests = \App\Models\AccountDeletionRequest::with(['user', 'processor'])
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
            ->latest()
            ->paginate(20);

        return view('admin.account-deletions.index', compact('requests'));
    }

    /**
     * Approve and execute a pending deletion request (requires super-admin password/recovery key for full account deletion).
     */
    public function processAccountDeletionRequest(Request $request, $id, TutorAccountService $tutorAccountService)
    {
        $actor = Auth::user();
        if (!($actor->is_superuser || $actor->hasRole('super-admin'))) {
            abort(403, 'Only super administrators can process account deletion requests.');
        }

        $deletionRequest = \App\Models\AccountDeletionRequest::with('user')->findOrFail($id);
        if ($deletionRequest->status !== 'pending') {
            return back()->with('info', 'This deletion request has already been processed.');
        }

        if (!$tutorAccountService->verifySuperAdminAuthorization($request, $actor)) {
            return back()->with('error', 'Incorrect super-admin password or recovery code.');
        }

        $targetUser = $deletionRequest->user ?? User::where('email', $deletionRequest->email)->first();

        if ($targetUser && (int) $targetUser->id === (int) $actor->id) {
            return back()->with('error', 'You cannot delete your own administrator account.');
        }

        if ($targetUser) {
            if ($deletionRequest->scope === 'tutor_profile') {
                if ($targetUser->tutorProfile) {
                    $tutorAccountService->deleteTutorProfile($targetUser->tutorProfile, true, $actor->id);
                }
            } else {
                $tutorAccountService->deleteFullUserAccount($targetUser, true, $actor->id);
            }
        }

        $deletionRequest->update([
            'status' => 'completed',
            'processed_by' => $actor->id,
            'processed_at' => now(),
            'admin_notes' => $request->input('admin_notes'),
        ]);

        return back()->with('success', "Deletion request for {$deletionRequest->email} has been completed.");
    }

    /**
     * Reject or close a pending account deletion request with optional admin notes.
     */
    public function rejectAccountDeletionRequest(Request $request, $id)
    {
        $actor = Auth::user();
        if (!($actor->is_superuser || $actor->hasRole('super-admin'))) {
            abort(403, 'Only super administrators can manage account deletion requests.');
        }

        $deletionRequest = \App\Models\AccountDeletionRequest::findOrFail($id);
        if ($deletionRequest->status !== 'pending') {
            return back()->with('info', 'This deletion request has already been processed.');
        }

        $deletionRequest->update([
            'status' => 'rejected',
            'processed_by' => $actor->id,
            'processed_at' => now(),
            'admin_notes' => $request->input('admin_notes', 'Closed by administrator.'),
        ]);

        return back()->with('info', "Deletion request for {$deletionRequest->email} has been closed.");
    }

    /**
     * Securely stream/serve a tutor applicant's uploaded document (ID, Headshot, Certificate, Tax doc).
     */
    public function viewTutorDocument($id, $type)
    {
        $tutorProfile = TutorProfile::findOrFail($id);

        $path = match ($type) {
            'headshot' => $tutorProfile->headshot_path,
            'id_document' => $tutorProfile->id_document_path,
            'id_document_back' => $tutorProfile->id_document_back_path,
            'tax_document' => $tutorProfile->tax_document_path,
            'certificates' => $tutorProfile->certificates_path,
            'test_video' => $tutorProfile->test_video_path,
            default => null,
        };

        if (!$path) {
            abort(404, 'Document record not found.');
        }

        // Try local storage disk first, then public disk
        $fullPath = null;
        if (Storage::disk('local')->exists($path)) {
            $fullPath = Storage::disk('local')->path($path);
        } elseif (Storage::disk('public')->exists($path)) {
            $fullPath = Storage::disk('public')->path($path);
        } elseif (file_exists(storage_path('app/' . $path))) {
            $fullPath = storage_path('app/' . $path);
        } elseif (file_exists(storage_path('app/public/' . $path))) {
            $fullPath = storage_path('app/public/' . $path);
        }

        if (!$fullPath || !file_exists($fullPath)) {
            abort(404, 'File not found on disk.');
        }

        $mimeType = mime_content_type($fullPath) ?: 'application/octet-stream';

        return response()->file($fullPath, [
            'Content-Type' => $mimeType,
            'Content-Disposition' => 'inline; filename="' . basename($fullPath) . '"',
        ]);
    }

    /**
     * Show platform settings (tutor commission, payouts, subscription mode, etc.).
     */
    public function platformSettings()
    {
        $commissionRate = \App\Models\PlatformSetting::getValue('tutor_commission_rate', 0.15) * 100;
        $minPayout = \App\Models\PlatformSetting::getValue('min_payout_amount', 50.00);
        $processingDays = \App\Models\PlatformSetting::getValue('payout_processing_days', 3);
        $subscriptionsEnabled = \App\Models\PlatformSetting::isSubscriptionEnabled();

        return view('admin.platform-settings', compact('commissionRate', 'minPayout', 'processingDays', 'subscriptionsEnabled'));
    }

    /**
     * Update platform settings.
     */
    public function updatePlatformSettings(Request $request)
    {
        $request->validate([
            'tutor_commission_rate' => 'required|numeric|min:0|max:100',
            'min_payout_amount' => 'required|numeric|min:1',
            'payout_processing_days' => 'required|integer|min:1',
            'subscriptions_enabled' => 'nullable|boolean',
        ]);

        $subscriptionsEnabled = $request->has('subscriptions_enabled') ? (bool) $request->input('subscriptions_enabled') : false;

        \App\Models\PlatformSetting::setValue('tutor_commission_rate', $request->tutor_commission_rate / 100, 'decimal', 'Tutor platform commission percentage', Auth::id());
        \App\Models\PlatformSetting::setValue('min_payout_amount', $request->min_payout_amount, 'decimal', 'Minimum payout withdrawal threshold in GHS', Auth::id());
        \App\Models\PlatformSetting::setValue('payout_processing_days', $request->payout_processing_days, 'integer', 'Standard payout processing days', Auth::id());
        \App\Models\PlatformSetting::setValue('subscriptions_enabled', $subscriptionsEnabled, 'boolean', 'Global platform subscription/monetization requirement toggle', Auth::id());

        $statusAffirmation = $subscriptionsEnabled
            ? 'Platform is in Subscription Mode. Content paywalls and pricing plans are active.'
            : 'Platform is in Free Access Mode. All learning content is free and accessible without a subscription.';

        return redirect()->back()->with('success', 'Platform settings updated successfully. ' . $statusAffirmation);
    }

    /**
     * Toggle platform subscription/monetization mode with admin password verification.
     */
    public function toggleSubscriptionMode(Request $request)
    {
        $request->validate([
            'enabled' => 'required|boolean',
            'password' => 'required|string',
        ]);

        $admin = Auth::user();
        $inputAuth = trim($request->password);
        $isAuthorized = false;

        // 1. Verify against superuser account password (the Secondary Security Key)
        if (\Illuminate\Support\Facades\Hash::check($inputAuth, $admin->password)) {
            $isAuthorized = true;
        }

        // 2. Also allow any valid superuser recovery code
        if (!$isAuthorized) {
            $recoveryCode = \App\Models\SuperuserRecoveryCode::where('code', $inputAuth)
                ->where('user_id', $admin->id)
                ->first();

            if ($recoveryCode) {
                $isAuthorized = true;
                // Log and consume recovery code
                Log::channel('security')->info('recovery_code_used_for_platform_mode_toggle', [
                    'admin_id' => $admin->id,
                    'code' => $inputAuth,
                    'ip' => request()->ip(),
                ]);
                $recoveryCode->delete();
            }
        }

        if (!$isAuthorized) {
            Log::channel('security')->warning('failed_subscription_mode_toggle_password', [
                'admin_id' => $admin->id,
                'ip' => request()->ip(),
                'timestamp' => now()->toISOString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Incorrect password or recovery code. Authorization failed.'
            ], 422);
        }

        $newMode = (bool) $request->input('enabled');
        \App\Models\PlatformSetting::setValue(
            'subscriptions_enabled',
            $newMode,
            'boolean',
            'Global platform subscription/monetization requirement toggle',
            $admin->id
        );

        Log::channel('security')->info('subscription_mode_toggled', [
            'admin_id' => $admin->id,
            'new_mode' => $newMode ? 'subscription_mode' : 'free_mode',
            'ip' => request()->ip(),
            'timestamp' => now()->toISOString()
        ]);

        $message = $newMode
            ? 'Switched to Subscription Mode. Content paywalls and pricing plans are now active.'
            : 'Switched to Free Access Mode. All learning content is now free and open for all users and guests!';

        return response()->json([
            'success' => true,
            'subscriptions_enabled' => $newMode,
            'mode_title' => $newMode ? 'Subscription Mode' : 'Free Access Mode',
            'message' => $message
        ]);
    }

    /**
     * Store a batch package of uploaded content (Videos, Documents, Quizzes, PDF Quizzes).
     */
    public function storeBatchContents(Request $request)
    {
        $request->validate([
            'batch_id' => 'required|string',
            'items' => 'required|array|min:1',
            'global_defaults' => 'nullable|array',
        ]);

        try {
            DB::beginTransaction();

            $batchId = $request->batch_id;
            $user = Auth::user();

            $batch = \App\Models\UploadBatch::updateOrCreate(
                ['batch_id' => $batchId],
                [
                    'user_id' => $user->id,
                    'total_items' => count($request->items),
                    'status' => 'processing',
                    'metadata' => [
                        'global_defaults' => $request->global_defaults ?? [],
                        'submitted_at' => now()->toDateTimeString(),
                    ]
                ]
            );

            $createdCount = [
                'videos' => 0,
                'documents' => 0,
                'quizzes' => 0,
                'failed' => 0,
            ];

            $createdVideosMap = [];

            // First pass: Process videos so documents/quizzes can link to them
            foreach ($request->items as $item) {
                if (($item['type'] ?? '') === 'video') {
                    try {
                        $video = $this->createBatchVideoItem($item, $request->global_defaults);
                        if ($video) {
                            $createdCount['videos']++;
                            if (!empty($item['temp_id'])) {
                                $createdVideosMap[$item['temp_id']] = $video;
                            }
                        }
                    } catch (\Exception $e) {
                        Log::error("Batch video creation failed for item", ['error' => $e->getMessage(), 'item' => $item]);
                        $createdCount['failed']++;
                    }
                }
            }

            // Second pass: Process documents and quizzes
            $pdfParser = new \App\Services\PdfQuizParserService();

            foreach ($request->items as $item) {
                $type = $item['type'] ?? 'document';
                if ($type === 'video') continue;

                $linkedVideo = null;
                if (!empty($item['parent_temp_id']) && isset($createdVideosMap[$item['parent_temp_id']])) {
                    $linkedVideo = $createdVideosMap[$item['parent_temp_id']];
                }

                if ($type === 'document') {
                    if (!empty($item['convert_pdf_to_quiz']) && !empty($item['temp_file_path'])) {
                        try {
                            $fullPath = storage_path('app/public/' . ltrim($item['temp_file_path'], '/'));
                            if (!file_exists($fullPath)) {
                                $fullPath = storage_path('app/' . ltrim($item['temp_file_path'], '/'));
                            }

                            $topic = $item['title'] ?? 'PDF Quiz';
                            $grade = $item['grade_level'] ?? ($request->global_defaults['grade_level'] ?? 'General');
                            $quizStructure = $pdfParser->parsePdfToQuiz($fullPath, $topic, $grade);

                            $quiz = Quiz::create([
                                'title' => $quizStructure['title'] ?? $topic,
                                'description' => $quizStructure['description'] ?? 'Extracted from uploaded PDF paper',
                                'subject_id' => $item['subject_id'] ?? ($request->global_defaults['subject_id'] ?? null),
                                'grade_level' => $grade,
                                'school_id' => $user->school_id,
                                'uploaded_by' => $user->id,
                                'status' => 'approved',
                                'quiz_data' => json_encode($quizStructure['questions'] ?? []),
                            ]);

                            if ($linkedVideo) {
                                $linkedVideo->update(['quiz_id' => $quiz->id]);
                            }

                            $createdCount['quizzes']++;
                        } catch (\Exception $e) {
                            Log::error("PDF to Quiz conversion failed", ['error' => $e->getMessage()]);
                            $this->createBatchDocumentItem($item, $request->global_defaults, $linkedVideo);
                            $createdCount['documents']++;
                        }
                    } else {
                        $this->createBatchDocumentItem($item, $request->global_defaults, $linkedVideo);
                        $createdCount['documents']++;
                    }
                } elseif ($type === 'quiz') {
                    $quiz = Quiz::create([
                        'title' => $item['title'] ?? 'Batch Uploaded Quiz',
                        'description' => $item['description'] ?? null,
                        'subject_id' => $item['subject_id'] ?? ($request->global_defaults['subject_id'] ?? null),
                        'grade_level' => $item['grade_level'] ?? ($request->global_defaults['grade_level'] ?? 'General'),
                        'school_id' => $user->school_id,
                        'uploaded_by' => $user->id,
                        'status' => 'approved',
                        'quiz_data' => is_array($item['quiz_data'] ?? null) ? json_encode($item['quiz_data']) : ($item['quiz_data'] ?? '[]'),
                    ]);

                    if ($linkedVideo) {
                        $linkedVideo->update(['quiz_id' => $quiz->id]);
                    }

                    $createdCount['quizzes']++;
                }
            }

            DB::commit();

            $batch->update([
                'completed_items' => $createdCount['videos'] + $createdCount['documents'] + $createdCount['quizzes'],
                'failed_items' => $createdCount['failed'],
                'status' => 'completed',
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Batch content upload processed successfully!',
                'batch_id' => $batchId,
                'counts' => $createdCount,
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("storeBatchContents Exception: " . $e->getMessage(), ['trace' => $e->getTraceAsString()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to process batch upload: ' . $e->getMessage(),
            ], 500);
        }
    }

    private function createBatchVideoItem($item, $globalDefaults)
    {
        $user = Auth::user();
        $videoSource = $item['video_source'] ?? ($globalDefaults['video_source'] ?? 'local');

        $videoData = [
            'title' => $item['title'] ?? 'Untitled Video',
            'subject_id' => $item['subject_id'] ?? ($globalDefaults['subject_id'] ?? null),
            'grade_level' => $item['grade_level'] ?? ($globalDefaults['grade_level'] ?? 'General'),
            'description' => $item['description'] ?? null,
            'school_id' => $user->school_id,
            'uploaded_by' => $user->id,
            'video_source' => $videoSource,
            'status' => $item['status'] ?? ($globalDefaults['status'] ?? 'pending'),
        ];

        if (!empty($item['temp_file_path'])) {
            $videoData['temp_file_path'] = $item['temp_file_path'];
            $videoData['video_path'] = $item['temp_file_path'];
        }

        if (!empty($item['external_video_url'])) {
            $parsed = \App\Services\VideoSourceService::parseVideoUrl($item['external_video_url']);
            if ($parsed) {
                $videoData['external_video_id'] = $parsed['video_id'];
                $videoData['external_video_url'] = $parsed['embed_url'];
                $videoData['status'] = 'approved';
            }
        }

        $video = Video::create($videoData);

        if (!empty($item['category_ids'])) {
            $video->categories()->sync($item['category_ids']);
        }

        // If upload destination is Vimeo and temp_file_path exists, trigger Vimeo upload
        if ($videoSource === 'vimeo' && !empty($item['temp_file_path'])) {
            try {
                Log::info('Starting batch Vimeo upload for video', ['video_id' => $video->id]);
                $vimeoService = new \App\Services\VimeoService();
                $uploadId = 'batch_video_' . $video->id . '_' . time();
                $result = $vimeoService->uploadVideo($item['temp_file_path'], $video->title, $video->description, Auth::id(), $uploadId);

                if (!empty($result['success']) && !empty($result['video_id'])) {
                    $video->update([
                        'vimeo_id' => $result['video_id'],
                        'vimeo_embed_url' => $result['embed_url'],
                        'status' => 'approved',
                    ]);
                    Log::info('Batch Vimeo upload succeeded', ['video_id' => $video->id, 'vimeo_id' => $result['video_id']]);
                }
            } catch (\Exception $e) {
                Log::error('Batch Vimeo upload failed for video', ['video_id' => $video->id, 'error' => $e->getMessage()]);
            }
        }

        return $video;
    }

    private function createBatchDocumentItem($item, $globalDefaults, $linkedVideo = null)
    {
        $user = Auth::user();
        return Document::create([
            'title' => $item['title'] ?? 'Uploaded Document',
            'file_path' => $item['temp_file_path'] ?? $item['file_path'] ?? 'documents/sample.pdf',
            'description' => $item['description'] ?? null,
            'school_id' => $user->school_id,
            'grade_level' => $item['grade_level'] ?? ($globalDefaults['grade_level'] ?? 'General'),
            'uploaded_by' => $user->id,
            'video_id' => $linkedVideo ? $linkedVideo->id : null,
        ]);
    }

    /**
     * Get batch status for polling/monitoring.
     */
    public function getBatchStatus($batchId)
    {
        $batch = \App\Models\UploadBatch::where('batch_id', $batchId)->where('user_id', Auth::id())->first();

        if (!$batch) {
            return response()->json(['success' => false, 'message' => 'Batch not found'], 404);
        }

        return response()->json([
            'success' => true,
            'batch' => $batch,
        ]);
    }

    /**
     * Display all level groups for admin management.
     */
    public function levelGroups()
    {
        $levelGroups = LevelGroup::with('levels')
            ->withCount('levels')
            ->orderBy('display_order')
            ->get();

        Log::channel('security')->info('admin_level_groups_accessed', [
            'admin_id' => Auth::id(),
            'ip' => request()->ip(),
            'timestamp' => now()->toISOString()
        ]);

        return view('admin.level-groups.index', compact('levelGroups'));
    }

    /**
     * Toggle active state of a level group.
     */
    public function toggleLevelGroup(Request $request, $id)
    {
        try {
            $group = LevelGroup::findOrFail($id);
            $group->is_active = !$group->is_active;
            $group->save();

            Log::channel('security')->info('level_group_toggled', [
                'admin_id' => Auth::id(),
                'group_id' => $group->id,
                'slug' => $group->slug,
                'title' => $group->title,
                'is_active' => $group->is_active,
                'ip' => request()->ip(),
                'timestamp' => now()->toISOString()
            ]);

            return response()->json([
                'success' => true,
                'is_active' => $group->is_active,
                'message' => "Level group '{$group->title}' " . ($group->is_active ? 'activated' : 'deactivated') . ' successfully.'
            ]);
        } catch (\Exception $e) {
            Log::error('level_group_toggle_error', [
                'admin_id' => Auth::id(),
                'group_id' => $id,
                'error' => $e->getMessage(),
                'ip' => request()->ip()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to update level group status: ' . $e->getMessage()
            ], 500);
        }
    }
}