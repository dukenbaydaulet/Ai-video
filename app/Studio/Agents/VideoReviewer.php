<?php

namespace App\Studio\Agents;

use App\Models\Project;
use App\Models\Scene;
use App\Studio\Ai\Part;
use Illuminate\Support\Facades\Storage;

/** 7. Видео-тексеруші: дайын видеоны Gemini арқылы қарап, қате болса түзету нұсқауымен қайта жасатады. */
class VideoReviewer extends Agent
{
    public function key(): string
    {
        return 'video_review';
    }

    public function review(Project $p, Scene $s): void
    {
        $this->log($p, "Кадр {$s->number}: видеоны қарап шығып жатырмын (әрекет {$s->video_attempts})…", 'info', $s->id);

        $parts = array_merge([Part::text("You are the VIDEO REVIEWER agent. Watch the video above carefully and check it against the scene brief and the prompt.\n\n"
            .PromptWriter::sceneBrief($p, $s)."\n\nVIDEO PROMPT:\n{$s->prompt}\n\nAttempt: {$s->video_attempts}\n\n"
            ."Check: starts from the start frame, characters match references (face, hair, clothes) and stay consistent, the action and camera follow the prompt, "
            ."no visual artifacts (morphing, extra limbs, distorted faces, flicker), no unwanted on-screen text, audio/dialogue plausible, physics natural.\n"
            ."Return ONLY JSON: {\"approved\": true/false, \"score\": 0-100, \"issues\": [\"problems in Kazakh\"], "
            ."\"fix_instructions\": \"concise ENGLISH correction instructions for regenerating the clip\", \"summary\": \"one sentence verdict in Kazakh\"}")],
            $s->frame_path ? [Part::image($s->frame_path, 'Expected START FRAME:')] : [],
            PromptWriter::characterRefs($s, 2, ['front']));

        $r = Part::json($this->ai->reviewVideo('video_review', Storage::path($s->video_path), $parts));
        $approved = self::bool($r['approved'] ?? false);
        $score = self::score($r, $approved);
        $passed = $approved && $score >= (int) config('studio.pass_score', 70);
        $review = [
            'passed' => $passed,
            'score' => $score,
            'issues' => self::list($r['issues'] ?? []),
            'fix_instructions' => (string) ($r['fix_instructions'] ?? ''),
            'summary' => (string) ($r['summary'] ?? ''),
            'attempt' => $s->video_attempts,
        ];

        $videos = $s->videos ?: [];
        if ($videos) {
            $videos[count($videos) - 1]['review'] = $review;
        }

        $max = (int) config('studio.video_max_attempts', 3);
        if ($passed) {
            $s->forceFill(['status' => 'done', 'video_review' => $review, 'videos' => $videos, 'video_note' => null])->save();
            $this->log($p, "Кадр {$s->number}: видео мақұлданды (ұпай $score).", 'success', $s->id);
        } elseif ($s->video_attempts < $max) {
            $s->forceFill([
                'status' => 'ready',
                'video_review' => $review,
                'videos' => $videos,
                'video_note' => $review['fix_instructions'] ?: implode('; ', $review['issues']),
            ])->save();
            $this->log($p, "Кадр {$s->number}: қате табылды (ұпай $score): ".implode('; ', $review['issues'])." → түзету нұсқауымен қайта жасатамын ({$s->video_attempts}/$max).", 'warning', $s->id);
        } else {
            $s->forceFill(['status' => 'warning', 'video_review' => $review, 'videos' => $videos])->save();
            $this->log($p, "Кадр {$s->number}: $max әрекеттен кейін де мінсіз емес. Соңғы нұсқа ескертумен қалдырылды — қолмен қайта жасауға болады.", 'warning', $s->id);
        }
    }
}
