<?php

namespace App\Providers;

use App\Studio\Ai\AiClient;
use App\Studio\Ai\FakeClient;
use App\Studio\Ai\RoutedClient;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(AiClient::class, fn () => config('studio.fake') ? new FakeClient() : new RoutedClient());
    }

    public function boot(): void
    {
        // OSPanel-дегі PHP-де CA сертификаттары жиі қосылмаған: HTTPS үшін жобадағы жинақты қолданамыз.
        $ca = env('HTTP_CA_BUNDLE') ?: storage_path('cacert.pem');
        if (is_file($ca)) {
            Http::globalOptions(['verify' => $ca]);
        }
    }
}
