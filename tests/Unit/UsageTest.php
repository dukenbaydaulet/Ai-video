<?php

namespace Tests\Unit;

use App\Models\Project;
use App\Studio\Ai\OpenAiClient;
use App\Studio\Ai\Part;
use App\Studio\Usage;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** OpenAI шығынын есептеу және жобаға жазу. */
class UsageTest extends TestCase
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
            'studio.prices' => [
                'text' => ['input' => 2.0, 'cached' => 0.1, 'output' => 10.0],
                'image' => ['text_input' => 5.0, 'image_input' => 8.0, 'output' => 32.0],
                'usd_kzt' => 500,
            ],
        ]);
        Storage::put('img.jpg', $this->jpeg());
    }

    protected function tearDown(): void
    {
        Usage::$projectId = null;
        parent::tearDown();
    }

    public function test_text_and_image_usage_is_priced_and_attached_to_project(): void
    {
        $p = Project::create(['title' => 'T', 'script' => 'Қысқа сценарий мәтіні.', 'aspect_ratio' => '16:9', 'resolution' => '720p', 'status' => 'running']);
        Http::fake([
            self::BASE.'/v1/responses' => Http::response([
                'status' => 'completed', 'model' => 'gpt-6.2-sol',
                'output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => '{}']]]],
                // 1 000 000 кіріс (оның 200 000 кэш), 100 000 шығыс
                'usage' => ['input_tokens' => 1_000_000, 'input_tokens_details' => ['cached_tokens' => 200_000], 'output_tokens' => 100_000],
            ]),
            self::BASE.'/v1/images/edits' => Http::response([
                'data' => [['b64_json' => base64_encode('png')]],
                'usage' => ['input_tokens' => 11_000, 'input_tokens_details' => ['text_tokens' => 1_000, 'image_tokens' => 10_000], 'output_tokens' => 6_000],
            ]),
        ]);

        Usage::$projectId = $p->id;
        $ai = new OpenAiClient();
        $ai->text('screenwriter', [Part::text('hi')]);
        $ai->image('frame', [Part::text('draw'), Part::image('img.jpg')], '16:9');

        $s = Usage::summary($p->id);
        // мәтін: 0.8M×$2 + 0.2M×$0.1 + 0.1M×$10 = 1.6 + 0.02 + 1.0 = $2.62
        // сурет: 1k×$5 + 10k×$8 + 6k×$32 (1M-ға) = 0.005 + 0.08 + 0.192 = $0.277
        $this->assertSame(2, $s['calls']);
        $this->assertSame(1, $s['images']);
        $this->assertEqualsWithDelta(2.897, $s['usd'], 0.0001);
        $this->assertSame(1449, $s['kzt']);
        $this->assertSame(1_000_000 + 100_000 + 11_000 + 6_000, $s['tokens']);

        // Жобаның күйінде (жоғарғы чип үшін) көрінеді.
        $state = $this->getJson(route('projects.state', $p))->json();
        $this->assertSame(2, $state['project']['usage']['calls']);
    }

    public function test_missing_usage_block_records_zero_cost_without_crashing(): void
    {
        Usage::text('x', 'm', null);
        $this->assertSame(0.0, (float) Usage::summary()['usd']);
        $this->assertSame(1, Usage::summary()['calls']);
    }
}
