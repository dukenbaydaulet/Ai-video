<?php

return [
    'gemini' => [
        'key' => env('GEMINI_API_KEY'),
        'base_url' => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com'),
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
    ],
];
