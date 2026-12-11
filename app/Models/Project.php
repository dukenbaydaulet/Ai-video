<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Project extends Model
{
    protected $guarded = [];

    protected $casts = [
        'script_done' => 'boolean',
    ];

    public function characters(): HasMany
    {
        return $this->hasMany(Character::class);
    }

    public function photos(): HasMany
    {
        return $this->hasMany(Photo::class);
    }

    public function scenes(): HasMany
    {
        return $this->hasMany(Scene::class)->orderBy('number');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(AgentLog::class);
    }

    /** Жоба файлдарының storage/app/private ішіндегі қалтасы. */
    public function dir(string $sub = ''): string
    {
        return 'projects/'.$this->id.($sub !== '' ? '/'.$sub : '');
    }

    public function log(string $agent, string $message, string $level = 'info', ?int $sceneId = null): void
    {
        AgentLog::create([
            'project_id' => $this->id,
            'agent' => $agent,
            'scene_id' => $sceneId,
            'level' => $level,
            'message' => mb_substr($message, 0, 4000),
            'created_at' => now(),
        ]);
    }

    public function setTask(?string $agent, ?string $task): void
    {
        $this->forceFill(['current_agent' => $agent, 'current_task' => $task ? mb_substr($task, 0, 500) : null])->save();
    }
}
