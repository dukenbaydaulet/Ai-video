<?php

namespace Tests\Unit;

use App\Models\Character;
use App\Models\Scene;
use App\Studio\Ai\Part;
use Tests\TestCase;

class HelpersTest extends TestCase
{
    public function test_json_extraction_from_model_text(): void
    {
        $this->assertSame(['a' => 1], Part::json("```json\n{\"a\":1}\n```"));
        $this->assertSame(['a' => 1], Part::json('Here you go: {"a":1} thanks'));
        $this->expectException(\RuntimeException::class);
        Part::json('no json');
    }

    public function test_scene_characters_match_loosely_by_name(): void
    {
        $p = $this->makeProject(0);
        $a = Character::create(['project_id' => $p->id, 'name' => 'Айгерім']);
        $e = Character::create(['project_id' => $p->id, 'name' => 'Ерлан']);
        $s = Scene::create(['project_id' => $p->id, 'number' => 1, 'characters' => ['айгерім апай', ' ЕРЛАН '], 'status' => 'new']);

        $this->assertSame([$a->id, $e->id], $s->characterModels()->pluck('id')->all());

        $s->characters = ['Бөтен'];
        $this->assertCount(0, $s->characterModels());
    }
}
