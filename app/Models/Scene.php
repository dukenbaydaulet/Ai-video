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

    /**
     * Кадрда жүрген кейіпкерлер (атауы бойынша сәйкестендіру).
     * Модель атты сәл басқаша жазуы мүмкін («Айгерім» / «Айгерім апай»), сондықтан
     * алдымен дәл сәйкестік, болмаса бір атау екіншісінің ішінде болуы тексеріледі.
     */
    public function characterModels()
    {
        $norm = fn ($n) => mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string) $n)));
        $names = array_values(array_filter(array_map($norm, $this->characters ?: [])));
        if (! $names) {
            return collect();
        }

        return $this->project->characters()->orderBy('id')->get()->filter(function ($c) use ($names, $norm) {
            $name = $norm($c->name);
            if ($name === '') {
                return false;
            }
            foreach ($names as $n) {
                if ($n === $name || (mb_strlen($name) >= 3 && mb_strlen($n) >= 3 && (str_contains($n, $name) || str_contains($name, $n)))) {
                    return true;
                }
            }
            return false;
        })->values();
    }
}
