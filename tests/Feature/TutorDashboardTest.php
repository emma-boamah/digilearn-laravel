<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\TutorProfile;
use App\Models\PlatformSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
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

    public function test_signup_avatar_is_unified_across_tutor_pages()
    {
        $this->tutorUser->update([
            'google_avatar' => 'https://example.com/signup-photo.jpg',
        ]);

        // Even if an older headshot exists on tutor_profiles, public/settings views follow unified user avatar
        $this->tutorUser->tutorProfile->update([
            'headshot_path' => 'tutors/headshots/legacy-different.webp',
        ]);

        $settingsResponse = $this->actingAs($this->tutorUser)->get(route('tutors.profile.settings'));
        $settingsResponse->assertStatus(200);
        $settingsResponse->assertSee('https://example.com/signup-photo.jpg');
        $settingsResponse->assertDontSee('legacy-different.webp');

        $showResponse = $this->actingAs($this->tutorUser)->get(route('tutors.show', $this->tutorUser->id));
        $showResponse->assertStatus(200);
        $showResponse->assertSee('https://example.com/signup-photo.jpg');
        $showResponse->assertDontSee('/document/headshot');

        $indexResponse = $this->actingAs($this->tutorUser)->get(route('tutors.index'));
        $indexResponse->assertStatus(200);
        $indexResponse->assertSee('https://example.com/signup-photo.jpg');
        $indexResponse->assertDontSee('legacy-different.webp');
    }

    public function test_photo_uploads_stay_synchronized_between_tutor_and_account_profiles()
    {
        Storage::fake('public');

        // 1. Uploading headshot via tutor profile settings updates both tutor_profiles.headshot_path and users.avatar
        $tutorUpload = UploadedFile::fake()->image('tutor-portrait.png', 300, 300);

        $this->actingAs($this->tutorUser)
            ->put(route('tutors.profile.settings.update'), [
                'section' => 'profile',
                'legal_name' => 'Test Tutor',
                'tagline' => 'Physics & Math',
                'bio' => 'Detailed bio.',
                'qualifications' => 'BSc Education',
                'scheduling_preference' => 'in_app',
                'communication_handle' => 'tutor.handle',
                'headshot_file' => $tutorUpload,
            ])
            ->assertRedirect(route('tutors.profile.settings', ['tab' => 'profile']));

        $this->tutorUser->refresh();
        $firstSyncedPath = $this->tutorUser->avatar;

        $this->assertNotEmpty($firstSyncedPath);
        $this->assertStringStartsWith('avatars/', $firstSyncedPath);
        $this->assertEquals($firstSyncedPath, $this->tutorUser->tutorProfile->fresh()->headshot_path);
        Storage::disk('public')->assertExists($firstSyncedPath);

        // 2. Updating avatar via account profile updates both users.avatar and tutor_profiles.headshot_path
        $accountUpload = UploadedFile::fake()->image('account-portrait.png', 300, 300);

        $this->actingAs($this->tutorUser)
            ->put(route('profile.update'), [
                'first_name' => 'Test',
                'last_name' => 'Tutor',
                'email' => $this->tutorUser->email,
                'country' => 'Ghana',
                'preferred_language' => 'en',
                'avatar' => $accountUpload,
            ])
            ->assertRedirect();

        $this->tutorUser->refresh();
        $secondSyncedPath = $this->tutorUser->avatar;

        $this->assertNotEmpty($secondSyncedPath);
        $this->assertNotEquals($firstSyncedPath, $secondSyncedPath);
        $this->assertEquals($secondSyncedPath, $this->tutorUser->tutorProfile->fresh()->headshot_path);
        Storage::disk('public')->assertExists($secondSyncedPath);
    }

    public function test_tutor_index_card_uses_youtube_intro_thumbnail_and_embed_when_configured()
    {
        $this->tutorUser->update([
            'google_avatar' => 'https://example.com/tutor-avatar.jpg',
        ]);

        // Test without intro video first: falls back to unified avatar cover with no Watch Intro overlay
        $noVideoIndex = $this->actingAs($this->tutorUser)->get(route('tutors.index'));
        $noVideoIndex->assertStatus(200);
        $noVideoIndex->assertSee('https://example.com/tutor-avatar.jpg');
        $noVideoIndex->assertDontSee('data-youtube-id=', false);

        // Set a YouTube Shorts / watch URL
        $this->tutorUser->tutorProfile->update([
            'intro_video_url' => 'https://www.youtube.com/shorts/dQw4w9WgXcQ?si=testparam',
        ]);

        $profile = $this->tutorUser->tutorProfile->fresh();
        $this->assertEquals('dQw4w9WgXcQ', $profile->intro_youtube_id);
        $this->assertEquals('https://img.youtube.com/vi/dQw4w9WgXcQ/hqdefault.jpg', $profile->intro_video_thumbnail_url);
        $this->assertEquals('https://www.youtube.com/embed/dQw4w9WgXcQ', $profile->intro_video_embed_url);

        $indexResponse = $this->actingAs($this->tutorUser)->get(route('tutors.index'));
        $indexResponse->assertStatus(200);
        $indexResponse->assertSee('https://img.youtube.com/vi/dQw4w9WgXcQ/hqdefault.jpg');
        $indexResponse->assertSee('data-youtube-id="dQw4w9WgXcQ"', false);
        $indexResponse->assertSee('data-fallback-cover="https://example.com/tutor-avatar.jpg"', false);

        $showResponse = $this->actingAs($this->tutorUser)->get(route('tutors.show', $this->tutorUser->id));
        $showResponse->assertStatus(200);
        $showResponse->assertSee('https://www.youtube.com/embed/dQw4w9WgXcQ');
    }

    public function test_tutor_can_choose_primary_subject_and_index_card_displays_it()
    {
        $math = \App\Models\Subject::create([
            'name' => 'Core Mathematics',
            'slug' => 'core-mathematics',
        ]);
        $physics = \App\Models\Subject::create([
            'name' => 'Physics',
            'slug' => 'physics',
        ]);

        // Save two subjects with Physics marked as primary
        $this->actingAs($this->tutorUser)
            ->put(route('tutors.profile.settings.update'), [
                'section' => 'subjects',
                'subjects' => [$math->id, $physics->id],
                'primary_subject_id' => $physics->id,
                'rates' => [
                    $math->id => 45.00,
                    $physics->id => 80.00,
                ],
                'levels' => [
                    $math->id => 'JHS',
                    $physics->id => 'SHS 1–3',
                ],
            ])
            ->assertRedirect(route('tutors.profile.settings', ['tab' => 'subjects']));

        $this->assertDatabaseHas('tutor_subjects', [
            'user_id' => $this->tutorUser->id,
            'subject_id' => $math->id,
            'is_primary' => false,
        ]);
        $this->assertDatabaseHas('tutor_subjects', [
            'user_id' => $this->tutorUser->id,
            'subject_id' => $physics->id,
            'is_primary' => true,
        ]);

        // Marketplace card shows primary subject (Physics), +1 more, and Physics rate
        $indexResponse = $this->actingAs($this->tutorUser)->get(route('tutors.index'));
        $indexResponse->assertStatus(200);
        $indexResponse->assertSee('Physics');
        $indexResponse->assertSee('+1 more');
        $indexResponse->assertSee('80.00');

        // Filtering by Core Mathematics highlights Core Mathematics + rate
        $filteredResponse = $this->actingAs($this->tutorUser)->get(route('tutors.index', ['subject_id' => $math->id]));
        $filteredResponse->assertStatus(200);
        $filteredResponse->assertSee('Core Mathematics');
        $filteredResponse->assertSee('45.00');
    }

    public function test_tutors_index_loads_twelve_per_batch_and_paginates_via_ajax()
    {
        for ($i = 1; $i <= 14; $i++) {
            $u = User::factory()->create([
                'name' => sprintf('Approved Tutor %02d', $i),
                'email' => "approved-tutor-{$i}@digilearn.test",
            ]);
            TutorProfile::create([
                'user_id' => $u->id,
                'bio' => 'Tutor bio',
                'is_approved' => true,
            ]);
        }

        // Total approved tutors = 15 (1 in setUp + 14 above); initial page shows 12 and includes next-page sentinel
        $firstPage = $this->actingAs($this->tutorUser)->get(route('tutors.index'));
        $firstPage->assertStatus(200);
        $firstPage->assertSee('tutorsScrollLoader');
        $firstPage->assertSee('page=2');
        $this->assertEquals(12, substr_count($firstPage->getContent(), 'class="tutor-card '));

        // Second batch fetched via AJAX returns remaining 3 cards
        $secondPage = $this->actingAs($this->tutorUser)
            ->getJson(route('tutors.index', ['page' => 2]), ['X-Requested-With' => 'XMLHttpRequest']);
        $secondPage->assertStatus(200)
            ->assertJson([
                'has_more' => false,
                'current_page' => 2,
                'total' => 15,
            ]);

        $html = $secondPage->json('html');
        $this->assertEquals(3, substr_count($html, 'class="tutor-card '));
    }
}
