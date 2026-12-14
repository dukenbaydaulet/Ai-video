<?php

namespace App\Console\Commands;

use App\Studio\Worker;
use Illuminate\Console\Command;

/**
 * Студияның жалғыз queue worker-і: құлыпты алып, үзілген жұмыстарды қалпына келтіреді де, кезекті өңдей бастайды.
 * Екінші данасы іске қосылса, бірден шығып кетеді. Веб-беттер ашық болғанда worker жоқ болса, ол автоматты іске қосылады.
 */
class StudioWork extends Command
{
    protected $signature = 'studio:work';

    protected $description = 'Queue worker-ді іске қосу (бір ғана дана)';

    /** Құлып процесс аяқталғанша ашық тұруы керек. */
    private $lock;

    public function handle(): int
    {
        $this->lock = Worker::acquire();
        if (! $this->lock) {
            $this->warn('Worker қазірдің өзінде жұмыс істеп тұр — бұл терезені жабуға болады.');
            return self::SUCCESS;
        }

        // Басқа worker жоқ екені анық: үзілген тапсырмаларды қалпына келтіру қауіпсіз.
        $this->call('studio:recover');
        $this->info('Worker іске қосылды. Жоба жұмыс істеп тұрғанда бұл терезені жаппаңыз.');

        return $this->call('queue:work', [
            '--timeout' => 1800,
            '--tries' => 10,
            '--sleep' => 2,
            '--memory' => 2048,
        ]);
    }
}
