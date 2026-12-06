<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daily_user_activities', function (Blueprint $table) {
            $table->id();
            $table->date('activity_date')->index();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('sessions_count')->default(0);
            $table->unsignedBigInteger('watch_time_seconds')->default(0);
            $table->unsignedInteger('episodes_watched')->default(0);
            $table->timestamps();

            $table->unique(['activity_date', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_user_activities');
    }
};
