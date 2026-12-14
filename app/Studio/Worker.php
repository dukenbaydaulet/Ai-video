<?php

namespace App\Studio;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Queue worker-дің бір данасы: `php artisan studio:work` файл құлпын ұстап тұрады.
 * Құлып бос болса — worker жұмыс істемей тұр; веб-сұраныс оны өзі іске қосады (ensure()).
 * Процесс қалай аяқталса да (терезе жабылды, құлады), ОЖ құлыпты өзі босатады.
 */
class Worker
{
    public static function lockFile(): string
    {
        return storage_path('framework/studio-worker.lock');
    }

    /** Құлыпты алуға тырысады. Сәтті болса — ашық файл дескрипторы (процесс соңына дейін сақтау керек). */
    public static function acquire()
    {
        $fh = @fopen(self::lockFile(), 'c');
        if (! $fh) {
            return null;
        }
        if (! flock($fh, LOCK_EX | LOCK_NB)) {
            fclose($fh);
            return null;
        }
        return $fh;
    }

    public static function running(): bool
    {
        $fh = self::acquire();
        if (! $fh) {
            return true;
        }
        flock($fh, LOCK_UN);
        fclose($fh);
        return false;
    }

    /** Worker жұмыс істемей тұрса, оны фондық процесс ретінде іске қосады. */
    public static function ensure(): bool
    {
        if (! config('studio.auto_worker', true) || app()->runningUnitTests()
            || config('queue.default') === 'sync' || self::running()) {
            return false;
        }
        // Бірнеше сұраныс қатар келсе — бір ғана іске қосу (артық данасы құлыпты ала алмай, өзі шығып кетеді).
        if (! Cache::add('studio:worker:spawning', 1, 20)) {
            return false;
        }
        try {
            self::spawn();
            return true;
        } catch (\Throwable $e) {
            Log::warning('Queue worker іске қосылмады: '.$e->getMessage());
            return false;
        }
    }

    private static function spawn(): void
    {
        $php = self::phpBinary();
        $flags = '-d memory_limit=2048M -d max_execution_time=0';
        $ca = storage_path('cacert.pem');
        if (is_file($ca)) {
            $flags .= ' -d curl.cainfo="'.$ca.'" -d openssl.cafile="'.$ca.'"';
        }
        $artisan = base_path('artisan');

        if (PHP_OS_FAMILY === 'Windows') {
            // Жеке (кішірейтілген) терезеде: пайдаланушы көре алады, ал веб-сервер жабылса да жұмыс жалғасады.
            // Start-Process қолданылады: cmd «start» веб-сервердің портын мұраға алып қоюы мүмкін.
            $bat = storage_path('framework/studio-worker.bat');
            file_put_contents($bat, implode("\r\n", [
                '@echo off',
                'chcp 65001 >nul',
                'title AI Studio - Queue worker',
                'cd /d "'.base_path().'"',
                '"'.$php.'" '.$flags.' "'.$artisan.'" studio:work',
                '',
            ]));
            $cmd = 'powershell -NoProfile -NonInteractive -ExecutionPolicy Bypass -Command '
                .'"Start-Process -FilePath \''.str_replace("'", "''", $bat).'\' -WindowStyle Minimized"';
            pclose(popen($cmd, 'r'));
            return;
        }

        $log = storage_path('logs/worker.log');
        exec('nohup '.escapeshellarg($php).' '.$flags.' '.escapeshellarg($artisan).' studio:work >> '.escapeshellarg($log).' 2>&1 &');
    }

    /** Консольдік PHP: веб-сервер php-cgi/httpd болса, сол қалтадағы php(.exe) немесе STUDIO_PHP_BINARY. */
    public static function phpBinary(): string
    {
        if ($bin = config('studio.php_binary')) {
            return $bin;
        }
        $bin = PHP_BINARY;
        $name = strtolower(pathinfo($bin, PATHINFO_FILENAME));
        if ($name === 'php') {
            return $bin;
        }
        $cli = dirname($bin).DIRECTORY_SEPARATOR.(PHP_OS_FAMILY === 'Windows' ? 'php.exe' : 'php');
        return is_file($cli) ? $cli : 'php';
    }
}
