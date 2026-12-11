<?php

namespace App\Studio\Ai;

use Illuminate\Support\Facades\Storage;

/**
 * Демо-режим (STUDIO_FAKE_AI=true): API кілтінсіз бүкіл конвейерді көрсету үшін.
 * Мәтіндер шаблоннан, суреттер GD арқылы, видео resources/demo/demo.mp4 файлынан алынады.
 * Кейбір тексерулер әдейі бірінші әрекетте "қате" табады — қайта жасау циклін көрсету үшін.
 */
class FakeClient implements AiClient
{
    public function text(string $task, array $parts): string
    {
        $this->pause();
        $all = collect($parts)->where('type', 'text')->pluck('text')->implode("\n");

        return json_encode(match ($task) {
            'screenwriter' => $this->screenplay($all, collect($parts)->where('type', 'image')->count()),
            'photo_review' => $this->photoReview($all),
            'prompt_write' => $this->promptWrite($all),
            'prompt_review' => [
                'approved' => true,
                'issues' => [],
                'fixed_prompt' => '',
                'frame_ok' => true,
                'frame_fix' => '',
                'summary' => 'Промпт кадр мазмұнына сай, кейіпкер сипаттамасы толық.',
            ],
            default => ['text' => 'demo'],
        }, JSON_UNESCAPED_UNICODE);
    }

    public function image(string $task, array $parts, ?string $aspectRatio = null): array
    {
        $this->pause();
        [$w, $h] = match ($aspectRatio) {
            '16:9' => [1280, 720],
            '9:16' => [720, 1280],
            '3:4' => [768, 1024],
            default => [1024, 1024],
        };
        $all = collect($parts)->where('type', 'text')->pluck('text')->implode("\n");
        $img = imagecreatetruecolor($w, $h);
        $palette = ['photo_enhance' => [40, 70, 110], 'photo_angle' => [70, 40, 100], 'frame' => [20, 90, 80]];
        [$r, $g, $b] = $palette[$task] ?? [60, 60, 60];
        for ($y = 0; $y < $h; $y++) {
            $k = $y / $h;
            imageline($img, 0, $y, $w, $y, imagecolorallocate($img, (int) ($r * (1 - $k) + 10), (int) ($g * (1 - $k) + 10), (int) ($b * (1 - $k) + 20)));
        }

        $ref = collect($parts)->firstWhere('type', 'image');
        if ($ref && ($src = @imagecreatefromstring(Storage::get($ref['path'])))) {
            if (str_contains($all, 'BACK view')) {
                imagefilter($src, IMG_FILTER_BRIGHTNESS, -90);
                imageflip($src, IMG_FLIP_HORIZONTAL);
            } elseif (str_contains($all, 'SIDE view')) {
                imagefilter($src, IMG_FILTER_GRAYSCALE);
            } elseif ($task === 'photo_enhance') {
                imagefilter($src, IMG_FILTER_CONTRAST, -15);
                imagefilter($src, IMG_FILTER_SMOOTH, 6);
            }
            $sw = imagesx($src);
            $sh = imagesy($src);
            $scale = min(($w * 0.8) / $sw, ($h * 0.75) / $sh);
            $dw = (int) ($sw * $scale);
            $dh = (int) ($sh * $scale);
            imagecopyresampled($img, $src, (int) (($w - $dw) / 2), (int) (($h - $dh) / 2), 0, 0, $dw, $dh, $sw, $sh);
            imagedestroy($src);
        }

        $label = match (true) {
            str_contains($all, 'FRONT view') => 'DEMO: FRONT VIEW',
            str_contains($all, 'SIDE view') => 'DEMO: SIDE VIEW',
            str_contains($all, 'BACK view') => 'DEMO: BACK VIEW',
            $task === 'frame' => 'DEMO: START FRAME',
            default => 'DEMO: ENHANCED PHOTO',
        };
        $white = imagecolorallocate($img, 255, 255, 255);
        imagefilledrectangle($img, 0, $h - 44, $w, $h, imagecolorallocatealpha($img, 0, 0, 0, 50));
        imagestring($img, 5, 16, $h - 32, $label, $white);

        ob_start();
        imagejpeg($img, null, 88);
        $data = ob_get_clean();
        imagedestroy($img);

        return ['data' => $data, 'mime' => 'image/jpeg'];
    }

    public function video(string $task, array $parts, array $options, string $targetAbsPath): void
    {
        $this->pause(2);
        $demo = resource_path('demo/demo.mp4');
        if (! is_file($demo)) {
            throw new \RuntimeException('Демо видео табылмады: resources/demo/demo.mp4');
        }
        copy($demo, $targetAbsPath);
    }

    public function reviewVideo(string $task, string $videoAbsPath, array $parts): string
    {
        $this->pause();
        $all = collect($parts)->where('type', 'text')->pluck('text')->implode("\n");
        $fail = str_contains($all, 'Scene #2') && str_contains($all, 'Attempt: 1');

        return json_encode($fail ? [
            'approved' => false,
            'score' => 52,
            'issues' => ['Кейіпкердің шаш үлгісі референстен өзгеше', 'Камера қозғалысы промптта жазылғандай баяу емес'],
            'fix_instructions' => 'Keep the exact hairstyle from the reference images. Use a slow, steady dolly-in camera move.',
            'summary' => 'Демо: бірінші нұсқада сәйкессіздік табылды, қайта жасау керек.',
        ] : [
            'approved' => true,
            'score' => 88,
            'issues' => [],
            'fix_instructions' => '',
            'summary' => 'Демо: видео промптқа және кейіпкерге сай.',
        ], JSON_UNESCAPED_UNICODE);
    }

    // ------------------------------------------------------------------

    private function pause(int $mult = 1): void
    {
        $s = (float) config('studio.fake_delay', 1.5) * $mult;
        if ($s > 0) {
            usleep((int) ($s * 1_000_000));
        }
    }

    private function screenplay(string $all, int $photoCount): array
    {
        $script = trim(preg_match('/=== USER SCRIPT ===\s*(.+?)\s*=== END USER SCRIPT ===/s', $all, $m) ? $m[1] : 'Қысқа оқиға.');
        $sentences = array_values(array_filter(array_map('trim', preg_split('/(?<=[.!?])\s+/u', $script))));
        if (count($sentences) < 2) {
            $sentences = [$script, 'Оқиғаның шешімі: кейіпкер жымиып, алға қарайды.'];
        }
        $sentences = array_slice($sentences, 0, 4);

        $twoChars = $photoCount >= 2;
        $half = max(1, (int) ceil($photoCount / 2));
        $characters = [[
            'name' => 'Айгерім',
            'description' => 'Басты кейіпкер, жүзі ашық, сабырлы мінезді.',
            'appearance' => 'Young woman, shoulder-length dark hair, warm brown eyes, casual beige coat.',
            'photos' => range(1, max(1, $twoChars ? $half : $photoCount)),
        ]];
        if ($twoChars) {
            $characters[] = [
                'name' => 'Ерлан',
                'description' => 'Екінші кейіпкер, көмекші дос.',
                'appearance' => 'Young man, short black hair, light stubble, dark green jacket.',
                'photos' => range($half + 1, $photoCount),
            ];
        }
        $names = array_column($characters, 'name');

        $scenes = [];
        foreach ($sentences as $i => $s) {
            $scenes[] = [
                'number' => $i + 1,
                'title' => 'Кадр '.($i + 1),
                'description' => $s,
                'action' => $s,
                'dialogue' => $i === 0 ? 'Айгерім: «Бүгін бәрі басқаша болады.»' : '',
                'camera' => ['Жалпы план, баяу жақындау', 'Орта план, қолдан түсірілген камера', 'Ірі план', 'Кең план, камера жоғары көтеріледі'][$i % 4],
                'location' => 'Алматы көшесі, кешкі жарық',
                'characters' => $i % 2 === 0 ? [$names[0]] : $names,
                'duration' => 8,
            ];
        }

        return [
            'title' => 'Демо фильм',
            'logline' => 'Демо-режимде жасалған қысқа оқиға.',
            'style' => 'Cinematic, warm golden-hour light, shallow depth of field, 35mm film look',
            'expanded_script' => "ТОЛЫҚТЫРЫЛҒАН СЦЕНАРИЙ (демо)\n\n".implode("\n\n", array_map(fn ($s, $i) => 'КАДР '.($i + 1).". ".$s, $sentences, array_keys($sentences))),
            'characters' => $characters,
            'scenes' => $scenes,
        ];
    }

    private function photoReview(string $all): array
    {
        $fail = str_contains($all, 'BACK view') && str_contains($all, 'Attempt: 1');

        return $fail ? [
            'same_person' => true,
            'quality_ok' => false,
            'angle_ok' => false,
            'score' => 55,
            'issues' => ['Арты ракурсы толық емес — иық пен шаш көрінбейді'],
            'fix_instructions' => 'Show the full back of the head and shoulders, keep the same hairstyle and clothing.',
            'summary' => 'Демо: бірінші әрекет сәтсіз, қайта жасалады.',
        ] : [
            'same_person' => true,
            'quality_ok' => true,
            'angle_ok' => true,
            'score' => 86,
            'issues' => [],
            'fix_instructions' => '',
            'summary' => 'Демо: түпнұсқаға ұқсас, сапасы жақсы.',
        ];
    }

    private function promptWrite(string $all): array
    {
        preg_match('/Scene #(\d+)/', $all, $m);
        $n = $m[1] ?? '1';

        return [
            'video_prompt' => "Cinematic shot, scene $n. The character from the reference images walks slowly along a city street at golden hour, "
                .'warm backlight, shallow depth of field, slow dolly-in camera, natural ambient city sounds, soft footsteps. '
                .'Photorealistic, consistent face, hairstyle and clothing with the reference images.',
            'frame_description' => "Opening frame of scene $n: medium shot of the character on a city street at golden hour, looking ahead, warm light, 35mm film look.",
            'notes' => 'Демо промпт.',
        ];
    }
}
