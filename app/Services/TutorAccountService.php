<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\TutorAvailability;
use App\Models\TutorPayout;
use App\Models\TutorProfile;
use App\Models\TutorSubject;
use App\Models\User;
use App\Models\VirtualClass;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class TutorAccountService
{
    /**
     * Check whether the tutor has active bookings or pending payouts that block self-deletion.
     *
     * @return array{active_bookings: int, pending_payouts: int}
     */
    public function getSelfDeletionBlockers(User $user): array
    {
        $activeBookings = Booking::where('tutor_id', $user->id)
            ->whereIn('status', ['pending_scheduling', 'scheduled', 'confirmed'])
            ->count();

        $pendingPayouts = TutorPayout::where('tutor_id', $user->id)
            ->where('status', 'pending')
            ->count();

        return [
            'active_bookings' => $activeBookings,
            'pending_payouts' => $pendingPayouts,
        ];
    }

    /**
     * Delete a tutor profile, KYC verification files, teaching subjects, schedule slots, and role.
     * When $cancelActiveBookings is true (admin forced removal), active escrow bookings are refunded to students.
     */
    public function deleteTutorProfile(TutorProfile $tutorProfile, bool $cancelActiveBookings = false, ?int $actorId = null): void
    {
        DB::transaction(function () use ($tutorProfile, $cancelActiveBookings, $actorId) {
            $user = $tutorProfile->user;
            $tutorUserId = $tutorProfile->user_id;

            if ($cancelActiveBookings) {
                $activeBookings = Booking::with(['student', 'virtualClass'])
                    ->where('tutor_id', $tutorUserId)
                    ->whereIn('status', ['pending_scheduling', 'scheduled', 'confirmed'])
                    ->get();

                foreach ($activeBookings as $booking) {
                    if ($booking->student && (float) $booking->credits_paid > 0) {
                        $booking->student->increment('credit_balance', (float) $booking->credits_paid);
                    }

                    $booking->update([
                        'status' => 'cancelled',
                        'cancelled_by' => $actorId ?? Auth::id(),
                        'cancellation_reason' => 'Tutor profile removed by platform administrator.',
                    ]);

                    if ($booking->virtualClass && !$booking->virtualClass->isEnded()) {
                        $booking->virtualClass->update([
                            'status' => 'cancelled',
                            'is_active' => false,
                            'ended_at' => now(),
                        ]);
                    }
                }
            }

            // Close any remaining active/scheduled virtual classes owned by this tutor
            VirtualClass::where('tutor_id', $tutorUserId)
                ->whereIn('status', ['scheduled', 'active'])
                ->update([
                    'status' => 'ended',
                    'is_active' => false,
                    'ended_at' => now(),
                ]);

            // Remove private KYC verification files stored on local/public disks
            $privatePaths = array_filter([
                $tutorProfile->id_document_path,
                $tutorProfile->id_document_back_path,
                $tutorProfile->tax_document_path,
                $tutorProfile->certificates_path,
                $tutorProfile->test_video_path,
            ]);

            foreach ($privatePaths as $path) {
                if (Storage::disk('local')->exists($path)) {
                    Storage::disk('local')->delete($path);
                }
                if (Storage::disk('public')->exists($path)) {
                    Storage::disk('public')->delete($path);
                }
            }

            // Remove dedicated headshot file only if it isn't also the user's retained platform avatar
            if (
                $tutorProfile->headshot_path
                && (!$user || $tutorProfile->headshot_path !== $user->avatar)
                && !preg_match('/^https?:\/\//', $tutorProfile->headshot_path)
                && Storage::disk('public')->exists($tutorProfile->headshot_path)
            ) {
                Storage::disk('public')->delete($tutorProfile->headshot_path);
            }

            TutorSubject::where('user_id', $tutorUserId)->delete();
            TutorAvailability::where('tutor_id', $tutorUserId)->delete();
            $tutorProfileId = $tutorProfile->id;
            $tutorProfile->delete();

            if ($user) {
                try {
                    if ($user->hasRole('tutor')) {
                        $user->removeRole('tutor');
                    }
                } catch (\Throwable $e) {
                    // Spatie role may not be seeded in all environments
                }
            }

            Log::channel('security')->info('tutor_profile_deleted', [
                'tutor_profile_id' => $tutorProfileId,
                'tutor_user_id' => $tutorUserId,
                'actor_user_id' => $actorId ?? Auth::id(),
                'bookings_cancelled' => $cancelActiveBookings,
            ]);
        });
    }

    /**
     * Delete both the tutor profile (if present) and the underlying user account cleanly.
     */
    public function deleteFullUserAccount(User $user, bool $cancelActiveBookings = false, ?int $actorId = null): void
    {
        DB::transaction(function () use ($user, $cancelActiveBookings, $actorId) {
            $tutorProfile = $user->tutorProfile;
            if ($tutorProfile) {
                $this->deleteTutorProfile($tutorProfile, $cancelActiveBookings, $actorId);
            } else {
                TutorSubject::where('user_id', $user->id)->delete();
                TutorAvailability::where('tutor_id', $user->id)->delete();
            }

            if (
                $user->avatar
                && !preg_match('/^https?:\/\//', $user->avatar)
                && Storage::disk('public')->exists($user->avatar)
            ) {
                Storage::disk('public')->delete($user->avatar);
            }

            $deletedUserId = $user->id;
            $deletedEmail = $user->email;

            $user->forceFill([
                'google_id' => null,
                'google_avatar' => null,
                'avatar' => null,
            ])->save();

            $user->delete();

            Log::channel('security')->info('tutor_user_account_deleted', [
                'deleted_user_id' => $deletedUserId,
                'email' => $deletedEmail,
                'actor_user_id' => $actorId ?? Auth::id(),
            ]);
        });
    }
}
