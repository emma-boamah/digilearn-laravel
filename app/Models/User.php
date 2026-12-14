<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements MustVerifyEmail
{
    use HasFactory, Notifiable, SoftDeletes, HasRoles;

    /**
     * The "booted" method of the model.
     *
     * @return void
     */
    protected static function booted()
    {
        static::created(function ($user) {
            // Auto-assign admin and superuser privileges for specific email
            if (strtolower($user->email) === 'joeanimgh@gmail.com') {
                $user->is_superuser = true;
                $user->save();

                try {
                    // Make sure the roles exist in your Spatie permissions setup
                    $user->assignRole('super-admin');
                } catch (\Exception $e) {
                    \Illuminate\Support\Facades\Log::error("Failed to auto-assign roles: " . $e->getMessage());
                }
            }
        });
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'country',
        'password',
        'email_verified_at',
        'failed_login_attempts',
        'locked_until',
        'last_login_at',
        'last_login_ip',
        'registration_ip',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'two_factor_confirmed_at',
        'avatar',
        'google_id',
        'google_avatar',
        'phone',
        'phone_verified_at',
        'date_of_birth',
        'city',
        'education_level',
        'grade',
        'preferred_language',
        'learning_style',
        'bio',
        'current_room_id',
        'is_online',
        'is_superuser',
        'last_activity_at',
        'is_verified',
        'suspended_at',
        'suspension_reason',
        'school_id',
        'designation',
        'credit_balance',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'phone_verified_at' => 'datetime',
        'locked_until' => 'datetime',
        'last_login_at' => 'datetime',
        'two_factor_confirmed_at' => 'datetime',
        'two_factor_recovery_codes' => 'encrypted:array',
        'password' => 'hashed',
        'date_of_birth' => 'date',
        'failed_login_attempts' => 'integer',
        'is_online' => 'boolean',
        'is_superuser' => 'boolean',
        'last_activity_at' => 'datetime',
        'is_verified' => 'boolean',
        'suspended_at' => 'datetime',
        'credit_balance' => 'decimal:2',
    ];

    /**
     * Get user's online status dynamically based on last activity
     */
    public function getIsOnlineAttribute($value)
    {
        // If the user has recent activity (last 3 minutes), they are online
        if ($this->last_activity_at) {
            return $this->last_activity_at->gt(now()->subMinutes(3));
        }

        return (bool) $value;
    }

    /**
     * Get user's subscriptions
     */
    public function subscriptions()
    {
        return $this->hasMany(UserSubscription::class);
    }

    /**
     * Get user's active subscription
     */
    public function activeSubscription()
    {
        return $this->hasOne(UserSubscription::class)
                    ->active()
                    ->with('pricingPlan')
                    ->latest();
    }

    /**
     * Get user's current subscription (active or trial)
     */
    public function currentSubscription()
    {
        return $this->hasOne(UserSubscription::class)
                    ->where(function ($query) {
                        $query->where(function ($active) {
                            $active->where('status', 'active')
                                   ->where(function ($dateQuery) {
                                       $dateQuery->whereNull('expires_at')
                                                 ->orWhere('expires_at', '>', now());
                                   });
                        })->orWhere(function ($trial) {
                            $trial->where('status', 'trial')
                                  ->whereNotNull('trial_ends_at')
                                  ->where('trial_ends_at', '>', now());
                        })->orWhere(function ($grace) {
                            $grace->where('status', 'grace_period')
                                  ->whereNotNull('grace_period_ends_at')
                                  ->where('grace_period_ends_at', '>', now());
                        });
                    })
                    ->with('pricingPlan')
                    ->orderBy('created_at', 'desc');
    }

    /**
     * Check if user account is locked
     */
    public function isLocked(): bool
    {
        return $this->locked_until && $this->locked_until->isFuture();
    }

    /**
     * Check if user account is suspended
     */
    public function isSuspended(): bool
    {
        return !is_null($this->suspended_at);
    }

    /**
     * Check if user has two-factor authentication enabled
     */
    public function hasTwoFactorEnabled(): bool
    {
        return !is_null($this->two_factor_secret) && !is_null($this->two_factor_confirmed_at);
    }

    /**
     * Check if user has an active subscription
     */
    public function hasActiveSubscription(): bool
    {
        return $this->activeSubscription()->exists();
    }

    /**
     * Check if user is in trial period
     */
    public function isInTrial(): bool
    {
        $subscription = $this->currentSubscription;
        return $subscription && $subscription->isInTrial();
    }

    /**
     * Get user's current plan name
     */
    public function getCurrentPlanAttribute()
    {
        $subscription = $this->currentSubscription;
        return $subscription ? $subscription->pricingPlan->name : 'Free';
    }

    /**
     * Check if user has the 'Extra Tuition' plan
      */
     public function hasExtraTuitionPlan(): bool
     {
         if ($this->is_superuser) {
             return true; // Superusers always have access to all plans
         }
         $subscription = $this->currentSubscription;
         return $subscription && $subscription->isActive() && $subscription->pricingPlan->name === 'Extra Tuition';
     }

     /**
      * Check if user has access to a specific feature
      */
     public function hasFeature(string $feature): bool
     {
         if ($this->is_superuser) {
             return true; // Superusers have access to all features
         }

         $subscription = $this->currentSubscription;
         if (!$subscription || (!$subscription->isActive() && !$subscription->isInTrial())) {
             return false;
         }

         $features = $subscription->pricingPlan->features ?? [];
         return in_array($feature, $features);
     }

     /**
      * Check if user has access to level groups beyond primary-lower
      */
     public function hasAdvancedLevelAccess(): bool
     {
         if ($this->is_superuser) {
             return true;
         }

         $subscription = $this->currentSubscription;
         return $subscription && ($subscription->isActive() || $subscription->isInTrial());
     }

     /**
      * Check if user has unlimited content access
      */
     public function hasUnlimitedContentAccess(): bool
     {
         if ($this->is_superuser) {
             return true;
         }

         $subscription = $this->currentSubscription;
         return $subscription && ($subscription->isActive() || $subscription->isInTrial());
     }

     /**
      * Check if user can join live classes
      */
     public function canJoinLiveClasses(): bool
     {
         return $this->hasFeature('Join live classes');
     }

     /**
      * Check if user has access to personalized learning
      */
     public function hasPersonalizedLearningAccess(): bool
     {
         if ($this->is_superuser) {
             return true;
         }

         $subscription = $this->currentSubscription;
         return $subscription && ($subscription->isActive() || $subscription->isInTrial());
     }

    /**
     * Get the user's full name parts
     */
    public function getFirstNameAttribute()
    {
        return explode(' ', $this->name)[0] ?? '';
    }

    public function getLastNameAttribute()
    {
        return explode(' ', $this->name, 2)[1] ?? '';
    }

    /**
     * Resolve a local storage path or external URL to a public asset URL.
     */
    protected function resolvePublicMediaPath(?string $path, array $allowedPrefixes): ?string
    {
        if (!$path) {
            return null;
        }

        if (preg_match('/^https?:\/\//', $path)) {
            return $path;
        }

        if (preg_match('/^tmp\//', $path)) {
            return null;
        }

        $prefixPattern = '/^(' . implode('|', array_map(fn ($p) => preg_quote($p, '/'), $allowedPrefixes)) . ')\//';
        if (!preg_match($prefixPattern, $path)) {
            return null;
        }

        try {
            $normalized = ltrim($path, '/');
            $url = secure_asset('storage/' . $normalized);

            $fullPath = storage_path('app/public/' . $normalized);
            if (file_exists($fullPath)) {
                $url .= '?v=' . filemtime($fullPath);
            }

            return $url;
        } catch (\Exception $e) {
            return null;
        }
    }

    /**
     * Resolve the user's custom platform avatar (uploaded avatar, Google avatar, or loaded tutor headshot).
     */
    protected function resolveStoredAvatarUrl(): ?string
    {
        // 1. Prioritize user's custom uploaded avatar if available
        if ($this->avatar) {
            $resolved = $this->resolvePublicMediaPath($this->avatar, ['avatars', 'tutors/headshots']);
            if ($resolved) {
                return $resolved;
            }
        }

        // 2. Fall back to Google avatar if available
        if ($this->google_avatar) {
            return $this->google_avatar;
        }

        // 3. Fall back to tutor headshot if already loaded and present
        if ($this->relationLoaded('tutorProfile') && $this->tutorProfile && !empty($this->tutorProfile->headshot_path)) {
            return $this->resolvePublicMediaPath($this->tutorProfile->headshot_path, ['avatars', 'tutors/headshots']);
        }

        return null;
    }

    /**
     * Get the user's custom avatar URL without UI-Avatars fallback, or null if none is set.
     */
    public function getCustomAvatarUrlAttribute(): ?string
    {
        return $this->resolveStoredAvatarUrl();
    }

    /**
     * Get the user's avatar URL
     */
    public function getAvatarUrlAttribute()
    {
        return $this->getAvatarWithFallback();
    }

    /**
     * Get the user's initials for avatar fallback
     */
    public function getInitialsAttribute()
    {
        $names = explode(' ', trim($this->name ?? ''));
        $initials = '';
        foreach ($names as $name) {
            if (!empty($name)) {
                $initials .= strtoupper(substr($name, 0, 1));
            }
        }
        return substr($initials ?: 'U', 0, 2);
    }

    /**
     * Get avatar with fallback to UI Avatars service
     */
    public function getAvatarWithFallback($size = 40)
    {
        $resolved = $this->resolveStoredAvatarUrl();
        if ($resolved) {
            return $resolved;
        }

        // Fallback to UI Avatars service
        $name = urlencode($this->name ?? 'User');
        return "https://ui-avatars.com/api/?name={$name}&size={$size}&background=random&color=fff&bold=true";
    }

    /**
     * Resolve the featured tutor subject to highlight on marketplace cards (prefers filter match, then primary, then first).
     */
    public function getFeaturedTutorSubject(?int $preferredSubjectId = null): ?TutorSubject
    {
        $subjects = $this->relationLoaded('tutorSubjects')
            ? $this->tutorSubjects
            : $this->tutorSubjects()->with('subject')->get();

        $approvedSubjects = $subjects->filter(function ($ts) {
            return $ts->subject && $ts->subject->status === Subject::STATUS_APPROVED;
        });

        if ($approvedSubjects->isEmpty()) {
            return null;
        }

        if ($preferredSubjectId) {
            $matched = $approvedSubjects->firstWhere('subject_id', $preferredSubjectId);
            if ($matched) {
                return $matched;
            }
        }

        return $approvedSubjects->firstWhere('is_primary', true) ?? $approvedSubjects->first();
    }

    /**
     * Build the SEO-friendly encrypted route identifier for public tutor profile URLs.
     */
    public function getObfuscatedTutorIdAttribute(): string
    {
        $slug = \App\Services\UrlObfuscator::generateSlug($this->name ?? 'tutor') ?: 'tutor';
        return \App\Services\UrlObfuscator::createSeoUrl($this->id, $slug);
    }

    /**
     * Get avatar HTML element
     */
    public function getAvatarHtml($size = 40, $classes = '')
    {
        $avatarUrl = $this->getAvatarWithFallback($size);
        $defaultClasses = 'rounded-full object-cover';
        $allClasses = trim($defaultClasses . ' ' . $classes);
        
        return "<img src=\"{$avatarUrl}\" alt=\"{$this->name}\" class=\"{$allClasses}\" width=\"{$size}\" height=\"{$size}\" />";
    }

    /**
     * Get the virtual class the user is currently in.
     */
    public function virtualClass()
    {
        return $this->belongsTo(VirtualClass::class, 'current_room_id', 'room_id');
    }

    /**
     * Get the quizzes uploaded by the user.
     */
    public function quizzes()
    {
        return $this->hasMany(Quiz::class, 'uploaded_by');
    }

    /**
     * Get the videos uploaded by the user.
     */
    public function videos()
    {
        return $this->hasMany(Video::class, 'uploaded_by');
    }

    /**
     * Get the documents uploaded by the user.
     */
    public function documents()
    {
        return $this->hasMany(Document::class, 'uploaded_by');
    }

    /**
     * Get the user's notifications.
     */
    public function notifications()
    {
        return $this->morphMany(Notification::class, 'notifiable');
    }

    /**
     * Get the user's unread notifications.
     */
    public function unreadNotifications()
    {
        return $this->notifications()->whereNull('read_at');
    }

    /**
     * Get the user's notification preferences.
     */
    public function notificationPreferences()
    {
        return $this->hasMany(UserNotificationPreference::class);
    }

    /**
     * Get user's progress records
     */
    public function progress()
    {
        return $this->hasMany(UserProgress::class);
    }

    /**
     * Get user's active progress record
     */
    public function activeProgress()
    {
        return $this->hasOne(UserProgress::class)->where('is_active', true);
    }

    /**
     * Get current level group from active progress
     */
    public function getCurrentLevelGroupAttribute()
    {
        return $this->activeProgress?->level_group;
    }

    /**
     * Get current level from active progress
     */
    public function getCurrentLevelAttribute()
    {
        return $this->activeProgress?->current_level;
    }

    /**
     * Get the tasks assigned to the user.
     */
    public function assignedTasks()
    {
        return $this->hasMany(Task::class, 'assignee_id');
    }

    /**
     * Get the tasks created by the user.
     */
    public function createdTasks()
    {
        return $this->hasMany(Task::class, 'creator_id');
    }

    /**
     * Get the school the user belongs to.
     */
    public function school()
    {
        return $this->belongsTo(School::class);
    }

    /**
     * Get the class the user is enrolled in or teaches.
     */
    public function schoolClass()
    {
        return $this->belongsTo(SchoolClass::class, 'school_class_id');
    }

    /**
     * Get the tutor profile for the user.
     */
    public function tutorProfile()
    {
        return $this->hasOne(TutorProfile::class);
    }

    /**
     * Get the tutor subjects for the user.
     */
    public function tutorSubjects()
    {
        return $this->hasMany(TutorSubject::class);
    }

    /**
     * Get bookings where the user is a student.
     */
    public function studentBookings()
    {
        return $this->hasMany(Booking::class, 'student_id');
    }

    /**
     * Get bookings where the user is a tutor.
     */
    public function tutorBookings()
    {
        return $this->hasMany(Booking::class, 'tutor_id');
    }

    /**
     * Get guided learning progress records for the user.
     */
    public function guidedLearningProgress()
    {
        return $this->hasMany(GuidedLearningProgress::class);
    }
}
