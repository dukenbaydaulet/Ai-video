<?php

namespace App\Studio;

use App\Models\AgentLog;
use App\Models\Photo;
use App\Models\Project;
use App\Models\Scene;
use App\Studio\Agents\Agent;

/** Жоба күйін UI үшін JSON-ға айналдыру. */
class Presenter
{
    public static function url(Project $p, ?string $path, bool $download = false): ?string
    {
        if (! $path) {
            return null;
        }
        return route('media', ['project' => $p->id, 'path' => $path] + ($download ? ['download' => 1] : []));
    }

    public static function state(Project $p, ?int $afterLog = null): array
    {
        $p->refresh();
        $photos = $p->photos()->orderBy('id')->get();
        $scenes = $p->scenes()->get();

        $logs = $afterLog !== null
            ? AgentLog::where('project_id', $p->id)->where('id', '>', $afterLog)->orderBy('id')->limit(500)->get()
            : AgentLog::where('project_id', $p->id)->orderByDesc('id')->limit(300)->get()->reverse()->values();

        return [
            'project' => [
                'id' => $p->id,
                'title' => $p->title,
                'script' => $p->script,
                'logline' => $p->logline,
                'expanded_script' => $p->expanded_script,
                'style' => $p->style,
                'aspect_ratio' => $p->aspect_ratio,
                'resolution' => $p->resolution,
                'status' => $p->status,
                'current_agent' => $p->current_agent,
                'current_task' => $p->current_task,
                'error' => $p->error,
                'script_done' => $p->script_done,
                'created_at' => $p->created_at?->format('d.m.Y H:i'),
                'zip_url' => route('projects.zip', $p),
            ],
            'agents' => self::agents($p, $photos, $scenes),
            'originals' => $photos->where('kind', 'original')->values()->map(fn ($ph) => self::photo($p, $ph)),
            'characters' => $p->characters()->orderBy('id')->get()->map(fn ($c) => [
                'id' => $c->id,
                'name' => $c->name,
                'description' => $c->description,
                'appearance' => $c->appearance,
                'photo_ids' => $c->photo_ids ?: [],
                'angles' => $photos->where('kind', 'angle')->where('character_id', $c->id)
                    ->sortBy(fn ($ph) => array_search($ph->angle, array_keys(Photo::ANGLES)))->values()
                    ->map(fn ($ph) => self::photo($p, $ph)),
            ]),
            'enhanced' => $photos->where('kind', 'enhanced')->values()->map(fn ($ph) => self::photo($p, $ph)),
            'scenes' => $scenes->map(fn ($s) => self::scene($p, $s)),
            'logs' => $logs->map(fn ($l) => [
                'id' => $l->id,
                'agent' => $l->agent,
                'scene_id' => $l->scene_id,
                'level' => $l->level,
                'message' => $l->message,
                'time' => $l->created_at?->format('H:i:s'),
            ])->values(),
        ];
    }

    private static function photo(Project $p, Photo $ph): array
    {
        return [
            'id' => $ph->id,
            'kind' => $ph->kind,
            'angle' => $ph->angle,
            'angle_label' => Photo::ANGLES[$ph->angle] ?? null,
            'character_id' => $ph->character_id,
            'source_photo_id' => $ph->source_photo_id,
            'status' => $ph->status,
            'attempts' => $ph->attempts,
            'url' => self::url($p, $ph->path),
            'download' => self::url($p, $ph->path, true),
            'review' => $ph->review,
            'feedback' => $ph->feedback,
            'history' => collect($ph->history ?: [])->map(fn ($h) => ['url' => self::url($p, $h['path'] ?? null), 'review' => $h['review'] ?? null])->values(),
        ];
    }

    private static function scene(Project $p, Scene $s): array
    {
        return [
            'id' => $s->id,
            'number' => $s->number,
            'title' => $s->title,
            'description' => $s->description,
            'action' => $s->action,
            'dialogue' => $s->dialogue,
            'camera' => $s->camera,
            'location' => $s->location,
            'characters' => $s->characters ?: [],
            'duration' => $s->duration,
            'status' => $s->status,
            'user_note' => $s->user_note,
            'prompt' => $s->prompt,
            'original_prompt' => $s->original_prompt,
            'frame_description' => $s->frame_description,
            'frame_url' => self::url($p, $s->frame_path),
            'frame_attempts' => $s->frame_attempts,
            'prompt_review' => $s->prompt_review,
            'video_url' => self::url($p, $s->video_path),
            'video_download' => self::url($p, $s->video_path, true),
            'video_attempts' => $s->video_attempts,
            'video_note' => $s->video_note,
            'video_review' => $s->video_review,
            'videos' => collect($s->videos ?: [])->map(fn ($v, $i) => [
                'url' => self::url($p, $v['path'] ?? null),
                'download' => self::url($p, $v['path'] ?? null, true),
                'attempt' => $v['attempt'] ?? null,
                'version' => $v['version'] ?? ($i + 1),
                'created_at' => $v['created_at'] ?? null,
                'note' => $v['note'] ?? null,
                'review' => $v['review'] ?? null,
            ])->values(),
        ];
    }

    private static function agents(Project $p, $photos, $scenes): array
    {
        $gen = $photos->where('kind', '!=', 'original');
        $n = $scenes->count();
        $after = fn (array $states) => $scenes->whereIn('status', $states)->count();

        $units = [
            'screenwriter' => [$p->script_done ? 1 : 0, 1, $p->script_done ? $n.' кадр' : null],
            'photo' => [$gen->whereIn('status', ['generated', 'approved', 'warning'])->count(), $gen->count(), null],
            'photo_review' => [$gen->whereIn('status', ['approved', 'warning'])->count(), $gen->count(),
                ($w = $gen->where('status', 'warning')->count()) ? $w.' ескертумен' : null],
            'prompt' => [$after(['framed', 'ready', 'video_generated', 'done', 'warning']), $n, null],
            'prompt_review' => [$after(['ready', 'video_generated', 'done', 'warning']), $n, null],
            'video' => [$scenes->whereNotNull('video_path')->count(), $n,
                ($v = $scenes->sum(fn ($s) => count($s->videos ?: []))) ? $v.' нұсқа' : null],
            'video_review' => [$after(['done', 'warning']), $n,
                ($w = $after(['warning'])) ? $w.' ескертумен' : null],
        ];

        $out = [];
        foreach (Agent::NAMES as $key => $name) {
            [$done, $total, $note] = $units[$key];
            $state = match (true) {
                $p->current_agent === $key && $p->status === 'running' => 'working',
                $p->current_agent === $key && $p->status === 'failed' => 'error',
                $total > 0 && $done >= $total => 'done',
                default => 'waiting',
            };
            $out[] = [
                'key' => $key,
                'name' => $name,
                'state' => $state,
                'done' => $done,
                'total' => $total,
                'note' => $note,
                'task' => $p->current_agent === $key ? $p->current_task : null,
            ];
        }
        return $out;
    }
}
