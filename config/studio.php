<?php

return [
    // true болса — API кілтінсіз демо-режим (жалған суреттер мен видео).
    'fake' => (bool) env('STUDIO_FAKE_AI', false),
    'fake_delay' => (float) env('STUDIO_FAKE_DELAY', 1.5),

    // Әр мүмкіндіктің провайдері: openai немесе gemini.
    // OpenAI-да видео жасау және видеоны қарау жоқ, сондықтан video және video_review — gemini.
    'providers' => [
        'text' => env('STUDIO_TEXT_PROVIDER', 'openai'),
        'image' => env('STUDIO_IMAGE_PROVIDER', 'openai'),
        'video' => env('STUDIO_VIDEO_PROVIDER', 'gemini'),
        'video_review' => env('STUDIO_VIDEO_REVIEW_PROVIDER', 'gemini'),
    ],

    'max_scenes' => (int) env('STUDIO_MAX_SCENES', 12),
    'photo_max_attempts' => (int) env('STUDIO_PHOTO_MAX_ATTEMPTS', 3),
    'frame_max_attempts' => (int) env('STUDIO_FRAME_MAX_ATTEMPTS', 2),
    'video_max_attempts' => (int) env('STUDIO_VIDEO_MAX_ATTEMPTS', 3),
    'pass_score' => (int) env('STUDIO_PASS_SCORE', 70),
    'max_step_failures' => (int) env('STUDIO_MAX_STEP_FAILURES', 3),
];
