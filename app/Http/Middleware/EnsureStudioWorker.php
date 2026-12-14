<?php

namespace App\Http\Middleware;

use App\Models\Project;
use App\Studio\Worker;
use Closure;
use Illuminate\Http\Request;

/**
 * Жоба жұмыс күйінде, бірақ worker жоқ болса — оны іске қосады.
 * Жоба беті күйді үнемі сұрап тұратындықтан, worker терезесі жабылып қалса да бірнеше секундта қайта ашылады.
 */
class EnsureStudioWorker
{
    public function handle(Request $request, Closure $next)
    {
        return $next($request);
    }

    /** Жауап жіберілгеннен кейін орындалады: бетті баяулатпайды. */
    public function terminate(Request $request, $response): void
    {
        try {
            if ($request->user() && Project::where('status', 'running')->exists()) {
                Worker::ensure();
            }
        } catch (\Throwable) {
            // ДҚ әлі дайын емес т.б. — бетке кедергі келтірмейміз.
        }
    }
}
