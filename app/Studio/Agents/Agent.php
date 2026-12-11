<?php

namespace App\Studio\Agents;

use App\Models\Project;
use App\Studio\Ai\AiClient;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

abstract class Agent
{
    public const NAMES = [
        'screenwriter' => 'Сценарист',
        'photo' => 'Фото-агент',
        'photo_review' => 'Фото-тексеруші',
        'prompt' => 'Промпт-жазушы',
        'prompt_review' => 'Промпт-тексеруші',
        'video' => 'Видео-агент',
        'video_review' => 'Видео-тексеруші',
    ];

    public function __construct(protected AiClient $ai)
    {
    }

    /** Агенттің кілті (журнал мен UI үшін). */
    abstract public function key(): string;

    protected function log(Project $p, string $msg, string $level = 'info', ?int $sceneId = null): void
    {
        $p->log($this->key(), $msg, $level, $sceneId);
    }

    /** Жасалған суретті жоба қалтасына сақтап, жолын қайтарады. */
    protected function saveImage(Project $p, string $sub, string $prefix, array $image): string
    {
        $ext = match ($image['mime'] ?? '') {
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => 'jpg',
        };
        $path = $p->dir($sub).'/'.$prefix.'-'.now()->format('His').'-'.Str::random(5).'.'.$ext;
        Storage::put($path, $image['data']);
        return $path;
    }

    protected static function bool(mixed $v, bool $default = false): bool
    {
        if (is_bool($v)) {
            return $v;
        }
        if (is_string($v)) {
            return in_array(strtolower($v), ['true', 'yes', '1', 'иә'], true);
        }
        return $v === null ? $default : (bool) $v;
    }

    /** Тексерушінің ұпайы: жоқ болса шешіміне қарай 100 немесе 0. */
    protected static function score(array $r, bool $approved): int
    {
        if (! isset($r['score']) || ! is_numeric($r['score'])) {
            return $approved ? 100 : 0;
        }
        $score = (float) $r['score'];
        if ($score > 0 && $score <= 1) {
            $score *= 100; // 0..1 шкаласы
        }
        return (int) max(0, min(100, round($score)));
    }

    protected static function list(mixed $v): array
    {
        if (is_string($v)) {
            return trim($v) === '' ? [] : [$v];
        }
        return array_values(array_filter(array_map(fn ($x) => is_string($x) ? trim($x) : json_encode($x, JSON_UNESCAPED_UNICODE), (array) $v)));
    }
}
