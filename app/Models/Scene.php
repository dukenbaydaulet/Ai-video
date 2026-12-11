<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Scene extends Model
{
    protected $guarded = [];

    protected $casts = [
        'characters' => 'array',
        'prompt_review' => 'array',
        'video_review' => 'array',
        'videos' => 'array',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** Кадрда жүрген кейіпкерлер (атауы бойынша сәйкестендіру). */
    public function characterModels()
    {
        $names = array_map(fn ($n) => mb_strtolower(trim((string) $n)), $this->characters ?: []);
        return $this->project->characters()->orderBy('id')->get()
            ->filter(fn ($c) => in_array(mb_strtolower(trim($c->name)), $names, true))->values();
    }
}
