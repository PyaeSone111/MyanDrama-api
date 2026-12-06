<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('episode_subtitles', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('episode_id')->constrained()->cascadeOnDelete();
            $table->string('language', 16);
            $table->string('label');
            $table->string('format', 16)->default('vtt');
            $table->string('file_path')->nullable();
            $table->string('provider_track_id')->nullable();
            $table->boolean('is_default')->default(false);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['episode_id', 'language']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('episode_subtitles');
    }
};
