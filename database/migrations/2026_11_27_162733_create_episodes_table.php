<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('episodes', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('series_id')->constrained('series')->cascadeOnDelete();
            $table->unsignedInteger('episode_number');
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('thumbnail_path')->nullable();
            $table->string('bunny_video_id')->nullable()->index();
            $table->string('bunny_library_id')->nullable();
            $table->unsignedInteger('duration_seconds')->default(0);
            $table->string('access_type', 32)->default('inherit')->index();
            $table->string('video_processing_status', 32)->default('pending')->index();
            $table->string('publication_status', 32)->default('draft')->index();
            $table->timestamp('release_date')->nullable()->index();
            $table->unsignedInteger('display_order')->default(0)->index();
            $table->unsignedBigInteger('view_count')->default(0);
            $table->unsignedBigInteger('like_count')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['series_id', 'episode_number']);
            $table->unique(['bunny_library_id', 'bunny_video_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('episodes');
    }
};
