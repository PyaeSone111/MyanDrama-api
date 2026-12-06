<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('view_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('series_id')->constrained('series')->cascadeOnDelete();
            $table->foreignId('episode_id')->constrained()->cascadeOnDelete();
            $table->string('session_key', 64)->nullable()->index();
            $table->boolean('is_qualified')->default(false)->index();
            $table->unsignedInteger('watched_seconds')->default(0);
            $table->timestamp('viewed_at')->index();
            $table->timestamps();

            $table->index(['episode_id', 'viewed_at']);
            $table->index(['series_id', 'viewed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('view_events');
    }
};
