<?php

namespace Tests;

use App\Models\Photo;
use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Storage;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    /** Mockery-сіз жұмыс істеу үшін (migrate командасының шығысы mock-талмайды). */
    public $mockConsoleOutput = false;

    public function createApplication()
    {
        $app = require __DIR__.'/../bootstrap/app.php';
        $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    /** Кішкентай JPEG сурет. */
    protected function jpeg(int $w = 64, int $h = 64): string
    {
        $img = imagecreatetruecolor($w, $h);
        imagefill($img, 0, 0, imagecolorallocate($img, 120, 90, 60));
        ob_start();
        imagejpeg($img);
        $data = ob_get_clean();
        imagedestroy($img);

        return $data;
    }

    protected function makeProject(int $photos = 2, array $attrs = []): Project
    {
        $p = Project::create($attrs + [
            'title' => 'Тест',
            'script' => 'Айгерім таңертең тауға шығады. Ол күнді қарсы алады. Досы Ерлан келеді.',
            'aspect_ratio' => '16:9',
            'resolution' => '720p',
            'status' => 'draft',
        ]);
        for ($i = 1; $i <= $photos; $i++) {
            $path = $p->dir('originals')."/photo-$i.jpg";
            Storage::put($path, $this->jpeg());
            Photo::create(['project_id' => $p->id, 'kind' => 'original', 'path' => $path, 'status' => 'original']);
        }

        return $p;
    }
}
