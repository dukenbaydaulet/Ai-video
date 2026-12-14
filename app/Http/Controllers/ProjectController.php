<?php

namespace App\Http\Controllers;

use App\Models\Photo;
use App\Models\Project;
use App\Models\Scene;
use App\Studio\Pipeline;
use App\Studio\Presenter;
use App\Studio\Usage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class ProjectController
{
    public function index()
    {
        $projects = Project::withCount('scenes')->latest('id')->get()->map(function (Project $p) {
            $cover = $p->scenes()->whereNotNull('frame_path')->value('frame_path')
                ?? $p->photos()->where('kind', 'original')->orderBy('id')->value('path');
            return [
                'id' => $p->id,
                'title' => $p->title,
                'status' => $p->status,
                'scenes' => $p->scenes_count,
                'ready' => $p->scenes()->whereIn('status', Presenter::FINISHED)->count(),
                'current_task' => $p->current_task,
                'cover' => Presenter::url($p, $cover),
                'created_at' => $p->created_at?->format('d.m.Y H:i'),
                'usage' => Usage::summary($p->id),
            ];
        });

        return Inertia::render('Projects/Index', ['projects' => $projects]);
    }

    public function store(Request $r)
    {
        $v = $r->validate([
            'title' => 'required|string|max:150',
            'script' => 'required|string|min:10|max:20000',
            'aspect_ratio' => 'required|in:16:9,9:16',
            'resolution' => 'required|in:720p,1080p',
            'autostart' => 'boolean',
            'photos' => 'required|array|min:1',
            'photos.*' => 'required|image|mimes:jpeg,jpg,png,webp|max:15360',
            'photos_count' => 'nullable|integer|min:1',
        ], [
            'photos.required' => 'Кемінде 1 фото жүктеңіз.',
            'photos.*.image' => 'Тек сурет файлдары (JPG, PNG, WEBP).',
            'photos.*.max' => 'Әр фото 15 МБ-тан аспауы керек.',
            'photos.*.mimes' => 'Тек JPG, PNG немесе WEBP суреттері.',
            'photos.*.uploaded' => 'Фото жүктелмеді: файл тым үлкен болуы мүмкін.',
            'photos.min' => 'Кемінде 1 фото жүктеңіз.',
            'photos.array' => 'Кемінде 1 фото жүктеңіз.',
            'title.max' => 'Атау 150 таңбадан аспауы керек.',
            'script.max' => 'Сценарий 20 000 таңбадан аспауы керек.',
            'aspect_ratio.*' => 'Пішімді таңдаңыз: 16:9 немесе 9:16.',
            'resolution.*' => 'Сапаны таңдаңыз: 720p немесе 1080p.',
            'script.min' => 'Сценарий тым қысқа.',
            'title.required' => 'Жоба атауын енгізіңіз.',
            'script.required' => 'Сценарийді енгізіңіз.',
        ]);

        // PHP max_file_uploads / post_max_size шегінен асқан файлдарды ескертусіз тастайды: оны анық айтамыз.
        $sent = (int) ($v['photos_count'] ?? 0);
        $got = count($r->file('photos'));
        if ($sent > $got) {
            throw ValidationException::withMessages(['photos' => "Серверге $sent фотоның тек $got-і жетті: PHP жүктеу шегі (max_file_uploads = "
                .ini_get('max_file_uploads').', post_max_size = '.ini_get('post_max_size').'). Серверді start.bat арқылы қайта іске қосыңыз.']);
        }

        $p = Project::create([
            'title' => $v['title'],
            'script' => $v['script'],
            'aspect_ratio' => $v['aspect_ratio'],
            'resolution' => $v['resolution'],
            'status' => 'draft',
        ]);

        foreach ($r->file('photos') as $i => $file) {
            $path = $p->dir('originals').'/photo-'.($i + 1).'-'.Str::random(6).'.jpg';
            Storage::put($path, $this->normalize($file->getRealPath()));
            Photo::create(['project_id' => $p->id, 'kind' => 'original', 'path' => $path, 'status' => 'original']);
        }
        $p->log('system', 'Жоба құрылды: '.count($r->file('photos')).' фото жүктелді.', 'info');

        if ($r->boolean('autostart', true)) {
            Pipeline::start($p);
        }

        return redirect()->route('projects.show', $p);
    }

    public function show(Project $project)
    {
        return Inertia::render('Projects/Show', ['initial' => Presenter::state($project)]);
    }

    public function state(Request $r, Project $project)
    {
        $after = $r->query('after');
        return response()->json(Presenter::state($project, $after !== null ? (int) $after : null));
    }

    public function start(Project $project)
    {
        // Құлыпты күштеп босатпаймыз: тоқтатылғанға дейін басталған қадам әлі жүріп жатуы мүмкін,
        // жаңа тізбек ол аяқталғанша күтеді (құлып мерзімі біткенде өздігінен босайды).
        if ($project->status !== 'running') {
            Pipeline::start($project, in_array($project->status, ['paused', 'failed'], true)
                ? 'Жұмыс жалғастырылды: тоқтаған жерінен басталады.'
                : 'Жоба іске қосылды.');
        }
        return back();
    }

    public function pause(Project $project)
    {
        if ($project->status === 'running') {
            Pipeline::pause($project);
        }
        return back();
    }

    public function destroy(Project $project)
    {
        if ($project->status === 'running') {
            Pipeline::pause($project);
        }
        Storage::deleteDirectory($project->dir());
        $project->delete();
        return redirect()->route('projects.index');
    }

    public function regenerateScene(Request $r, Project $project, Scene $scene)
    {
        abort_unless($scene->project_id === $project->id, 404);
        $v = $r->validate(['mode' => 'required|in:frame,full', 'note' => 'nullable|string|max:2000'], [
            'mode.*' => 'Қайта жасау тәсілін таңдаңыз.',
            'note.max' => 'Ескерту 2000 таңбадан аспауы керек.',
        ]);
        $note = trim((string) ($v['note'] ?? '')) ?: null;

        $reset = $note !== null ? ['user_note' => $note] : [];
        $scene->forceFill(match ($v['mode']) {
            'frame' => ['status' => 'prompted', 'frame_attempts' => 0, 'frame_note' => $note] + $reset,
            'full' => ['status' => 'new', 'frame_attempts' => 0, 'frame_note' => null, 'prompt_review' => null] + $reset,
        })->save();

        $what = ['frame' => 'бастапқы кадры', 'full' => 'промпты мен кадры'][$v['mode']];
        $project->log('system', "Кадр {$scene->number}: $what қайта жасауға қойылды".($note ? " (ескерту: $note)" : '').'.', 'info', $scene->id);
        $this->ensureRunning($project);

        return back();
    }

    public function regeneratePhoto(Request $r, Project $project, Photo $photo)
    {
        abort_unless($photo->project_id === $project->id && $photo->kind !== 'original', 404);
        $v = $r->validate(['note' => 'nullable|string|max:2000']);
        Pipeline::resetPhoto($photo, trim((string) ($v['note'] ?? '')) ?: null);
        $project->log('system', $photo->label().' қайта жасауға қойылды.', 'info');
        $this->ensureRunning($project);

        return back();
    }

    public function media(Request $r, Project $project)
    {
        $path = (string) $r->query('path');
        abort_unless(str_starts_with($path, $project->dir().'/') && ! str_contains($path, '..') && Storage::exists($path), 404);

        if ($r->boolean('download')) {
            $name = Str::slug($project->title ?: 'project').'-'.basename($path);
            return Storage::download($path, $name);
        }
        return response()->file(Storage::path($path), ['Cache-Control' => 'private, max-age=86400']);
    }

    /** Барлық дайын кадр суреттері мен видео промпттары бір архивте. */
    public function zip(Project $project)
    {
        $scenes = $project->scenes()->whereNotNull('prompt')->get();
        abort_if($scenes->isEmpty(), 404, 'Әзірге дайын кадр жоқ.');

        $tmp = tempnam(sys_get_temp_dir(), 'studio').'.zip';
        $zip = new \ZipArchive();
        $zip->open($tmp, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        foreach ($scenes as $s) {
            $name = sprintf('scene-%02d', $s->number);
            if ($s->frame_path && Storage::exists($s->frame_path)) {
                $zip->addFile(Storage::path($s->frame_path), $name.'.'.pathinfo($s->frame_path, PATHINFO_EXTENSION));
            }
            $zip->addFromString($name.'.txt', (string) $s->prompt);
        }
        $zip->addFromString('prompts.txt', $scenes->map(fn ($s) => sprintf(
            "=== Кадр %d: %s (%s с, %s)\nБастапқы кадр: scene-%02d\n%s\n",
            $s->number, $s->title, $s->duration, $project->aspect_ratio, $s->number, $s->prompt
        ))->implode("\n"));
        $zip->close();

        return response()->download($tmp, Str::slug($project->title ?: 'project').'-frames-prompts.zip')->deleteFileAfterSend();
    }

    private function ensureRunning(Project $project): void
    {
        $project->refresh();
        if ($project->status !== 'running') {
            Pipeline::start($project, 'Жұмыс қайта іске қосылды.');
        }
    }

    /** Фотоны JPEG-ке айналдырып, ұзын жағын 2048px-ке дейін кішірейту. */
    private function normalize(string $file): string
    {
        $src = @imagecreatefromstring(file_get_contents($file));
        if (! $src) {
            return file_get_contents($file);
        }
        // EXIF бағдарын түзету
        if (function_exists('exif_read_data') && ($exif = @exif_read_data($file)) && ! empty($exif['Orientation'])) {
            $src = match ((int) $exif['Orientation']) {
                3 => imagerotate($src, 180, 0),
                6 => imagerotate($src, -90, 0),
                8 => imagerotate($src, 90, 0),
                default => $src,
            };
        }
        $w = imagesx($src);
        $h = imagesy($src);
        $scale = min(1, 2048 / max($w, $h));
        $dst = imagecreatetruecolor((int) round($w * $scale), (int) round($h * $scale));
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
        imagecopyresampled($dst, $src, 0, 0, 0, 0, imagesx($dst), imagesy($dst), $w, $h);
        ob_start();
        imagejpeg($dst, null, 92);
        $data = ob_get_clean();
        imagedestroy($src);
        imagedestroy($dst);
        return $data;
    }
}
