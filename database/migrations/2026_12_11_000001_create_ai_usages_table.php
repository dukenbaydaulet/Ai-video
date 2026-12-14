<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Әр OpenAI сұранысының токендері мен бағасы (жоба бойынша шығынды есептеу үшін).
        Schema::create('ai_usages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->nullable()->constrained()->cascadeOnDelete();
            $t->string('task', 40);
            $t->string('model', 100)->nullable();
            // text | image
            $t->string('kind', 10);
            $t->unsignedInteger('input_tokens')->default(0);
            $t->unsignedInteger('cached_tokens')->default(0);
            $t->unsignedInteger('image_input_tokens')->default(0);
            $t->unsignedInteger('output_tokens')->default(0);
            $t->decimal('cost_usd', 12, 6)->default(0);
            $t->timestamp('created_at')->nullable();
            $t->index(['project_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_usages');
    }
};
