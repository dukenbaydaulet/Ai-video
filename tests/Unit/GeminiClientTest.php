<?php

namespace Tests\Unit;

use App\Studio\Ai\GeminiClient;
use App\Studio\Ai\Part;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Gemini Interactions API сұраныстарының пішімі (google-genai SDK типтері бойынша). */
class GeminiClientTest extends TestCase
{
    private const BASE = 'https://generativelanguage.googleapis.com';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.gemini.key' => 'test-key',
            'services.gemini.base_url' => self::BASE,
            'services.gemini.api_revision' => '2026-05-20',
            'services.gemini.text_model' => 'gemini-3.8-flash',
            'services.gemini.image_model' => 'gemini-3.1-flash-image',
            'services.gemini.image_size' => '2K',
            'services.gemini.video_model' => 'gemini-omni-1.2-flash',
            'services.gemini.video_delivery' => 'uri',
            'services.gemini.video_background' => true,
            'services.gemini.poll_interval' => 0,
        ]);
        Storage::put('img.jpg', $this->jpeg());
    }

    private function completed(array $content): array
    {
        return ['id' => 'int-1', 'status' => 'completed', 'steps' => [
            ['type' => 'thought', 'summary' => [['type' => 'text', 'text' => 'thinking']]],
            ['type' => 'model_output', 'content' => $content],
        ]];
    }

    public function test_text_request_format_and_parsing(): void
    {
        Http::fake([self::BASE.'/v1beta/interactions' => Http::response($this->completed([['type' => 'text', 'text' => '{"ok":true}']]))]);

        $out = (new GeminiClient())->text('screenwriter', [Part::text('hello'), Part::image('img.jpg', 'Photo 1:')]);

        $this->assertSame('{"ok":true}', $out);
        Http::assertSent(function (Request $r) {
            $b = $r->data();
            return $r->method() === 'POST'
                && $r->hasHeader('x-goog-api-key', 'test-key')
                && $r->hasHeader('Api-Revision', '2026-05-20')
                && $b['model'] === 'gemini-3.8-flash'
                && $b['response_format'] === ['type' => 'text', 'mime_type' => 'application/json']
                && $b['input'][0] === ['type' => 'text', 'text' => 'hello']
                && $b['input'][1] === ['type' => 'text', 'text' => 'Photo 1:']
                && $b['input'][2]['type'] === 'image'
                && $b['input'][2]['mime_type'] === 'image/jpeg'
                && base64_decode($b['input'][2]['data']) === Storage::get('img.jpg');
        });
    }

    public function test_image_request_uses_response_format_and_reads_output(): void
    {
        $png = base64_encode('PNGDATA');
        Http::fake([self::BASE.'/v1beta/interactions' => Http::response($this->completed([['type' => 'image', 'data' => $png, 'mime_type' => 'image/png']]))]);

        $img = (new GeminiClient())->image('frame', [Part::text('draw')], '16:9');

        $this->assertSame(['data' => 'PNGDATA', 'mime' => 'image/png'], $img);
        Http::assertSent(fn (Request $r) => $r['model'] === 'gemini-3.1-flash-image'
            && $r['response_format'] === ['type' => 'image', 'aspect_ratio' => '16:9', 'image_size' => '2K']);
    }

    public function test_image_output_shortcut_field_is_understood(): void
    {
        Http::fake([self::BASE.'/v1beta/interactions' => Http::response(['id' => 'x', 'status' => 'completed',
            'output_image' => ['type' => 'image', 'data' => base64_encode('IMG'), 'mime_type' => 'image/jpeg']])]);

        $this->assertSame('IMG', (new GeminiClient())->image('frame', [Part::text('x')])['data']);
    }

    public function test_video_background_polling_and_uri_download(): void
    {
        $video = str_repeat('V', 5000);
        Http::fake([
            self::BASE.'/v1beta/interactions' => Http::response(['id' => 'int-9', 'status' => 'in_progress']),
            self::BASE.'/v1beta/interactions/int-9' => Http::sequence()
                ->push(['id' => 'int-9', 'status' => 'in_progress'])
                ->push($this->completed([['type' => 'video', 'uri' => self::BASE.'/v1beta/files/abc123', 'mime_type' => 'video/mp4']])),
            self::BASE.'/v1beta/files/abc123' => Http::response(['name' => 'files/abc123', 'state' => 'ACTIVE']),
            self::BASE.'/v1beta/files/abc123:download*' => Http::response($video),
        ]);

        $target = Storage::path('out.mp4');
        (new GeminiClient())->video('video', [Part::image('img.jpg', 'start'), Part::text('prompt')], [
            'aspect_ratio' => '9:16', 'resolution' => '1080p', 'duration' => 20,
        ], $target);

        $this->assertSame($video, file_get_contents($target));
        Http::assertSent(fn (Request $r) => $r->url() === self::BASE.'/v1beta/interactions'
            && $r['model'] === 'gemini-omni-1.2-flash'
            && $r['background'] === true && $r['store'] === true
            && $r['response_format'] === ['type' => 'video', 'aspect_ratio' => '9:16', 'resolution' => '1080p', 'duration' => '15s', 'delivery' => 'uri']);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'files/abc123:download?alt=media')
            && ! str_contains($r->url(), 'key=') && $r->hasHeader('x-goog-api-key', 'test-key'));
    }

    public function test_video_falls_back_when_background_is_rejected(): void
    {
        $calls = 0;
        Http::fake(function (Request $r) use (&$calls) {
            if ($r->url() !== self::BASE.'/v1beta/interactions') {
                return Http::response('', 404);
            }
            $calls++;
            if (! empty($r['background'])) {
                return Http::response(['error' => ['message' => 'background is not supported for this model']], 400);
            }
            return Http::response(['id' => 'i', 'status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [
                ['type' => 'video', 'data' => base64_encode(str_repeat('x', 2000)), 'mime_type' => 'video/mp4'],
            ]]]]);
        });

        $target = Storage::path('fb.mp4');
        (new GeminiClient())->video('video', [Part::text('p')], ['duration' => 8], $target);

        $this->assertSame(2, $calls);
        $this->assertSame(2000, filesize($target));
    }

    public function test_failed_interaction_raises_readable_error(): void
    {
        Http::fake([self::BASE.'/v1beta/interactions' => Http::response(['id' => 'x', 'status' => 'failed', 'errors' => [['code' => 'SAFETY', 'message' => 'blocked by safety']]])]);

        $this->expectExceptionMessage('blocked by safety');
        (new GeminiClient())->text('t', [Part::text('x')]);
    }

    public function test_review_video_sends_inline_video_first(): void
    {
        Http::fake([self::BASE.'/v1beta/interactions' => Http::response($this->completed([['type' => 'text', 'text' => '{"approved":true}']]))]);
        Storage::put('v.mp4', str_repeat('m', 3000));

        (new GeminiClient())->reviewVideo('video_review', Storage::path('v.mp4'), [Part::text('check')]);

        Http::assertSent(fn (Request $r) => $r['input'][0]['type'] === 'video'
            && $r['input'][0]['mime_type'] === 'video/mp4'
            && base64_decode($r['input'][0]['data']) === str_repeat('m', 3000)
            && $r['input'][1] === ['type' => 'text', 'text' => 'check']);
    }
}
