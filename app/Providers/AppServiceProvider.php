<?php

namespace App\Providers;

use App\Models\Comment;
use App\Models\Episode;
use App\Models\Series;
use App\Models\User;
use App\Services\Streaming\BunnyStreamService;
use App\Services\Streaming\Contracts\StreamingProvider;
use App\Services\Streaming\FakeStreamingProvider;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(StreamingProvider::class, function ($app) {
            if ($app->environment('testing')) {
                return $app->make(FakeStreamingProvider::class);
            }

            return $app->make(BunnyStreamService::class);
        });

        $this->app->singleton(FakeStreamingProvider::class);
    }

    public function boot(): void
    {
        Relation::enforceMorphMap([
            'user' => User::class,
            'series' => Series::class,
            'episode' => Episode::class,
            'comment' => Comment::class,
        ]);

        Gate::before(function (User $user, string $ability) {
            return $user->hasRole('super_admin') ? true : null;
        });
    }
}
