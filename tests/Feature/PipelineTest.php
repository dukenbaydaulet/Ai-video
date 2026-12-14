<?php

namespace Tests\Feature;

use App\Jobs\AdvanceProject;
use App\Models\AgentLog;
use App\Models\Project;
use App\Studio\Ai\AiClient;
use App\Studio\Ai\FakeClient;
use App\Studio\Ai\OpenAiClient;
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

    public function test_full_chain_runs_all_five_agents_in_order_and_ends_with_frames_and_prompts(): void
    {
        $p = $this->makeProject(2);
        Pipeline::start($p);
        $p->refresh();

        $this->assertSame('completed', $p->status, (string) $p->error);
        $this->assertTrue($p->script_done);
        $this->assertSame(
            ['screenwriter', 'photo', 'photo_review', 'prompt', 'prompt_review'],
            $this->agentsInLogOrder($p)
        );

        // 2 кейіпкер × 3 ракурс + 2 жақсартылған фото — бәрі мақұлданған
        $this->assertSame(6, $p->photos()->where('kind', 'angle')->where('status', 'approved')->count());
        $this->assertSame(2, $p->photos()->where('kind', 'enhanced')->where('status', 'approved')->count());

        foreach ($p->scenes as $s) {
            $this->assertSame('ready', $s->status);
            $this->assertNotEmpty($s->prompt);
            $this->assertTrue(Storage::exists($s->frame_path));
            $this->assertNull($s->video_path, 'видео жасалмауы керек');
            $this->assertTrue($s->prompt_review['approved']);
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
    }

    public function test_prompt_reviewer_sends_bad_frame_back_then_finishes_with_warning(): void
    {
        config(['studio.frame_max_attempts' => 2]);
        $this->app->bind(AiClient::class, fn () => new class extends FakeClient {
            public function text(string $task, array $parts): string
            {
                if ($task !== 'prompt_review') {
                    return parent::text($task, $parts);
                }
                return json_encode(['approved' => true, 'issues' => ['кейіпкер ұқсамайды'], 'fixed_prompt' => '',
                    'frame_ok' => false, 'frame_fix' => 'make the face match', 'summary' => 'x']);
            }
        });

        $p = $this->makeProject(1);
        Pipeline::start($p);
        $p->refresh();

        $this->assertSame('completed', $p->status);
        foreach ($p->scenes as $s) {
            $this->assertSame('ready', $s->status);
            $this->assertSame(2, $s->frame_attempts);
        }
    }

    public function test_missing_api_key_fails_project_with_logged_error_instead_of_hanging(): void
    {
        config(['studio.fake' => false, 'services.openai.key' => null, 'studio.max_step_failures' => 1]);
        $this->app->bind(AiClient::class, fn () => new OpenAiClient());

        $p = $this->makeProject(1);
        Pipeline::start($p);
        $p->refresh();

        $this->assertSame('failed', $p->status);
        $this->assertStringContainsString('OPENAI_API_KEY', $p->error);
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

    public function test_regenerate_scene_frame_and_full_modes(): void
    {
        $p = $this->makeProject(1);
        Pipeline::start($p);
        $scene = $p->scenes()->first();
        $oldFrame = $scene->frame_path;

        $this->post(route('scenes.regenerate', [$p, $scene]), ['mode' => 'frame', 'note' => 'күн батқанда'])->assertRedirect();
        $scene->refresh();
        $this->assertSame('ready', $scene->status);
        $this->assertSame('күн батқанда', $scene->user_note);
        $this->assertNotSame($oldFrame, $scene->frame_path);
        $this->assertSame('completed', $p->fresh()->status);

        $this->post(route('scenes.regenerate', [$p, $scene]), ['mode' => 'full'])->assertRedirect();
        $this->assertSame('ready', $scene->fresh()->status);

        $this->post(route('scenes.regenerate', [$p, $scene]), ['mode' => 'video'])->assertSessionHasErrors('mode');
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

    public function test_more_than_ten_photos_are_accepted(): void
    {
        $files = [];
        for ($i = 1; $i <= 14; $i++) {
            $files[] = \Illuminate\Http\UploadedFile::fake()->createWithContent("p$i.jpg", $this->jpeg(120, 90));
        }
        $this->post(route('projects.store'), [
            'title' => 'Көп фото',
            'script' => 'Бір күні бала орманға барды. Ол аюды көрді.',
            'aspect_ratio' => '16:9',
            'resolution' => '720p',
            'autostart' => false,
            'photos' => $files,
        ])->assertSessionHasNoErrors();
        $p = Project::latest('id')->first();
        $this->assertSame(14, $p->photos()->where('kind', 'original')->count());
    }

    public function test_many_photos_keep_views_and_only_best_references_are_enhanced(): void
    {
        config(['studio.refs_per_character' => 4]);
        $files = [];
        for ($i = 1; $i <= 30; $i++) {
            $files[] = \Illuminate\Http\UploadedFile::fake()->createWithContent("p$i.jpg", $this->jpeg(120, 90));
        }
        $this->post(route('projects.store'), [
            'title' => '30 фото',
            'script' => 'Бір күні бала орманға барды. Ол аюды көрді.',
            'aspect_ratio' => '16:9',
            'resolution' => '720p',
            'autostart' => true,
            'photos' => $files,
            'photos_count' => 30,
        ])->assertSessionHasNoErrors();

        $p = Project::latest('id')->first();
        $this->assertSame('completed', $p->status);
        // Демо: екі кейіпкер, әрқайсысына 15 фото; ракурстары сақталған.
        $this->assertSame(30, $p->photos()->where('kind', 'original')->whereNotNull('angle')->count());
        // Барлық 30 фото емес, әр кейіпкердің 4 үздік фотосы ғана жақсартылады.
        $this->assertSame(8, $p->photos()->where('kind', 'enhanced')->count());

        // Таңдауда әр ракурс бар; «арты» ракурсына арты фотолары бірінші беріледі.
        $c = $p->characters()->first();
        $this->assertEqualsCanonicalizing(['front', 'back', 'side', '3q'], $c->pickOriginals(4)->pluck('angle')->all());
        $this->assertSame('back', (new \App\Studio\Agents\PhotoAgent(new FakeClient()))->references($c, 'back')[0][1]);
    }

    public function test_upload_reports_photos_dropped_by_php_limit(): void
    {
        $files = [\Illuminate\Http\UploadedFile::fake()->createWithContent('a.jpg', $this->jpeg(120, 90))];
        $this->post(route('projects.store'), [
            'title' => 'Шек',
            'script' => 'Бір күні бала орманға барды. Ол аюды көрді.',
            'aspect_ratio' => '16:9',
            'resolution' => '720p',
            'autostart' => false,
            'photos' => $files,
            'photos_count' => 31,
        ])->assertSessionHasErrors('photos');
        $this->assertSame(0, Project::count());
    }

    public function test_worker_lock_allows_only_one_instance(): void
    {
        if (\App\Studio\Worker::running()) {
            $this->markTestSkipped('Нақты worker қазір жұмыс істеп тұр.');
        }
        $this->assertFalse(\App\Studio\Worker::running());
        $fh = \App\Studio\Worker::acquire();
        $this->assertNotNull($fh);
        $this->assertTrue(\App\Studio\Worker::running());
        $this->assertSame(0, \Illuminate\Support\Facades\Artisan::call('studio:work'));
        $this->assertStringContainsString('қазірдің өзінде', \Illuminate\Support\Facades\Artisan::output());
        flock($fh, LOCK_UN);
        fclose($fh);
        $this->assertFalse(\App\Studio\Worker::running());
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
        $this->assertCount(5, $state['agents']);
        foreach ($state['agents'] as $a) {
            $this->assertSame('done', $a['state'], $a['key']);
        }
        $this->assertSame('ready', $state['scenes'][0]['status']);
        $this->assertNotEmpty($state['scenes'][0]['frame_download']);

        $zip = $this->get(route('projects.zip', $p))->assertOk();
        $za = new \ZipArchive();
        $za->open($zip->baseResponse->getFile()->getPathname());
        $names = collect(range(0, $za->numFiles - 1))->map(fn ($i) => $za->getNameIndex($i))->all();
        $this->assertContains('prompts.txt', $names);
        $this->assertContains('scene-01.txt', $names);
        $this->assertNotEmpty(preg_grep('/^scene-01\.(jpg|png)$/', $names));
    }
}
