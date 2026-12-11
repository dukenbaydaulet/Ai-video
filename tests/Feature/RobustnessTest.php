<?php

namespace Tests\Feature;

use App\Jobs\AdvanceProject;
use App\Models\AgentLog;
use App\Models\Project;
use App\Studio\Ai\AiClient;
use App\Studio\Ai\FakeClient;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RobustnessTest extends TestCase
{
    public function test_deleting_project_while_a_step_runs_does_not_crash_the_job(): void
    {
        Queue::fake();
        $p = $this->makeProject(1);
        $p->forceFill(['status' => 'running', 'run_token' => 'tok'])->save();

        // Қадам ортасында жоба жойылады (пайдаланушы «Жою» батырмасын басты).
        $this->app->bind(AiClient::class, fn () => new class extends FakeClient {
            public function text(string $task, array $parts): string
            {
                $p = Project::first();
                Storage::deleteDirectory($p->dir());
                $p->delete();

                return parent::text($task, $parts);
            }
        });

        (new AdvanceProject($p->id, 'tok'))->handle();

        $this->assertNull(Project::find($p->id));
        $this->assertSame(0, AgentLog::where('project_id', $p->id)->count());
        $this->assertFalse(Storage::exists($p->dir()), 'жойылған жобаның қалтасы қайта пайда болмауы керек');
        Queue::assertNothingPushed();
    }

    public function test_validation_messages_are_in_kazakh(): void
    {
        $res = $this->post(route('projects.store'), [
            'title' => 'Тест',
            'script' => 'Айгерім таңертең тауға шығады.',
            'aspect_ratio' => '4:3',
            'resolution' => '720p',
            'photos' => [UploadedFile::fake()->create('a.gif', 10, 'image/gif')],
        ]);

        $res->assertSessionHasErrors([
            'aspect_ratio' => 'Пішімді таңдаңыз: 16:9 немесе 9:16.',
        ]);
        $errors = session('errors')->getBag('default');
        $this->assertStringNotContainsString('The ', implode(' ', $errors->all()));
    }
}
