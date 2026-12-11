<?php

namespace App\Studio\Ai;

use Illuminate\Support\Facades\Storage;

final class Part
{
    public static function text(string $text): array
    {
        return ['type' => 'text', 'text' => $text];
    }

    /** $path — local диск ішіндегі салыстырмалы жол. $label суреттің алдына мәтін ретінде қосылады. */
    public static function image(string $path, ?string $label = null): array
    {
        return ['type' => 'image', 'path' => $path, 'label' => $label];
    }

    /** Бөліктерді Interactions API форматына айналдыру. */
    public static function toApi(array $parts): array
    {
        $out = [];
        foreach ($parts as $p) {
            if ($p['type'] === 'text') {
                $out[] = ['type' => 'text', 'text' => $p['text']];
                continue;
            }
            if (! empty($p['label'])) {
                $out[] = ['type' => 'text', 'text' => $p['label']];
            }
            $out[] = [
                'type' => 'image',
                'data' => base64_encode(Storage::get($p['path'])),
                'mime_type' => Storage::mimeType($p['path']) ?: 'image/jpeg',
            ];
        }
        return $out;
    }

    /** Модель жауабынан JSON объектісін бөліп алу (```json ... ``` қоршауларын да түсінеді). */
    public static function json(string $text): array
    {
        $t = trim($text);
        if (preg_match('/```(?:json)?\s*(.+?)```/is', $t, $m)) {
            $t = trim($m[1]);
        }
        $data = json_decode($t, true);
        if (! is_array($data)) {
            $start = strpos($t, '{');
            $end = strrpos($t, '}');
            if ($start !== false && $end > $start) {
                $data = json_decode(substr($t, $start, $end - $start + 1), true);
            }
        }
        if (! is_array($data)) {
            throw new \RuntimeException('AI жауабынан JSON оқылмады: '.mb_substr($text, 0, 300));
        }
        return $data;
    }
}
