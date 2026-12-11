<?php

namespace App\Studio\Agents;

use App\Models\Character;
use App\Models\Photo;
use App\Models\Project;
use App\Models\Scene;
use App\Studio\Ai\Part;
use Illuminate\Support\Facades\DB;

/** 1. Сценарист: сценарийді толықтырып, кадрларға бөледі, кейіпкерлерді фотолармен байланыстырады. */
class Screenwriter extends Agent
{
    public function key(): string
    {
        return 'screenwriter';
    }

    public function run(Project $p): void
    {
        $originals = $p->photos()->where('kind', 'original')->orderBy('id')->get();
        $maxScenes = (int) config('studio.max_scenes', 12);
        $this->log($p, 'Сценарийді оқып, '.$originals->count().' фотоны қарап шығып жатырмын…');

        $parts = [Part::text(<<<TXT
You are the SCREENWRITER agent of a multi-agent AI video studio. The user wrote a short script (usually in Kazakh) and uploaded reference photos.
Your job:
1) Expand and polish the script into a complete short film script in KAZAKH (keep the author's idea, add details: setting, mood, actions, short dialogue lines).
2) Identify the characters that appear in the photos and in the script. For each character list which photo numbers show this person (photos are numbered 1..{$originals->count()} in the order given). A photo may show a location/object — then do not assign it to a character.
3) Split the film into scenes (shots) that can each be generated as ONE continuous video clip of 3–15 seconds (prefer 6–10 s). Maximum {$maxScenes} scenes.
Video format: aspect ratio {$p->aspect_ratio}.

Return ONLY valid JSON, no markdown, with this exact structure:
{
  "title": "film title in Kazakh",
  "logline": "one sentence in Kazakh",
  "style": "global visual style in ENGLISH (camera look, lighting, color grade, era)",
  "expanded_script": "the full expanded script in Kazakh, scenes separated by blank lines",
  "characters": [
    {"name": "short unique name", "description": "role and personality in Kazakh", "appearance": "very detailed physical appearance in ENGLISH as seen on the photos: age, face, hair, body, clothes, accessories", "photos": [1, 2]}
  ],
  "scenes": [
    {"number": 1, "title": "Kazakh", "description": "what happens, Kazakh", "action": "precise visible action, Kazakh", "dialogue": "spoken lines with speaker names in original language, or empty string", "camera": "shot size and camera movement, Kazakh", "location": "Kazakh", "characters": ["names exactly as in characters list"], "duration": 8}
  ]
}
TXT)];
        $parts[] = Part::text("=== USER SCRIPT ===\n".$p->script."\n=== END USER SCRIPT ===");
        foreach ($originals as $i => $photo) {
            $parts[] = Part::image($photo->path, 'Photo '.($i + 1).':');
        }

        $data = Part::json($this->ai->text('screenwriter', $parts));
        $scenes = array_slice(array_values($data['scenes'] ?? []), 0, $maxScenes);
        if (! $scenes) {
            throw new \RuntimeException('Сценарист бірде-бір кадр қайтармады.');
        }

        DB::transaction(function () use ($p, $data, $scenes, $originals) {
            // Қайта іске қосылса — ескі нәтижелерді тазалау (идемпотенттік).
            $p->scenes()->delete();
            $p->photos()->where('kind', '!=', 'original')->delete();
            $p->characters()->delete();

            $byIndex = $originals->values();
            $assigned = [];
            foreach (array_values($data['characters'] ?? []) as $c) {
                $ids = [];
                foreach ((array) ($c['photos'] ?? []) as $n) {
                    if ($photo = $byIndex->get(((int) $n) - 1)) {
                        $ids[] = $photo->id;
                        $assigned[] = $photo->id;
                    }
                }
                $character = Character::create([
                    'project_id' => $p->id,
                    'name' => mb_substr(trim((string) ($c['name'] ?? 'Кейіпкер')), 0, 100) ?: 'Кейіпкер',
                    'description' => $c['description'] ?? null,
                    'appearance' => $c['appearance'] ?? null,
                    'photo_ids' => array_values(array_unique($ids)),
                ]);
                // Фотосы бар кейіпкерге алды/жаны/арты ракурстары жасалады.
                if ($ids) {
                    foreach (array_keys(Photo::ANGLES) as $angle) {
                        Photo::create([
                            'project_id' => $p->id,
                            'character_id' => $character->id,
                            'kind' => 'angle',
                            'angle' => $angle,
                            'status' => 'pending',
                        ]);
                    }
                }
            }

            // Әр түпнұсқа фотоның жақсартылған нұсқасы.
            foreach ($originals as $photo) {
                $owner = Character::where('project_id', $p->id)->get()->first(fn ($c) => in_array($photo->id, $c->photo_ids ?: [], true));
                Photo::create([
                    'project_id' => $p->id,
                    'character_id' => $owner?->id,
                    'source_photo_id' => $photo->id,
                    'kind' => 'enhanced',
                    'status' => 'pending',
                ]);
            }

            foreach ($scenes as $i => $s) {
                Scene::create([
                    'project_id' => $p->id,
                    'number' => $i + 1,
                    'title' => $s['title'] ?? null,
                    'description' => $s['description'] ?? null,
                    'action' => $s['action'] ?? null,
                    'dialogue' => is_array($s['dialogue'] ?? null) ? implode("\n", $s['dialogue']) : ($s['dialogue'] ?? null),
                    'camera' => mb_substr((string) ($s['camera'] ?? ''), 0, 500),
                    'location' => mb_substr((string) ($s['location'] ?? ''), 0, 500),
                    'characters' => array_values((array) ($s['characters'] ?? [])),
                    'duration' => max(3, min(15, (int) ($s['duration'] ?? 8))),
                    'status' => 'new',
                ]);
            }

            $p->forceFill([
                'logline' => mb_substr((string) ($data['logline'] ?? ''), 0, 500),
                'expanded_script' => $data['expanded_script'] ?? null,
                'style' => $data['style'] ?? null,
                'script_done' => true,
            ])->save();
        });

        $chars = $p->characters()->pluck('name')->implode(', ');
        $this->log($p, 'Сценарий толықтырылды: '.count($scenes).' кадр. Кейіпкерлер: '.($chars ?: '—').'.', 'success');
    }
}
