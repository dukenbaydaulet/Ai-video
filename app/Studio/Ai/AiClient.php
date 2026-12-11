<?php

namespace App\Studio\Ai;

/**
 * AI провайдерінің ортақ интерфейсі (OpenAI немесе демо-клиент). Видео жасалмайды:
 * конвейер әр кадрдың бастапқы суреті мен видео промптымен аяқталады.
 *
 * $parts — Part::text() / Part::image() элементтерінің тізімі.
 */
interface AiClient
{
    /** Мәтіндік/визуалды талдау: мәтін қайтарады. */
    public function text(string $task, array $parts): string;

    /** Сурет жасау немесе өңдеу (OpenAI gpt-image). ['data' => bytes, 'mime' => string] қайтарады. */
    public function image(string $task, array $parts, ?string $aspectRatio = null): array;
}
