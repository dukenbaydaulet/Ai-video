<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function share(Request $request): array
    {
        return array_merge(parent::share($request), [
            'flash' => fn () => ['success' => $request->session()->get('success')],
            'isAdmin' => fn () => (bool) $request->user()?->is_admin,
            'studio' => fn () => $request->user() ? [
                'configured' => (bool) config('services.openai.key'),
                'missing' => config('services.openai.key') ? [] : ['OPENAI_API_KEY'],
                'fake' => (bool) config('studio.fake'),
                // Барлық жоба бойынша OpenAI шығыны (жоғарғы панельде).
                'usage' => rescue(fn () => \App\Studio\Usage::summary(), null, false),
                'models' => [
                    'text' => config('services.openai.text_model'),
                    'image' => config('services.openai.image_model'),
                ],
            ] : null,
        ]);
    }
}
