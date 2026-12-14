<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\PlatformSetting;
use App\Models\Subject;
use App\Models\TutorProfile;
use App\Models\TutorSubject;
use App\Models\User;
use App\Models\VirtualClass;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class VirtualClassroomTest extends TestCase
{
    use RefreshDatabase;

    protected User $tutor;
    protected User $student;
    protected User $stranger;
    protected Subject $subject;

    protected function setUp(): void
    {
        parent::setUp();

        PlatformSetting::setValue('subscriptions_enabled', false);

        $this->tutor = User::factory()->create([
            'is_superuser' => false,
            'credit_balance' => 0.00,
        ]);

        TutorProfile::create([
            'user_id' => $this->tutor->id,
            'bio' => 'Physics & Math Tutor',
            'qualifications' => 'M.Sc.',
            'is_approved' => true,
            'scheduling_preference' => 'in_app',
        ]);

        $this->subject = Subject::create([
            'name' => 'Mathematics',
            'slug' => 'mathematics',
        ]);

        TutorSubject::create([
            'user_id' => $this->tutor->id,
            'subject_id' => $this->subject->id,
            'hourly_rate' => 60.00,
        ]);

        $this->student = User::factory()->create([
            'is_superuser' => false,
            'credit_balance' => 500.00,
            'grade' => 'grade-10',
        ]);

        $this->stranger = User::factory()->create([
            'is_superuser' => false,
            'grade' => 'grade-8',
        ]);
    }

    #[Test]
    public function arbitrary_demo_room_does_not_auto_create_virtual_class()
    {
        $response = $this->actingAs($this->student)
            ->get(route('dashboard.classroom.show', ['roomId' => 'demo-room']));

        $response->assertStatus(404);
        $this->assertDatabaseMissing('virtual_classes', ['room_id' => 'demo-room']);
    }

    #[Test]
    public function booking_checkout_provisions_virtual_class_for_in_app_tutor()
    {
        $nextMonday = now()->next(\Carbon\Carbon::MONDAY)->toDateString();

        $this->actingAs($this->student)
            ->post(route('bookings.checkout'), [
                'tutor_id' => $this->tutor->id,
                'subject_id' => $this->subject->id,
                'duration_hours' => 1,
                'booking_date' => $nextMonday,
                'start_time' => '11:00',
            ])
            ->assertRedirect(route('dashboard.main'));

        $booking = Booking::where('student_id', $this->student->id)->firstOrFail();
        $virtualClass = VirtualClass::where('booking_id', $booking->id)->first();

        $this->assertNotNull($virtualClass);
        $this->assertEquals('tutor_booking', $virtualClass->type);
        $this->assertEquals($this->tutor->id, $virtualClass->tutor_id);
        $this->assertStringContainsString('/dashboard/classroom/' . $virtualClass->room_id, $booking->meeting_link);
    }

    #[Test]
    public function accepting_pending_booking_keeps_internal_classroom_instead_of_google_meet()
    {
        $booking = Booking::create([
            'student_id' => $this->student->id,
            'tutor_id' => $this->tutor->id,
            'subject_id' => $this->subject->id,
            'credits_paid' => 60.00,
            'commission_amount' => 9.00,
            'status' => 'pending_scheduling',
        ]);

        $this->actingAs($this->tutor)
            ->post(route('tutors.bookings.accept', ['id' => $booking->id]), [])
            ->assertRedirect();

        $booking->refresh();
        $this->assertEquals('confirmed', $booking->status);
        $this->assertNotNull($booking->virtualClass);
        $this->assertStringContainsString('/dashboard/classroom/' . $booking->virtualClass->room_id, $booking->meeting_link);
        $this->assertStringNotContainsString('meet.google.com', $booking->meeting_link);
    }

    #[Test]
    public function booked_student_and_tutor_can_access_room_but_stranger_is_denied()
    {
        $booking = Booking::create([
            'student_id' => $this->student->id,
            'tutor_id' => $this->tutor->id,
            'subject_id' => $this->subject->id,
            'credits_paid' => 60.00,
            'commission_amount' => 9.00,
            'status' => 'confirmed',
        ]);

        $room = VirtualClass::create([
            'tutor_id' => $this->tutor->id,
            'booking_id' => $booking->id,
            'grade_level' => 'Mathematics',
            'room_id' => 'room-test123',
            'type' => 'tutor_booking',
            'topic' => 'Algebra Review',
            'is_active' => true,
            'status' => 'scheduled',
        ]);

        // Tutor accesses & transitions room to active
        $this->actingAs($this->tutor)
            ->get(route('dashboard.classroom.show', ['roomId' => $room->room_id]))
            ->assertOk();

        $this->assertEquals('active', $room->fresh()->status);

        // Booked student accesses room cleanly
        $this->actingAs($this->student)
            ->get(route('dashboard.classroom.show', ['roomId' => $room->room_id]))
            ->assertOk();

        // Stranger cannot enter or call APIs
        $this->actingAs($this->stranger)
            ->get(route('dashboard.classroom.show', ['roomId' => $room->room_id]))
            ->assertStatus(403);

        $this->actingAs($this->stranger)
            ->postJson(route('classroom.message', ['roomId' => $room->room_id]), ['message' => 'Hello'])
            ->assertStatus(403);
    }

    #[Test]
    public function chat_messages_and_whiteboard_state_persist_and_host_can_end_session()
    {
        Event::fake();

        $booking = Booking::create([
            'student_id' => $this->student->id,
            'tutor_id' => $this->tutor->id,
            'subject_id' => $this->subject->id,
            'credits_paid' => 60.00,
            'commission_amount' => 9.00,
            'status' => 'confirmed',
        ]);

        $room = VirtualClass::create([
            'tutor_id' => $this->tutor->id,
            'booking_id' => $booking->id,
            'grade_level' => 'Mathematics',
            'room_id' => 'room-persist01',
            'type' => 'tutor_booking',
            'topic' => 'Quadratic Equations',
            'is_active' => true,
            'status' => 'active',
        ]);

        // Student sends message -> persisted
        $this->actingAs($this->student)
            ->postJson(route('classroom.message', ['roomId' => $room->room_id]), [
                'message' => 'Can we review step 2?',
            ])
            ->assertOk()
            ->assertJsonPath('message.content', 'Can we review step 2?');

        $this->assertDatabaseHas('classroom_messages', [
            'virtual_class_id' => $room->id,
            'user_id' => $this->student->id,
            'content' => 'Can we review step 2?',
        ]);

        // Tutor syncs whiteboard snapshot -> persisted
        $snapshot = json_encode(['version' => '5.3.0', 'objects' => [['type' => 'path']]]);
        $this->actingAs($this->tutor)
            ->postJson(route('classroom.whiteboard', ['roomId' => $room->room_id]), [
                'action' => 'add-object',
                'data' => ['object' => ['id' => 'obj-1', 'type' => 'path']],
                'snapshot' => $snapshot,
            ])
            ->assertOk();

        $this->assertEquals($snapshot, $room->fresh()->whiteboard_state);

        // Student cannot end session
        $this->actingAs($this->student)
            ->postJson(route('classroom.end', ['roomId' => $room->room_id]))
            ->assertStatus(403);

        // Tutor ends session -> blocks subsequent messages (410 Gone)
        $this->actingAs($this->tutor)
            ->postJson(route('classroom.end', ['roomId' => $room->room_id]))
            ->assertOk();

        $this->assertEquals('ended', $room->fresh()->status);

        $this->actingAs($this->student)
            ->postJson(route('classroom.message', ['roomId' => $room->room_id]), [
                'message' => 'Still here?',
            ])
            ->assertStatus(410);
    }

    #[Test]
    public function tutor_can_launch_instant_classroom_and_student_can_view_classes_hub()
    {
        $response = $this->actingAs($this->tutor)
            ->post(route('tutors.classroom.instant'), [
                'topic' => 'Exam Prep Workshop',
                'grade_level' => 'grade-10',
            ]);

        $room = VirtualClass::where('tutor_id', $this->tutor->id)->firstOrFail();
        $response->assertRedirect(route('dashboard.classroom.show', ['roomId' => $room->room_id]));
        $this->assertEquals('instant', $room->type);
        $this->assertEquals('Exam Prep Workshop', $room->topic);

        // Student views classes hub
        $this->actingAs($this->student)
            ->get(route('dashboard.join-class'))
            ->assertOk()
            ->assertSee('Live Classrooms')
            ->assertSee('Exam Prep Workshop');
    }

    #[Test]
    public function ice_servers_endpoint_includes_turn_when_configured()
    {
        config([
            'services.webrtc.turn_url' => 'turn:turn.digilearn.test:3478',
            'services.webrtc.turn_username' => 'digiuser',
            'services.webrtc.turn_credential' => 'secretpass',
        ]);

        $room = VirtualClass::create([
            'tutor_id' => $this->tutor->id,
            'grade_level' => 'All Grades',
            'room_id' => 'live-icetest1',
            'type' => 'instant',
            'is_active' => true,
            'status' => 'active',
        ]);

        $this->actingAs($this->tutor)
            ->getJson(route('classroom.ice-servers', ['roomId' => $room->room_id]))
            ->assertOk()
            ->assertJsonFragment([
                'urls' => 'turn:turn.digilearn.test:3478',
                'username' => 'digiuser',
                'credential' => 'secretpass',
            ]);
    }

    #[Test]
    public function classroom_supports_chat_emojis_and_live_reaction_signals()
    {
        Event::fake([\App\Events\ClassroomSignalEvent::class, \App\Events\ClassroomMessageEvent::class]);

        $room = VirtualClass::create([
            'tutor_id' => $this->tutor->id,
            'grade_level' => 'grade-10',
            'room_id' => 'live-react01',
            'type' => 'instant',
            'topic' => 'Algebra Review',
            'is_active' => true,
            'status' => 'active',
        ]);

        // Classroom UI renders chat emoji picker & live reactions overlay/dock controls
        $this->actingAs($this->tutor)
            ->get(route('dashboard.classroom.show', ['roomId' => $room->room_id]))
            ->assertOk()
            ->assertSee('Insert Emoji')
            ->assertSee('floating-reactions-layer')
            ->assertSee('React');

        // Student sends an emoji-containing chat message
        $this->actingAs($this->student)
            ->postJson(route('classroom.message', ['roomId' => $room->room_id]), [
                'message' => 'Great explanation! 🎉👏',
            ])
            ->assertOk()
            ->assertJsonPath('message.content', 'Great explanation! 🎉👏');

        $this->assertDatabaseHas('classroom_messages', [
            'virtual_class_id' => $room->id,
            'user_id' => $this->student->id,
            'content' => 'Great explanation! 🎉👏',
        ]);

        // Student broadcasts a live classroom reaction signal
        $this->actingAs($this->student)
            ->postJson(route('classroom.signal', ['roomId' => $room->room_id]), [
                'type' => 'reaction',
                'payload' => ['emoji' => '👏'],
            ])
            ->assertOk();

        Event::assertDispatched(\App\Events\ClassroomSignalEvent::class, function ($event) use ($room) {
            return $event->roomId === $room->room_id
                && $event->type === 'reaction'
                && ($event->payload['emoji'] ?? null) === '👏';
        });
    }
}
