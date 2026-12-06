<?php

namespace App\Services\Content;

use App\Enums\EpisodeAccessType;
use App\Models\Episode;
use App\Models\Series;

class EpisodeAccessService
{
    /**
     * @return 'free'|'premium'
     */
    public function resolveAccess(Episode $episode, ?Series $series = null): string
    {
        $series ??= $episode->relationLoaded('series')
            ? $episode->series
            : $episode->series()->first();

        return match ($episode->access_type) {
            EpisodeAccessType::Free => 'free',
            EpisodeAccessType::Premium => 'premium',
            EpisodeAccessType::Inherit => $this->resolveInheritedAccess($episode, $series),
            default => 'premium',
        };
    }

    public function isFree(Episode $episode, ?Series $series = null): bool
    {
        return $this->resolveAccess($episode, $series) === 'free';
    }

    /**
     * @return 'free'|'premium'
     */
    private function resolveInheritedAccess(Episode $episode, ?Series $series): string
    {
        if (! $series) {
            return 'premium';
        }

        $freeCount = (int) $series->free_episode_count;

        return $episode->episode_number <= $freeCount ? 'free' : 'premium';
    }
}
