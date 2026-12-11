<?php

namespace App\Console\Commands;

use App\Models\Project;
use App\Studio\Pipeline;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Worker іске қосылар алдында: үзілген тапсырмаларды қалпына келтіреді.
 * Құлыптарды босатады, "reserved" күйде қалған job-тарды тазалап, жұмыс күйіндегі жобаларды жалғастырады.
 */
class StudioRecover extends Command
{
    protected $signature = 'studio:recover';

    protected $description = 'Үзілген жобаларды тоқтаған жерінен жалғастыру';

    public function handle(): int
    {
        // Worker әлі іске қосылмағандықтан, барлық reserved тапсырма — үзілгендер.
        DB::table('jobs')->whereNotNull('reserved_at')->delete();

        $running = Project::where('status', 'running')->get();
        foreach ($running as $p) {
            Cache::lock('studio:project:'.$p->id)->forceRelease();
            Pipeline::start($p, 'Жұмыс қайта іске қосылды: тоқтаған жерінен жалғасады.');
            $this->info("#{$p->id} «{$p->title}» жалғастырылды.");
        }
        if ($running->isEmpty()) {
            $this->line('Жалғастыратын жоба жоқ.');
        }
        return self::SUCCESS;
    }
}
