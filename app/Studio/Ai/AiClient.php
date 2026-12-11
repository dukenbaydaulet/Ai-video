<?php

namespace App\Studio\Ai;

/**
 * AI провайдерінің ортақ интерфейсі.
 *
 * $parts — Part::text() / Part::image() элементтерінің тізімі.
 */
interface AiClient
{
    /** Мәтіндік/визуалды талдау: мәтін қайтарады. */
    public function text(string $task, array $parts): string;

    /** Сурет жасау немесе өңдеу (OpenAI gpt-image немесе Gemini Nano Banana). ['data' => bytes, 'mime' => string] қайтарады. */
    public function image(string $task, array $parts, ?string $aspectRatio = null): array;

    /** Видео жасау (тек Gemini Omni Flash). Видео файлын $targetAbsPath жолына жазады. */
    public function video(string $task, array $parts, array $options, string $targetAbsPath): void;

    /** Видеоны қарап шығу: видео + қосымша бөліктер, мәтін қайтарады. */
    public function reviewVideo(string $task, string $videoAbsPath, array $parts): string;
}
