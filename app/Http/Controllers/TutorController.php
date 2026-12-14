<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\User;
use App\Models\TutorProfile;
use App\Models\TutorSubject;
use App\Models\Subject;
use App\Models\Booking;
use App\Models\Course;
use App\Models\TutorAvailability;
use App\Models\VirtualClass;
use App\Services\ClassroomService;
use App\Services\ImageOptimizerService;
use App\Services\TutorAccountService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

class TutorController extends Controller
{
    /**
     * Display a listing of tutors.
     */
    public function index(Request $request)
    {
        $query = User::whereHas('tutorProfile', function ($q) {
            $q->where('is_approved', true);
        })->with(['tutorProfile', 'tutorSubjects.subject']);

        if ($request->has('subject_id') && $request->subject_id != '') {
            $query->whereHas('tutorSubjects', function ($q) use ($request) {
                $q->where('subject_id', $request->subject_id);
            });
        }

        // Search by tutor name, bio, tagline, or subject name
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhereHas('tutorProfile', function ($pq) use ($search) {
                      $pq->where('bio', 'like', "%{$search}%")
                         ->orWhere('tagline', 'like', "%{$search}%")
                         ->orWhere('qualifications', 'like', "%{$search}%");
                  })
                  ->orWhereHas('tutorSubjects.subject', function ($sq) use ($search) {
                      $sq->where('name', 'like', "%{$search}%");
                  });
            });
        }

        $selectedSubjectId = $request->filled('subject_id') ? (int) $request->subject_id : null;

        $tutors = $query
            ->orderByDesc('users.updated_at')
            ->orderBy('users.id')
            ->paginate(12)
            ->appends($request->query());

        if ($request->ajax() || $request->wantsJson()) {
            $html = view('tutors.partials.tutor-cards', compact('tutors', 'selectedSubjectId'))->render();

            return response()->json([
                'html' => $html,
                'next_page_url' => $tutors->nextPageUrl(),
                'has_more' => $tutors->hasMorePages(),
                'current_page' => $tutors->currentPage(),
                'total' => $tutors->total(),
            ]);
        }

        // Only fetch approved subjects that have at least one approved tutor
        $subjects = Subject::approved()->whereHas('tutorSubjects', function ($q) {
            $q->whereHas('user', function ($uq) {
                $uq->whereHas('tutorProfile', function ($tq) {
                    $tq->where('is_approved', true);
                });
            });
        })->orderBy('name')->get();

        return view('tutors.index', compact('tutors', 'subjects', 'selectedSubjectId'));
    }

    /**
     * Display the specified tutor profile.
     */
    public function show(Request $request, $tutorId)
    {
        $rawParam = (string) ($request->route()?->originalParameter('tutorId') ?? $tutorId);
        if (ctype_digit($rawParam) || !ctype_digit((string) $tutorId)) {
            abort(404);
        }

        $tutor = User::with([
            'tutorProfile',
            'tutorSubjects' => fn ($q) => $q->whereHas('subject', fn ($sq) => $sq->where('status', Subject::STATUS_APPROVED)),
            'tutorSubjects.subject',
        ])->findOrFail((int) $tutorId);
        
        if (!$tutor->tutorProfile || !$tutor->tutorProfile->is_approved) {
            abort(404, 'Tutor not found or not approved yet.');
        }

        // Fetch tutor's published public courses
        $courses = Course::with(['videos', 'documents', 'quizzes'])
            ->where('created_by', $tutor->id)
            ->where('status', 'published')
            ->latest()
            ->get();

        // Fetch tutor's available recurring days of week (0 = Sun, 1 = Mon, ..., 6 = Sat)
        $availableDays = TutorAvailability::where('tutor_id', $tutor->id)
            ->where('is_recurring', true)
            ->pluck('day_of_week')
            ->unique()
            ->values()
            ->toArray();

        // Fetch specifically blocked dates from today onwards
        $blockedDates = TutorAvailability::where('tutor_id', $tutor->id)
            ->where('is_blocked', true)
            ->where('specific_date', '>=', now()->toDateString())
            ->pluck('specific_date')
            ->map(function ($date) {
                return \Carbon\Carbon::parse($date)->format('Y-m-d');
            })
            ->toArray();

        return view('tutors.show', compact('tutor', 'courses', 'availableDays', 'blockedDates'));
    }

    /**
     * Show the form for applying to be a tutor.
     */
    public function apply()
    {
        $user = Auth::user();
        if ($user->tutorProfile) {
            return redirect()->route('tutors.dashboard')
                ->with('info', 'You have already applied to be a tutor.');
        }

        $subjects = Subject::approved()->orderBy('name')->get();
        return view('tutors.apply', compact('subjects'));
    }

    /**
     * Show the enhanced tutor dashboard.
     */
    public function dashboard()
    {
        $user = Auth::user();
        $tutorProfile = $user->tutorProfile;

        if (!$tutorProfile) {
            return redirect()->route('tutors.apply');
        }

        // If pending approval, show simplified pending state view
        if (!$tutorProfile->is_approved) {
            return view('tutors.dashboard', compact('tutorProfile'));
        }

        // Stats calculations for approved tutors
        $totalEarnings = Booking::where('tutor_id', $user->id)
            ->where('status', 'completed')
            ->selectRaw('SUM(credits_paid - commission_amount) as total')
            ->value('total') ?? 0.00;

        $activeStudentsCount = Booking::where('tutor_id', $user->id)
            ->distinct('student_id')
            ->count('student_id');

        $upcomingSessions = Booking::with(['student', 'subject'])
            ->where('tutor_id', $user->id)
            ->whereIn('status', ['scheduled', 'confirmed', 'pending_scheduling'])
            ->orderBy('start_time', 'asc')
            ->take(5)
            ->get();

        $pendingRequestsCount = Booking::where('tutor_id', $user->id)
            ->where('status', 'pending_scheduling')
            ->count();

        // Calculate profile completeness score
        $completenessScore = 0;
        $totalWeight = 6;
        if (!empty($tutorProfile->bio)) $completenessScore++;
        if (!empty($tutorProfile->tagline)) $completenessScore++;
        if (!empty($tutorProfile->headshot_path) || !empty($user->avatar) || !empty($user->google_avatar)) $completenessScore++;
        if (!empty($tutorProfile->intro_video_url)) $completenessScore++;
        if (!empty($tutorProfile->scheduling_link)) $completenessScore++;
        if (!empty($tutorProfile->payout_method)) $completenessScore++;
        $completenessPercentage = round(($completenessScore / $totalWeight) * 100);

        // Recent activity feed
        $recentBookings = Booking::with(['student', 'subject'])
            ->where('tutor_id', $user->id)
            ->latest('created_at')
            ->take(5)
            ->get();

        return view('tutors.dashboard', compact(
            'tutorProfile',
            'totalEarnings',
            'activeStudentsCount',
            'upcomingSessions',
            'pendingRequestsCount',
            'completenessPercentage',
            'recentBookings'
        ));
    }

    /**
     * Store an uploaded tutor/profile photo in public avatars storage and sync it to user & tutor profile.
     */
    protected function storeSyncedAvatar(User $user, ?TutorProfile $tutorProfile, \Illuminate\Http\UploadedFile $file): string
    {
        $newPath = app(ImageOptimizerService::class)->storeAvatar($file);

        $pathsToDelete = array_unique(array_filter([
            $tutorProfile?->headshot_path,
            $user->avatar,
        ]));

        foreach ($pathsToDelete as $oldPath) {
            if (
                $oldPath !== $newPath
                && !preg_match('/^https?:\/\//', $oldPath)
                && Storage::disk('public')->exists($oldPath)
            ) {
                Storage::disk('public')->delete($oldPath);
            }
        }

        $user->forceFill([
            'avatar' => $newPath,
            'google_avatar' => null,
        ])->save();

        return $newPath;
    }

    /**
     * Store a newly created tutor application.
     */
    public function storeApplication(Request $request)
    {
        $user = Auth::user();
        $hasExistingAvatar = !empty($user?->avatar) || !empty($user?->google_avatar);

        $request->validate([
            'legal_name' => 'required|string|max:255',
            'tagline' => 'required|string|max:255',
            'bio' => 'required|string|max:1000',
            'headshot_file' => ($hasExistingAvatar ? 'nullable' : 'required') . '|image|mimes:jpeg,png,jpg,webp|max:5120',
            'id_type' => 'required|in:national_id,drivers_license,passport',
            'id_document_file' => 'required|mimes:pdf,jpeg,png,jpg|max:10240',
            'id_document_back_file' => 'required_if:id_type,national_id,drivers_license|nullable|mimes:pdf,jpeg,png,jpg|max:10240',
            'qualifications' => 'required|string|max:1000',
            'certificates_file' => 'nullable|mimes:pdf,jpeg,png,jpg|max:10240',
            'intro_video_url' => 'nullable|url',
            'scheduling_preference' => 'required|in:in_app,external',
            'scheduling_link' => 'required_if:scheduling_preference,external|nullable|url',
            'communication_handle' => 'required|string|max:255',
            'payout_method' => 'required|in:momo,bank',
            'payout_momo_network' => 'required_if:payout_method,momo|nullable|in:MTN,Telecel,AT',
            'payout_momo_number' => 'required_if:payout_method,momo|nullable|string|max:20',
            'payout_bank_name' => 'required_if:payout_method,bank|nullable|string|max:255',
            'payout_bank_account_name' => 'required_if:payout_method,bank|nullable|string|max:255',
            'payout_bank_account_number' => 'required_if:payout_method,bank|nullable|string|max:50',
            'payout_bank_branch' => 'required_if:payout_method,bank|nullable|string|max:255',
            'subjects' => 'nullable|array',
            'subjects.*' => 'exists:subjects,id',
            'rates' => 'nullable|array',
            'rates.*' => 'nullable|numeric|min:0',
            'custom_subjects' => 'nullable|array',
            'custom_subjects.*.name' => 'nullable|string|max:100',
            'custom_subjects.*.rate' => 'nullable|numeric|min:0',
        ]);

        $selectedExistingIds = array_values(array_filter(array_map('intval', $request->input('subjects', []))));
        $customRows = collect($request->input('custom_subjects', []))
            ->filter(fn ($row) => is_array($row) && trim((string) ($row['name'] ?? '')) !== '')
            ->values();

        if (empty($selectedExistingIds) && $customRows->isEmpty()) {
            return back()
                ->withErrors(['subjects' => 'Please select or enter at least one subject you want to teach.'])
                ->withInput();
        }

        if ($user->tutorProfile) {
            return back()->with('error', 'You already have a tutor profile.');
        }

        // Handle file uploads (reuse user's platform avatar unless replaced)
        if ($request->hasFile('headshot_file')) {
            $headshotPath = $this->storeSyncedAvatar($user, null, $request->file('headshot_file'));
        } else {
            $headshotPath = $user->avatar ?: $user->google_avatar;
        }
        $idDocumentPath = $request->file('id_document_file')->store('tutors/id_documents', 'local');
        
        $idDocumentBackPath = null;
        if ($request->hasFile('id_document_back_file')) {
            $idDocumentBackPath = $request->file('id_document_back_file')->store('tutors/id_documents', 'local');
        }

        $certificatesPath = null;
        if ($request->hasFile('certificates_file')) {
            $certificatesPath = $request->file('certificates_file')->store('tutors/certificates', 'local');
        }

        $profile = TutorProfile::create([
            'user_id' => $user->id,
            'legal_name' => $request->legal_name,
            'tagline' => $request->tagline,
            'bio' => $request->bio,
            'headshot_path' => $headshotPath,
            'id_type' => $request->id_type,
            'id_document_path' => $idDocumentPath,
            'id_document_back_path' => $idDocumentBackPath,
            'certificates_path' => $certificatesPath,
            'qualifications' => $request->qualifications,
            'intro_video_url' => $request->intro_video_url,
            'scheduling_preference' => $request->scheduling_preference,
            'scheduling_link' => $request->scheduling_preference === 'external' ? $request->scheduling_link : null,
            'communication_handle' => $request->communication_handle,
            'payout_method' => $request->payout_method,
            'payout_momo_network' => $request->payout_momo_network,
            'payout_momo_number' => $request->payout_momo_number,
            'payout_bank_name' => $request->payout_bank_name,
            'payout_bank_account_name' => $request->payout_bank_account_name,
            'payout_bank_account_number' => $request->payout_bank_account_number,
            'payout_bank_branch' => $request->payout_bank_branch,
            'is_approved' => false, // Requires admin approval
            'is_verified' => false,
        ]);

        $this->syncTutorSubjectsFromInputs(
            $user,
            $selectedExistingIds,
            $request->input('rates', []),
            [],
            $customRows->all(),
            (string) ($selectedExistingIds[0] ?? 'custom:0')
        );

        // Assign 'tutor' role if it exists using Spatie Permissions
        try {
            $user->assignRole('tutor');
        } catch (\Exception $e) {
            // Role might not exist, ignore for MVP or log
        }

        // Notify all super admins and admins about new tutor application
        try {
            $admins = User::where('is_superuser', true)
                ->orWhere('is_admin', true)
                ->orWhereHas('roles', function ($q) {
                    $q->whereIn('name', ['super-admin', 'restricted-admin']);
                })
                ->get();

            if ($admins->isNotEmpty()) {
                \Illuminate\Support\Facades\Notification::send($admins, new \App\Notifications\TutorApplicationSubmittedNotification($profile));
            }
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error("Failed to notify admins of tutor application: " . $e->getMessage());
        }

        return redirect()->route('tutors.dashboard')
            ->with('success', 'Your tutor application has been submitted and is pending review.');
    }

    /**
     * Profile settings page for tutors.
     */
    public function profileSettings(Request $request, TutorAccountService $tutorAccountService)
    {
        $user = Auth::user();
        $tutorProfile = $user->tutorProfile;

        if (!$tutorProfile) {
            return redirect()->route('tutors.apply');
        }

        $allSubjects = Subject::availableForTutor($user->id)->orderBy('name')->get();
        $existingTutorSubjects = TutorSubject::where('user_id', $user->id)->get()->keyBy('subject_id');
        $tutorSubjects = $existingTutorSubjects->map(fn ($item) => $item->hourly_rate)->toArray();
        $tutorSubjectLevels = $existingTutorSubjects->map(fn ($item) => $item->education_level)->toArray();
        $primarySubjectId = optional($existingTutorSubjects->firstWhere('is_primary', true))->subject_id
            ?? $existingTutorSubjects->keys()->first();
        $deletionBlockers = $tutorAccountService->getSelfDeletionBlockers($user);

        $allowedTabs = ['profile', 'subjects', 'payout'];
        $activeTab = $request->query('tab', session('active_tab', 'profile'));
        if (!in_array($activeTab, $allowedTabs, true)) {
            $activeTab = 'profile';
        }

        return view('tutors.profile-settings', compact('user', 'tutorProfile', 'allSubjects', 'tutorSubjects', 'tutorSubjectLevels', 'primarySubjectId', 'activeTab', 'deletionBlockers'));
    }

    /**
     * Update tutor profile settings (supports per-tab section updates or full-form fallback).
     */
    public function updateProfileSettings(Request $request)
    {
        $user = Auth::user();
        $tutorProfile = $user->tutorProfile;

        if (!$tutorProfile) {
            return redirect()->route('tutors.apply');
        }

        $section = $request->input('section');
        if (!in_array($section, ['profile', 'subjects', 'payout'], true)) {
            $section = null;
        }

        $profileRules = [
            'legal_name' => 'required|string|max:255',
            'tagline' => 'required|string|max:255',
            'bio' => 'required|string|max:1000',
            'qualifications' => 'required|string|max:1000',
            'intro_video_url' => 'nullable|url',
            'scheduling_preference' => 'required|in:in_app,external',
            'scheduling_link' => 'required_if:scheduling_preference,external|nullable|url',
            'communication_handle' => 'required|string|max:255',
            'headshot_file' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:5120',
        ];

        $payoutRules = [
            'payout_method' => 'required|in:momo,bank',
            'payout_momo_network' => 'required_if:payout_method,momo|nullable|in:MTN,Telecel,AT',
            'payout_momo_number' => 'required_if:payout_method,momo|nullable|string|max:20',
            'payout_bank_name' => 'required_if:payout_method,bank|nullable|string|max:255',
            'payout_bank_account_name' => 'required_if:payout_method,bank|nullable|string|max:255',
            'payout_bank_account_number' => 'required_if:payout_method,bank|nullable|string|max:50',
            'payout_bank_branch' => 'required_if:payout_method,bank|nullable|string|max:255',
        ];

        $subjectRules = [
            'subjects' => 'nullable|array',
            'subjects.*' => 'exists:subjects,id',
            'primary_subject_id' => 'nullable',
            'rates' => 'nullable|array',
            'rates.*' => 'nullable|numeric|min:0',
            'levels' => 'nullable|array',
            'levels.*' => 'nullable|string|max:50',
            'custom_subjects' => 'nullable|array',
            'custom_subjects.*.name' => 'nullable|string|max:100',
            'custom_subjects.*.rate' => 'nullable|numeric|min:0',
            'custom_subjects.*.level' => 'nullable|string|max:50',
        ];

        $rules = match ($section) {
            'profile' => $profileRules,
            'subjects' => $subjectRules,
            'payout' => $payoutRules,
            default => array_merge($profileRules, $payoutRules, $subjectRules),
        };

        try {
            $request->validate($rules);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return redirect()->route('tutors.profile.settings', ['tab' => $section ?? 'profile'])
                ->withErrors($e->validator)
                ->withInput()
                ->with('active_tab', $section ?? 'profile');
        }

        $updateData = [];

        if ($section === null || $section === 'profile') {
            $updateData = array_merge($updateData, [
                'legal_name' => $request->legal_name,
                'tagline' => $request->tagline,
                'bio' => $request->bio,
                'qualifications' => $request->qualifications,
                'intro_video_url' => $request->intro_video_url,
                'scheduling_preference' => $request->scheduling_preference,
                'scheduling_link' => $request->scheduling_preference === 'external' ? $request->scheduling_link : null,
                'communication_handle' => $request->communication_handle,
            ]);

            if ($request->hasFile('headshot_file')) {
                $updateData['headshot_path'] = $this->storeSyncedAvatar($user, $tutorProfile, $request->file('headshot_file'));
            }
        }

        if ($section === null || $section === 'payout') {
            $updateData = array_merge($updateData, [
                'payout_method' => $request->payout_method,
                'payout_momo_network' => $request->payout_momo_network,
                'payout_momo_number' => $request->payout_momo_number,
                'payout_bank_name' => $request->payout_bank_name,
                'payout_bank_account_name' => $request->payout_bank_account_name,
                'payout_bank_account_number' => $request->payout_bank_account_number,
                'payout_bank_branch' => $request->payout_bank_branch,
            ]);
        }

        if (!empty($updateData)) {
            $tutorProfile->update($updateData);
        }

        if ($section === 'subjects' || ($section === null && ($request->has('subjects') || $request->has('custom_subjects')))) {
            $this->syncTutorSubjectsFromInputs(
                $user,
                $request->input('subjects', []),
                $request->input('rates', []),
                $request->input('levels', []),
                $request->input('custom_subjects', []),
                (string) $request->input('primary_subject_id', '')
            );
        }

        $targetTab = $section ?? 'profile';
        $message = match ($section) {
            'profile' => 'Profile updated.',
            'subjects' => 'Subjects & rates updated.',
            'payout' => 'Payout details updated.',
            default => 'Profile settings updated successfully.',
        };

        return redirect()->route('tutors.profile.settings', ['tab' => $targetTab])
            ->with('success', $message)
            ->with('active_tab', $targetTab)
            ->with('saved_section', $section ?? 'profile');
    }

    /**
     * Allow a tutor to delete only their tutor profile while retaining their platform user account.
     */
    public function destroyTutorProfile(Request $request, TutorAccountService $tutorAccountService)
    {
        $user = Auth::user();
        $tutorProfile = $user->tutorProfile;

        if (!$tutorProfile) {
            return redirect()->route('dashboard.main')
                ->with('info', 'No active tutor profile was found for your account.');
        }

        if (!$this->verifyDeletionConfirmation($request, $user)) {
            return back()->with('error', $this->deletionConfirmationErrorMessage($user));
        }

        if ($blockerMessage = $this->formatSelfDeletionBlockerMessage($tutorAccountService->getSelfDeletionBlockers($user))) {
            return back()->with('error', $blockerMessage);
        }

        $tutorAccountService->deleteTutorProfile($tutorProfile, false, $user->id);

        return redirect()->route('dashboard.main')
            ->with('success', 'Your tutor profile has been deleted. Your DigiLearn account remains active.');
    }

    /**
     * Allow a tutor to delete their entire DigiLearn account and associated tutor profile.
     */
    public function destroyAccount(Request $request, TutorAccountService $tutorAccountService)
    {
        $user = Auth::user();

        if (!$this->verifyDeletionConfirmation($request, $user)) {
            return back()->with('error', $this->deletionConfirmationErrorMessage($user));
        }

        if ($blockerMessage = $this->formatSelfDeletionBlockerMessage($tutorAccountService->getSelfDeletionBlockers($user))) {
            return back()->with('error', $blockerMessage);
        }

        $tutorAccountService->deleteFullUserAccount($user, false, $user->id);

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home')
            ->with('success', 'Your DigiLearn account and tutor profile have been permanently deleted.');
    }

    /**
     * Validate password or Google OAuth DELETE confirmation before destructive tutor actions.
     */
    private function verifyDeletionConfirmation(Request $request, User $user): bool
    {
        if (!empty($user->google_id)) {
            return strtoupper(trim((string) $request->input('confirm_text'))) === 'DELETE'
                || ($request->filled('password') && Hash::check((string) $request->input('password'), (string) $user->password));
        }

        return $request->filled('password')
            && Hash::check((string) $request->input('password'), (string) $user->password);
    }

    private function deletionConfirmationErrorMessage(User $user): string
    {
        return !empty($user->google_id)
            ? 'Please type DELETE to confirm this action.'
            : 'Incorrect password. Deletion was cancelled.';
    }

    private function formatSelfDeletionBlockerMessage(array $blockers): ?string
    {
        $activeBookings = (int) ($blockers['active_bookings'] ?? 0);
        $pendingPayouts = (int) ($blockers['pending_payouts'] ?? 0);

        if ($activeBookings > 0 && $pendingPayouts > 0) {
            return "You cannot delete while you have {$activeBookings} active booking(s) and {$pendingPayouts} pending payout(s). Complete or cancel bookings and wait for payouts first.";
        }
        if ($activeBookings > 0) {
            return "You cannot delete while you have {$activeBookings} pending or confirmed booking(s). Complete or cancel all active bookings first.";
        }
        if ($pendingPayouts > 0) {
            return "You cannot delete while you have {$pendingPayouts} pending or processing payout request(s).";
        }

        return null;
    }

    /**
     * Resolve and persist selected catalog and custom tutor subjects with consistent primary handling.
     */
    protected function syncTutorSubjectsFromInputs(
        User $user,
        array $subjectIds,
        array $rates,
        array $levels = [],
        array $customSubjects = [],
        string $primaryKey = ''
    ): void {
        $entries = [];

        foreach ($subjectIds as $rawId) {
            $subjectId = (int) $rawId;
            if ($subjectId <= 0) {
                continue;
            }
            $rate = $rates[$subjectId] ?? $rates[(string) $subjectId] ?? null;
            if ($rate === null || $rate === '') {
                continue;
            }
            $entries[$subjectId] = [
                'rate' => $rate,
                'level' => $levels[$subjectId] ?? $levels[(string) $subjectId] ?? null,
                'match_key' => (string) $subjectId,
            ];
        }

        foreach ($customSubjects as $index => $row) {
            if (!is_array($row)) {
                continue;
            }
            $rawName = trim((string) ($row['name'] ?? ''));
            if ($rawName === '') {
                continue;
            }

            $subject = Subject::resolveOrCreateCustom($rawName, $user->id);
            if (!$subject || $subject->status === Subject::STATUS_REJECTED) {
                continue;
            }

            $rateValue = $row['rate'] ?? null;
            $resolvedRate = ($rateValue !== null && $rateValue !== '' && is_numeric($rateValue))
                ? $rateValue
                : 50.00;

            $entries[$subject->id] = [
                'rate' => $resolvedRate,
                'level' => !empty($row['level']) ? $row['level'] : null,
                'match_key' => "custom:{$index}",
            ];
        }

        $primarySubjectId = 0;
        if ($primaryKey !== '') {
            foreach ($entries as $sid => $entry) {
                if ((string) $sid === $primaryKey || $entry['match_key'] === $primaryKey) {
                    $primarySubjectId = (int) $sid;
                    break;
                }
            }
        }
        if ($primarySubjectId === 0 && !empty($entries)) {
            $primarySubjectId = (int) array_key_first($entries);
        }

        TutorSubject::where('user_id', $user->id)->delete();

        foreach ($entries as $subjectId => $entry) {
            TutorSubject::create([
                'user_id' => $user->id,
                'subject_id' => $subjectId,
                'hourly_rate' => $entry['rate'],
                'education_level' => $entry['level'] ?: null,
                'is_primary' => ((int) $subjectId === $primarySubjectId),
            ]);
        }
    }

    /**
     * Tutor Live Classroom Hub: upcoming 1-on-1 booking rooms + instant room launcher.
     */
    public function classroomHub(ClassroomService $classroomService)
    {
        $user = Auth::user();
        $tutorProfile = $user->tutorProfile;

        if (!$tutorProfile) {
            return redirect()->route('tutors.apply');
        }

        $upcomingBookings = Booking::with(['student', 'subject', 'virtualClass'])
            ->where('tutor_id', $user->id)
            ->whereIn('status', ['scheduled', 'confirmed', 'pending_scheduling'])
            ->orderByRaw('start_time IS NULL, start_time ASC')
            ->get();

        // Ensure every in-app booking has a provisioned VirtualClass room
        foreach ($upcomingBookings as $booking) {
            if ($tutorProfile->scheduling_preference !== 'external' || $booking->isInternalClassroom() || $booking->start_time) {
                $classroomService->provisionForBooking($booking);
            }
        }

        $upcomingBookings->load('virtualClass');

        $hostedRooms = VirtualClass::where('tutor_id', $user->id)
            ->whereNull('booking_id')
            ->whereIn('status', ['scheduled', 'active'])
            ->where('is_active', true)
            ->latest('created_at')
            ->take(10)
            ->get();

        return view('tutors.classroom-hub', compact(
            'user',
            'tutorProfile',
            'upcomingBookings',
            'hostedRooms'
        ));
    }

    /**
     * Create and launch a real instant VirtualClass room for a tutor.
     */
    public function startInstantClassroom(Request $request, ClassroomService $classroomService)
    {
        $user = Auth::user();
        if (!$user->tutorProfile && !$user->is_superuser) {
            abort(403, 'Only tutors can launch a classroom.');
        }

        $validated = $request->validate([
            'topic' => 'nullable|string|max:150',
            'grade_level' => 'nullable|string|max:50',
        ]);

        $virtualClass = $classroomService->createInstantRoom(
            $user,
            $validated['topic'] ?? null,
            $validated['grade_level'] ?? null
        );

        return redirect()->route('dashboard.classroom.show', ['roomId' => $virtualClass->room_id]);
    }
}
