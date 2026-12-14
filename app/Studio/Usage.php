<?php

namespace App\Studio;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * OpenAI шығынын есепке алу: әр жауаптағы `usage` токендері .env-тегі бағамен ақшаға айналдырылады.
 * Қай жобаға жазылатыны AdvanceProject қадамы кезінде Usage::$projectId арқылы беріледі.
 */
class Usage
{
    public static ?int $projectId = null;

    /** Мәтін/көру сұранысы (/v1/responses). */
    public static function text(string $task, ?string $model, ?array $usage): void
    {
        $in = (int) data_get($usage, 'input_tokens', 0);
        $cached = min($in, (int) data_get($usage, 'input_tokens_details.cached_tokens', 0));
        $out = (int) data_get($usage, 'output_tokens', 0);
        $price = config('studio.prices.text');
        $cost = (($in - $cached) * $price['input'] + $cached * $price['cached'] + $out * $price['output']) / 1_000_000;
        self::save('text', $task, $model, $in, $cached, 0, $out, $cost);
    }

    /** Сурет сұранысы (/v1/images/*): кіріс мәтін және сурет токендері, шығыс — сурет токендері. */
    public static function image(string $task, ?string $model, ?array $usage): void
    {
        $in = (int) data_get($usage, 'input_tokens', 0);
        $imageIn = (int) data_get($usage, 'input_tokens_details.image_tokens', 0);
        $textIn = (int) data_get($usage, 'input_tokens_details.text_tokens', $in - $imageIn);
        $out = (int) data_get($usage, 'output_tokens', 0);
        $price = config('studio.prices.image');
        $cost = ($textIn * $price['text_input'] + $imageIn * $price['image_input'] + $out * $price['output']) / 1_000_000;
        self::save('image', $task, $model, $in, 0, $imageIn, $out, $cost);
    }

    private static function save(string $kind, string $task, ?string $model, int $in, int $cached, int $imageIn, int $out, float $cost): void
    {
        try {
            DB::table('ai_usages')->insert([
                'project_id' => self::$projectId,
                'task' => mb_substr($task, 0, 40),
                'model' => $model ? mb_substr($model, 0, 100) : null,
                'kind' => $kind,
                'input_tokens' => $in,
                'cached_tokens' => $cached,
                'image_input_tokens' => $imageIn,
                'output_tokens' => $out,
                'cost_usd' => round($cost, 6),
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            // Есеп жазылмаса да жұмыс тоқтамауы керек.
            Log::warning('AI шығыны жазылмады: '.$e->getMessage());
        }
    }

    /** Жоба (немесе барлық жоба, $projectId = null) бойынша қорытынды. */
    public static function summary(?int $projectId = null): array
    {
        $q = DB::table('ai_usages');
        if ($projectId !== null) {
            $q->where('project_id', $projectId);
        }
        $r = $q->selectRaw('COUNT(*) calls, COALESCE(SUM(CASE WHEN kind = \'image\' THEN 1 ELSE 0 END),0) images, COALESCE(SUM(input_tokens),0) input, COALESCE(SUM(output_tokens),0) output, COALESCE(SUM(cost_usd),0) cost')->first();
        $usd = (float) $r->cost;
        return [
            'calls' => (int) $r->calls,
            'images' => (int) $r->images,
            'input_tokens' => (int) $r->input,
            'output_tokens' => (int) $r->output,
            'tokens' => (int) $r->input + (int) $r->output,
            'usd' => round($usd, 4),
            'kzt' => (int) round($usd * (float) config('studio.prices.usd_kzt')),
        ];
    }
}
