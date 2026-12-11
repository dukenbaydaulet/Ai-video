<?php

namespace App\Studio\Ai;

/**
 * Әр мүмкіндікті өз провайдеріне жібереді (config/studio.php → providers):
 * мәтін мен сурет — OpenAI, видео мен видеоны тексеру — Gemini (OpenAI-да видео API жоқ).
 */
class RoutedClient implements AiClient
{
    /** @var array<string, AiClient> */
    private array $clients = [];

    public function text(string $task, array $parts): string
    {
        return $this->for('text')->text($task, $parts);
    }

    public function image(string $task, array $parts, ?string $aspectRatio = null): array
    {
        return $this->for('image')->image($task, $parts, $aspectRatio);
    }

    public function video(string $task, array $parts, array $options, string $targetAbsPath): void
    {
        $this->for('video')->video($task, $parts, $options, $targetAbsPath);
    }

    public function reviewVideo(string $task, string $videoAbsPath, array $parts): string
    {
        return $this->for('video_review')->reviewVideo($task, $videoAbsPath, $parts);
    }

    public static function provider(string $capability): string
    {
        $default = in_array($capability, ['video', 'video_review'], true) ? 'gemini' : 'openai';
        return strtolower((string) (config('studio.providers.'.$capability) ?: $default));
    }

    private function for(string $capability): AiClient
    {
        $name = self::provider($capability);
        return $this->clients[$name] ??= match ($name) {
            'openai' => new OpenAiClient(),
            'gemini' => new GeminiClient(),
            default => throw new \RuntimeException('Белгісіз AI провайдері: '.$name.' (openai немесе gemini болуы керек).'),
        };
    }
}
