<?php

namespace App\Http\Middleware;

use App\Studio\Ai\RoutedClient;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function share(Request $request): array
    {
        return array_merge(parent::share($request), [
            'flash' => fn () => ['success' => $request->session()->get('success')],
            'studio' => function () {
                $providers = collect(['text', 'image', 'video', 'video_review'])
                    ->mapWithKeys(fn ($c) => [$c => RoutedClient::provider($c)]);
                $envKey = ['openai' => 'OPENAI_API_KEY', 'gemini' => 'GEMINI_API_KEY'];
                $missing = $providers->unique()->values()
                    ->filter(fn ($name) => ! config('services.'.$name.'.key'))
                    ->map(fn ($name) => $envKey[$name] ?? strtoupper($name).'_API_KEY')
                    ->values()->all();
                $model = fn ($capability, $key) => config('services.'.$providers[$capability].'.'.$key);

                return [
                    'configured' => ! $missing,
                    'missing' => $missing,
                    'fake' => (bool) config('studio.fake'),
                    'providers' => $providers->unique()->values()->all(),
                    'models' => [
                        'text' => $model('text', 'text_model'),
                        'image' => $model('image', 'image_model'),
                        'video' => $model('video', 'video_model'),
                    ],
                ];
            },
        ]);
    }
}
