<?php

namespace Tests\Unit;

use App\Studio\Ai\GeminiClient;
use App\Studio\Ai\OpenAiClient;
use App\Studio\Ai\Part;
use App\Studio\Ai\RoutedClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** OpenAI Responses және Images API сұраныстарының пішімі, провайдерлерді бөлу. */
class OpenAiClientTest extends TestCase
{
    private const BASE = 'https://api.openai.com';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.openai.key' => 'sk-test',
            'services.openai.base_url' => self::BASE,
            'services.openai.text_model' => 'gpt-6.2-sol',
            'services.openai.image_model' => 'gpt-image-2.6-sunburst',
            'services.openai.image_quality' => 'high',
            'services.openai.reasoning_effort' => null,
        ]);
        Storage::put('img.jpg', $this->jpeg());
    }

    public function test_text_request_format_and_parsing(): void
    {
        Http::fake([self::BASE.'/v1/responses' => Http::response([
            'id' => 'resp_1', 'status' => 'completed',
            'output' => [
                ['type' => 'reasoning', 'summary' => []],
                ['type' => 'message', 'role' => 'assistant', 'content' => [['type' => 'output_text', 'text' => '{"ok":true}']]],
            ],
        ])]);

        $out = (new OpenAiClient())->text('screenwriter', [Part::text('hello'), Part::image('img.jpg', 'Photo 1:')]);

        $this->assertSame('{"ok":true}', $out);
        Http::assertSent(function (Request $r) {
            $b = $r->data();
            $user = $b['input'][1]['content'];
            return $r->hasHeader('Authorization', 'Bearer sk-test')
                && $b['model'] === 'gpt-6.2-sol'
                && $b['text'] === ['format' => ['type' => 'json_object']]
                && $b['store'] === false
                && str_contains($b['input'][0]['content'], 'JSON')
                && $user[0] === ['type' => 'input_text', 'text' => 'hello']
                && $user[1] === ['type' => 'input_text', 'text' => 'Photo 1:']
                && $user[2]['type'] === 'input_image'
                && str_starts_with($user[2]['image_url'], 'data:image/jpeg;base64,');
        });
    }

    public function test_incomplete_text_response_throws(): void
    {
        Http::fake([self::BASE.'/v1/responses' => Http::response([
            'status' => 'incomplete', 'incomplete_details' => ['reason' => 'max_output_tokens'], 'output' => [],
        ])]);

        $this->expectExceptionMessage('max_output_tokens');
        (new OpenAiClient())->text('screenwriter', [Part::text('x')]);
    }

    public function test_image_with_references_uses_edits_endpoint(): void
    {
        Http::fake([self::BASE.'/v1/images/edits' => Http::response(['data' => [['b64_json' => base64_encode('PNGDATA')]]])]);

        $img = (new OpenAiClient())->image('frame', [Part::text('draw the scene'), Part::image('img.jpg', 'Character Aru:')], '9:16');

        $this->assertSame(['data' => 'PNGDATA', 'mime' => 'image/png'], $img);
        Http::assertSent(function (Request $r) {
            if (! $r->isMultipart() || $r->url() !== self::BASE.'/v1/images/edits') {
                return false;
            }
            $fields = collect($r->data())->mapWithKeys(fn ($f) => [$f['name'] => $f]);
            return $fields['model']['contents'] === 'gpt-image-2.6-sunburst'
                && $fields['size']['contents'] === '864x1536'
                && $fields['quality']['contents'] === 'high'
                && str_contains($fields['prompt']['contents'], 'Input image 1: Character Aru:')
                && isset($fields['image[]']);
        });
    }

    public function test_image_without_references_uses_generations_endpoint(): void
    {
        Http::fake([self::BASE.'/v1/images/generations' => Http::response(['data' => [['b64_json' => base64_encode('X')]]])]);

        $this->assertSame('X', (new OpenAiClient())->image('frame', [Part::text('a cat')], '16:9')['data']);
        Http::assertSent(fn (Request $r) => $r['size'] === '1536x864' && $r['prompt'] === 'a cat');
    }

    public function test_api_error_message_is_reported(): void
    {
        Http::fake([self::BASE.'/v1/responses' => Http::response(['error' => ['message' => 'Incorrect API key']], 401)]);

        $this->expectExceptionMessage('OpenAI API қатесі (401): Incorrect API key');
        (new OpenAiClient())->text('screenwriter', [Part::text('x')]);
    }

    public function test_missing_key_message_names_the_env_variable(): void
    {
        config(['services.openai.key' => null]);
        $this->expectExceptionMessage('OPENAI_API_KEY');
        (new OpenAiClient())->text('screenwriter', [Part::text('x')]);
    }

    public function test_routed_client_sends_text_and_images_to_openai_and_video_to_gemini(): void
    {
        config(['services.gemini.key' => 'g-key', 'services.gemini.base_url' => 'https://generativelanguage.googleapis.com']);
        Http::fake([
            self::BASE.'/v1/responses' => Http::response(['status' => 'completed', 'output' => [
                ['type' => 'message', 'content' => [['type' => 'output_text', 'text' => '{}']]],
            ]]),
            'https://generativelanguage.googleapis.com/*' => Http::response(['status' => 'completed', 'steps' => [
                ['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"passed":true}']]],
            ]]),
        ]);

        $c = new RoutedClient();
        $c->text('screenwriter', [Part::text('x')]);
        $tmp = tempnam(sys_get_temp_dir(), 'v');
        file_put_contents($tmp, str_repeat('0', 2000));
        $this->assertSame('{"passed":true}', $c->reviewVideo('video_review', $tmp, [Part::text('check')]));
        @unlink($tmp);

        Http::assertSent(fn (Request $r) => str_starts_with($r->url(), self::BASE.'/v1/responses'));
        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/v1beta/interactions') && $r->hasHeader('x-goog-api-key', 'g-key'));
        $this->assertSame('openai', RoutedClient::provider('image'));
        $this->assertSame('gemini', RoutedClient::provider('video'));
    }

    public function test_openai_cannot_make_video(): void
    {
        $this->expectExceptionMessage('GEMINI_API_KEY');
        (new OpenAiClient())->video('video', [Part::text('x')], [], '/tmp/x.mp4');
    }
}
