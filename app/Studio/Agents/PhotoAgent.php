<?php

namespace App\Studio\Agents;

use App\Models\Photo;
use App\Models\Project;
use App\Studio\Ai\Part;

/** 2. Фото-агент: фотоларды жақсартады және әр кейіпкерге алды/жаны/арты ракурстарын жасайды (Nano Banana). */
class PhotoAgent extends Agent
{
    private const ANGLE_TEXT = [
        'front' => 'FRONT view: the character faces the camera directly, full body from head to knees, arms relaxed.',
        'side' => 'SIDE view: strict 90-degree left profile of the character, full body from head to knees.',
        'back' => 'BACK view: the character seen from directly behind (back of the head, shoulders and back visible), full body from head to knees.',
    ];

    public function key(): string
    {
        return 'photo';
    }

    public function generate(Project $p, Photo $photo): void
    {
        $attempt = $photo->attempts + 1;
        $fix = $photo->feedback ? "\nCORRECTIONS REQUIRED from the reviewer (previous attempt failed): ".$photo->feedback : '';

        if ($photo->kind === 'enhanced') {
            $source = $photo->source;
            $this->log($p, 'Фото #'.$photo->number().' сапасын көтеріп жатырмын (әрекет '.$attempt.')…');
            $parts = [
                Part::text("Enhance this photograph. Increase resolution and sharpness, remove noise, blur and compression artifacts, correct exposure, white balance and skin tones. "
                    ."Keep EXACTLY the same person (identical face, facial features, age, hairstyle, body), the same clothes, pose, composition and background. "
                    ."Do not add, remove or stylize anything. Photorealistic result.".$fix),
                Part::image($source->path, 'Original photo:'),
            ];
            $image = $this->ai->image('photo_enhance', $parts);
            $path = $this->saveImage($p, 'photos', 'enhanced-'.$photo->number(), $image);
        } else {
            $character = $photo->character;
            $label = Photo::ANGLES[$photo->angle] ?? $photo->angle;
            $this->log($p, $character->name.': «'.$label.'» ракурсын жасап жатырмын (әрекет '.$attempt.')…');

            $parts = [Part::text("Create a character reference sheet image of ONE person.\n"
                .self::ANGLE_TEXT[$photo->angle]."\n"
                ."Character: {$character->name}. Appearance: {$character->appearance}\n"
                ."The person MUST be identical to the person in the reference photos: same face, facial features, skin tone, age, hairstyle, body type and the same clothes. "
                ."Plain light-grey studio background, soft even studio lighting, photorealistic, high detail, no text, no watermark.".$fix)];

            foreach ($this->references($character) as $i => $ref) {
                $parts[] = Part::image($ref, 'Reference photo '.($i + 1).' of '.$character->name.':');
            }
            if ($photo->angle !== 'front' && ($front = $character->angleRefs(['front'])->first())) {
                $parts[] = Part::image($front->path, 'Already approved FRONT view of the same character (keep consistent):');
            }
            $image = $this->ai->image('photo_angle', $parts, '3:4');
            $path = $this->saveImage($p, 'photos', 'angle-'.$character->id.'-'.$photo->angle, $image);
        }

        $history = $photo->history ?: [];
        if ($photo->path) {
            $history[] = ['path' => $photo->path, 'review' => $photo->review];
        }
        $photo->forceFill([
            'path' => $path,
            'status' => 'generated',
            'attempts' => $attempt,
            'history' => $history,
        ])->save();

        $this->log($p, $photo->label().' дайын, тексеруге жіберілді.', 'success');
    }

    /** Кейіпкердің ең жақсы референстері: жақсартылған нұсқалар, болмаса түпнұсқалар (ең көбі 4). */
    public function references($character): array
    {
        $originals = $character->originals();
        $paths = [];
        foreach ($originals as $o) {
            $enhanced = Photo::where('source_photo_id', $o->id)->where('kind', 'enhanced')
                ->whereIn('status', ['approved', 'warning'])->whereNotNull('path')->first();
            $paths[] = $enhanced?->path ?? $o->path;
        }
        return array_slice($paths, 0, 4);
    }
}
