<?php

return [
    // true болса — API кілтінсіз демо-режим (жалған суреттер мен видео).
    'fake' => (bool) env('STUDIO_FAKE_AI', false),
    'fake_delay' => (float) env('STUDIO_FAKE_DELAY', 1.5),

    'max_scenes' => (int) env('STUDIO_MAX_SCENES', 12),
    'photo_max_attempts' => (int) env('STUDIO_PHOTO_MAX_ATTEMPTS', 3),
    'frame_max_attempts' => (int) env('STUDIO_FRAME_MAX_ATTEMPTS', 2),
    'pass_score' => (int) env('STUDIO_PASS_SCORE', 70),
    'max_step_failures' => (int) env('STUDIO_MAX_STEP_FAILURES', 3),

    // Жоба жұмыс істеп тұрғанда worker жоқ болса, веб-сервер оны өзі іске қосады.
    'auto_worker' => (bool) env('STUDIO_AUTO_WORKER', true),
    // Консольдік PHP жолы (бос болса — автоматты түрде анықталады).
    'php_binary' => env('STUDIO_PHP_BINARY'),

    // Фото көп болғанда: әр кейіпкердің ең жақсы осынша фотосы ғана жақсартылып, референс ретінде қолданылады.
    'refs_per_character' => (int) env('STUDIO_REFS_PER_CHARACTER', 6),
    // Ракурс суретін (алды/жаны/арты) жасағанда берілетін нақты фото саны.
    'refs_per_sheet' => (int) env('STUDIO_REFS_PER_SHEET', 8),
    // Кадр суретін жасағанда әр кейіпкерден берілетін нақты фото саны (ракурс суреттерінен бөлек).
    'refs_per_frame' => (int) env('STUDIO_REFS_PER_FRAME', 3),

    // Шығын есебі: 1 млн токеннің бағасы (USD). Нақты бағаны https://platform.openai.com/docs/pricing бетінен тексеріп, .env-те түзетіңіз.
    'prices' => [
        'text' => [
            'input' => (float) env('PRICE_TEXT_INPUT', 2.00),
            'cached' => (float) env('PRICE_TEXT_CACHED', 0.10),
            'output' => (float) env('PRICE_TEXT_OUTPUT', 10.00),
        ],
        'image' => [
            'text_input' => (float) env('PRICE_IMAGE_TEXT_INPUT', 5.00),
            'image_input' => (float) env('PRICE_IMAGE_IMAGE_INPUT', 8.00),
            'output' => (float) env('PRICE_IMAGE_OUTPUT', 32.00),
        ],
        // Теңгеге шамамен аудару үшін доллар бағамы.
        'usd_kzt' => (float) env('PRICE_USD_KZT', 500),
    ],
];
