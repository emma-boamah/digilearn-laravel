<?php

namespace Tests\Feature;

use App\Jobs\ProcessVideoUploadJob;
use App\Models\Subject;
use App\Models\UploadTask;
use App\Models\User;
use App\Models\Video;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminContentUploadTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected Subject $subject;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'is_superuser' => true,
        ]);
        $this->admin->forceFill(['is_admin' => true])->save();

        $this->subject = Subject::create([
            'name' => 'Mathematics',
            'status' => Subject::STATUS_APPROVED,
        ]);
    }

    public function test_youtube_upload_completes_immediately_without_background_processing_or_api_key(): void
    {
        Queue::fake();
        config(['services.youtube.api_key' => null]);

        $response = $this->actingAs($this->admin)
            ->postJson(route('admin.contents.upload.video'), [
                'title' => 'Linear Equations Lesson',
                'subject_id' => $this->subject->id,
                'grade_level' => 'JHS 1',
                'video_source' => 'youtube',
                'external_video_url' => 'https://youtube.com/shorts/dQw4w9WgXcQ',
                'task_id' => 'yt-task-1',
            ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.requires_processing', false);

        Queue::assertNotPushed(ProcessVideoUploadJob::class);

        $this->assertDatabaseHas('videos', [
            'title' => 'Linear Equations Lesson',
            'video_source' => 'youtube',
            'external_video_id' => 'dQw4w9WgXcQ',
            'external_video_url' => 'https://www.youtube.com/embed/dQw4w9WgXcQ',
            'status' => 'approved',
        ]);

        $task = UploadTask::findOrFail('yt-task-1');
        $this->assertEquals('completed', $task->status);
        $this->assertEquals(100, $task->progress);
    }

    public function test_mux_playback_id_and_vimeo_url_complete_immediately_without_processing(): void
    {
        Queue::fake();

        // Bare Mux Playback ID
        $muxResponse = $this->actingAs($this->admin)
            ->postJson(route('admin.contents.upload.video'), [
                'title' => 'Mux Geometry Lesson',
                'subject_id' => $this->subject->id,
                'grade_level' => 'SHS 1',
                'video_source' => 'mux',
                'external_video_url' => 'DS00Spx1CV902MCtPj5WknGlR102V5HFkDe',
                'task_id' => 'mux-task-1',
            ]);

        $muxResponse->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.requires_processing', false);

        $this->assertDatabaseHas('videos', [
            'title' => 'Mux Geometry Lesson',
            'video_source' => 'mux',
            'mux_playback_id' => 'DS00Spx1CV902MCtPj5WknGlR102V5HFkDe',
            'external_video_url' => 'https://stream.mux.com/DS00Spx1CV902MCtPj5WknGlR102V5HFkDe.m3u8',
            'status' => 'approved',
        ]);

        // Vimeo URL
        $vimeoResponse = $this->actingAs($this->admin)
            ->postJson(route('admin.contents.upload.video'), [
                'title' => 'Vimeo Chemistry Lesson',
                'subject_id' => $this->subject->id,
                'grade_level' => 'SHS 2',
                'video_source' => 'vimeo',
                'vimeo_url' => 'https://vimeo.com/987654321',
                'task_id' => 'vimeo-task-1',
            ]);

        $vimeoResponse->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.requires_processing', false);

        $this->assertDatabaseHas('videos', [
            'title' => 'Vimeo Chemistry Lesson',
            'video_source' => 'vimeo',
            'vimeo_id' => '987654321',
            'external_video_url' => 'https://player.vimeo.com/video/987654321',
            'status' => 'approved',
        ]);

        // No-video lesson package (Quiz/Docs only)
        $noneResponse = $this->actingAs($this->admin)
            ->postJson(route('admin.contents.upload.video'), [
                'title' => 'Worksheet Package Only',
                'subject_id' => $this->subject->id,
                'grade_level' => 'Primary 4',
                'video_source' => 'none',
                'task_id' => 'none-task-1',
            ]);

        $noneResponse->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.requires_processing', false);

        Queue::assertNotPushed(ProcessVideoUploadJob::class);
    }

    public function test_local_file_upload_dispatches_job_and_finalizes_to_videos_directory(): void
    {
        Storage::fake('public');
        Queue::fake();

        $file = UploadedFile::fake()->create('lesson-clip.mp4', 512, 'video/mp4');

        $response = $this->actingAs($this->admin)
            ->postJson(route('admin.contents.upload.video'), [
                'title' => 'Local MP4 Lesson',
                'subject_id' => $this->subject->id,
                'grade_level' => 'JHS 2',
                'video_source' => 'local',
                'video_file' => $file,
                'task_id' => 'local-task-1',
            ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.requires_processing', true);

        $video = Video::where('title', 'Local MP4 Lesson')->firstOrFail();
        $this->assertNotNull($video->temp_file_path);
        Storage::disk('public')->assertExists($video->temp_file_path);

        // Execute ProcessVideoUploadJob synchronously to verify final move to videos/
        $job = new ProcessVideoUploadJob($video->id, 'local-task-1', 'local');
        app()->call([$job, 'handle']);

        $video->refresh();
        $this->assertEquals('approved', $video->status);
        $this->assertNull($video->temp_file_path);
        $this->assertStringStartsWith('videos/', (string) $video->video_path);
        Storage::disk('public')->assertExists($video->video_path);

        $this->assertEquals('completed', UploadTask::findOrFail('local-task-1')->status);
    }

    public function test_invalid_or_missing_source_inputs_return_clear_422_validation_errors(): void
    {
        // YouTube selected without URL returns 422 JSON instead of 500
        $this->actingAs($this->admin)
            ->postJson(route('admin.contents.upload.video'), [
                'title' => 'Missing YT URL',
                'subject_id' => $this->subject->id,
                'grade_level' => 'JHS 1',
                'video_source' => 'youtube',
            ])
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        // Invalid YouTube URL returns 422 JSON
        $this->actingAs($this->admin)
            ->postJson(route('admin.contents.upload.video'), [
                'title' => 'Bad YT URL',
                'subject_id' => $this->subject->id,
                'grade_level' => 'JHS 1',
                'video_source' => 'youtube',
                'external_video_url' => 'https://example.com/not-youtube',
            ])
            ->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    public function test_active_upload_tasks_endpoint_excludes_already_completed_or_failed_tasks(): void
    {
        UploadTask::create([
            'id' => 'done-task',
            'user_id' => $this->admin->id,
            'title' => 'Completed Lesson',
            'content_type' => 'video',
            'status' => 'completed',
            'progress' => 100,
        ]);

        UploadTask::create([
            'id' => 'failed-task',
            'user_id' => $this->admin->id,
            'title' => 'Failed Lesson',
            'content_type' => 'video',
            'status' => 'failed',
            'progress' => 0,
        ]);

        UploadTask::create([
            'id' => 'active-task',
            'user_id' => $this->admin->id,
            'title' => 'Queued Lesson',
            'content_type' => 'video',
            'status' => 'processing',
            'progress' => 60,
        ]);

        $response = $this->actingAs($this->admin)
            ->getJson(route('admin.contents.upload-tasks.active'))
            ->assertOk()
            ->assertJsonPath('success', true);

        $ids = collect($response->json('tasks'))->pluck('id')->all();
        $this->assertEquals(['active-task'], $ids);
    }
}
