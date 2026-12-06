<?php

namespace App\Http\Resources;

use App\Services\Content\EpisodeAccessService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Episode */
class EpisodeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $access = $this->resolved_access
            ?? app(EpisodeAccessService::class)->resolveAccess($this->resource);

        $viewer = $request->user();
        $unlockedForViewer = $access === 'free'
            || ($viewer && method_exists($viewer, 'hasActiveSubscription') && $viewer->hasActiveSubscription());

        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'series_id' => $this->series_id,
            'episode_number' => $this->episode_number,
            'title' => $this->title,
            'description' => $this->description,
            'thumbnail_url' => $this->thumbnail_path ? asset('storage/'.$this->thumbnail_path) : null,
            'duration_seconds' => $this->duration_seconds,
            'access_type' => $this->access_type?->value ?? $this->access_type,
            'resolved_access' => $access,
            'is_locked' => ! $unlockedForViewer,
            'video_processing_status' => $this->video_processing_status?->value ?? $this->video_processing_status,
            'publication_status' => $this->publication_status?->value ?? $this->publication_status,
            'release_date' => $this->release_date,
            'display_order' => $this->display_order,
            'view_count' => $this->view_count,
            'like_count' => $this->like_count,
            'bunny_video_id' => $this->when($request->user()?->isAdmin(), $this->bunny_video_id),
            'bunny_library_id' => $this->when($request->user()?->isAdmin(), $this->bunny_library_id),
            'series' => new SeriesResource($this->whenLoaded('series')),
            'subtitles' => EpisodeSubtitleResource::collection($this->whenLoaded('subtitles')),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
