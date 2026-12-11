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
            'studio' => fn () => [
                'configured' => (bool) config('services.gemini.key'),
                'fake' => (bool) config('studio.fake'),
                'models' => [
                    'text' => config('services.gemini.text_model'),
                    'image' => config('services.gemini.image_model'),
                    'video' => config('services.gemini.video_model'),
                ],
            ],
        ]);
    }
}
