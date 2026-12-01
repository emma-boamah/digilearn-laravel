<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\ClassroomParticipant;
use App\Models\User;
use App\Models\VirtualClass;
use Illuminate\Support\Str;

class ClassroomService
{
    /**
     * Resolve an existing virtual class or provision a missing one for a legacy booking link.
     */
    public function resolveRoom(string $roomId): ?VirtualClass
    {
        $virtualClass = VirtualClass::where('room_id', $roomId)->first();
        if ($virtualClass) {
            return $virtualClass;
        }

        $booking = Booking::where('meeting_link', 'like', '%/dashboard/classroom/' . $roomId)->first();
        if ($booking && $booking->status !== 'cancelled') {
            return $this->provisionForBooking($booking, $roomId);
        }

        return null;
    }

    /**
     * Ensure a VirtualClass record exists for a 1-on-1 tutor booking.
     */
    public function provisionForBooking(Booking $booking, ?string $preferredRoomId = null): VirtualClass
    {
        $booking->loadMissing(['subject', 'virtualClass']);

        if ($booking->virtualClass) {
            $roomId = $booking->virtualClass->room_id;
            $classroomUrl = route('dashboard.classroom.show', ['roomId' => $roomId]);

            if (!$booking->isInternalClassroom()) {
                $booking->update(['meeting_link' => $classroomUrl]);
            }

            return $booking->virtualClass;
        }

        $roomId = $preferredRoomId
            ?: $booking->classroom_room_id
            ?: ('room-' . Str::random(10));

        $existingByRoom = VirtualClass::where('room_id', $roomId)->first();
        if ($existingByRoom) {
            if (!$existingByRoom->booking_id) {
                $existingByRoom->update([
                    'booking_id' => $booking->id,
                    'type' => 'tutor_booking',
                ]);
            }

            return $existingByRoom;
        }

        $subjectName = $booking->subject?->name ?? '1-on-1 Tuition';
        $topic = $subjectName . ' Session';

        $virtualClass = VirtualClass::create([
            'tutor_id' => $booking->tutor_id,
            'booking_id' => $booking->id,
            'grade_level' => $subjectName,
            'room_id' => $roomId,
            'type' => 'tutor_booking',
            'topic' => $topic,
            'start_time' => $booking->start_time ?? now(),
            'end_time' => $booking->end_time ?? ($booking->start_time?->copy()->addHour() ?? now()->addHour()),
            'is_active' => true,
            'is_locked' => false,
            'status' => $booking->start_time ? 'scheduled' : 'active',
        ]);

        $classroomUrl = route('dashboard.classroom.show', ['roomId' => $roomId]);
        if ($booking->meeting_link !== $classroomUrl && !$booking->isInternalClassroom()) {
            $booking->update(['meeting_link' => $classroomUrl]);
        }

        return $virtualClass;
    }

    /**
     * Create an instant live classroom hosted by the given tutor/admin.
     */
    public function createInstantRoom(User $host, ?string $topic = null, ?string $gradeLevel = null): VirtualClass
    {
        $roomId = 'live-' . Str::lower(Str::random(10));

        return VirtualClass::create([
            'tutor_id' => $host->id,
            'grade_level' => $gradeLevel ?: 'All Grades',
            'room_id' => $roomId,
            'type' => 'instant',
            'topic' => $topic ?: ($host->name . "'s Live Classroom"),
            'start_time' => now(),
            'started_at' => now(),
            'end_time' => now()->addHours(2),
            'is_active' => true,
            'is_locked' => false,
            'status' => 'active',
        ]);
    }

    /**
     * Check whether a user is a valid participant/host for the room.
     */
    public function canAccessRoom(VirtualClass $virtualClass, User $user, bool $allowEnded = false): bool
    {
        if ($virtualClass->isHost($user)) {
            return true;
        }

        if (!$allowEnded && $virtualClass->isEnded()) {
            return false;
        }

        $participant = ClassroomParticipant::where('virtual_class_id', $virtualClass->id)
            ->where('user_id', $user->id)
            ->first();

        if ($participant && $participant->is_kicked) {
            return false;
        }

        // If room is locked by host, only previously admitted participants can stay/re-enter
        if ($virtualClass->is_locked && !$participant) {
            return false;
        }

        if ($virtualClass->type === 'tutor_booking' || $virtualClass->booking_id) {
            $booking = $virtualClass->booking;
            if (!$booking || $booking->status === 'cancelled') {
                return false;
            }

            return (int) $booking->student_id === (int) $user->id
                || (int) $booking->tutor_id === (int) $user->id;
        }

        if ($user->is_superuser) {
            return true;
        }

        if ($virtualClass->type === 'instant') {
            return true;
        }

        // Grade-level group class
        if ($user->current_room_id === $virtualClass->room_id) {
            return true;
        }

        if ($virtualClass->grade_level === 'All Grades') {
            return true;
        }

        return $user->grade && $virtualClass->grade_level
            && strcasecmp($user->grade, $virtualClass->grade_level) === 0;
    }

    /**
     * Return WebRTC ICE server list including configured TURN relay if present.
     */
    public function getIceServers(): array
    {
        $stunUrls = config('services.webrtc.stun_urls', ['stun:stun.l.google.com:19302']);
        $iceServers = [];

        foreach ($stunUrls as $url) {
            $iceServers[] = ['urls' => $url];
        }

        $turnUrl = config('services.webrtc.turn_url');
        if (!empty($turnUrl)) {
            $turnServer = ['urls' => $turnUrl];
            if ($username = config('services.webrtc.turn_username')) {
                $turnServer['username'] = $username;
            }
            if ($credential = config('services.webrtc.turn_credential')) {
                $turnServer['credential'] = $credential;
            }
            $iceServers[] = $turnServer;
        }

        return $iceServers;
    }
}
