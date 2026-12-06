<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Series */
class SeriesResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $publishedCount = $this->published_episode_count ?? 0;

        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'title' => $this->title,
            'title_my' => $this->title_my,
            'original_title' => $this->original_title,
            'slug' => $this->slug,
            'short_description' => $this->short_description,
            'description' => $this->description,
            'cover_image_url' => $this->cover_image_path ? asset('storage/'.$this->cover_image_path) : null,
            'landscape_banner_url' => $this->landscape_banner_path ? asset('storage/'.$this->landscape_banner_path) : null,
            'trailer_video_id' => $this->trailer_video_id,
            'original_language' => $this->original_language,
            'subtitle_languages' => $this->subtitle_languages ?? [],
            'country' => $this->country,
            'release_year' => $this->release_year,
            'cast' => $this->cast,
            'director' => $this->director,
            'expected_total_episodes' => $this->expected_total_episodes,
            'published_episode_count' => (int) $publishedCount,
            'free_episode_count' => $this->free_episode_count,
            'publication_status' => $this->publication_status?->value ?? $this->publication_status,
            'release_status' => $this->release_status?->value ?? $this->release_status,
            'is_featured' => $this->is_featured,
            'is_recommended' => $this->is_recommended,
            'trending_override' => $this->trending_override,
            'display_order' => $this->display_order,
            'view_count' => $this->view_count,
            'like_count' => $this->like_count,
            'trending_score' => $this->trending_score,
            'published_at' => $this->published_at,
            'categories' => CategoryResource::collection($this->whenLoaded('categories')),
            'tags' => TagResource::collection($this->whenLoaded('tags')),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
