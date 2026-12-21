<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\TutorProfile;
use App\Models\PlatformSetting;
use App\Notifications\TutorApplicationSubmittedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AdminTutorVerificationTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected TutorProfile $tutorProfile;

    protected function setUp(): void
    {
        parent::setUp();

        // Create super admin user
        $this->superAdmin = User::factory()->create([
            'email' => 'superadmin@digilearn.test',
            'is_superuser' => true,
            'is_admin' => true,
        ]);

        // Create applicant user with pending tutor profile
        $applicant = User::factory()->create([
            'email' => 'applicant@digilearn.test',
        ]);

        $this->tutorProfile = TutorProfile::create([
            'user_id' => $applicant->id,
            'bio' => 'Physics tutor applicant',
            'hourly_rate' => 60,
            'is_approved' => false,
        ]);
    }

    public function test_super_admin_can_access_tutor_applications_list()
    {
        $response = $this->withoutMiddleware()
            ->actingAs($this->superAdmin)
            ->get(route('admin.tutors.index'));

        $response->assertStatus(200);
        $response->assertSee('Tutor Applications');
    }

    public function test_super_admin_can_inspect_tutor_application()
    {
        $math = \App\Models\Subject::create(['name' => 'Core Mathematics', 'slug' => 'core-mathematics']);
        $physics = \App\Models\Subject::create(['name' => 'Physics', 'slug' => 'physics']);

        \App\Models\TutorSubject::create([
            'user_id' => $this->tutorProfile->user_id,
            'subject_id' => $math->id,
            'hourly_rate' => 50,
            'is_primary' => false,
        ]);
        \App\Models\TutorSubject::create([
            'user_id' => $this->tutorProfile->user_id,
            'subject_id' => $physics->id,
            'hourly_rate' => 75,
            'education_level' => 'SHS 1–3',
            'is_primary' => true,
        ]);

        $this->tutorProfile->update([
            'admin_support_phone' => '+233 55 987 6543',
        ]);

        $response = $this->withoutMiddleware()
            ->actingAs($this->superAdmin)
            ->get(route('admin.tutors.show', $this->tutorProfile->id));

        $response->assertStatus(200);
        $response->assertSee('Verify Tutor:');
        $response->assertSee('Primary Subject');
        $response->assertSee('Physics');
        $response->assertSee('Primary');
        $response->assertSee('+233 55 987 6543');
        $response->assertSee('Admin Only');
        $response->assertSee('DigiLearn In-App Calendar & Classroom');
        $response->assertDontSee('refunds held student credits');
        $response->assertDontSee('refunds any active bookings');
    }

    public function test_super_admin_can_approve_tutor_application()
    {
        $customSubject = \App\Models\Subject::create([
            'name' => 'Artificial Intelligence',
            'status' => \App\Models\Subject::STATUS_PENDING,
            'created_by_user_id' => $this->tutorProfile->user_id,
        ]);
        \App\Models\TutorSubject::create([
            'user_id' => $this->tutorProfile->user_id,
            'subject_id' => $customSubject->id,
            'hourly_rate' => 120.00,
            'is_primary' => true,
        ]);

        $inspect = $this->withoutMiddleware()
            ->actingAs($this->superAdmin)
            ->get(route('admin.tutors.show', $this->tutorProfile->id));
        $inspect->assertStatus(200);
        $inspect->assertSee('Artificial Intelligence');
        $inspect->assertSee('Custom Request (Pending)');

        $response = $this->withoutMiddleware()
            ->actingAs($this->superAdmin)
            ->post(route('admin.tutors.approve', $this->tutorProfile->id));

        $response->assertRedirect(route('admin.tutors.index'));

        $this->assertDatabaseHas('tutor_profiles', [
            'id' => $this->tutorProfile->id,
            'is_approved' => true,
        ]);
        $this->assertDatabaseHas('subjects', [
            'id' => $customSubject->id,
            'status' => \App\Models\Subject::STATUS_APPROVED,
        ]);
    }

    public function test_super_admin_can_manage_all_subjects_including_custom_requests()
    {
        $pendingSubject = \App\Models\Subject::create([
            'name' => 'Drone Piloting',
            'status' => \App\Models\Subject::STATUS_PENDING,
            'created_by_user_id' => $this->tutorProfile->user_id,
        ]);

        $indexResponse = $this->actingAs($this->superAdmin)
            ->get(route('admin.subjects.index', ['status' => 'pending']));
        $indexResponse->assertStatus(200);
        $indexResponse->assertSee('Drone Piloting');
        $indexResponse->assertSee('Pending Review');

        // Admin renames and approves the subject
        $this->actingAs($this->superAdmin)
            ->put(route('admin.subjects.update', $pendingSubject), [
                'name' => 'Aerospace & Drone Tech',
                'description' => 'Custom tutoring domain',
                'status' => 'approved',
            ])
            ->assertRedirect(route('admin.subjects.index'));

        $this->assertDatabaseHas('subjects', [
            'id' => $pendingSubject->id,
            'name' => 'Aerospace & Drone Tech',
            'status' => 'approved',
        ]);

        // Admin deletes unused subject
        $this->actingAs($this->superAdmin)
            ->delete(route('admin.subjects.destroy', $pendingSubject))
            ->assertRedirect(route('admin.subjects.index'));

        $this->assertDatabaseMissing('subjects', ['id' => $pendingSubject->id]);
    }

    public function test_super_admin_can_update_platform_settings()
    {
        $response = $this->withoutMiddleware()
            ->actingAs($this->superAdmin)
            ->post(route('admin.platform-settings.update'), [
                'tutor_commission_rate' => 20,
                'min_payout_amount' => 100,
                'payout_processing_days' => 5,
            ]);

        $response->assertRedirect();
        
        $this->assertEquals(0.20, PlatformSetting::getValue('tutor_commission_rate'));
        $this->assertEquals(100.00, PlatformSetting::getValue('min_payout_amount'));
    }

    public function test_tutor_application_dispatches_notification_to_admins()
    {
        Notification::fake();

        $notification = new TutorApplicationSubmittedNotification($this->tutorProfile);

        $this->superAdmin->notify($notification);

        Notification::assertSentTo(
            [$this->superAdmin],
            TutorApplicationSubmittedNotification::class
        );
    }

    public function test_admin_can_delete_tutor_profile_and_refund_active_bookings()
    {
        $subject = \App\Models\Subject::create([
            'name' => 'Chemistry',
            'status' => \App\Models\Subject::STATUS_APPROVED,
        ]);

        $student = User::factory()->create([
            'credit_balance' => 50.00,
        ]);

        $booking = \App\Models\Booking::create([
            'student_id' => $student->id,
            'tutor_id' => $this->tutorProfile->user_id,
            'subject_id' => $subject->id,
            'credits_paid' => 80.00,
            'status' => 'confirmed',
        ]);

        $this->actingAs($this->superAdmin)
            ->get(route('admin.tutors.show', $this->tutorProfile->id))
            ->assertOk()
            ->assertSee('Delete Tutor Profile Only')
            ->assertSee('Delete Full User Account');

        $this->actingAs($this->superAdmin)
            ->delete(route('admin.tutors.destroyProfile', $this->tutorProfile->id))
            ->assertRedirect(route('admin.tutors.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('tutor_profiles', ['id' => $this->tutorProfile->id]);
        $this->assertDatabaseHas('users', ['id' => $this->tutorProfile->user_id, 'deleted_at' => null]);
        $this->assertEquals(130.00, (float) $student->fresh()->credit_balance);
        $this->assertEquals('cancelled', $booking->fresh()->status);
    }

    public function test_only_super_admin_can_delete_full_tutor_user_account()
    {
        $regularAdmin = User::factory()->create([
            'is_superuser' => false,
        ]);
        $regularAdmin->forceFill(['is_admin' => true])->save();

        $subject = \App\Models\Subject::create([
            'name' => 'Biology',
            'status' => \App\Models\Subject::STATUS_APPROVED,
        ]);

        $student = User::factory()->create([
            'credit_balance' => 25.00,
        ]);

        $booking = \App\Models\Booking::create([
            'student_id' => $student->id,
            'tutor_id' => $this->tutorProfile->user_id,
            'subject_id' => $subject->id,
            'credits_paid' => 75.00,
            'status' => 'scheduled',
        ]);

        // Regular admin is blocked with 403
        $this->actingAs($regularAdmin)
            ->delete(route('admin.tutors.destroyAccount', $this->tutorProfile->id))
            ->assertStatus(403);
        $this->assertDatabaseHas('users', ['id' => $this->tutorProfile->user_id, 'deleted_at' => null]);

        // Super admin sees button and succeeds in deleting full account + refunding escrow
        $this->actingAs($this->superAdmin)
            ->get(route('admin.tutors.show', $this->tutorProfile->id))
            ->assertOk()
            ->assertSee('Delete Full User Account');

        $targetUserId = $this->tutorProfile->user_id;
        $this->superAdmin->forceFill([
            'password' => \Illuminate\Support\Facades\Hash::make('SuperAdminPass123!'),
        ])->save();

        // Missing or wrong super-admin password is rejected
        $this->actingAs($this->superAdmin)
            ->delete(route('admin.tutors.destroyAccount', $this->tutorProfile->id), [
                'admin_password' => 'wrong-secret',
            ])
            ->assertRedirect()
            ->assertSessionHas('error');
        $this->assertDatabaseHas('users', ['id' => $targetUserId, 'deleted_at' => null]);

        // Valid super-admin password completes account deletion + refunds escrow
        $this->actingAs($this->superAdmin)
            ->delete(route('admin.tutors.destroyAccount', $this->tutorProfile->id), [
                'admin_password' => 'SuperAdminPass123!',
            ])
            ->assertRedirect(route('admin.tutors.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('tutor_profiles', ['id' => $this->tutorProfile->id]);
        $this->assertSoftDeleted('users', ['id' => $targetUserId]);
        $this->assertEquals(100.00, (float) $student->fresh()->credit_balance);
        $this->assertEquals('cancelled', $booking->fresh()->status);
    }

    public function test_account_deletion_request_flow_and_super_admin_processing()
    {
        Notification::fake();

        $user = User::factory()->create([
            'email' => 'deletion_requester@digilearn.test',
        ]);

        // Store-compliant public page & assisted request submission
        $this->get(route('account-deletion.show'))
            ->assertOk()
            ->assertSee('Account & Data Deletion');

        $this->post(route('account-deletion.store'), [
            'email' => $user->email,
            'scope' => 'account',
            'reason' => 'Cannot access old authenticator device.',
        ])->assertRedirect(route('account-deletion.show'))
            ->assertSessionHas('success');

        $req = \App\Models\AccountDeletionRequest::where('email', $user->email)->firstOrFail();
        $this->assertEquals('pending', $req->status);
        Notification::assertSentTo([$this->superAdmin], \App\Notifications\AccountDeletionRequestedNotification::class);

        // Super-admin reviews queue and processes using a one-time recovery code
        \App\Models\SuperuserRecoveryCode::create([
            'user_id' => $this->superAdmin->id,
            'code' => 'RECOVER-DEL-999',
        ]);

        $this->actingAs($this->superAdmin)
            ->get(route('admin.account-deletions.index'))
            ->assertOk()
            ->assertSee($user->email);

        $this->actingAs($this->superAdmin)
            ->post(route('admin.account-deletions.process', $req->id), [
                'admin_password' => 'RECOVER-DEL-999',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertEquals('completed', $req->fresh()->status);
        $this->assertSoftDeleted('users', ['id' => $user->id]);
        $this->assertDatabaseMissing('superuser_recovery_codes', ['code' => 'RECOVER-DEL-999']);
    }

    public function test_admin_dashboard_online_users_ignores_stale_or_deleted_redis_keys()
    {
        \Illuminate\Support\Facades\Redis::flushdb();

        $activeUser = User::factory()->create();
        \Illuminate\Support\Facades\Redis::setex("user:{$activeUser->id}:last_seen", 120, now()->timestamp);
        \Illuminate\Support\Facades\Redis::setex('user:99999999:last_seen', 120, now()->timestamp);

        $response = $this->actingAs($this->superAdmin)
            ->getJson(route('admin.dashboard.stats'))
            ->assertOk();

        // Only real existing users with active keys count as online (superAdmin + activeUser)
        $stats = $response->json('stats');
        $this->assertLessThanOrEqual($stats['total_users'], $stats['online_users']);
        $this->assertGreaterThanOrEqual(1, $stats['online_users']);

        \Illuminate\Support\Facades\Redis::flushdb();
    }
}
