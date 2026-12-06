<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\EpisodeSubtitle */
class EpisodeSubtitleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'episode_id' => $this->episode_id,
            'language' => $this->language,
            'label' => $this->label,
            'format' => $this->format,
            'file_url' => $this->resolveFileUrl(),
            'provider_track_id' => $this->when($request->user()?->isAdmin(), $this->provider_track_id),
            'is_default' => $this->is_default,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }

    private function resolveFileUrl(): ?string
    {
        if (! $this->file_path) {
            return null;
        }

        if (str_starts_with($this->file_path, 'http://') || str_starts_with($this->file_path, 'https://')) {
            return $this->file_path;
        }

        // Local SRT is converted to WebVTT for HTML5 / native players.
        return url('/api/v1/subtitle-files/'.$this->uuid);
    }
}
