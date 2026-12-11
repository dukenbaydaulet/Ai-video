<?php

namespace App\Studio\Agents;

use App\Models\Project;
use App\Models\Scene;
use App\Studio\Ai\Part;

/** 5. Промпт-тексеруші: промпт пен бастапқы кадрды тексеріп, түзетеді. */
class PromptReviewer extends Agent
{
    public function key(): string
    {
        return 'prompt_review';
    }

    public function review(Project $p, Scene $s): void
    {
        $this->log($p, "Кадр {$s->number}: промпт пен бастапқы кадрды тексеріп жатырмын…", 'info', $s->id);

        $parts = array_merge([Part::text("You are the PROMPT REVIEWER agent. Check the ENGLISH video prompt and the START FRAME image for this scene.\n\n"
            .PromptWriter::sceneBrief($p, $s)."\n\n"
            ."VIDEO PROMPT:\n{$s->prompt}\n\nSTART FRAME DESCRIPTION:\n{$s->frame_description}\n\n"
            ."Check that the prompt: matches the scene and script, is in fluent English, describes action that fits {$s->duration} s, keeps characters consistent with references, "
            ."has clear camera/lighting/sound directions, keeps dialogue in original language, contains no on-screen text requests and nothing that would be blocked by safety filters. "
            ."Check that the start frame image matches the description and the characters look like their references.\n"
            ."Always return an improved final prompt in fixed_prompt (or the same prompt if it is already perfect).\n"
            ."Return ONLY JSON: {\"approved\": true/false, \"issues\": [\"problems in Kazakh\"], \"fixed_prompt\": \"final English prompt\", "
            ."\"frame_ok\": true/false, \"frame_fix\": \"English instructions to regenerate the frame, if not ok\", \"summary\": \"one sentence in Kazakh\"}")],
            PromptWriter::characterRefs($s),
            $s->frame_path ? [Part::image($s->frame_path, 'START FRAME image to check:')] : []);

        $r = Part::json($this->ai->text('prompt_review', $parts));
        $fixed = trim((string) ($r['fixed_prompt'] ?? ''));
        $frameOk = self::bool($r['frame_ok'] ?? true, true);
        $review = [
            'approved' => self::bool($r['approved'] ?? true, true),
            'issues' => self::list($r['issues'] ?? []),
            'summary' => (string) ($r['summary'] ?? ''),
            'frame_ok' => $frameOk,
            'frame_fix' => (string) ($r['frame_fix'] ?? ''),
            'changed' => $fixed !== '' && $fixed !== $s->prompt,
        ];

        $updates = ['prompt_review' => $review];
        if ($fixed !== '') {
            $updates['prompt'] = $fixed;
        }

        $maxFrames = (int) config('studio.frame_max_attempts', 2);
        if (! $frameOk && $s->frame_attempts < $maxFrames) {
            $updates['status'] = 'prompted';
            $updates['frame_note'] = $review['frame_fix'] ?: implode('; ', $review['issues']);
            $s->forceFill($updates)->save();
            $this->log($p, "Кадр {$s->number}: бастапқы кадр сәйкес емес → қайта жасатамын. ".$updates['frame_note'], 'warning', $s->id);
            return;
        }

        $updates['status'] = 'ready';
        $updates['frame_note'] = null;
        $s->forceFill($updates)->save();

        $msg = "Кадр {$s->number}: промпт тексерілді".($review['changed'] ? ' және түзетілді' : '').'.';
        if ($review['issues']) {
            $msg .= ' Ескертулер: '.implode('; ', $review['issues']);
        }
        $this->log($p, $msg, $frameOk ? 'success' : 'warning', $s->id);
    }
}
