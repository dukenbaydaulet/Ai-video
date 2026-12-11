<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Character extends Model
{
    protected $guarded = [];

    protected $casts = [
        'photo_ids' => 'array',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function photos(): HasMany
    {
        return $this->hasMany(Photo::class);
    }

    /** Кейіпкердің түпнұсқа фотолары. */
    public function originals()
    {
        return Photo::whereIn('id', $this->photo_ids ?: [])->where('kind', 'original')->orderBy('id')->get();
    }

    /** Ракурс суреттері (тек дайындары). */
    public function angleRefs(array $angles = ['front', 'side', 'back'])
    {
        return $this->photos()->where('kind', 'angle')->whereIn('angle', $angles)
            ->whereIn('status', ['approved', 'warning'])->whereNotNull('path')
            ->get()->sortBy(fn ($p) => array_search($p->angle, $angles))->values();
    }
}
