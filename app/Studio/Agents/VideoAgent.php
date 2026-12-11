<?php

namespace App\Studio\Agents;

use App\Models\Project;
use App\Models\Scene;
use App\Studio\Ai\Part;
use Illuminate\Support\Facades\Storage;

/** 6. Видео-агент: промпт пен суреттер арқылы кадр видеосын жасайды (Gemini Omni Flash). */
class VideoAgent extends Agent
{
    public function key(): string
    {
        return 'video';
    }

    public function generate(Project $p, Scene $s): void
    {
        $attempt = $s->video_attempts + 1;
        $this->log($p, "Кадр {$s->number}: видео жасалып жатыр ({$s->duration} с, {$p->resolution}, әрекет $attempt). Бұл бірнеше минутқа созылуы мүмкін…", 'info', $s->id);

        // Gemini Omni Flash: бір сұраныста ең көбі 6 сурет. Суреттердің рөлі табиғи тілмен сипатталады
        // (бірінші сурет — бастапқы кадр, қалғаны — кейіпкер референстері).
        $parts = [];
        if ($s->frame_path) {
            $parts[] = Part::image($s->frame_path, 'Image 1 is the STARTING FRAME: the video must begin exactly from this image.');
        }
        $refs = PromptWriter::characterRefs($s, $s->frame_path ? 4 : 5);
        if ($refs) {
            $parts[] = Part::text('The following images are CHARACTER REFERENCES only (do not use them as literal frames): keep each character\'s face, hairstyle and clothing identical to them.');
            $parts = array_merge($parts, $refs);
        }

        $prompt = $s->prompt;
        if ($s->video_note) {
            $prompt .= "\n\nIMPORTANT CORRECTIONS (the previous version was rejected by the reviewer): ".$s->video_note;
        }
        if ($s->user_note) {
            $prompt .= "\n\nDirector's note: ".$s->user_note;
        }
        if (! str_contains(strtolower($prompt), 'unbroken')) {
            $prompt .= "\n\nSingle unbroken continuous shot, no scene cuts. No on-screen text or subtitles.";
        }
        $parts[] = Part::text($prompt);

        $dir = $p->dir('videos');
        Storage::makeDirectory($dir);
        $version = count($s->videos ?: []) + 1;
        $relative = $dir.'/scene-'.str_pad((string) $s->number, 2, '0', STR_PAD_LEFT).'-v'.$version.'-'.now()->format('His').'.mp4';
        $abs = Storage::path($relative);

        $this->ai->video('video', $parts, [
            'aspect_ratio' => $p->aspect_ratio,
            'resolution' => $p->resolution,
            'duration' => $s->duration,
        ], $abs);

        if (! is_file($abs) || filesize($abs) < 1000) {
            throw new \RuntimeException("Кадр {$s->number}: видео файлы бос.");
        }

        $videos = $s->videos ?: [];
        $videos[] = [
            'path' => $relative,
            'version' => count($videos) + 1,
            'attempt' => $attempt,
            'note' => $s->video_note,
            'created_at' => now()->toDateTimeString(),
            'review' => null,
        ];

        $s->forceFill([
            'video_path' => $relative,
            'video_attempts' => $attempt,
            'videos' => $videos,
            'video_review' => null,
            'status' => 'video_generated',
        ])->save();

        $this->log($p, "Кадр {$s->number}: видео дайын (".round(filesize($abs) / 1048576, 1).' МБ), тексеруге жіберілді.', 'success', $s->id);
    }
}
