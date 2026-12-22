<?php

namespace Tests\Feature;

use App\Models\LessonCompletion;
use App\Models\Level;
use App\Models\LevelGroup;
use App\Models\PlatformSetting;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\Subject;
use App\Models\User;
use App\Models\UserProgress;
use App\Models\Video;
use App\Services\LearningHistoryService;
use App\Services\UrlObfuscator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ProgressAndHistoryTest extends TestCase
{
    use RefreshDatabase;

    protected LevelGroup $jhsGroup;
    protected User $student;
    protected Subject $subject;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        PlatformSetting::setValue('subscriptions_enabled', false, 'boolean');

        $this->jhsGroup = LevelGroup::create([
            'title' => 'JHS 1-3',
            'slug' => 'jhs',
            'description' => 'Junior High School',
            'is_active' => true,
            'display_order' => 1,
        ]);

        Level::create([
            'title' => 'JHS 1',
            'slug' => 'jhs-1',
            'level_group_id' => $this->jhsGroup->id,
            'rank' => 1,
            'order' => 1,
        ]);

        Level::create([
            'title' => 'JHS 2',
            'slug' => 'jhs-2',
            'level_group_id' => $this->jhsGroup->id,
            'rank' => 2,
            'order' => 2,
        ]);

        Level::create([
            'title' => 'JHS 3',
            'slug' => 'jhs-3',
            'level_group_id' => $this->jhsGroup->id,
            'rank' => 3,
            'order' => 3,
        ]);

        $this->subject = Subject::factory()->create(['name' => 'Mathematics']);
        $this->student = User::factory()->create(['grade' => 'JHS 1']);
    }

    public function test_unified_progress_and_history_combines_lessons_and_quizzes_and_unlocks_all_grades(): void
    {
        $video = Video::create([
            'title' => 'Fractions Fundamentals',
            'grade_level' => 'JHS 1',
            'subject_id' => $this->subject->id,
            'uploaded_by' => $this->student->id,
            'status' => 'approved',
            'video_source' => 'youtube',
            'external_video_id' => '8cR_1Qi-tP4',
            'duration_seconds' => 300,
        ]);

        $quiz = Quiz::create([
            'title' => 'Fractions Mastery Quiz',
            'grade_level' => 'JHS 2',
            'subject_id' => $this->subject->id,
            'uploaded_by' => $this->student->id,
            'status' => 'published',
            'time_limit_minutes' => 10,
            'shuffle_questions' => false,
            'quiz_data' => json_encode([
                'questions' => [
                    [
                        'type' => 'mcq',
                        'question' => 'Half of 10?',
                        'options' => ['3', '5', '6', '8'],
                        'correct_answer' => 1,
                    ],
                ],
            ]),
        ]);

        LessonCompletion::create([
            'user_id' => $this->student->id,
            'lesson_id' => $video->id,
            'lesson_title' => $video->title,
            'lesson_subject' => 'Mathematics',
            'lesson_level' => 'jhs-1',
            'lesson_level_group' => 'jhs',
            'watch_time_seconds' => 150,
            'total_duration_seconds' => 300,
            'completion_percentage' => 50,
            'fully_completed' => false,
            'times_watched' => 1,
            'first_watched_at' => now()->subMinutes(10),
            'last_watched_at' => now()->subMinutes(5),
        ]);

        QuizAttempt::create([
            'user_id' => $this->student->id,
            'quiz_id' => $quiz->id,
            'quiz_title' => $quiz->title,
            'quiz_subject' => 'Mathematics',
            'quiz_level' => 'JHS 2',
            'total_questions' => 1,
            'correct_answers' => 1,
            'incorrect_answers' => 0,
            'score_percentage' => 100,
            'time_taken_seconds' => 45,
            'passed' => true,
            'attempt_number' => 1,
            'started_at' => now()->subMinutes(3),
            'completed_at' => now()->subMinutes(2),
        ]);

        $response = $this->actingAs($this->student)
            ->withSession(['selected_level_group' => 'jhs'])
            ->get(route('dashboard.my-progress'));

        $response->assertStatus(200)
            ->assertSee('Progress &amp; Learning History', false)
            ->assertSee('Fractions Fundamentals')
            ->assertSee('Fractions Mastery Quiz')
            ->assertSee('JHS 1')
            ->assertSee('JHS 2')
            ->assertSee('JHS 3')
            ->assertDontSee('btnPromote');

        // Detailed report for JHS 3 works without locking
        $this->actingAs($this->student)
            ->withSession(['selected_level_group' => 'jhs'])
            ->get(route('dashboard.detailed-report', ['grade' => 'JHS 3']))
            ->assertStatus(200)
            ->assertSee('Performance Summary');

        // History tab filters work for lessons vs quizzes and status
        $historyLessons = $this->actingAs($this->student)
            ->withSession(['selected_level_group' => 'jhs'])
            ->get(route('dashboard.my-progress', ['tab' => 'history', 'type' => 'lesson']));

        $historyLessons->assertStatus(200)
            ->assertSee('Fractions Fundamentals')
            ->assertDontSee('Fractions Mastery Quiz');

        $historyQuizzes = $this->actingAs($this->student)
            ->withSession(['selected_level_group' => 'jhs'])
            ->get(route('dashboard.my-progress', ['tab' => 'history', 'type' => 'quiz', 'filter' => 'completed']));

        $historyQuizzes->assertStatus(200)
            ->assertSee('Fractions Mastery Quiz')
            ->assertDontSee('Fractions Fundamentals');
    }

    public function test_legacy_my_projects_route_redirects_to_unified_learning_history(): void
    {
        $this->actingAs($this->student)
            ->get(route('dashboard.my-projects'))
            ->assertRedirect(route('dashboard.my-progress', ['tab' => 'history']));

        $this->actingAs($this->student)
            ->get(route('dashboard.learning-history'))
            ->assertRedirect(route('dashboard.my-progress', ['tab' => 'history']));
    }

    public function test_lesson_progress_and_quiz_submission_sync_user_progress_without_mutating_grade(): void
    {
        $video = Video::create([
            'title' => 'Linear Equations',
            'grade_level' => 'JHS 1',
            'subject_id' => $this->subject->id,
            'uploaded_by' => $this->student->id,
            'status' => 'approved',
            'video_source' => 'youtube',
            'external_video_id' => '8cR_1Qi-tP4',
            'duration_seconds' => 100,
        ]);

        $quiz = Quiz::create([
            'title' => 'Equations Quick Check',
            'grade_level' => 'JHS 1',
            'subject_id' => $this->subject->id,
            'uploaded_by' => $this->student->id,
            'status' => 'published',
            'time_limit_minutes' => 5,
            'shuffle_questions' => false,
            'quiz_data' => json_encode([
                'questions' => [
                    [
                        'type' => 'mcq',
                        'question' => '2x = 6, x = ?',
                        'options' => ['2', '3', '4', '6'],
                        'correct_answer' => 1,
                    ],
                ],
            ]),
        ]);

        $encodedLessonId = UrlObfuscator::encode($video->id);
        $this->actingAs($this->student)
            ->postJson(route('dashboard.lesson.progress', ['lessonId' => $encodedLessonId]), [
                'watch_time' => 100,
                'current_timestamp' => 100,
                'total_duration' => 100,
                'lesson_data' => [
                    'id' => $video->id,
                    'title' => $video->title,
                    'subject' => 'Mathematics',
                    'level' => 'jhs-1',
                    'level_group' => 'jhs',
                ],
            ])
            ->assertStatus(200)
            ->assertJson(['success' => true, 'fully_completed' => true]);

        // Submit normal quiz via QuizController::submit (send active heartbeat first)
        $encodedQuizId = UrlObfuscator::encode($quiz->id);
        $this->actingAs($this->student)
            ->post(route('quiz.heartbeat', ['quizId' => $encodedQuizId]))
            ->assertStatus(200);

        $this->actingAs($this->student)
            ->post(route('quiz.submit', ['quizId' => $encodedQuizId]), [
                'answers' => json_encode([0 => 1]),
                'time_spent' => 30,
            ])
            ->assertRedirect();

        $progress = UserProgress::where('user_id', $this->student->id)
            ->where('level_group', 'jhs')
            ->first();

        $this->assertNotNull($progress);
        $this->assertEquals(1, $progress->completed_lessons);
        $this->assertEquals(1, $progress->completed_quizzes);
        $this->assertEquals(100.00, (float) $progress->average_quiz_score);

        // Option C: checkProgression returns success without auto-mutating grade or inserting fake lesson_completions
        $this->actingAs($this->student)
            ->getJson(route('dashboard.progress.check', ['level' => 'jhs']))
            ->assertStatus(200)
            ->assertJson([
                'success' => true,
                'eligible' => false,
                'auto_progression_enabled' => false,
            ]);

        $this->student->refresh();
        $this->assertEquals('JHS 1', $this->student->grade);
        $this->assertEquals(1, LessonCompletion::where('user_id', $this->student->id)->count());
    }
}
