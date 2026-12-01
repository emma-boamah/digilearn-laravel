<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Laravel\Socialite\Facades\Socialite;
use App\Models\User;
use App\Models\UserProgress;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Http\Request;
use Illuminate\Auth\Events\Registered;

use App\Traits\HasOtpVerification;

class GoogleController extends Controller
{
    use HasOtpVerification;
    // Reuse error categories from AuthController
    const ERROR_CATEGORIES = [
        'INVALID_STATE' => 'invalid_state',
        'NO_EMAIL' => 'no_email',
        'GOOGLE_AUTH_FAILED' => 'google_auth_failed',
        'USER_CREATION_FAILED' => 'user_creation_failed',
        'SYSTEM' => 'system'
    ];

    public function redirectToGoogle(Request $request)
    {
        // Force the callback to the main central domain to avoid Google OAuth mismatch errors
        $mainDomainCallback = rtrim(config('app.url'), '/') . '/auth/google/callback/route';

        // We use the 'state' parameter to pass the subdomain because local browsers (Chrome) 
        // often block cross-subdomain cookies for '.localhost', destroying the session.
        $subdomainState = app()->has('tenant') ? 'b2b=' . app('tenant')->subdomain : 'b2c=main';

        return Socialite::driver('google')
            ->stateless() // Required because session state is lost across subdomains locally
            ->with(['state' => $subdomainState])
            ->redirectUrl($mainDomainCallback)
            ->redirect();
    }

    public function handleGoogleCallback(Request $request)
    {
        try {
            $mainDomainCallback = rtrim(config('app.url'), '/') . '/auth/google/callback/route';

            // Extract subdomain from the custom state parameter we sent
            $state = $request->query('state');
            if ($state && str_starts_with($state, 'b2b=')) {
                $subdomain = str_replace('b2b=', '', $state);
                session(['b2b_login_subdomain' => $subdomain]);
            }

            $googleUser = Socialite::driver('google')
                ->stateless() // Required to prevent InvalidStateException across domains locally
                ->redirectUrl($mainDomainCallback)
                ->user();

            if (!$googleUser->getEmail()) {
                $this->logGoogleAuthEvent('no_email_provided', self::ERROR_CATEGORIES['NO_EMAIL'], $request, [
                    'google_user_id' => $googleUser->getId(),
                    'google_name' => $googleUser->getName(),
                    'ip' => $request->ip()
                ]);

                return redirect()->route('login')->withErrors([
                    'error' => 'Your Google account doesn\'t provide an email address. Please sign up with email instead.'
                ]);
            }

            // 🔹 Hybrid signup flow
            $user = User::where('email', $googleUser->getEmail())->first();

            if (!$user) {
                // For new users, we initiate the OTP flow to verify they own the email
                // even though Google has technically verified it, per business requirements.
                $this->logGoogleAuthEvent('initiating_otp_for_new_user', 'info', $request, [
                    'email' => $googleUser->getEmail(),
                    'google_id' => $googleUser->getId()
                ]);

                return $this->initiateOtpFlow($request, [
                    'name' => $googleUser->getName() ?: 'Google User',
                    'email' => $googleUser->getEmail(),
                    'google_id' => $googleUser->getId(),
                    'avatar' => $googleUser->getAvatar(),
                ], 'google');
            } else {
                // Update existing user info if missing
                $updateData = [
                    'last_login_ip' => $request->ip(),
                    'last_login_at' => now(),
                ];

                // Only update google_id if not already set
                if (!$user->google_id) {
                    $updateData['google_id'] = $googleUser->getId();
                }

                $user->update($updateData);

                $this->logGoogleAuthEvent('existing_user_login', 'success', $request, [
                    'user_id' => $user->id,
                    'email' => $user->email,
                    'had_google_id' => !empty($user->google_id),
                    'via_google' => true
                ]);
            }

            // Check if user account is suspended
            if ($user->isSuspended()) {
                $this->logGoogleAuthEvent('account_suspended', 'account_suspended', $request, [
                    'user_id' => $user->id,
                    'email' => $user->email,
                    'suspended_at' => $user->suspended_at,
                    'suspension_reason' => $user->suspension_reason
                ]);

                return redirect()->route('auth.suspended', [
                    'email' => $user->email,
                    'reason' => $user->suspension_reason
                ]);
            }

            Auth::login($user, true);
            $request->session()->regenerate();

            $this->logGoogleAuthEvent('google_login_successful', 'success', $request, [
                'user_id' => $user->id,
                'email' => $user->email,
                'has_remember_token' => !empty($user->remember_token),
                'session_id' => $request->session()->getId()
            ]);

            $this->sanitizeIntendedUrl();

            // 🔹 Role-based redirect
            if ($user->is_admin || $user->is_superuser) {
                return redirect()->intended(route('admin.dashboard'));
            }

            // For regular users, check database for existing progress to set session
            $latestProgress = UserProgress::where('user_id', $user->id)
                ->where('is_active', true)
                ->first();

            if ($latestProgress) {
                // Restore their active session
                session(['selected_level_group' => $latestProgress->level_group]);
            } else {
                // Also check for any progress if no active one found
                $anyProgress = UserProgress::where('user_id', $user->id)->latest()->first();
                if ($anyProgress) {
                     session(['selected_level_group' => $anyProgress->level_group]);
                }
            }
            
            // Redirect to main dashboard directly regardless of level selection
            // The main dashboard will handle cases where no level is selected
            if (session()->has('b2b_login_subdomain')) {
                $subdomain = session('b2b_login_subdomain');
                session()->forget('b2b_login_subdomain');
                
                // Construct the full URL to the subdomain's dashboard dynamically based on APP_URL
                $parsedUrl = parse_url(config('app.url'));
                $scheme = $parsedUrl['scheme'] ?? 'http';
                $host = $parsedUrl['host'] ?? 'localhost';
                $port = isset($parsedUrl['port']) ? ':' . $parsedUrl['port'] : '';
                
                $targetPath = $user->hasRole('school-admin') ? '/school-admin' : '/dashboard/main';
                
                return redirect()->intended("{$scheme}://{$subdomain}.{$host}{$port}{$targetPath}");
            }

            return redirect()->intended(route('dashboard.main'));

        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            $this->logGoogleAuthEvent('google_service_unavailable', self::ERROR_CATEGORIES['GOOGLE_AUTH_FAILED'], $request, [
                'error' => $e->getMessage(),
                'ip' => $request->ip()
            ]);

            return redirect()->route('login')->with('error', 'Google authentication service is temporarily unavailable. Please try again later or sign in with email.');

        } catch (\Laravel\Socialite\Two\InvalidStateException $e) {
            $this->logGoogleAuthEvent('invalid_state_exception', self::ERROR_CATEGORIES['INVALID_STATE'], $request, [
                'error' => $e->getMessage(),
                'ip' => $request->ip()
            ]);

            return redirect()->route('login')->with('error', 'Your session has expired. Please try logging in again.');

        } catch (\Exception $e) {
            $this->logGoogleAuthEvent('unexpected_error', self::ERROR_CATEGORIES['SYSTEM'], $request, [
                'error' => $e->getMessage(),
                'exception' => get_class($e),
                'error_code' => $e->getCode(),
                'ip' => $request->ip(),
                'trace' => $e->getTraceAsString()
            ]);

            return redirect()->route('login')->with('error', 'Google authentication failed. Please try again or sign in with email.');
        }
    }

    /**
     * Handle Google One Tap credential callback
     */
    public function handleOneTap(Request $request)
    {
        try {
            $credential = $request->input('credential');
            if (!$credential) {
                return response()->json([
                    'success' => false,
                    'message' => 'Missing Google credential token.',
                ], 400);
            }

            // Verify Google ID token via Google's TokenInfo endpoint
            $response = Http::timeout(10)->get('https://oauth2.googleapis.com/tokeninfo', [
                'id_token' => $credential,
            ]);

            if (!$response->successful()) {
                $this->logGoogleAuthEvent('one_tap_invalid_token', self::ERROR_CATEGORIES['GOOGLE_AUTH_FAILED'], $request, [
                    'ip' => $request->ip(),
                    'status' => $response->status(),
                ]);

                return response()->json([
                    'success' => false,
                    'message' => 'Invalid or expired Google authentication credential.',
                ], 401);
            }

            $payload = $response->json();

            // Validate that the audience matches our configured Google Client ID
            $clientId = config('services.google.client_id');
            if (empty($clientId) || ($payload['aud'] ?? '') !== $clientId) {
                $this->logGoogleAuthEvent('one_tap_audience_mismatch', self::ERROR_CATEGORIES['GOOGLE_AUTH_FAILED'], $request, [
                    'expected_aud' => $clientId,
                    'token_aud' => $payload['aud'] ?? null,
                    'ip' => $request->ip(),
                ]);

                return response()->json([
                    'success' => false,
                    'message' => 'Google Client ID verification failed.',
                ], 403);
            }

            $email = $payload['email'] ?? null;
            $emailVerified = filter_var($payload['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN);

            if (!$email || !$emailVerified) {
                return response()->json([
                    'success' => false,
                    'message' => 'Google account must have a verified email address.',
                ], 422);
            }

            $googleId = $payload['sub'] ?? null;
            $name = $payload['name'] ?? ($payload['given_name'] ?? 'Google User');
            $avatar = $payload['picture'] ?? null;

            // Find existing user by email
            $user = User::where('email', $email)->first();

            if (!$user) {
                // Instant registration without OTP for maximum conversion
                $user = User::create([
                    'name' => $name,
                    'email' => $email,
                    'google_id' => $googleId,
                    'avatar' => $avatar,
                    'google_avatar' => $avatar,
                    'password' => Hash::make(Str::random(64)),
                    'email_verified_at' => now(),
                    'last_login_at' => now(),
                    'last_login_ip' => $request->ip(),
                    'registration_ip' => $request->ip(),
                ]);

                try {
                    if (method_exists($user, 'assignRole')) {
                        $user->assignRole('student');
                    }
                } catch (\Throwable $e) {
                    Log::warning('Role assignment skipped or failed for One Tap user: ' . $e->getMessage());
                }

                event(new Registered($user));

                $this->logGoogleAuthEvent('one_tap_user_registered', 'success', $request, [
                    'user_id' => $user->id,
                    'email' => $user->email,
                    'google_id' => $googleId,
                ]);
            } else {
                // Update existing user info
                $updateData = [
                    'last_login_ip' => $request->ip(),
                    'last_login_at' => now(),
                ];

                if (!$user->google_id && $googleId) {
                    $updateData['google_id'] = $googleId;
                }
                // Only set avatar on existing user if they have no custom avatar or google avatar
                if (!$user->avatar && !$user->google_avatar && $avatar) {
                    $updateData['google_avatar'] = $avatar;
                }
                if (!$user->email_verified_at) {
                    $updateData['email_verified_at'] = now();
                }

                $user->update($updateData);

                $this->logGoogleAuthEvent('one_tap_existing_user_login', 'success', $request, [
                    'user_id' => $user->id,
                    'email' => $user->email,
                ]);
            }

            // Check if user account is suspended
            if ($user->isSuspended()) {
                $this->logGoogleAuthEvent('one_tap_account_suspended', 'account_suspended', $request, [
                    'user_id' => $user->id,
                    'email' => $user->email,
                    'suspended_at' => $user->suspended_at,
                    'suspension_reason' => $user->suspension_reason,
                ]);

                return response()->json([
                    'success' => false,
                    'suspended' => true,
                    'redirect' => route('auth.suspended', [
                        'email' => $user->email,
                        'reason' => $user->suspension_reason,
                    ]),
                ]);
            }

            Auth::login($user, true);
            if ($request->hasSession()) {
                $request->session()->regenerate();
            }

            // Progress handling / session restoration
            $latestProgress = UserProgress::where('user_id', $user->id)
                ->where('is_active', true)
                ->first();

            if ($latestProgress) {
                session(['selected_level_group' => $latestProgress->level_group]);
            } else {
                $anyProgress = UserProgress::where('user_id', $user->id)->latest()->first();
                if ($anyProgress) {
                    session(['selected_level_group' => $anyProgress->level_group]);
                }
            }

            // Multi-tenant and role-based redirect
            if (app()->has('tenant')) {
                $subdomain = app('tenant')->subdomain;
                $parsedUrl = parse_url(config('app.url'));
                $scheme = $parsedUrl['scheme'] ?? 'http';
                $host = $parsedUrl['host'] ?? 'localhost';
                $port = isset($parsedUrl['port']) ? ':' . $parsedUrl['port'] : '';
                $targetPath = (method_exists($user, 'hasRole') && $user->hasRole('school-admin')) ? '/school-admin' : '/dashboard/main';
                $redirectUrl = "{$scheme}://{$subdomain}.{$host}{$port}{$targetPath}";
            } elseif ($user->is_admin || $user->is_superuser) {
                $redirectUrl = route('admin.dashboard');
            } else {
                $redirectUrl = route('dashboard.main');
            }

            return response()->json([
                'success' => true,
                'redirect' => $redirectUrl,
            ]);

        } catch (\Throwable $e) {
            $this->logGoogleAuthEvent('one_tap_unexpected_error', self::ERROR_CATEGORIES['SYSTEM'], $request, [
                'error' => $e->getMessage(),
                'ip' => $request->ip(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Authentication encountered an error. Please try again.',
            ], 500);
        }
    }

    /**
     * Ensure user progress is initialized for the selected level group
     */
    private function ensureUserProgressInitializedForLevelGroup($user, $levelGroup)
    {
        try {
            // Check if user already has progress for this level group
            $existingProgress = UserProgress::where('user_id', $user->id)
                ->where('level_group', $levelGroup)
                ->first();

            if (!$existingProgress) {
                // Get grade levels for this level group
                $gradeLevels = $this->getGradeLevelsForLevelGroup($levelGroup);

                // Get actual counts from database for this level group
                $totalLessons = \App\Models\Video::approved()
                    ->whereIn('grade_level', $gradeLevels)
                    ->count();

                $totalQuizzes = \App\Models\Quiz::whereIn('grade_level', $gradeLevels)
                    ->count();

                // Create progress record for the selected level group
                UserProgress::create([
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
                ]);

                Log::info('Initialized user progress for level group', [
                    'user_id' => $user->id,
                    'email' => $user->email,
                    'level_group' => $levelGroup,
                    'total_lessons' => $totalLessons,
                    'total_quizzes' => $totalQuizzes
                ]);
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
    private function getGradeLevelsForLevelGroup($levelGroup)
    {
        $levelMappings = [
            'primary-lower' => ['Primary 1', 'Primary 2', 'Primary 3'],
            'primary-upper' => ['Primary 4', 'Primary 5', 'Primary 6'],
            'jhs' => ['JHS 1', 'JHS 2', 'JHS 3'],
            'shs' => ['SHS 1', 'SHS 2', 'SHS 3'],
            'university' => [], // University handled differently
        ];

        return $levelMappings[$levelGroup] ?? [];
    }

    /**
     * Enhanced logging for Google auth events
     */
    private function logGoogleAuthEvent(string $event, string $category, Request $request, array $context = []): void
    {
        $logData = array_merge([
            'event' => $event,
            'category' => $category,
            'service' => 'google_auth',
            'ip' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'timestamp' => now()->toISOString(),
            'session_id' => $request->hasSession() ? $request->session()->getId() : null,
        ], $context);

        // Log to appropriate channels
        if ($category === 'success') {
            Log::channel('auth')->info($event, $logData);
        } else {
            Log::channel('security')->warning($event, $logData);
        }

        // Always log to daily for tracking
        Log::info("Google Auth: {$event}", $logData);
    }
}
