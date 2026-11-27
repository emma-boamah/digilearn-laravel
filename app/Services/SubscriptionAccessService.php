<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserSubscription;
use App\Models\PricingPlan;

class SubscriptionAccessService
{
    /**
     * Define which grade levels each plan has access to
     */
    private static $planAccessLevels = [
        'essential' => [
            'primary-lower', // Primary 1-3 (grade 1-3)
            'primary-upper', // Primary 4-6 (grade 4-6)
            'jhs'           // JHS 1-3
        ],
        'home_school' => [
            'primary-lower', // Primary 1-3
            'primary-upper', // Primary 4-6
            'jhs',          // JHS 1-3
            'shs'           // SHS 1-3
        ],
        'extra_tuition' => [
            'primary-lower', // Primary 1-3
            'primary-upper', // Primary 4-6
            'jhs',          // JHS 1-3
            'shs',          // SHS 1-3
            'university'    // University
        ]
    ];

    /**
     * Map level groups to grade levels
     */
    private static $levelGroupToGrades = [
        'primary-lower' => ['Primary 1', 'Primary 2', 'Primary 3'],
        'primary-upper' => ['Primary 4', 'Primary 5', 'Primary 6'],
        'jhs' => ['JHS 1', 'JHS 2', 'JHS 3'],
        'shs' => ['SHS 1', 'SHS 2', 'SHS 3'],
        'university' => ['University']
    ];

    /**
     * Check if user has access to a specific level group
     */
    public static function canAccessLevelGroup(?User $user, string $levelGroup): bool
    {
        // Global Free Access Mode: all level groups are open
        if (!\App\Models\PlatformSetting::isSubscriptionEnabled()) {
            return true;
        }

        if (!$user) {
            return false;
        }

        // Superuser bypass
        if ($user->is_superuser) {
            return true;
        }

        $userPlan = self::getUserPlanSlug($user);

        if (!$userPlan) {
            return false; // No active subscription
        }

        $allowedGroups = self::$planAccessLevels[$userPlan] ?? [];

        return in_array($levelGroup, $allowedGroups);
    }

    /**
     * Check if user has access to a specific grade level
     */
    public static function canAccessGradeLevel(?User $user, string $gradeLevel): bool
    {
        // Global Free Access Mode: all grade levels are open
        if (!\App\Models\PlatformSetting::isSubscriptionEnabled()) {
            return true;
        }

        if (!$user) {
            return false;
        }

        // Superuser bypass
        if ($user->is_superuser) {
            return true;
        }

        $userPlan = self::getUserPlanSlug($user);

        if (!$userPlan) {
            return false;
        }

        $allowedGroups = self::$planAccessLevels[$userPlan] ?? [];
        $allowedGrades = [];

        foreach ($allowedGroups as $group) {
            $allowedGrades = array_merge($allowedGrades, self::$levelGroupToGrades[$group] ?? []);
        }

        return in_array($gradeLevel, $allowedGrades);
    }

    /**
     * Get all allowed grade levels for user
     */
    public static function getAllowedGradeLevels(?User $user): array
    {
        // In Free Access Mode or for superusers, grant all grade levels
        if (!\App\Models\PlatformSetting::isSubscriptionEnabled() || ($user && $user->is_superuser)) {
            $allGrades = [];
            foreach (self::$levelGroupToGrades as $grades) {
                $allGrades = array_merge($allGrades, $grades);
            }
            return array_unique($allGrades);
        }

        if (!$user) {
            return [];
        }

        $userPlan = self::getUserPlanSlug($user);

        if (!$userPlan) {
            return [];
        }

        $allowedGroups = self::$planAccessLevels[$userPlan] ?? [];
        $allowedGrades = [];

        foreach ($allowedGroups as $group) {
            $allowedGrades = array_merge($allowedGrades, self::$levelGroupToGrades[$group] ?? []);
        }

        return array_unique($allowedGrades);
    }

    /**
     * Get all allowed level groups for user
     */
    public static function getAllowedLevelGroups(?User $user): array
    {
        // In Free Access Mode or for superusers, grant all level groups
        if (!\App\Models\PlatformSetting::isSubscriptionEnabled() || ($user && $user->is_superuser)) {
            return array_keys(self::$levelGroupToGrades);
        }

        if (!$user) {
            return [];
        }

        $userPlan = self::getUserPlanSlug($user);

        if (!$userPlan) {
            return [];
        }

        return self::$planAccessLevels[$userPlan] ?? [];
    }

    /**
     * Get user's current active plan slug
     */
    private static function getUserPlanSlug(User $user): ?string
    {
        $currentSubscription = $user->currentSubscription;

        if (!$currentSubscription) {
            return null;
        }

        $planSlug = $currentSubscription->pricingPlan->slug ?? null;

        // Map plan slugs to our access levels
        $slugMapping = [
            'essential' => 'essential',
            'essential-plus' => 'home_school',
            'essential-pro' => 'extra_tuition',
            'home-school' => 'home_school',
            'extra-tuition' => 'extra_tuition',
            // Add more mappings as needed
        ];

        return $slugMapping[$planSlug] ?? null;
    }

    /**
     * Filter content query based on user's subscription
     */
    public static function filterContentBySubscription($query, User $user, string $gradeLevelColumn = 'grade_level')
    {
        $allowedGrades = self::getAllowedGradeLevels($user);

        if (empty($allowedGrades)) {
            // No access to any content
            return $query->whereRaw('1 = 0');
        }

        return $query->whereIn($gradeLevelColumn, $allowedGrades);
    }
}