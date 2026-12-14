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

    /** Кейіпкердің түпнұсқа фотолары: сценарист берген ретпен (ең сапалысы бірінші). */
    public function originals()
    {
        $ids = array_values($this->photo_ids ?: []);
        return Photo::whereIn('id', $ids)->where('kind', 'original')->get()
            ->sortBy(fn ($p) => array_search($p->id, $ids))->values();
    }

    /**
     * Ең жақсы түпнұсқа фотолар ($limit дана): алдымен $prefer ракурстары (жартысына дейін),
     * сосын әр ракурстан біреуден (алды, жаны, арты, жартылай бүйір, ірі план), қалғаны сапа ретімен.
     */
    public function pickOriginals(int $limit, array $prefer = [])
    {
        $all = $this->originals();
        $picked = $all->filter(fn ($p) => in_array($p->angle, $prefer, true))->take(max(1, intdiv($limit, 2)))->values();
        foreach (['front', 'side', 'back', '3q', 'close'] as $view) {
            $ph = $all->first(fn ($p) => $p->angle === $view && ! $picked->contains('id', $p->id));
            if ($ph) {
                $picked->push($ph);
            }
        }
        foreach ($all as $ph) {
            if (! $picked->contains('id', $ph->id)) {
                $picked->push($ph);
            }
        }
        return $picked->take($limit)->values();
    }

    /**
     * Референс ретінде жіберілетін нақты фотолар: [[path, view], ...].
     * Фотоның тексерістен өткен жақсартылған нұсқасы болса — сол, болмаса түпнұсқа.
     */
    public function referencePhotos(int $limit, array $prefer = []): array
    {
        $out = [];
        foreach ($this->pickOriginals($limit, $prefer) as $o) {
            $enhanced = Photo::where('source_photo_id', $o->id)->where('kind', 'enhanced')
                ->whereIn('status', ['approved', 'warning'])->whereNotNull('path')->first();
            $out[] = [$enhanced?->path ?? $o->path, $o->angle];
        }
        return $out;
    }

    /** Ракурс суреттері (тек дайындары). */
    public function angleRefs(array $angles = ['front', 'side', 'back'])
    {
        return $this->photos()->where('kind', 'angle')->whereIn('angle', $angles)
            ->whereIn('status', ['approved', 'warning'])->whereNotNull('path')
            ->get()->sortBy(fn ($p) => array_search($p->angle, $angles))->values();
    }
}
