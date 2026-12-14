<?php

namespace App\Jobs;

use App\Models\Project;
use App\Studio\Pipeline;
use App\Studio\Usage;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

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

    /** Жоба құлпының атауы: бір жобада бір уақытта тек бір қадам орындалады. */
    public static function lockName(int $projectId): string
    {
        return 'studio:project:'.$projectId;
    }

    /**
     * Құлып мерзімі job timeout-тан сәл ұзақ: worker қадам ортасында өлтірілсе,
     * құлып өздігінен босайды (DB_QUEUE_RETRY_AFTER бұдан үлкен болуы керек).
     */
    public static function lockSeconds(): int
    {
        return 1800 + 120;
    }

    public function handle(): void
    {
        $p = Project::find($this->projectId);
        if (! $p || $p->status !== 'running' || $p->run_token !== $this->token) {
            return; // тоқтатылған, жойылған немесе ескі тізбек
        }

        // Алдыңғы қадам (мысалы, тоқтатудан бұрын басталған видео) әлі жүріп жатса — күтеміз.
        // release() әрекет санын жұмсайды, сондықтан кідіріспен жаңа тапсырма қоямыз.
        $lock = Cache::lock(self::lockName($p->id), self::lockSeconds());
        if (! $lock->get()) {
            self::dispatch($p->id, $this->token)->delay(now()->addSeconds(15));
            return;
        }

        $next = null; // келесі қадамның кідірісі (секунд), null — келесі қадам жоқ
        try {
            // AI клиенті осы жерде алынады: баптау қатесі (кілт жоқ т.б.) журналға жазылады.
            Usage::$projectId = $p->id; // осы қадамның OpenAI шығыны осы жобаға жазылады
            $more = app(Pipeline::class)->step($p);
            $p->refresh();
            if ($p->failures) {
                $p->forceFill(['failures' => 0])->save();
            }

            if ($p->status !== 'running' || $p->run_token !== $this->token) {
                return;
            }
            if ($more) {
                $next = 0;
            } else {
                $warn = $p->scenes()->where('status', 'warning')->count();
                $p->forceFill(['status' => 'completed', 'current_agent' => null, 'current_task' => null])->save();
                $p->log('system', 'Барлық кадр дайын!'.($warn ? " ($warn кадр ескертумен қабылданды.)" : ''), 'success');
            }
        } catch (\Throwable $e) {
            // Қадам жүріп жатқанда жоба жойылса: қате емес, қалған файлдарды тазалап, тоқтаймыз.
            if (! Project::whereKey($p->id)->exists()) {
                Storage::deleteDirectory($p->dir());
                return;
            }
            report($e);
            $p->refresh();
            $failures = $p->failures + 1;
            $max = (int) config('studio.max_step_failures', 3);
            $agent = $p->current_agent ?: 'system';
            $p->log($agent, 'Қате: '.$e->getMessage(), 'error');

            if ($p->status !== 'running' || $p->run_token !== $this->token) {
                return; // осы уақытта тоқтатылған
            }
            if ($failures < $max) {
                $delay = 30 * $failures;
                $p->forceFill(['failures' => $failures])->save();
                $p->log($agent, "$delay секундтан кейін қайталаймын ($failures/$max).", 'warning');
                $next = $delay;
            } else {
                $p->forceFill([
                    'failures' => $failures,
                    'status' => 'failed',
                    'run_token' => null,
                    'error' => mb_substr($e->getMessage(), 0, 2000),
                ])->save();
                $p->log('system', 'Жоба қатемен тоқтады. Себебін түзетіп, «Жалғастыру» батырмасын басыңыз — жұмыс тоқтаған жерінен жалғасады.', 'error');
            }
        } finally {
            Usage::$projectId = null;
            $lock->release();
        }

        // Келесі қадам құлып босағаннан кейін ғана кезекке қойылады.
        if ($next !== null) {
            $next > 0
                ? self::dispatch($p->id, $this->token)->delay(now()->addSeconds($next))
                : self::dispatch($p->id, $this->token);
        }
    }

    /** Тапсырма біржолата сәтсіз болса (timeout, worker құлауы т.б.) — жоба «ілініп» қалмауы үшін. */
    public function failed(?\Throwable $e): void
    {
        $p = Project::find($this->projectId);
        if (! $p || $p->status !== 'running' || $p->run_token !== $this->token) {
            return;
        }
        // Бұл тапсырманың қадамы енді жүріп жатқан жоқ (timeout кезінде процесс тоқтатылады): құлыпты босатамыз.
        Cache::lock(self::lockName($p->id))->forceRelease();
        $msg = $e ? $e->getMessage() : 'Тапсырма орындалмады.';
        $p->forceFill(['status' => 'failed', 'run_token' => null, 'error' => mb_substr($msg, 0, 2000)])->save();
        $p->log('system', 'Қадам орындалмады: '.$msg.' «Жалғастыру» батырмасын басыңыз.', 'error');
    }
}
