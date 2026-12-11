<?php

namespace App\Studio;

use App\Jobs\AdvanceProject;
use App\Models\Photo;
use App\Models\Project;
use App\Studio\Agents\PhotoAgent;
use App\Studio\Agents\PhotoReviewer;
use App\Studio\Agents\PromptReviewer;
use App\Studio\Agents\PromptWriter;
use App\Studio\Agents\Screenwriter;
use App\Studio\Agents\VideoAgent;
use App\Studio\Agents\VideoReviewer;
use App\Studio\Ai\AiClient;
use Illuminate\Support\Str;

/**
 * Конвейер: әр шақыру бір ғана "жұмыс бірлігін" орындайды (бір фото, бір кадр, т.б.).
 * Нәтиже бірден ДҚ-ға жазылады, сондықтан үзілген жерден жалғасады.
 */
class Pipeline
{
    public function __construct(private AiClient $ai)
    {
    }

    /** Бір қадам. Әлі жұмыс қалса true қайтарады. */
    public function step(Project $p): bool
    {
        // 1. Сценарист
        if (! $p->script_done) {
            $p->setTask('screenwriter', 'Сценарийді толықтырып, кадрларға бөлу');
            (new Screenwriter($this->ai))->run($p);
            return true;
        }

        // 2–3. Фото-агент және фото-тексеруші: алдымен жақсарту, кейін ракурстар.
        $photo = $p->photos()->whereIn('status', ['pending', 'generated'])->where('kind', 'enhanced')->orderBy('id')->first()
            ?? $p->photos()->whereIn('status', ['pending', 'generated'])->where('kind', 'angle')->orderBy('id')->first();
        if ($photo) {
            if ($photo->status === 'pending') {
                $p->setTask('photo', $photo->label());
                (new PhotoAgent($this->ai))->generate($p, $photo);
            } else {
                $p->setTask('photo_review', $photo->label());
                (new PhotoReviewer($this->ai))->review($p, $photo);
            }
            return true;
        }

        // 4–5. Промпт-жазушы және промпт-тексеруші (барлық кадр бойынша).
        $scene = $p->scenes()->whereIn('status', ['new', 'prompted', 'framed'])->first();
        if ($scene) {
            match ($scene->status) {
                'new' => [$p->setTask('prompt', "Кадр {$scene->number}: видео промпт"), (new PromptWriter($this->ai))->writePrompt($p, $scene)],
                'prompted' => [$p->setTask('prompt', "Кадр {$scene->number}: бастапқы кадр суреті"), (new PromptWriter($this->ai))->makeFrame($p, $scene)],
                'framed' => [$p->setTask('prompt_review', "Кадр {$scene->number}: промпт тексеру"), (new PromptReviewer($this->ai))->review($p, $scene)],
            };
            return true;
        }

        // 6–7. Видео-агент және видео-тексеруші: әр кадр жеке, тексеру циклімен.
        $scene = $p->scenes()->whereIn('status', ['ready', 'video_generated'])->first();
        if ($scene) {
            if ($scene->status === 'ready') {
                $p->setTask('video', "Кадр {$scene->number}: видео жасау");
                (new VideoAgent($this->ai))->generate($p, $scene);
            } else {
                $p->setTask('video_review', "Кадр {$scene->number}: видео тексеру");
                (new VideoReviewer($this->ai))->review($p, $scene);
            }
            return true;
        }

        return false;
    }

    // ------------------------------------------------------------ басқару

    /** Жобаны іске қосу/жалғастыру: жаңа токенмен бір ғана тізбек жұмыс істейді. */
    public static function start(Project $p, string $reason = 'Жоба іске қосылды'): void
    {
        $token = Str::random(32);
        $p->forceFill(['status' => 'running', 'run_token' => $token, 'error' => null, 'failures' => 0])->save();
        $p->log('system', $reason, 'info');
        AdvanceProject::dispatch($p->id, $token);
    }

    public static function pause(Project $p): void
    {
        $p->forceFill(['status' => 'paused', 'run_token' => null])->save();
        $p->setTask(null, null);
        $p->log('system', 'Жоба тоқтатылды. Ағымдағы қадам аяқталғаннан кейін жұмыс тоқтайды.', 'warning');
    }

    /** Фотоны қайта жасауға қою. */
    public static function resetPhoto(Photo $photo, ?string $note): void
    {
        $photo->forceFill(['status' => 'pending', 'attempts' => 0, 'feedback' => $note ?: null])->save();
    }
}
