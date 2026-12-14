<?php

namespace App\Studio\Agents;

use App\Models\Photo;
use App\Models\Project;
use App\Models\Scene;
use App\Studio\Ai\Part;

/** 4. Промпт-жазушы: әр кадрға ағылшынша видео промпт және бастапқы кадр суретін дайындайды. */
class PromptWriter extends Agent
{
    public function key(): string
    {
        return 'prompt';
    }

    public static function sceneBrief(Project $p, Scene $s): string
    {
        $chars = $s->characterModels()->map(fn ($c) => "- {$c->name}: {$c->appearance}")->implode("\n");
        return "Film: {$p->title}. Logline: {$p->logline}\nGlobal visual style: {$p->style}\n"
            ."Scene #{$s->number} of {$p->scenes()->count()} — {$s->title}\n"
            ."Description: {$s->description}\nAction: {$s->action}\n"
            ."Dialogue: ".($s->dialogue ?: '(none)')."\nCamera: {$s->camera}\nLocation: {$s->location}\n"
            ."Duration: {$s->duration} seconds. Aspect ratio: {$p->aspect_ratio}.\n"
            ."Characters in this scene:\n".($chars ?: '- (no main characters)')
            .($s->user_note ? "\nUSER NOTE (must be respected): {$s->user_note}" : '');
    }

    /**
     * Кадрдағы кейіпкерлердің референстері (ең көбі $limit): ракурс суреттері + $photos нақты фото.
     * Кейіпкерлер кезектесіп алынады, сондықтан шек жеткенде де әр кейіпкер көрінеді.
     */
    public static function characterRefs(Scene $s, int $limit = 6, array $angles = ['front', 'side'], int $photos = 1): array
    {
        $lists = [];
        foreach ($s->characterModels() as $c) {
            $items = [];
            foreach ($c->angleRefs($angles) as $r) {
                $items[] = Part::image($r->path, "Reference sheet of character {$c->name} ({$r->angle} view):");
            }
            foreach ($c->referencePhotos($photos) as [$path, $view]) {
                $items[] = Part::image($path, "Real photo of character {$c->name}".($view ? ' ('.(Photo::VIEW_TEXT[$view] ?? $view).' view)' : '').':');
            }
            $lists[] = $items;
        }
        $out = [];
        for ($i = 0; count($out) < $limit; $i++) {
            $added = false;
            foreach ($lists as $items) {
                if (isset($items[$i]) && count($out) < $limit) {
                    $out[] = $items[$i];
                    $added = true;
                }
            }
            if (! $added) {
                break;
            }
        }
        return $out;
    }

    public function writePrompt(Project $p, Scene $s): void
    {
        $this->log($p, "Кадр {$s->number}: видео промпт жазып жатырмын…", 'info', $s->id);

        $parts = array_merge([Part::text("You are the PROMPT WRITER agent of an AI video studio. Write a production-ready ENGLISH prompt for a modern image-to-video AI model "
            ."(the user will paste it into a video service of their choice) which will generate this scene as ONE continuous clip, starting from a start-frame image and using character reference images.\n\n"
            .self::sceneBrief($p, $s)."\n\n"
            ."Prompt rules: describe subject + appearance (consistent with references), precise action over time, setting, camera shot and movement, lighting, mood, color, "
            ."and sound (ambient audio, sound effects; dialogue lines in quotes in their ORIGINAL language with the speaker). Fit the action into {$s->duration} seconds. "
            ."It must be ONE single unbroken continuous shot (state it explicitly, e.g. \"In a single unbroken continuous shot, no scene cuts\"). "
            ."No on-screen text, subtitles or watermarks (say so explicitly). If there is no dialogue, say \"No dialogue or voiceover.\" 80–200 words.\n"
            ."Also describe the START FRAME (the very first frame of the clip) precisely for an image generator.\n"
            ."Return ONLY JSON: {\"video_prompt\": \"...\", \"frame_description\": \"...\", \"notes\": \"short note in Kazakh\"}")],
            self::characterRefs($s));

        $r = Part::json($this->ai->text('prompt_write', $parts));
        $prompt = trim((string) ($r['video_prompt'] ?? ''));
        if ($prompt === '') {
            throw new \RuntimeException("Кадр {$s->number}: промпт бос қайтты.");
        }

        $s->forceFill([
            'prompt' => $prompt,
            'original_prompt' => $prompt,
            'frame_description' => trim((string) ($r['frame_description'] ?? $prompt)),
            'prompt_review' => null,
            'status' => 'prompted',
        ])->save();
        $this->log($p, "Кадр {$s->number}: промпт дайын.", 'success', $s->id);
    }

    public function makeFrame(Project $p, Scene $s): void
    {
        $attempt = $s->frame_attempts + 1;
        $this->log($p, "Кадр {$s->number}: бастапқы кадр суретін жасап жатырмын (әрекет $attempt)…", 'info', $s->id);

        $parts = array_merge([Part::text("Generate the START FRAME (first frame) of a film shot as a single photorealistic cinematic still.\n"
            ."Frame: {$s->frame_description}\nGlobal style: {$p->style}\nLocation: {$s->location}\n"
            ."Characters must look exactly like their reference images (face, hair, clothes). Aspect ratio {$p->aspect_ratio}. No text, no watermark, no borders."
            .($s->frame_note ? "\nCORRECTIONS from the reviewer: {$s->frame_note}" : ''))],
            // Images API бір сұраныста 16 суретке дейін қабылдайды.
            self::characterRefs($s, 14, ['front', 'side', 'back'], (int) config('studio.refs_per_frame', 3)));

        $image = $this->ai->image('frame', $parts, $p->aspect_ratio);
        $path = $this->saveImage($p, 'frames', 'scene-'.$s->number, $image);

        $s->forceFill([
            'frame_path' => $path,
            'frame_attempts' => $attempt,
            'status' => 'framed',
        ])->save();
        $this->log($p, "Кадр {$s->number}: бастапқы кадр суреті дайын.", 'success', $s->id);
    }
}
