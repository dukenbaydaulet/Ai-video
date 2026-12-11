<?php

namespace App\Studio\Ai;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Gemini Interactions API клиенті (POST /v1beta/interactions).
 *  - мәтін/көру:   services.gemini.text_model
 *  - сурет:        services.gemini.image_model  (Nano Banana)
 *  - видео:        services.gemini.video_model  (Gemini Omni Flash)
 */
class GeminiClient implements AiClient
{
    private string $base;

    public function __construct()
    {
        $this->base = rtrim((string) config('services.gemini.base_url'), '/');
        if (! config('services.gemini.key')) {
            throw new \RuntimeException('GEMINI_API_KEY .env файлында көрсетілмеген.');
        }
    }

    public function text(string $task, array $parts): string
    {
        $json = $this->interact([
            'model' => config('services.gemini.text_model'),
            'input' => Part::toApi($parts),
            'store' => false,
        ], 300);

        $text = collect($this->contents($json))->where('type', 'text')->pluck('text')->filter()->implode("\n");
        if (trim($text) === '') {
            throw new \RuntimeException('Модель бос мәтін қайтарды ('.$task.').');
        }
        return $text;
    }

    public function image(string $task, array $parts, ?string $aspectRatio = null): array
    {
        $format = ['type' => 'image'];
        if ($aspectRatio) {
            $format['aspect_ratio'] = $aspectRatio;
        }
        if ($size = config('services.gemini.image_size')) {
            $format['image_size'] = $size;
        }

        $json = $this->interact([
            'model' => config('services.gemini.image_model'),
            'input' => Part::toApi($parts),
            'store' => false,
            'response_format' => $format,
        ], 420);

        foreach ($this->contents($json) as $c) {
            if (($c['type'] ?? '') === 'image' && ! empty($c['data'])) {
                return ['data' => base64_decode($c['data']), 'mime' => $c['mime_type'] ?? 'image/png'];
            }
        }
        $text = collect($this->contents($json))->where('type', 'text')->pluck('text')->implode(' ');
        throw new \RuntimeException('Модель сурет қайтармады'.($text ? ': '.mb_substr($text, 0, 300) : '.'));
    }

    public function video(string $task, array $parts, array $options, string $targetAbsPath): void
    {
        $delivery = config('services.gemini.video_delivery', 'uri');
        $format = array_filter([
            'type' => 'video',
            'aspect_ratio' => $options['aspect_ratio'] ?? '16:9',
            'resolution' => $options['resolution'] ?? '720p',
            'duration' => max(3, min(15, (int) ($options['duration'] ?? 8))).'s',
            'delivery' => $delivery === 'uri' ? 'uri' : null,
        ]);

        $json = $this->interact([
            'model' => config('services.gemini.video_model'),
            'input' => Part::toApi($parts),
            'store' => $delivery === 'uri',
            'response_format' => $format,
        ], (int) config('services.gemini.video_timeout', 1500));

        foreach ($this->contents($json) as $c) {
            if (($c['type'] ?? '') !== 'video') {
                continue;
            }
            if (! empty($c['data'])) {
                file_put_contents($targetAbsPath, base64_decode($c['data']));
                return;
            }
            if (! empty($c['uri'])) {
                $this->downloadFile($c['uri'], $targetAbsPath);
                return;
            }
        }
        $text = collect($this->contents($json))->where('type', 'text')->pluck('text')->implode(' ');
        throw new \RuntimeException('Модель видео қайтармады'.($text ? ': '.mb_substr($text, 0, 400) : '.'));
    }

    public function reviewVideo(string $task, string $videoAbsPath, array $parts): string
    {
        $size = filesize($videoAbsPath);
        if ($size <= 14 * 1024 * 1024) {
            $video = ['type' => 'video', 'data' => base64_encode(file_get_contents($videoAbsPath)), 'mime_type' => 'video/mp4'];
        } else {
            $video = ['type' => 'video', 'uri' => $this->uploadFile($videoAbsPath, 'video/mp4'), 'mime_type' => 'video/mp4'];
        }

        $json = $this->interact([
            'model' => config('services.gemini.review_model') ?: config('services.gemini.text_model'),
            'input' => array_merge([$video], Part::toApi($parts)),
            'store' => false,
        ], 420);

        $text = collect($this->contents($json))->where('type', 'text')->pluck('text')->filter()->implode("\n");
        if (trim($text) === '') {
            throw new \RuntimeException('Видео-тексеруші бос жауап қайтарды.');
        }
        return $text;
    }

    // ---------------------------------------------------------------- HTTP

    private function http(int $timeout): PendingRequest
    {
        $headers = ['x-goog-api-key' => config('services.gemini.key')];
        if ($rev = config('services.gemini.api_revision')) {
            $headers['Api-Revision'] = $rev;
        }

        return Http::withHeaders($headers)
            ->acceptJson()
            ->connectTimeout(30)
            ->timeout($timeout)
            ->retry(4, fn (int $attempt) => $attempt * 20000, function ($e) {
                if ($e instanceof ConnectionException) {
                    return true;
                }
                if ($e instanceof RequestException) {
                    return in_array($e->response->status(), [429, 500, 502, 503, 504], true);
                }
                return false;
            }, throw: false);
    }

    private function interact(array $body, int $timeout): array
    {
        $response = $this->http($timeout)->post($this->base.'/v1beta/interactions', $body);
        $json = $this->check($response);

        // Ұзақ (background) жауап болса — дайын болғанша сұрап тұрамыз.
        $deadline = time() + $timeout;
        while (in_array($json['status'] ?? 'completed', ['in_progress', 'queued', 'running', 'pending'], true)) {
            if (time() > $deadline || empty($json['id'])) {
                throw new \RuntimeException('Gemini жауабы уақытында дайын болмады.');
            }
            sleep(10);
            $json = $this->check($this->http(120)->get($this->base.'/v1beta/interactions/'.$json['id']));
        }

        $status = $json['status'] ?? 'completed';
        if (in_array($status, ['failed', 'cancelled', 'incomplete'], true)) {
            $msg = data_get($json, 'error.message') ?? data_get($json, 'status_details') ?? $status;
            throw new \RuntimeException('Gemini тапсырмасы аяқталмады: '.(is_string($msg) ? $msg : json_encode($msg, JSON_UNESCAPED_UNICODE)));
        }

        return $json;
    }

    private function check(Response $response): array
    {
        if ($response->failed()) {
            $msg = data_get($response->json(), 'error.message') ?? mb_substr($response->body(), 0, 500);
            throw new \RuntimeException('Gemini API қатесі ('.$response->status().'): '.$msg);
        }
        $json = $response->json();
        if (! is_array($json)) {
            throw new \RuntimeException('Gemini API түсініксіз жауап қайтарды.');
        }
        return $json;
    }

    /** Жауаптан модельдің шығыс бөліктерін жинау (steps[] / outputs[] / candidates[] пішіндері). */
    private function contents(array $json): array
    {
        $items = [];
        foreach ($json['steps'] ?? [] as $step) {
            if (($step['type'] ?? '') === 'model_output') {
                foreach ($step['content'] ?? [] as $c) {
                    $items[] = $c;
                }
            }
        }
        if (! $items) {
            foreach ($json['outputs'] ?? [] as $c) {
                if (($c['type'] ?? '') !== 'thought') {
                    $items[] = $c;
                }
            }
        }
        if (! $items) {
            foreach (data_get($json, 'candidates.0.content.parts', []) as $p) {
                if (isset($p['text'])) {
                    $items[] = ['type' => 'text', 'text' => $p['text']];
                } elseif (isset($p['inlineData'])) {
                    $mime = $p['inlineData']['mimeType'] ?? '';
                    $items[] = ['type' => str_starts_with($mime, 'video') ? 'video' : 'image', 'data' => $p['inlineData']['data'], 'mime_type' => $mime];
                }
            }
        }
        return $items;
    }

    // ---------------------------------------------------------------- Files API

    private function fileName(string $uri): string
    {
        if (preg_match('~files/([A-Za-z0-9_\-]+)~', $uri, $m)) {
            return 'files/'.$m[1];
        }
        throw new \RuntimeException('Видео сілтемесі түсініксіз: '.$uri);
    }

    private function waitActive(string $name): void
    {
        $deadline = time() + 600;
        while (true) {
            $file = $this->check($this->http(60)->get($this->base.'/v1beta/'.$name));
            $state = $file['state'] ?? data_get($file, 'file.state', 'ACTIVE');
            if ($state === 'ACTIVE') {
                return;
            }
            if ($state === 'FAILED') {
                throw new \RuntimeException('Gemini файлы өңделмеді (FAILED).');
            }
            if (time() > $deadline) {
                throw new \RuntimeException('Gemini файлы уақытында дайын болмады.');
            }
            sleep(5);
        }
    }

    private function downloadFile(string $uri, string $target): void
    {
        $name = $this->fileName($uri);
        $this->waitActive($name);

        $url = $this->base.'/v1beta/'.$name.':download?alt=media&key='.urlencode((string) config('services.gemini.key'));
        $response = Http::withHeaders(['x-goog-api-key' => config('services.gemini.key')])
            ->timeout(600)->retry(3, 10000, throw: false)
            ->withOptions(['sink' => $target])->get($url);

        if ($response->failed() || ! is_file($target) || filesize($target) < 1000) {
            @unlink($target);
            throw new \RuntimeException('Видеоны жүктеп алу сәтсіз аяқталды ('.$response->status().').');
        }
    }

    private function uploadFile(string $path, string $mime): string
    {
        $start = $this->http(60)->withHeaders([
            'X-Goog-Upload-Protocol' => 'resumable',
            'X-Goog-Upload-Command' => 'start',
            'X-Goog-Upload-Header-Content-Length' => (string) filesize($path),
            'X-Goog-Upload-Header-Content-Type' => $mime,
        ])->post($this->base.'/upload/v1beta/files', ['file' => ['display_name' => basename($path)]]);

        $uploadUrl = $start->header('x-goog-upload-url');
        if ($start->failed() || ! $uploadUrl) {
            throw new \RuntimeException('Files API: жүктеу басталмады ('.$start->status().').');
        }

        $done = Http::withHeaders([
            'X-Goog-Upload-Offset' => '0',
            'X-Goog-Upload-Command' => 'upload, finalize',
        ])->timeout(600)->withBody(file_get_contents($path), $mime)->post($uploadUrl);

        $file = $this->check($done);
        $name = data_get($file, 'file.name');
        $uri = data_get($file, 'file.uri');
        if (! $name || ! $uri) {
            throw new \RuntimeException('Files API: файл туралы ақпарат жоқ.');
        }
        $this->waitActive($name);
        return $uri;
    }
}
