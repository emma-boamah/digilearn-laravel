<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\Document;
use App\Models\Level;
use App\Models\LevelGroup;
use App\Models\PlatformSetting;
use App\Models\PricingPlan;
use App\Models\Quiz;
use App\Models\SavedLesson;
use App\Models\Subject;
use App\Models\User;
use App\Models\UserNote;
use App\Models\UserSubscription;
use App\Models\Video;
use App\Services\UrlObfuscator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class LessonDetailsSwapTest extends TestCase
{
    use RefreshDatabase;

    protected LevelGroup $jhsGroup;
    protected LevelGroup $shsGroup;
    protected User $user;
    protected Subject $subject;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();

        $this->jhsGroup = LevelGroup::create([
            'title' => 'Grade 7-9',
            'slug' => 'jhs',
            'description' => 'Junior High School',
            'is_active' => true,
            'display_order' => 1,
        ]);

        Level::create([
            'title' => 'JHS 1',
            'slug' => 'jhs-1',
            'level_group_id' => $this->jhsGroup->id,
            'order' => 1,
        ]);

        $this->shsGroup = LevelGroup::create([
            'title' => 'SHS',
            'slug' => 'shs',
            'description' => 'Senior High School',
            'is_active' => true,
            'display_order' => 2,
        ]);

        Level::create([
            'title' => 'SHS 1',
            'slug' => 'shs-1',
            'level_group_id' => $this->shsGroup->id,
            'order' => 1,
        ]);

        $this->subject = Subject::factory()->create(['name' => 'Mathematics']);
        $this->user = User::factory()->create();
    }

    public function test_lesson_details_endpoint_returns_comments_documents_quiz_notes_and_related_html(): void
    {
        PlatformSetting::setValue('subscriptions_enabled', false, 'boolean');

        $uploader = User::factory()->create(['name' => 'Jane Instructor']);
        $quiz = Quiz::create([
            'title' => 'Algebra Check',
            'grade_level' => 'JHS 1',
            'uploaded_by' => $uploader->id,
            'status' => 'published',
            'time_limit_minutes' => 10,
            'shuffle_questions' => false,
            'quiz_data' => json_encode(['questions' => []]),
        ]);

        $primaryVideo = Video::create([
            'title' => 'Intro Lesson',
            'grade_level' => 'JHS 1',
            'subject_id' => $this->subject->id,
            'uploaded_by' => $uploader->id,
            'status' => 'approved',
            'video_source' => 'youtube',
            'external_video_id' => '8cR_1Qi-tP4',
            'external_video_url' => 'https://www.youtube.com/embed/8cR_1Qi-tP4',
            'duration_seconds' => 600,
        ]);

        $relatedVideo = Video::create([
            'title' => 'Selected Related Video',
            'description' => '<p>Detailed explanation of variables.</p>',
            'grade_level' => 'JHS 1',
            'subject_id' => $this->subject->id,
            'uploaded_by' => $uploader->id,
            'quiz_id' => $quiz->id,
            'status' => 'approved',
            'video_source' => 'youtube',
            'external_video_id' => 'hUYP14z7zOQ',
            'external_video_url' => 'https://www.youtube.com/embed/hUYP14z7zOQ',
            'duration_seconds' => 1386,
        ]);

        Document::create([
            'title' => 'Algebra Notes PDF',
            'file_path' => 'documents/algebra.pdf',
            'file_type' => 'pdf',
            'grade_level' => 'JHS 1',
            'uploaded_by' => $uploader->id,
            'video_id' => $relatedVideo->id,
        ]);

        $approvedParent = Comment::create([
            'content' => 'Great explanation!',
            'user_id' => $this->user->id,
            'video_id' => $relatedVideo->id,
            'is_approved' => true,
        ]);

        Comment::create([
            'content' => 'Agreed, very clear!',
            'user_id' => $uploader->id,
            'video_id' => $relatedVideo->id,
            'parent_id' => $approvedParent->id,
            'is_approved' => true,
        ]);

        Comment::create([
            'content' => 'Hidden pending comment',
            'user_id' => $this->user->id,
            'video_id' => $relatedVideo->id,
            'is_approved' => false,
        ]);

        UserNote::create([
            'user_id' => $this->user->id,
            'video_id' => $relatedVideo->id,
            'title' => 'My Related Note',
            'content' => '<p>Remember x + y</p>',
        ]);

        SavedLesson::create([
            'user_id' => $this->user->id,
            'lesson_id' => $relatedVideo->id,
            'lesson_title' => $relatedVideo->title,
            'lesson_subject' => 'Mathematics',
            'lesson_instructor' => $uploader->name,
            'lesson_year' => date('Y'),
            'lesson_duration' => '23 min',
            'lesson_thumbnail' => '',
            'lesson_video_url' => $relatedVideo->getVideoUrl() ?? '',
            'selected_level' => 'jhs',
            'saved_at' => now(),
        ]);

        $encodedId = UrlObfuscator::encode($relatedVideo->id);

        $response = $this->actingAs($this->user)
            ->withSession(['selected_level_group' => 'jhs'])
            ->getJson(route('dashboard.lesson.details', ['lessonId' => $encodedId]));

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'is_saved' => true,
                'comments_total' => 2,
                'documents' => [
                    'has_pdf' => true,
                    'has_ppt' => false,
                ],
                'lesson' => [
                    'id' => $relatedVideo->id,
                    'title' => 'Selected Related Video',
                    'video_source' => 'youtube',
                    'external_video_id' => 'hUYP14z7zOQ',
                    'has_quiz' => true,
                    'quiz_id' => $quiz->id,
                ],
                'note' => [
                    'title' => 'My Related Note',
                    'content' => '<p>Remember x + y</p>',
                ],
            ]);

        $payload = $response->json();
        $this->assertEquals($relatedVideo->id, UrlObfuscator::decode($payload['lesson']['encoded_id']));
        $this->assertCount(1, $payload['comments']);
        $this->assertEquals('Great explanation!', $payload['comments'][0]['content']);
        $this->assertNotEmpty($payload['comments'][0]['user']['avatar_url']);
        $this->assertCount(1, $payload['comments'][0]['replies']);
        $this->assertStringContainsString('Intro Lesson', $payload['related_lessons_html']);
    }

    public function test_comments_endpoint_accepts_both_obfuscated_and_numeric_ids(): void
    {
        PlatformSetting::setValue('subscriptions_enabled', false, 'boolean');

        $video = Video::create([
            'title' => 'Comment Target Video',
            'grade_level' => 'JHS 1',
            'subject_id' => $this->subject->id,
            'uploaded_by' => $this->user->id,
            'status' => 'approved',
            'video_source' => 'youtube',
            'external_video_id' => '8cR_1Qi-tP4',
            'duration_seconds' => 300,
        ]);

        Comment::create([
            'content' => 'First comment',
            'user_id' => $this->user->id,
            'video_id' => $video->id,
            'is_approved' => true,
        ]);

        $encodedId = UrlObfuscator::encode($video->id);

        $this->actingAs($this->user)
            ->getJson(route('dashboard.lesson.comments', ['lessonId' => $encodedId]))
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('total_count', 1)
            ->assertJsonPath('comments.0.content', 'First comment');

        $this->actingAs($this->user)
            ->getJson('/dashboard/lesson/' . $video->id . '/comments')
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('total_count', 1);
    }

    public function test_guest_can_load_lesson_details_in_free_mode_and_restricted_lesson_returns_403(): void
    {
        PlatformSetting::setValue('subscriptions_enabled', false, 'boolean');

        $shsVideo = Video::create([
            'title' => 'SHS Progression Video',
            'grade_level' => 'SHS 1',
            'subject_id' => $this->subject->id,
            'uploaded_by' => $this->user->id,
            'status' => 'approved',
            'video_source' => 'youtube',
            'external_video_id' => 'hUYP14z7zOQ',
            'duration_seconds' => 420,
        ]);

        $encodedId = UrlObfuscator::encode($shsVideo->id);

        // Guest access when subscriptions disabled
        $this->withSession(['selected_level_group' => 'jhs'])
            ->getJson(route('dashboard.lesson.details', ['lessonId' => $encodedId]))
            ->assertStatus(200)
            ->assertJson([
                'success' => true,
                'is_saved' => false,
                'note' => null,
                'lesson' => [
                    'id' => $shsVideo->id,
                    'title' => 'SHS Progression Video',
                ],
            ]);

        // Now enable subscriptions: Essential plan covers Primary/JHS but not SHS
        PlatformSetting::setValue('subscriptions_enabled', true, 'boolean');
        $essentialPlan = PricingPlan::factory()->create(['slug' => 'essential', 'name' => 'Essential']);
        UserSubscription::factory()->create([
            'user_id' => $this->user->id,
            'pricing_plan_id' => $essentialPlan->id,
            'status' => 'active',
        ]);

        $this->actingAs($this->user)
            ->withSession(['selected_level_group' => 'jhs'])
            ->getJson(route('dashboard.lesson.details', ['lessonId' => $encodedId]))
            ->assertStatus(403)
            ->assertJson([
                'success' => false,
                'restricted' => true,
            ]);
    }
}
