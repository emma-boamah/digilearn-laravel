<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Booking;
use App\Models\User;
use App\Models\TutorSubject;
use App\Services\ClassroomService;
use App\Services\TutorRateService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class BookingController extends Controller
{
    protected TutorRateService $rateService;
    protected ClassroomService $classroomService;

    public function __construct(TutorRateService $rateService, ClassroomService $classroomService)
    {
        $this->rateService = $rateService;
        $this->classroomService = $classroomService;
    }

    /**
     * Handle the booking checkout process.
     */
    public function checkout(Request $request)
    {
        $request->validate([
            'tutor_id' => 'required|exists:users,id',
            'subject_id' => 'required|exists:subjects,id,status,approved',
            'duration_hours' => 'required|numeric|min:1|max:5',
            'booking_date' => 'nullable|date|after_or_equal:today',
            'start_time' => 'nullable|string',
        ]);

        $student = Auth::user();
        $tutorId = (int) $request->tutor_id;
        $subjectId = (int) $request->subject_id;
        $duration = (int) $request->duration_hours;
        $bookingDate = $request->input('booking_date');
        $startTimeStr = $request->input('start_time');
        $tutorModel = User::find($tutorId);
        $tutorRouteParam = $tutorModel ? $tutorModel->obfuscated_tutor_id : \App\Services\UrlObfuscator::encode($tutorId);

        if ($student->id == $tutorId) {
            return redirect()->route('tutors.show', ['tutorId' => $tutorRouteParam])->with('error', 'You cannot book a session with yourself.');
        }

        $startDateTime = null;
        $endDateTime = null;

        if ($bookingDate && $startTimeStr) {
            try {
                $startDateTime = \Carbon\Carbon::parse("{$bookingDate} {$startTimeStr}");
                $endDateTime = $startDateTime->copy()->addHours($duration);
            } catch (\Exception $e) {
                return redirect()->route('tutors.show', ['tutorId' => $tutorRouteParam])->with('error', 'Invalid date or time slot selected.');
            }

            // Check if slot is already booked (collision check)
            $hasCollision = Booking::where('tutor_id', $tutorId)
                ->whereIn('status', ['scheduled', 'confirmed', 'pending_scheduling'])
                ->where(function ($q) use ($startDateTime, $endDateTime) {
                    $q->where('start_time', '<', $endDateTime)
                      ->where('end_time', '>', $startDateTime);
                })
                ->exists();

            if ($hasCollision) {
                return redirect()->route('tutors.show', ['tutorId' => $tutorRouteParam])
                    ->with('error', 'The selected time slot has already been booked. Please pick another slot.');
            }
        }

        $hasDiscount = $student->hasExtraTuitionPlan() || $student->hasAdvancedLevelAccess();
        $costDetails = $this->rateService->calculateBookingCost($tutorId, $subjectId, $duration, $hasDiscount);
        $totalCreditsRequired = $costDetails['total_credits'];

        if ($student->credit_balance < $totalCreditsRequired) {
            return redirect()->route('tutors.show', ['tutorId' => $tutorRouteParam])
                ->with('error', "Insufficient credits. You need {$totalCreditsRequired} credits but only have {$student->credit_balance}. Please top up your wallet.");
        }

        DB::beginTransaction();
        try {
            // Deduct credits from student (Escrow)
            $student->decrement('credit_balance', $totalCreditsRequired);

            // Calculate platform commission split via TutorRateService
            $split = $this->rateService->calculateCommissionSplit($totalCreditsRequired);

            $tutor = User::with('tutorProfile')->find($tutorId);
            $status = $startDateTime ? 'scheduled' : 'pending_scheduling';

            $useExternalScheduler = !$startDateTime
                && $tutor?->tutorProfile
                && $tutor->tutorProfile->scheduling_preference === 'external'
                && !empty($tutor->tutorProfile->scheduling_link);

            $roomId = 'room-' . \Illuminate\Support\Str::random(10);
            $meetingLink = $useExternalScheduler
                ? $tutor->tutorProfile->scheduling_link
                : route('dashboard.classroom.show', ['roomId' => $roomId]);

            $booking = Booking::create([
                'student_id' => $student->id,
                'tutor_id' => $tutorId,
                'subject_id' => $subjectId,
                'credits_paid' => $totalCreditsRequired,
                'commission_amount' => $split['platform_fee'],
                'start_time' => $startDateTime,
                'end_time' => $endDateTime,
                'status' => $status,
                'meeting_link' => $meetingLink,
            ]);

            if (!$useExternalScheduler) {
                $this->classroomService->provisionForBooking($booking, $roomId);
            }

            DB::commit();

            if ($startDateTime) {
                return redirect()->route('dashboard.main')
                    ->with('success', 'Booking confirmed for ' . $startDateTime->format('M d, Y \a\t g:i A') . '! Credits held in escrow. Your classroom room is ready under Join Your Class.');
            }

            if ($useExternalScheduler) {
                return redirect()->away($meetingLink)
                    ->with('success', 'Booking paid successfully. Please select your time slot.');
            }

            return redirect()->route('dashboard.join-class')
                ->with('success', 'Booking paid successfully! Your virtual classroom room has been created.');

        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->route('tutors.show', ['tutorId' => $tutorRouteParam])
                ->with('error', 'An error occurred during checkout. Please try again.');
        }
    }

    /**
     * Complete the booking and release escrow to tutor.
     */
    public function complete(Request $request, $bookingId)
    {
        $booking = Booking::findOrFail($bookingId);
        $user = Auth::user();

        // Only the student or tutor can complete it
        if ($user->id !== $booking->student_id && $user->id !== $booking->tutor_id && !$user->is_superuser) {
            abort(403);
        }

        if ($booking->status === 'completed') {
            return back()->with('info', 'Booking is already completed.');
        }

        DB::beginTransaction();
        try {
            $booking->update(['status' => 'completed']);

            if ($booking->virtualClass && !$booking->virtualClass->isEnded()) {
                $booking->virtualClass->update([
                    'status' => 'ended',
                    'is_active' => false,
                    'ended_at' => now(),
                ]);
            }

            // Release escrow to tutor
            $tutorAmount = $booking->credits_paid - $booking->commission_amount;
            
            $tutor = User::find($booking->tutor_id);
            $tutor->increment('credit_balance', $tutorAmount);

            DB::commit();

            return back()->with('success', 'Session marked as complete. Credits released to tutor.');

        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Failed to complete the booking.');
        }
    }
}
