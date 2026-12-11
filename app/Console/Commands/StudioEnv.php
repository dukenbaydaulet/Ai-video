<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/** .env файлындағы мәнді орнату (setup.bat үшін). */
class StudioEnv extends Command
{
    protected $signature = 'studio:env {key} {value?}';

    protected $description = '.env файлына мән жазу';

    public function handle(): int
    {
        $file = base_path('.env');
        $key = strtoupper($this->argument('key'));
        $value = (string) $this->argument('value');
        if (! preg_match('/^[A-Z0-9_]+$/', $key)) {
            $this->error('Кілт атауы дұрыс емес.');
            return self::FAILURE;
        }
        if (preg_match('/[\s#"]/', $value)) {
            $value = '"'.str_replace('"', '\"', $value).'"';
        }
        $env = is_file($file) ? file_get_contents($file) : '';
        $line = $key.'='.$value;
        $env = preg_match('/^'.$key.'=.*$/m', $env)
            ? preg_replace('/^'.$key.'=.*$/m', str_replace(['\\', '$'], ['\\\\', '\\$'], $line), $env)
            : rtrim($env)."\n".$line."\n";
        file_put_contents($file, $env);
        $this->info("$key орнатылды.");
        return self::SUCCESS;
    }
}
