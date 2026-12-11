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
                'configured' => (bool) config('services.openai.key'),
                'missing' => config('services.openai.key') ? [] : ['OPENAI_API_KEY'],
                'fake' => (bool) config('studio.fake'),
                'models' => [
                    'text' => config('services.openai.text_model'),
                    'image' => config('services.openai.image_model'),
                ],
            ],
        ]);
    }
}
