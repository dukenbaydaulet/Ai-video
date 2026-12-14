<?php

namespace App\Providers;

use App\Studio\Ai\AiClient;
use App\Studio\Ai\FakeClient;
use App\Studio\Ai\OpenAiClient;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Gate;
use App\Models\User;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(AiClient::class, fn () => config('studio.fake') ? new FakeClient() : new OpenAiClient());
    }

    public function boot(): void
    {
        Gate::define('manage-users', fn (User $user): bool => $user->is_admin);
        // OSPanel-дегі PHP-де CA сертификаттары жиі қосылмаған: HTTPS үшін жобадағы жинақты қолданамыз.
        $ca = env('HTTP_CA_BUNDLE') ?: storage_path('cacert.pem');
        if (is_file($ca)) {
            Http::globalOptions(['verify' => $ca]);
        }
    }
}
