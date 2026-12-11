<?php

return [
    'gemini' => [
        'key' => env('GEMINI_API_KEY'),
        'base_url' => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com'),
        // Interactions API нұсқасы (google-genai SDK-дегі GOOGLE_GENAI_API_REVISION)
        'api_revision' => env('GEMINI_API_REVISION', '2026-05-20'),
        // Сценарист, промпт-жазушы, тексерушілер
        'text_model' => env('GEMINI_TEXT_MODEL', 'gemini-3.8-flash'),
        // Видео-тексеруші (бос болса text_model)
        'review_model' => env('GEMINI_REVIEW_MODEL'),
        // Nano Banana
        'image_model' => env('GEMINI_IMAGE_MODEL', 'gemini-3.1-flash-image'),
        'image_size' => env('GEMINI_IMAGE_SIZE', '2K'),
        // Gemini Omni Flash
        'video_model' => env('GEMINI_VIDEO_MODEL', 'gemini-omni-1.2-flash'),
        'video_delivery' => env('GEMINI_VIDEO_DELIVERY', 'uri'),
        'video_timeout' => (int) env('GEMINI_VIDEO_TIMEOUT', 1500),
        // true — видео background режимінде жасалып, дайын болғанша сұралады (ұсынылады)
        'video_background' => (bool) env('GEMINI_VIDEO_BACKGROUND', true),
        // Background нәтижесін сұрау аралығы (секунд)
        'poll_interval' => (int) env('GEMINI_POLL_INTERVAL', 10),
    ],
];
