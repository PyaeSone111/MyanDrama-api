<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\WatchHistory */
class WatchHistoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'position_seconds' => $this->position_seconds,
            'duration_seconds' => $this->duration_seconds,
            'completion_percentage' => $this->completion_percentage,
            'is_completed' => $this->is_completed,
            'progress_version' => $this->progress_version,
            'last_watched_at' => $this->last_watched_at,
            'episode' => new EpisodeResource($this->whenLoaded('episode')),
            'series' => new SeriesResource($this->whenLoaded('series')),
        ];
    }
}
