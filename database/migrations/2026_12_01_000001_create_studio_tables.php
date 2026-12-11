<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $t) {
            $t->id();
            $t->string('title');
            $t->text('script');
            $t->string('aspect_ratio', 8)->default('16:9');
            $t->string('resolution', 8)->default('720p');
            $t->boolean('script_done')->default(false);
            $t->string('logline', 500)->nullable();
            $t->longText('expanded_script')->nullable();
            $t->text('style')->nullable();
            // draft | running | paused | completed | failed
            $t->string('status', 20)->default('draft');
            $t->string('current_agent', 30)->nullable();
            $t->string('current_task', 500)->nullable();
            $t->string('run_token', 40)->nullable();
            $t->unsignedInteger('failures')->default(0);
            $t->text('error')->nullable();
            $t->timestamps();
        });

        Schema::create('characters', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->text('description')->nullable();
            $t->text('appearance')->nullable();
            $t->json('photo_ids')->nullable();
            $t->timestamps();
        });

        Schema::create('photos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->foreignId('character_id')->nullable()->constrained()->nullOnDelete();
            $t->unsignedBigInteger('source_photo_id')->nullable();
            // original | enhanced | angle
            $t->string('kind', 20);
            // front | side | back
            $t->string('angle', 10)->nullable();
            $t->string('path')->nullable();
            // original | pending | generated | approved | warning | failed
            $t->string('status', 20)->default('pending');
            $t->unsignedInteger('attempts')->default(0);
            $t->text('feedback')->nullable();
            $t->json('review')->nullable();
            $t->json('history')->nullable();
            $t->timestamps();
        });

        Schema::create('scenes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('number');
            $t->string('title')->nullable();
            $t->text('description')->nullable();
            $t->text('action')->nullable();
            $t->text('dialogue')->nullable();
            $t->string('camera', 500)->nullable();
            $t->string('location', 500)->nullable();
            $t->json('characters')->nullable();
            $t->unsignedInteger('duration')->default(8);
            // new | prompted | framed | ready | video_generated | done | warning
            $t->string('status', 20)->default('new');
            $t->text('user_note')->nullable();
            $t->text('prompt')->nullable();
            $t->text('original_prompt')->nullable();
            $t->text('frame_description')->nullable();
            $t->string('frame_path')->nullable();
            $t->unsignedInteger('frame_attempts')->default(0);
            $t->text('frame_note')->nullable();
            $t->json('prompt_review')->nullable();
            $t->string('video_path')->nullable();
            $t->unsignedInteger('video_attempts')->default(0);
            $t->text('video_note')->nullable();
            $t->json('video_review')->nullable();
            $t->json('videos')->nullable();
            $t->timestamps();
        });

        Schema::create('agent_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->string('agent', 30);
            $t->unsignedBigInteger('scene_id')->nullable();
            // info | success | warning | error
            $t->string('level', 10)->default('info');
            $t->text('message');
            $t->timestamp('created_at')->nullable();
        });

        Schema::create('jobs', function (Blueprint $t) {
            $t->id();
            $t->string('queue')->index();
            $t->longText('payload');
            $t->unsignedTinyInteger('attempts');
            $t->unsignedInteger('reserved_at')->nullable();
            $t->unsignedInteger('available_at');
            $t->unsignedInteger('created_at');
        });

        Schema::create('failed_jobs', function (Blueprint $t) {
            $t->id();
            $t->string('uuid')->unique();
            $t->text('connection');
            $t->text('queue');
            $t->longText('payload');
            $t->longText('exception');
            $t->timestamp('failed_at')->useCurrent();
        });

        Schema::create('cache', function (Blueprint $t) {
            $t->string('key')->primary();
            $t->mediumText('value');
            $t->integer('expiration');
        });

        Schema::create('cache_locks', function (Blueprint $t) {
            $t->string('key')->primary();
            $t->string('owner');
            $t->integer('expiration');
        });
    }

    public function down(): void
    {
        foreach (['cache_locks', 'cache', 'failed_jobs', 'jobs', 'agent_logs', 'scenes', 'photos', 'characters', 'projects'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
