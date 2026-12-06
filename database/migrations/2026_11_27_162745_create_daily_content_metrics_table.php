<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daily_content_metrics', function (Blueprint $table) {
            $table->id();
            $table->date('metric_date')->index();
            $table->nullableMorphs('content');
            $table->unsignedBigInteger('qualified_views')->default(0);
            $table->unsignedBigInteger('watch_time_seconds')->default(0);
            $table->unsignedBigInteger('likes')->default(0);
            $table->unsignedBigInteger('favourites')->default(0);
            $table->unsignedBigInteger('saves')->default(0);
            $table->unsignedBigInteger('comments')->default(0);
            $table->timestamps();

            $table->unique(['metric_date', 'content_type', 'content_id'], 'daily_content_metrics_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_content_metrics');
    }
};
