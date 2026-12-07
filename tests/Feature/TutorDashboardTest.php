<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\TutorProfile;
use App\Models\PlatformSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TutorDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected User $tutorUser;

    protected function setUp(): void
    {
        parent::setUp();

        // Seed platform setting default
        PlatformSetting::setValue('tutor_commission_rate', 0.15);

        // Create user with superuser privilege to bypass EnsureSubscribed middleware in test
        $this->tutorUser = User::factory()->create([
            'email' => 'tutor@digilearn.test',
            'credit_balance' => 100,
            'is_superuser' => true,
        ]);

        // Create approved tutor profile
        TutorProfile::create([
            'user_id' => $this->tutorUser->id,
            'bio' => 'Experienced math tutor.',
            'headline' => 'Math Expert',
            'hourly_rate' => 50,
            'is_approved' => true,
            'use_external_scheduling' => false,
            'timezone' => 'Africa/Accra',
        ]);
    }

    public function test_tutor_can_access_dashboard()
    {
        $response = $this->actingAs($this->tutorUser)
            ->get(route('tutors.dashboard'));

        $response->assertStatus(200);
        $response->assertSee('Tutor Overview');
    }

    public function test_tutor_can_access_earnings_page()
    {
        $response = $this->actingAs($this->tutorUser)
            ->get(route('tutors.earnings.index'));

        $response->assertStatus(200);
        $response->assertSee('Wallet');
    }

    public function test_tutor_can_access_content_studio()
    {
        $response = $this->actingAs($this->tutorUser)
            ->get(route('tutors.content.index'));

        $response->assertStatus(200);
        $response->assertSee('Content Studio');
    }

    public function test_tutor_can_access_schedule_availability()
    {
        $response = $this->actingAs($this->tutorUser)
            ->get(route('tutors.schedule.availability'));

        $response->assertStatus(200);
        $response->assertSee('Availability');
    }

    public function test_tutor_can_access_analytics()
    {
        $response = $this->actingAs($this->tutorUser)
            ->get(route('tutors.analytics.index'));

        $response->assertStatus(200);
        $response->assertSee('Performance Analytics');
    }

    public function test_tutor_can_access_profile_settings()
    {
        $this->tutorUser->update(['google_avatar' => 'https://example.com/google-avatar.jpg']);

        $response = $this->actingAs($this->tutorUser)
            ->get(route('tutors.profile.settings'));

        $response->assertStatus(200);
        $response->assertSee('Public Profile');
        $response->assertSee('Subjects &amp; Rates', false);
        $response->assertSee('Payout Details');
        $response->assertSee('profileAvatarPreview');
        $response->assertSee('headshot_file');
        $response->assertSee('https://example.com/google-avatar.jpg');
    }

    public function test_tutor_can_save_each_profile_tab_independently()
    {
        $subject = \App\Models\Subject::create([
            'name' => 'Core Mathematics',
            'slug' => 'core-mathematics',
        ]);

        // 1. Save Public Profile without payout fields
        $this->actingAs($this->tutorUser)
            ->put(route('tutors.profile.settings.update'), [
                'section' => 'profile',
                'legal_name' => 'Dr. Kwame Mensah',
                'tagline' => 'Senior STEM Tutor',
                'bio' => '10 years teaching physics and math.',
                'qualifications' => 'Ph.D. Physics',
                'scheduling_preference' => 'in_app',
                'communication_handle' => 'kwame.mensah',
            ])
            ->assertRedirect(route('tutors.profile.settings', ['tab' => 'profile']));

        $this->assertEquals('Dr. Kwame Mensah', $this->tutorUser->tutorProfile->fresh()->legal_name);

        // 2. Save Subjects & Rates independently without profile or payout fields
        $this->actingAs($this->tutorUser)
            ->put(route('tutors.profile.settings.update'), [
                'section' => 'subjects',
                'subjects' => [$subject->id],
                'rates' => [$subject->id => 85.00],
                'levels' => [$subject->id => 'SHS 1–3'],
            ])
            ->assertRedirect(route('tutors.profile.settings', ['tab' => 'subjects']));

        $this->assertDatabaseHas('tutor_subjects', [
            'user_id' => $this->tutorUser->id,
            'subject_id' => $subject->id,
            'hourly_rate' => 85.00,
            'education_level' => 'SHS 1–3',
        ]);

        // 3. Save Payout independently without profile or subjects
        $this->actingAs($this->tutorUser)
            ->put(route('tutors.profile.settings.update'), [
                'section' => 'payout',
                'payout_method' => 'momo',
                'payout_momo_network' => 'MTN',
                'payout_momo_number' => '0244123456',
            ])
            ->assertRedirect(route('tutors.profile.settings', ['tab' => 'payout']));

        $this->assertEquals('0244123456', $this->tutorUser->tutorProfile->fresh()->payout_momo_number);
    }
}
