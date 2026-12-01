<?php

namespace Tests\Feature;

use App\Models\Level;
use App\Models\LevelGroup;
use App\Models\PlatformSetting;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\User;
use App\Models\Video;
use App\Services\UrlObfuscator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GuestFreeAccessTest extends TestCase
{
    use RefreshDatabase;

    protected LevelGroup $group;
    protected Video $video;
    protected Quiz $quiz;

    protected function setUp(): void
    {
        parent::setUp();

        $uploader = User::factory()->create();

        $this->group = LevelGroup::create([
            'title' => 'Primary Lower',
            'slug' => 'primary-lower',
            'description' => 'Primary 1-3',
            'is_active' => true,
            'display_order' => 1,
        ]);

        Level::create([
            'title' => 'Primary 1',
            'slug' => 'primary-1',
            'level_group_id' => $this->group->id,
            'order' => 1,
        ]);

        $this->video = Video::create([
            'title' => 'Intro Counting',
            'grade_level' => 'Primary 1',
            'description' => 'Counting 1 to 10',
            'status' => 'approved',
            'video_source' => 'youtube',
            'external_video_id' => 'dQw4w9WgXcQ',
            'uploaded_by' => $uploader->id,
            'duration_seconds' => 120,
        ]);

        $this->quiz = Quiz::create([
            'title' => 'Counting Quiz',
            'grade_level' => 'Primary 1',
            'uploaded_by' => $uploader->id,
            'status' => 'published',
            'time_limit_minutes' => 5,
            'shuffle_questions' => false,
            'quiz_data' => json_encode([
                'questions' => [
                    [
                        'type' => 'mcq',
                        'question' => 'What is 1 + 1?',
                        'options' => ['1', '2', '3', '4'],
                        'correct_answer' => 1,
                    ],
                    [
                        'type' => 'mcq',
                        'question' => 'What is 2 + 2?',
                        'options' => ['3', '4', '5', '6'],
                        'correct_answer' => 1,
                    ],
                ],
            ]),
        ]);
    }

    public function test_guest_can_change_level_and_view_lessons_in_free_mode(): void
    {
        PlatformSetting::setValue('subscriptions_enabled', false, 'boolean');

        $this->get(route('dashboard.change-level'))
            ->assertStatus(200)
            ->assertSee('Guest Mode');

        $this->post(route('dashboard.select-level-group', $this->group->slug), [
            'grade' => 'primary-1',
        ])->assertRedirect(route('dashboard.digilearn', ['grade' => 'Primary 1']));

        $encodedVideoId = UrlObfuscator::encode($this->video->id);
        $this->get(route('dashboard.lesson.view', $encodedVideoId))
            ->assertStatus(200)
            ->assertSee('Intro Counting')
            ->assertDontSee("Route [register]");
    }

    public function test_guest_can_take_and_submit_quiz_without_recording_attempt_in_db(): void
    {
        PlatformSetting::setValue('subscriptions_enabled', false, 'boolean');

        $encodedQuizId = UrlObfuscator::encode($this->quiz->id);

        $this->withSession(['selected_level_group' => 'primary-lower'])
            ->get(route('quiz.index'))
            ->assertStatus(200)
            ->assertSee('Guest Practice Mode');

        $this->get(route('quiz.instructions', $encodedQuizId))
            ->assertStatus(200)
            ->assertSee('Guest Mode');

        $this->get(route('quiz.take', $encodedQuizId))
            ->assertStatus(200)
            ->assertSee('Guest Mode');

        $this->post(route('quiz.heartbeat', $encodedQuizId))
            ->assertStatus(200)
            ->assertJson(['status' => 'ok']);

        $response = $this->post(route('quiz.submit', $encodedQuizId), [
            'answers' => json_encode([0 => 1, 1 => 1]),
            'time_spent' => 20,
        ]);

        $response->assertRedirect();
        $location = $response->headers->get('Location');
        $this->assertStringContainsString('score=2', $location);
        $this->assertStringContainsString('percentage=100', $location);
        $this->assertEquals(0, QuizAttempt::count());

        $this->get($location)
            ->assertStatus(200)
            ->assertSee('Guest Mode Result')
            ->assertSee('100%');
    }

    public function test_guest_is_redirected_to_login_when_subscription_mode_is_enabled(): void
    {
        PlatformSetting::setValue('subscriptions_enabled', true, 'boolean');

        $this->get(route('dashboard.change-level'))
            ->assertRedirect(route('login'));

        $this->get(route('quiz.index'))
            ->assertRedirect(route('login'));
    }
}
