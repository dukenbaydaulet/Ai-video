<?php

namespace App\Jobs;

use App\Models\Project;
use App\Studio\Pipeline;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

/**
 * Конвейердің бір қадамын орындап, келесі қадамды кезекке қояды.
 * Worker тоқтаса, тапсырма jobs кестесінде қалады; `php artisan studio:recover` оны жаңғыртады.
 */
class AdvanceProject implements ShouldQueue
{
    use Queueable;

    public int $timeout = 1800;

    public int $tries = 10;

    public function __construct(public int $projectId, public string $token)
    {
    }

    public function handle(Pipeline $pipeline): void
    {
        $p = Project::find($this->projectId);
        if (! $p || $p->status !== 'running' || $p->run_token !== $this->token) {
            return; // тоқтатылған, жойылған немесе ескі тізбек
        }

        $lock = Cache::lock('studio:project:'.$p->id, 3600);
        if (! $lock->get()) {
            $this->release(20);
            return;
        }

        try {
            $more = $pipeline->step($p);
            $p->refresh();
            if ($p->failures) {
                $p->forceFill(['failures' => 0])->save();
            }

            if ($p->status !== 'running' || $p->run_token !== $this->token) {
                return;
            }
            if ($more) {
                self::dispatch($p->id, $this->token);
            } else {
                $warn = $p->scenes()->where('status', 'warning')->count();
                $p->forceFill(['status' => 'completed', 'current_agent' => null, 'current_task' => null])->save();
                $p->log('system', 'Барлық кадр дайын!'.($warn ? " ($warn кадр ескертумен қабылданды.)" : ''), 'success');
            }
        } catch (\Throwable $e) {
            report($e);
            $p->refresh();
            $failures = $p->failures + 1;
            $max = (int) config('studio.max_step_failures', 3);
            $agent = $p->current_agent ?: 'system';
            $p->log($agent, 'Қате: '.$e->getMessage(), 'error');

            if ($failures < $max && $p->run_token === $this->token) {
                $delay = 30 * $failures;
                $p->forceFill(['failures' => $failures])->save();
                $p->log($agent, "$delay секундтан кейін қайталаймын ($failures/$max).", 'warning');
                self::dispatch($p->id, $this->token)->delay(now()->addSeconds($delay));
            } else {
                $p->forceFill([
                    'failures' => $failures,
                    'status' => 'failed',
                    'error' => mb_substr($e->getMessage(), 0, 2000),
                ])->save();
                $p->log('system', 'Жоба қатемен тоқтады. Себебін түзетіп, «Жалғастыру» батырмасын басыңыз — жұмыс тоқтаған жерінен жалғасады.', 'error');
            }
        } finally {
            $lock->release();
        }
    }
}
