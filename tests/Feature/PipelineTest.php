<?php

namespace Tests\Feature;

use App\Jobs\AdvanceProject;
use App\Models\AgentLog;
use App\Models\Project;
use App\Studio\Ai\AiClient;
use App\Studio\Ai\FakeClient;
use App\Studio\Ai\GeminiClient;
use App\Studio\Pipeline;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PipelineTest extends TestCase
{
    private function agentsInLogOrder(Project $p): array
    {
        $seen = [];
        foreach (AgentLog::where('project_id', $p->id)->orderBy('id')->pluck('agent') as $a) {
            if ($a !== 'system' && ! in_array($a, $seen, true)) {
                $seen[] = $a;
            }
        }
        return $seen;
    }

    public function test_full_chain_runs_all_seven_agents_in_order_and_completes(): void
    {
        $p = $this->makeProject(2);
        Pipeline::start($p);
        $p->refresh();

        $this->assertSame('completed', $p->status, (string) $p->error);
        $this->assertTrue($p->script_done);
        $this->assertSame(
            ['screenwriter', 'photo', 'photo_review', 'prompt', 'prompt_review', 'video', 'video_review'],
            $this->agentsInLogOrder($p)
        );

        // 2 кейіпкер × 3 ракурс + 2 жақсартылған фото — бәрі мақұлданған
        $this->assertSame(6, $p->photos()->where('kind', 'angle')->where('status', 'approved')->count());
        $this->assertSame(2, $p->photos()->where('kind', 'enhanced')->where('status', 'approved')->count());

        foreach ($p->scenes as $s) {
            $this->assertSame('done', $s->status);
            $this->assertNotEmpty($s->prompt);
            $this->assertTrue(Storage::exists($s->frame_path));
            $this->assertTrue(Storage::exists($s->video_path));
            $this->assertTrue($s->video_review['passed']);
        }
        $this->assertTrue(Cache::lock(AdvanceProject::lockName($p->id), 1)->get(), 'аяқталғаннан кейін құлып бос болуы керек');
    }

    public function test_reviewers_send_work_back_for_regeneration(): void
    {
        $p = $this->makeProject(2);
        Pipeline::start($p);
        $p->refresh();

        // Демо фото-тексеруші «арты» ракурсын 1-әрекетте қабылдамайды → 2-әрекетте мақұлдайды.
        $back = $p->photos()->where('kind', 'angle')->where('angle', 'back')->get();
        foreach ($back as $ph) {
            $this->assertSame(2, $ph->attempts);
            $this->assertCount(1, $ph->history);
            $this->assertFalse($ph->history[0]['review']['passed']);
        }

        // Демо видео-тексеруші 2-кадрды 1-әрекетте қабылдамайды → түзету нұсқауымен қайта жасалады.
        $s2 = $p->scenes()->where('number', 2)->first();
        $this->assertSame(2, $s2->video_attempts);
        $this->assertCount(2, $s2->videos);
        $this->assertFalse($s2->videos[0]['review']['passed']);
        $this->assertTrue($s2->videos[1]['review']['passed']);
        $this->assertNotEmpty($s2->videos[1]['note'], 'екінші нұсқа тексерушінің нұсқауымен жасалуы керек');
        $this->assertSame([1, 2], array_column($s2->videos, 'version'));
    }

    public function test_video_reviewer_gives_up_after_max_attempts_with_warning(): void
    {
        config(['studio.video_max_attempts' => 2]);
        $this->app->bind(AiClient::class, fn () => new class extends FakeClient {
            public function reviewVideo(string $task, string $videoAbsPath, array $parts): string
            {
                return json_encode(['approved' => false, 'score' => 30, 'issues' => ['жаман'], 'fix_instructions' => 'fix it', 'summary' => 'x']);
            }
        });

        $p = $this->makeProject(1);
        Pipeline::start($p);
        $p->refresh();

        $this->assertSame('completed', $p->status);
        foreach ($p->scenes as $s) {
            $this->assertSame('warning', $s->status);
            $this->assertSame(2, $s->video_attempts);
        }
    }

    public function test_missing_api_key_fails_project_with_logged_error_instead_of_hanging(): void
    {
        config(['studio.fake' => false, 'services.gemini.key' => null, 'studio.max_step_failures' => 1]);
        $this->app->bind(AiClient::class, fn () => new GeminiClient());

        $p = $this->makeProject(1);
        Pipeline::start($p);
        $p->refresh();

        $this->assertSame('failed', $p->status);
        $this->assertStringContainsString('GEMINI_API_KEY', $p->error);
        $this->assertTrue(AgentLog::where('project_id', $p->id)->where('level', 'error')->exists());

        // Кілт қосылғаннан кейін (мұнда — демо) «Жалғастыру» жұмысты аяқтайды.
        $this->app->bind(AiClient::class, fn () => new FakeClient());
        $this->post(route('projects.start', $p))->assertRedirect();
        $this->assertSame('completed', $p->fresh()->status);
    }

    public function test_step_waits_while_previous_step_still_holds_the_lock(): void
    {
        Queue::fake();
        $p = $this->makeProject(1);
        $p->forceFill(['status' => 'running', 'run_token' => 'tok'])->save();

        $lock = Cache::lock(AdvanceProject::lockName($p->id), 60);
        $this->assertTrue($lock->get());

        (new AdvanceProject($p->id, 'tok'))->handle();

        $this->assertFalse($p->fresh()->script_done, 'құлып бос емес кезде қадам орындалмауы керек');
        Queue::assertPushed(AdvanceProject::class, fn ($job) => $job->token === 'tok' && $job->delay !== null);
        $lock->release();
    }

    public function test_stale_token_job_does_nothing(): void
    {
        Queue::fake();
        $p = $this->makeProject(1);
        $p->forceFill(['status' => 'running', 'run_token' => 'new'])->save();

        (new AdvanceProject($p->id, 'old'))->handle();

        $this->assertFalse($p->fresh()->script_done);
        Queue::assertNothingPushed();
    }

    public function test_failed_job_marks_project_failed(): void
    {
        $p = $this->makeProject(1);
        $p->forceFill(['status' => 'running', 'run_token' => 'tok'])->save();

        (new AdvanceProject($p->id, 'tok'))->failed(new \RuntimeException('timeout'));

        $p->refresh();
        $this->assertSame('failed', $p->status);
        $this->assertNull($p->run_token);
    }

    public function test_regenerate_scene_with_note_reruns_video_and_keeps_history(): void
    {
        $p = $this->makeProject(1);
        Pipeline::start($p);
        $scene = $p->scenes()->first();
        $before = count($scene->videos);

        $this->post(route('scenes.regenerate', [$p, $scene]), ['mode' => 'video', 'note' => 'камера баяу'])->assertRedirect();

        $scene->refresh();
        $this->assertSame('done', $scene->status);
        $this->assertSame('камера баяу', $scene->user_note);
        $this->assertCount($before + 1, $scene->videos);
        $this->assertSame('completed', $p->fresh()->status);
    }

    public function test_regenerate_photo_endpoint(): void
    {
        $p = $this->makeProject(1);
        Pipeline::start($p);
        $photo = $p->photos()->where('kind', 'angle')->where('angle', 'front')->first();

        $this->post(route('photos.regenerate', [$p, $photo]), ['note' => 'күлімдесін'])->assertRedirect();

        $photo->refresh();
        $this->assertSame('approved', $photo->status);
        $this->assertSame(1, $photo->attempts);
        $this->assertNotEmpty($photo->history);
    }

    public function test_store_project_via_http_and_state_endpoint(): void
    {
        $file = \Illuminate\Http\UploadedFile::fake()->createWithContent('a.jpg', $this->jpeg(300, 200));
        $res = $this->post(route('projects.store'), [
            'title' => 'HTTP',
            'script' => 'Бір күні бала орманға барды. Ол аюды көрді.',
            'aspect_ratio' => '9:16',
            'resolution' => '720p',
            'autostart' => true,
            'photos' => [$file],
        ]);
        $p = Project::latest('id')->first();
        $res->assertRedirect(route('projects.show', $p));
        $this->assertSame('completed', $p->status);

        $state = $this->getJson(route('projects.state', $p))->assertOk()->json();
        $this->assertCount(7, $state['agents']);
        foreach ($state['agents'] as $a) {
            $this->assertSame('done', $a['state'], $a['key']);
        }
        $this->get(route('projects.zip', $p))->assertOk();
    }
}
