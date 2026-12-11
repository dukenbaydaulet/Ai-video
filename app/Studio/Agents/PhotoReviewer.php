<?php

namespace App\Studio\Agents;

use App\Models\Photo;
use App\Models\Project;
use App\Studio\Ai\Part;

/** 3. Фото-тексеруші: жасалған суретті түпнұсқамен салыстырады, ұқсамаса қайта жасатады. */
class PhotoReviewer extends Agent
{
    public function key(): string
    {
        return 'photo_review';
    }

    public function review(Project $p, Photo $photo): void
    {
        $this->log($p, $photo->label().' түпнұсқамен салыстырылып жатыр…');

        $originals = $photo->kind === 'enhanced'
            ? collect([$photo->source])
            : $photo->character->originals()->take(3);

        $what = $photo->kind === 'enhanced'
            ? 'an ENHANCED (quality-improved) version of the original photo. It must show the same person, same composition, and be visibly better quality.'
            : 'a '.strtoupper($photo->angle).' view character reference ('.$photo->angle.' angle) generated from the original photos. Check that it is really a '.strtoupper($photo->angle).' view.';

        $parts = [Part::text("You are the PHOTO REVIEWER agent. Compare the CANDIDATE image with the ORIGINAL photo(s).\n"
            ."The candidate is $what\n"
            ."Check: identical identity (face, features, age, skin tone, hairstyle, body), same clothing, correct angle, image quality (sharp, no artifacts, no extra limbs/faces, no text).\n"
            ."Attempt: {$photo->attempts}\n"
            ."Return ONLY JSON: {\"same_person\": true/false, \"quality_ok\": true/false, \"angle_ok\": true/false, \"score\": 0-100, "
            ."\"issues\": [\"problems in Kazakh\"], \"fix_instructions\": \"concise ENGLISH instructions for regenerating the image\", \"summary\": \"one sentence verdict in Kazakh\"}")];
        foreach ($originals as $i => $o) {
            $parts[] = Part::image($o->path, 'ORIGINAL photo '.($i + 1).':');
        }
        $parts[] = Part::image($photo->path, 'CANDIDATE image:');

        $r = Part::json($this->ai->text('photo_review', $parts));
        $verdict = self::bool($r['same_person'] ?? false) && self::bool($r['quality_ok'] ?? true, true)
            && self::bool($r['angle_ok'] ?? true, true);
        $score = self::score($r, $verdict);
        $passed = $verdict && $score >= (int) config('studio.pass_score', 70);

        $review = [
            'passed' => $passed,
            'score' => $score,
            'same_person' => self::bool($r['same_person'] ?? false),
            'issues' => self::list($r['issues'] ?? []),
            'fix_instructions' => (string) ($r['fix_instructions'] ?? ''),
            'summary' => (string) ($r['summary'] ?? ''),
            'attempt' => $photo->attempts,
        ];

        $max = (int) config('studio.photo_max_attempts', 3);
        if ($passed) {
            $photo->forceFill(['status' => 'approved', 'review' => $review, 'feedback' => null])->save();
            $this->log($p, $photo->label().' мақұлданды (ұпай '.$score.').', 'success');
        } elseif ($photo->attempts < $max) {
            $photo->forceFill(['status' => 'pending', 'review' => $review, 'feedback' => $review['fix_instructions'] ?: implode('; ', $review['issues'])])->save();
            $this->log($p, $photo->label().' сәйкес емес (ұпай '.$score.'): '.implode('; ', $review['issues']).' → қайта жасатамын.', 'warning');
        } else {
            $photo->forceFill(['status' => 'warning', 'review' => $review])->save();
            $this->log($p, $photo->label().': '.$max.' әрекеттен кейін де мінсіз емес, соңғы нұсқа ескертумен қабылданды.', 'warning');
        }
    }
}
