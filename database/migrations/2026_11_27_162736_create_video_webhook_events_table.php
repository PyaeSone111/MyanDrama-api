<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('video_webhook_events', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('provider')->default('bunny_stream');
            $table->string('event_id')->nullable();
            $table->string('event_type')->nullable()->index();
            $table->string('bunny_video_id')->nullable()->index();
            $table->json('payload');
            $table->string('status', 32)->default('received')->index();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->unique(['provider', 'event_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('video_webhook_events');
    }
};
