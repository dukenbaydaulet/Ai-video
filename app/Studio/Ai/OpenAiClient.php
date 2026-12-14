<?php

namespace App\Studio\Ai;

use App\Studio\Usage;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * OpenAI клиенті.
 *  - мәтін/көру:  POST /v1/responses        (services.openai.text_model)
 *  - сурет:       POST /v1/images/edits     — референс суреттер болса (services.openai.image_model)
 *                 POST /v1/images/generations — суретсіз
 *
 * OpenAI Videos API (Sora) 2026 жылғы 24 қыркүйекте жабылды, сондықтан студия видео жасамайды:
 * әр кадрға бастапқы сурет пен видео промпт дайындалады, видеоны пайдаланушы өзі басқа сервисте жасайды.
 */
class OpenAiClient implements AiClient
{
    private string $base;

    public function __construct()
    {
        $this->base = rtrim((string) config('services.openai.base_url'), '/');
    }

    public function text(string $task, array $parts): string
    {
        // Фото саны шектелмейді: сурет көп болса, сұраныс көлемі 50 МБ шегінен аспауы үшін
        // әр сурет мәтіндік (көру) сұранысқа кішірейтіліп жіберіледі.
        $imageCount = count(array_filter($parts, fn ($p) => $p['type'] === 'image'));
        $maxSide = $imageCount > 40 ? 768 : ($imageCount > 12 ? 1024 : 1536);

        $content = [];
        foreach ($parts as $p) {
            if ($p['type'] === 'text') {
                $content[] = ['type' => 'input_text', 'text' => $p['text']];
                continue;
            }
            if (! empty($p['label'])) {
                $content[] = ['type' => 'input_text', 'text' => $p['label']];
            }
            [$data, $mime] = self::forVision(Storage::get($p['path']), Storage::mimeType($p['path']) ?: 'image/jpeg', $maxSide);
            $content[] = [
                'type' => 'input_image',
                'image_url' => 'data:'.$mime.';base64,'.base64_encode($data),
                'detail' => 'high',
            ];
        }

        $body = [
            'model' => config('services.openai.text_model'),
            'input' => [
                // Барлық агент JSON қайтарады: json_object режимі «JSON» сөзін талап етеді.
                ['role' => 'developer', 'content' => 'Answer with one valid JSON object only, no markdown.'],
                ['role' => 'user', 'content' => $content],
            ],
            'text' => ['format' => ['type' => 'json_object']],
            'store' => false,
        ];
        if ($effort = config('services.openai.reasoning_effort')) {
            $body['reasoning'] = ['effort' => $effort];
        }

        $json = $this->check($this->http(300)->post($this->base.'/v1/responses', $body));
        Usage::text($task, $json['model'] ?? $body['model'], $json['usage'] ?? null);

        $status = $json['status'] ?? 'completed';
        if ($status !== 'completed') {
            $reason = data_get($json, 'incomplete_details.reason') ?? data_get($json, 'error.message') ?? $status;
            throw new \RuntimeException('OpenAI жауабы аяқталмады ('.$task.'): '.$reason);
        }

        $text = $this->outputText($json);
        if (trim($text) === '') {
            $refusal = collect($json['output'] ?? [])->pluck('content')->flatten(1)->where('type', 'refusal')->pluck('refusal')->first();
            throw new \RuntimeException('Модель бос мәтін қайтарды ('.$task.')'.($refusal ? ': '.mb_substr($refusal, 0, 300) : '.'));
        }
        return $text;
    }

    public function image(string $task, array $parts, ?string $aspectRatio = null): array
    {
        // Images API бір промпт қабылдайды: мәтін бөліктерін біріктіріп, суреттерді реті бойынша атаймыз.
        $prompt = [];
        $images = [];
        foreach ($parts as $p) {
            if ($p['type'] === 'text') {
                $prompt[] = $p['text'];
                continue;
            }
            $images[] = $p;
            $n = count($images);
            $prompt[] = 'Input image '.$n.(! empty($p['label']) ? ': '.$p['label'] : '.');
        }
        $prompt = mb_substr(implode("\n", $prompt), 0, 32000);

        $fields = [
            'model' => config('services.openai.image_model'),
            'prompt' => $prompt,
            'size' => self::sizeFor($aspectRatio),
            'output_format' => 'png',
        ];
        if ($quality = config('services.openai.image_quality')) {
            $fields['quality'] = $quality;
        }

        if ($images) {
            // /images/edits: бір сұраныста ең көбі 16 референс сурет.
            $request = $this->http(420)->asMultipart();
            foreach (array_slice($images, 0, 16) as $i => $img) {
                $mime = Storage::mimeType($img['path']) ?: 'image/jpeg';
                $ext = match ($mime) {
                    'image/png' => 'png',
                    'image/webp' => 'webp',
                    default => 'jpg',
                };
                $request = $request->attach('image[]', Storage::get($img['path']), 'image-'.($i + 1).'.'.$ext, ['Content-Type' => $mime]);
            }
            $response = $request->post($this->base.'/v1/images/edits', $fields);
        } else {
            $response = $this->http(420)->post($this->base.'/v1/images/generations', $fields);
        }

        $json = $this->check($response);
        Usage::image($task, $fields['model'], $json['usage'] ?? null);
        $b64 = data_get($json, 'data.0.b64_json');
        if (! $b64) {
            throw new \RuntimeException('OpenAI сурет қайтармады ('.$task.').');
        }
        return ['data' => base64_decode($b64), 'mime' => 'image/png'];
    }

    /** Кадр пішіміне сай сурет өлшемі (екі жағы 16-ға бөлінеді, 1:3…3:1 аралығында). */
    public static function sizeFor(?string $aspectRatio): string
    {
        return match ($aspectRatio) {
            '16:9' => '1536x864',
            '9:16' => '864x1536',
            '4:3' => '1536x1152',
            '3:4' => '1152x1536',
            '3:2' => '1536x1024',
            '2:3' => '1024x1536',
            '1:1' => '1024x1024',
            default => 'auto',
        };
    }

    // ---------------------------------------------------------------- HTTP

    private function http(int $timeout): PendingRequest
    {
        if (! config('services.openai.key')) {
            throw new \RuntimeException('OPENAI_API_KEY .env файлында көрсетілмеген (немесе демо-режим үшін STUDIO_FAKE_AI=true қойыңыз).');
        }
        $request = Http::withToken(config('services.openai.key'))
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
        if ($org = config('services.openai.organization')) {
            $request = $request->withHeaders(['OpenAI-Organization' => $org]);
        }
        return $request;
    }

    private function check(Response $response): array
    {
        if ($response->failed()) {
            $msg = data_get($response->json(), 'error.message') ?? mb_substr($response->body(), 0, 500);
            throw new \RuntimeException('OpenAI API қатесі ('.$response->status().'): '.$msg);
        }
        $json = $response->json();
        if (! is_array($json)) {
            throw new \RuntimeException('OpenAI API түсініксіз жауап қайтарды.');
        }
        return $json;
    }

    private function outputText(array $json): string
    {
        $text = [];
        foreach ($json['output'] ?? [] as $item) {
            if (($item['type'] ?? '') !== 'message') {
                continue;
            }
            foreach ($item['content'] ?? [] as $c) {
                if (($c['type'] ?? '') === 'output_text') {
                    $text[] = $c['text'] ?? '';
                }
            }
        }
        $text = implode("\n", $text);
        if (trim($text) === '' && is_string($json['output_text'] ?? null)) {
            $text = $json['output_text'];
        }
        return $text;
    }

    /**
     * Суретті көру сұранысы үшін ұзын жағы $maxSide пикселге дейін кішірейтеді (JPEG).
     * GD жоқ болса немесе сурет онсыз да кішкентай болса, өзгертпей қайтарады.
     */
    public static function forVision(string $data, string $mime, int $maxSide): array
    {
        if (! function_exists('imagecreatefromstring') || ! ($size = @getimagesizefromstring($data))) {
            return [$data, $mime];
        }
        [$w, $h] = $size;
        if (max($w, $h) <= $maxSide && strlen($data) < 1_500_000) {
            return [$data, $mime];
        }
        $src = @imagecreatefromstring($data);
        if (! $src) {
            return [$data, $mime];
        }
        $scale = min(1, $maxSide / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));
        $dst = imagecreatetruecolor($nw, $nh);
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        ob_start();
        imagejpeg($dst, null, 85);
        $out = (string) ob_get_clean();
        imagedestroy($src);
        imagedestroy($dst);
        return $out !== '' ? [$out, 'image/jpeg'] : [$data, $mime];
    }
}
