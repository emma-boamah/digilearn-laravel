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

        // 1. Save Public Profile without payout fields, communication_handle, or scheduling_preference
        $this->actingAs($this->tutorUser)
            ->put(route('tutors.profile.settings.update'), [
                'section' => 'profile',
                'legal_name' => 'Dr. Kwame Mensah',
                'tagline' => 'Senior STEM Tutor',
                'bio' => '10 years teaching physics and math.',
                'qualifications' => 'Ph.D. Physics',
                'intro_video_url' => 'https://youtu.be/dQw4w9WgXcQ',
                'admin_support_phone' => '+233 24 123 4567',
            ])
            ->assertRedirect(route('tutors.profile.settings', ['tab' => 'profile']));

        $freshProfile = $this->tutorUser->tutorProfile->fresh();
        $this->assertEquals('Dr. Kwame Mensah', $freshProfile->legal_name);
        $this->assertEquals('+233 24 123 4567', $freshProfile->admin_support_phone);
        $this->assertEquals('in_app', $freshProfile->scheduling_preference);
        $this->assertNull($freshProfile->scheduling_link);

        // Optional admin support phone is NEVER leaked on public marketplace or tutor show pages
        $this->actingAs($this->tutorUser)
            ->get(route('tutors.index'))
            ->assertOk()
            ->assertDontSee('+233 24 123 4567');
        $this->actingAs($this->tutorUser)
            ->get(route('tutors.show', $this->tutorUser->obfuscated_tutor_id))
            ->assertOk()
            ->assertDontSee('+233 24 123 4567');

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

        $showResponse = $this->actingAs($this->tutorUser)->get(route('tutors.show', $this->tutorUser->obfuscated_tutor_id));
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
                'intro_video_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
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

        $showResponse = $this->actingAs($this->tutorUser)->get(route('tutors.show', $this->tutorUser->obfuscated_tutor_id));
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

        // Marketplace card shows primary subject (Physics), +1 more, and Physics rate + obfuscated subject filter links
        $indexResponse = $this->actingAs($this->tutorUser)->get(route('tutors.index'));
        $indexResponse->assertStatus(200);
        $indexResponse->assertSee('Physics');
        $indexResponse->assertSee('+1 more');
        $indexResponse->assertSee('80.00');
        $indexResponse->assertDontSee('subject_id=' . $math->id, false);
        $this->assertMatchesRegularExpression(
            '#/tutors\?subject=[A-Za-z0-9_-]+-core-mathematics#',
            $indexResponse->getContent()
        );

        // Filtering by encrypted + slugged Core Mathematics highlights Core Mathematics + rate
        $filteredResponse = $this->actingAs($this->tutorUser)->get(route('tutors.index', ['subject' => $math->obfuscated_id]));
        $filteredResponse->assertStatus(200);
        $filteredResponse->assertSee('Core Mathematics');
        $filteredResponse->assertSee('45.00');

        // Plain numeric subject IDs are rejected (anti-enumeration)
        $this->actingAs($this->tutorUser)
            ->get(route('tutors.index', ['subject_id' => $math->id]))
            ->assertStatus(404);
        $this->actingAs($this->tutorUser)
            ->get(route('tutors.index', ['subject' => $math->id]))
            ->assertStatus(404);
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

    public function test_tutor_applicant_and_existing_tutor_can_submit_custom_subjects_with_moderation()
    {
        Storage::fake('public');
        Storage::fake('local');

        $existingMath = \App\Models\Subject::create([
            'name' => 'Core Mathematics',
            'status' => \App\Models\Subject::STATUS_APPROVED,
        ]);

        // 1. New applicant applies ONLY with a custom subject not in the catalog
        $applicant = User::factory()->create([
            'is_superuser' => true,
            'google_avatar' => 'https://example.com/applicant.jpg',
        ]);

        $baseApplicationPayload = [
            'legal_name' => 'Ama Serwaa',
            'tagline' => 'Robotics Instructor',
            'bio' => 'Teaching robotics and embedded systems.',
            'id_type' => 'passport',
            'id_document_file' => UploadedFile::fake()->image('passport.png', 200, 200),
            'qualifications' => 'BSc Computer Engineering',
            'admin_support_phone' => '+233 20 555 0199',
            'payout_method' => 'momo',
            'payout_momo_network' => 'MTN',
            'payout_momo_number' => '0244000111',
            'custom_subjects' => [
                ['name' => '  Robotics   Engineering ', 'rate' => 95.00],
            ],
        ];

        // Missing or non-YouTube intro_video_url is rejected
        $this->actingAs($applicant)
            ->post(route('tutors.storeApplication'), $baseApplicationPayload)
            ->assertSessionHasErrors('intro_video_url');

        $this->actingAs($applicant)
            ->post(route('tutors.storeApplication'), array_merge($baseApplicationPayload, [
                'intro_video_url' => 'https://example.com/not-youtube',
            ]))
            ->assertSessionHasErrors('intro_video_url');

        $this->actingAs($applicant)
            ->post(route('tutors.storeApplication'), array_merge($baseApplicationPayload, [
                'intro_video_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
            ]))
            ->assertRedirect(route('tutors.dashboard'));

        $this->assertDatabaseHas('tutor_profiles', [
            'user_id' => $applicant->id,
            'admin_support_phone' => '+233 20 555 0199',
            'scheduling_preference' => 'in_app',
            'scheduling_link' => null,
        ]);

        $this->assertDatabaseHas('subjects', [
            'name' => 'Robotics Engineering',
            'status' => \App\Models\Subject::STATUS_PENDING,
            'created_by_user_id' => $applicant->id,
        ]);

        // Pending subject should NOT appear in approved catalog for other applicants
        $this->assertCount(1, \App\Models\Subject::approved()->get());

        // 2. Existing tutor adds a custom subject in profile settings and sets it as Primary + case-insensitive duplicate matching
        $this->actingAs($this->tutorUser)
            ->put(route('tutors.profile.settings.update'), [
                'section' => 'subjects',
                'subjects' => [],
                'primary_subject_id' => 'custom:0',
                'custom_subjects' => [
                    ['name' => 'Biomedical Ethics', 'rate' => 110.00, 'level' => 'Tertiary'],
                    ['name' => '  core mathematics ', 'rate' => 55.00, 'level' => 'SHS 1–3'],
                ],
            ])
            ->assertRedirect(route('tutors.profile.settings', ['tab' => 'subjects']));

        // Core Mathematics should have been reused case-insensitively without creating a duplicate row
        $this->assertEquals(1, \App\Models\Subject::whereRaw('LOWER(name) = ?', ['core mathematics'])->count());

        $bioEthics = \App\Models\Subject::where('name', 'Biomedical Ethics')->firstOrFail();
        $this->assertEquals(\App\Models\Subject::STATUS_PENDING, $bioEthics->status);
        $this->assertDatabaseHas('tutor_subjects', [
            'user_id' => $this->tutorUser->id,
            'subject_id' => $bioEthics->id,
            'hourly_rate' => 110.00,
            'is_primary' => true,
        ]);

        // Pending subject stays hidden on public marketplace/show until approved, while approved Core Mathematics stays visible
        $publicShow = $this->actingAs($applicant)->get(route('tutors.show', $this->tutorUser->obfuscated_tutor_id));
        $publicShow->assertOk();
        $publicShow->assertSee('Core Mathematics');
        $publicShow->assertDontSee('Biomedical Ethics');
    }

    public function test_tutor_profile_url_is_obfuscated_and_blocks_numeric_enumeration()
    {
        $obfuscatedParam = $this->tutorUser->obfuscated_tutor_id;
        $expectedSlug = \App\Services\UrlObfuscator::generateSlug($this->tutorUser->name);

        $this->assertStringEndsWith('-' . $expectedSlug, $obfuscatedParam);
        $this->assertNotEquals((string) $this->tutorUser->id, $obfuscatedParam);

        // Marketplace & dashboard render obfuscated SEO URLs (random IV per render, ending in name slug, never plain numeric ID)
        $indexResponse = $this->actingAs($this->tutorUser)->get(route('tutors.index'));
        $indexResponse->assertOk();
        $indexResponse->assertDontSee('/tutors/' . $this->tutorUser->id . '"', false);
        $this->assertMatchesRegularExpression(
            '#/tutors/[A-Za-z0-9_-]+-' . preg_quote($expectedSlug, '#') . '"#',
            $indexResponse->getContent()
        );

        $dashboardResponse = $this->actingAs($this->tutorUser)->get(route('tutors.dashboard'));
        $dashboardResponse->assertOk();
        $dashboardResponse->assertDontSee('/tutors/' . $this->tutorUser->id . '"', false);
        $this->assertMatchesRegularExpression(
            '#/tutors/[A-Za-z0-9_-]+-' . preg_quote($expectedSlug, '#') . '"#',
            $dashboardResponse->getContent()
        );

        // Valid obfuscated SEO URL resolves to 200 OK
        $this->actingAs($this->tutorUser)
            ->get(route('tutors.show', $obfuscatedParam))
            ->assertOk()
            ->assertSee($this->tutorUser->name);

        // Plain numeric ID enumeration & tampered IDs return 404
        $this->actingAs($this->tutorUser)
            ->get(route('tutors.show', $this->tutorUser->id))
            ->assertStatus(404);

        $this->actingAs($this->tutorUser)
            ->get('/tutors/invalid-token-value')
            ->assertStatus(404);

        // Slots API also resolves obfuscated tutor identifiers
        $nextMonday = now()->next(\Carbon\Carbon::MONDAY)->toDateString();
        $this->actingAs($this->tutorUser)
            ->getJson(route('tutors.schedule.api.slots', [
                'tutorId' => $obfuscatedParam,
                'date' => $nextMonday,
                'duration_hours' => 1,
            ]))
            ->assertOk();
    }

    public function test_tutor_can_delete_tutor_profile_only_and_is_blocked_with_active_bookings_or_wrong_password()
    {
        Storage::fake('public');
        Storage::fake('local');

        $subject = \App\Models\Subject::create([
            'name' => 'Physics',
            'status' => \App\Models\Subject::STATUS_APPROVED,
        ]);

        Storage::disk('public')->put('avatars/tutor-main.png', 'avatar-bytes');
        Storage::disk('public')->put('tutor-headshots/headshot.png', 'headshot-bytes');
        Storage::disk('local')->put('tutor-docs/id-card.pdf', 'pdf-bytes');

        $tutor = User::factory()->create([
            'password' => \Illuminate\Support\Facades\Hash::make('secret123'),
            'avatar' => 'avatars/tutor-main.png',
            'is_superuser' => true,
        ]);

        $tutorRole = \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'tutor', 'guard_name' => 'web']);
        $tutor->assignRole($tutorRole);

        $profile = TutorProfile::create([
            'user_id' => $tutor->id,
            'bio' => 'Physics tutor',
            'qualifications' => 'MSc Physics',
            'id_type' => 'ghana_card',
            'id_document_path' => 'tutor-docs/id-card.pdf',
            'headshot_path' => 'tutor-headshots/headshot.png',
            'payout_method' => 'momo',
            'is_approved' => true,
            'is_verified' => true,
        ]);

        \App\Models\TutorSubject::create([
            'user_id' => $tutor->id,
            'subject_id' => $subject->id,
            'hourly_rate' => 60,
            'is_primary' => true,
        ]);

        \App\Models\TutorAvailability::create([
            'tutor_id' => $tutor->id,
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '12:00',
        ]);

        $student = User::factory()->create();
        $booking = \App\Models\Booking::create([
            'student_id' => $student->id,
            'tutor_id' => $tutor->id,
            'subject_id' => $subject->id,
            'credits_paid' => 60,
            'status' => 'confirmed',
        ]);

        // Wrong password is rejected
        $this->actingAs($tutor)
            ->delete(route('tutors.profile.destroyProfile'), ['password' => 'wrong-pass'])
            ->assertRedirect()
            ->assertSessionHas('error');
        $this->assertDatabaseHas('tutor_profiles', ['id' => $profile->id]);

        // Correct password still blocked while active booking exists
        $this->actingAs($tutor)
            ->delete(route('tutors.profile.destroyProfile'), ['password' => 'secret123'])
            ->assertRedirect()
            ->assertSessionHas('error');
        $this->assertDatabaseHas('tutor_profiles', ['id' => $profile->id]);

        // Once booking completes, tutor profile deletion succeeds while preserving user account & platform avatar
        $booking->update(['status' => 'completed']);

        $this->actingAs($tutor)
            ->delete(route('tutors.profile.destroyProfile'), ['password' => 'secret123'])
            ->assertRedirect(route('dashboard.main'))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('tutor_profiles', ['id' => $profile->id]);
        $this->assertDatabaseMissing('tutor_subjects', ['user_id' => $tutor->id]);
        $this->assertDatabaseMissing('tutor_availabilities', ['tutor_id' => $tutor->id]);
        $this->assertDatabaseHas('users', ['id' => $tutor->id, 'deleted_at' => null, 'avatar' => 'avatars/tutor-main.png']);
        $this->assertFalse($tutor->fresh()->hasRole('tutor'));
        Storage::disk('local')->assertMissing('tutor-docs/id-card.pdf');
        Storage::disk('public')->assertMissing('tutor-headshots/headshot.png');
        Storage::disk('public')->assertExists('avatars/tutor-main.png');
    }

    public function test_tutor_can_delete_entire_account_and_google_oauth_tutor_confirms_with_delete_text()
    {
        Storage::fake('public');
        Storage::fake('local');

        Storage::disk('public')->put('avatars/full-delete.png', 'avatar-bytes');
        Storage::disk('local')->put('tutor-docs/full-delete-id.pdf', 'pdf-bytes');

        $tutor = User::factory()->create([
            'password' => \Illuminate\Support\Facades\Hash::make('secret123'),
            'avatar' => 'avatars/full-delete.png',
            'is_superuser' => true,
        ]);

        $profile = TutorProfile::create([
            'user_id' => $tutor->id,
            'bio' => 'Math tutor',
            'qualifications' => 'BSc Math',
            'id_type' => 'passport',
            'id_document_path' => 'tutor-docs/full-delete-id.pdf',
            'payout_method' => 'momo',
            'is_approved' => true,
            'is_verified' => true,
        ]);

        $this->actingAs($tutor)
            ->delete(route('tutors.profile.destroyAccount'), ['password' => 'secret123'])
            ->assertRedirect(route('home'))
            ->assertSessionHas('success');

        $this->assertGuest();
        $this->assertSoftDeleted('users', ['id' => $tutor->id]);
        $this->assertDatabaseMissing('tutor_profiles', ['id' => $profile->id]);
        Storage::disk('public')->assertMissing('avatars/full-delete.png');
        Storage::disk('local')->assertMissing('tutor-docs/full-delete-id.pdf');

        // Google OAuth tutor confirms with DELETE text
        $oauthTutor = User::factory()->create([
            'google_id' => 'google-oauth-999',
            'is_superuser' => true,
        ]);
        $oauthProfile = TutorProfile::create([
            'user_id' => $oauthTutor->id,
            'bio' => 'OAuth tutor',
            'qualifications' => 'BA History',
            'payout_method' => 'momo',
            'is_approved' => true,
            'is_verified' => true,
        ]);

        $this->actingAs($oauthTutor)
            ->delete(route('tutors.profile.destroyProfile'), ['confirm_text' => 'NOPE'])
            ->assertSessionHas('error');
        $this->assertDatabaseHas('tutor_profiles', ['id' => $oauthProfile->id]);

        $this->actingAs($oauthTutor)
            ->delete(route('tutors.profile.destroyAccount'), ['confirm_text' => 'DELETE'])
            ->assertRedirect(route('home'));
        $this->assertSoftDeleted('users', ['id' => $oauthTutor->id]);
    }

    public function test_hub_and_personalized_learning_are_accessible_without_subscription_while_digilearn_remains_guarded()
    {
        PlatformSetting::setValue('subscriptions_enabled', true, 'boolean');

        $obfuscatedId = $this->tutorUser->obfuscated_tutor_id;
        $nextMonday = now()->next(\Carbon\Carbon::MONDAY)->toDateString();

        // 1. Homepage Learning Hub button points to subscription-free dashboard.main
        $this->get(route('home', ['show_home' => 'true']))
            ->assertOk()
            ->assertSee('href="' . route('dashboard.main') . '"', false);

        // 2. Guest can view Learning Hub and browse Personalized Learning marketplace & tutor profiles
        $this->get(route('dashboard.main'))
            ->assertOk()
            ->assertSee('Personalized learning')
            ->assertSee(route('tutors.index'));

        $this->get(route('tutors.index'))
            ->assertOk()
            ->assertSee($this->tutorUser->name)
            ->assertSee('Sign In');

        $this->get(route('tutors.show', $obfuscatedId))
            ->assertOk()
            ->assertSee($this->tutorUser->name)
            ->assertSee('Sign In to Book Session')
            ->assertSee('redirect_to=');

        $this->getJson(route('tutors.schedule.api.slots', [
            'tutorId' => $obfuscatedId,
            'date' => $nextMonday,
            'duration_hours' => 1,
        ]))->assertOk();

        // Guest still requires authentication for tutor portal & checkout actions
        $this->get(route('tutors.apply'))->assertRedirect(route('login'));
        $this->get(route('tutors.dashboard'))->assertRedirect(route('login'));
        $this->post(route('bookings.checkout'), [])->assertRedirect(route('login'));

        // Guest logging in with redirect_to returns to the intended tutor profile page
        $returningUser = User::factory()->create([
            'email' => 'returning_student@gmail.com',
            'is_superuser' => false,
            'password' => \Illuminate\Support\Facades\Hash::make('Secret123!'),
            'email_verified_at' => now(),
        ]);

        $tutorShowUrl = route('tutors.show', $obfuscatedId);
        $this->get(route('login', ['redirect_to' => $tutorShowUrl]))->assertOk();
        $this->post(route('login.submit'), [
            'email' => $returningUser->email,
            'password' => 'Secret123!',
        ])->assertRedirect($tutorShowUrl);

        // 3. Unsubscribed authenticated user can access Learning Hub, Personalized Learning, tutor application, and classroom hub
        $freeUser = User::factory()->create([
            'is_superuser' => false,
        ]);

        // Unsubscribed user hitting root '/' is sent to Learning Hub instead of subscription-gated level-selection
        $this->actingAs($freeUser)->get(route('home'))
            ->assertRedirect(route('dashboard.main'));

        $this->actingAs($freeUser)->get(route('dashboard.main'))
            ->assertOk()
            ->assertSee('Personalized learning');

        $this->actingAs($freeUser)->get(route('tutors.index'))->assertOk();
        $this->actingAs($freeUser)->get(route('tutors.show', $obfuscatedId))
            ->assertOk()
            ->assertSee('Confirm & Book Session', false);
        $this->actingAs($freeUser)->get(route('tutors.apply'))->assertOk();
        $this->actingAs($freeUser)->get(route('dashboard.join-class'))->assertOk();

        // DigiLearn curriculum routes remain guarded by subscription when subscriptions_enabled = true
        $this->actingAs($freeUser)->get(route('dashboard.digilearn'))
            ->assertRedirect(route('pricing'));
    }

    public function test_standard_profile_deletion_shares_blocker_checks_and_cleanup_with_tutor_deletion()
    {
        Storage::fake('public');
        Storage::fake('local');

        Storage::disk('public')->put('avatars/student-profile.png', 'avatar-bytes');
        Storage::disk('local')->put('tutor-docs/student-tutor-id.pdf', 'pdf-bytes');

        $subject = \App\Models\Subject::create([
            'name' => 'Economics',
            'status' => \App\Models\Subject::STATUS_APPROVED,
        ]);

        $studentTutor = User::factory()->create([
            'password' => \Illuminate\Support\Facades\Hash::make('Secret123!'),
            'avatar' => 'avatars/student-profile.png',
            'is_superuser' => true,
        ]);

        $profile = TutorProfile::create([
            'user_id' => $studentTutor->id,
            'bio' => 'Economics tutor',
            'qualifications' => 'BSc Economics',
            'id_type' => 'ghana_card',
            'id_document_path' => 'tutor-docs/student-tutor-id.pdf',
            'payout_method' => 'momo',
            'is_approved' => true,
            'is_verified' => true,
        ]);

        $booking = \App\Models\Booking::create([
            'student_id' => $studentTutor->id,
            'tutor_id' => $this->tutorUser->id,
            'subject_id' => $subject->id,
            'credits_paid' => 45,
            'status' => 'confirmed',
        ]);

        // Active student booking blocks self-deletion from /profile too
        $this->actingAs($studentTutor)
            ->delete(route('profile.destroy'), [
                'confirm_text' => 'DELETE',
                'password' => 'Secret123!',
            ])
            ->assertRedirect()
            ->assertSessionHas('error');
        $this->assertDatabaseHas('users', ['id' => $studentTutor->id, 'deleted_at' => null]);

        // Once booking completes, standardized DELETE + password cleans up TutorProfile, files, and User
        $booking->update(['status' => 'completed']);

        $this->actingAs($studentTutor)
            ->delete(route('profile.destroy'), [
                'confirm_text' => 'DELETE',
                'password' => 'Secret123!',
            ])
            ->assertRedirect(route('home'))
            ->assertSessionHas('success');

        $this->assertGuest();
        $this->assertSoftDeleted('users', ['id' => $studentTutor->id]);
        $this->assertDatabaseMissing('tutor_profiles', ['id' => $profile->id]);
        Storage::disk('public')->assertMissing('avatars/student-profile.png');
        Storage::disk('local')->assertMissing('tutor-docs/student-tutor-id.pdf');
    }
}
