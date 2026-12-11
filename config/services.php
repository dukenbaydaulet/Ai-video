<?php

return [
    'openai' => [
        'key' => env('OPENAI_API_KEY'),
        'organization' => env('OPENAI_ORGANIZATION'),
        'base_url' => env('OPENAI_BASE_URL', 'https://api.openai.com'),
        // Сценарист, фото- және промпт-тексерушілер, промпт-жазушы (Responses API)
        'text_model' => env('OPENAI_TEXT_MODEL', 'gpt-6.2-sol'),
        // Бос болса — модельдің әдепкі мәні (low | medium | high)
        'reasoning_effort' => env('OPENAI_REASONING_EFFORT'),
        // Фото жақсарту, ракурстар және бастапқы кадр (Images API)
        'image_model' => env('OPENAI_IMAGE_MODEL', 'gpt-image-2.6-sunburst'),
        // low | medium | high | auto (бос болса — auto)
        'image_quality' => env('OPENAI_IMAGE_QUALITY', 'high'),
    ],
];
