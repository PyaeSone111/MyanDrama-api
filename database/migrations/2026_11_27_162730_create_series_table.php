<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('series', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('title');
            $table->string('title_my')->nullable();
            $table->string('original_title')->nullable();
            $table->string('slug')->unique();
            $table->string('short_description', 500)->nullable();
            $table->text('description')->nullable();
            $table->string('cover_image_path')->nullable();
            $table->string('landscape_banner_path')->nullable();
            $table->string('trailer_video_id')->nullable();
            $table->string('original_language', 16)->default('my');
            $table->json('subtitle_languages')->nullable();
            $table->string('country', 64)->nullable();
            $table->unsignedSmallInteger('release_year')->nullable();
            $table->string('cast')->nullable();
            $table->string('director')->nullable();
            $table->unsignedInteger('expected_total_episodes')->default(0);
            $table->unsignedInteger('free_episode_count')->default(0);
            $table->string('publication_status', 32)->default('draft')->index();
            $table->string('release_status', 32)->default('upcoming')->index();
            $table->boolean('is_featured')->default(false)->index();
            $table->boolean('is_recommended')->default(false)->index();
            $table->boolean('trending_override')->default(false);
            $table->unsignedInteger('display_order')->default(0)->index();
            $table->unsignedBigInteger('view_count')->default(0);
            $table->unsignedBigInteger('like_count')->default(0);
            $table->decimal('trending_score', 12, 4)->default(0)->index();
            $table->timestamp('published_at')->nullable()->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['publication_status', 'published_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('series');
    }
};
