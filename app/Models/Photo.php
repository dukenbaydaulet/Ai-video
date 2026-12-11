<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Photo extends Model
{
    protected $guarded = [];

    protected $casts = [
        'review' => 'array',
        'history' => 'array',
    ];

    public const ANGLES = [
        'front' => 'Алды',
        'side' => 'Жаны',
        'back' => 'Арты',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function character(): BelongsTo
    {
        return $this->belongsTo(Character::class);
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(Photo::class, 'source_photo_id');
    }

    /** Түпнұсқа фотоның жоба ішіндегі реттік нөмірі (1-ден бастап). */
    public function number(): int
    {
        $id = $this->kind === 'original' ? $this->id : $this->source_photo_id;
        return static::where('project_id', $this->project_id)->where('kind', 'original')->where('id', '<=', $id)->count();
    }

    public function label(): string
    {
        return match ($this->kind) {
            'original' => 'Түпнұсқа фото #'.$this->number(),
            'enhanced' => 'Жақсартылған фото #'.$this->number(),
            default => ($this->character?->name ?? 'Кейіпкер').' — '.(self::ANGLES[$this->angle] ?? $this->angle).' ракурс',
        };
    }
}
