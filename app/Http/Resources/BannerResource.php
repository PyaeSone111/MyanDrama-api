<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Banner */
class BannerResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'title' => $this->title,
            'image_url' => $this->image_path ? asset('storage/'.$this->image_path) : null,
            'mobile_image_url' => $this->mobile_image_path ? asset('storage/'.$this->mobile_image_path) : null,
            'destination_type' => $this->destination_type,
            'destination_url' => $this->destination_url,
            'display_order' => $this->display_order,
            'starts_at' => $this->starts_at,
            'ends_at' => $this->ends_at,
            'is_active' => $this->is_active,
            'series' => new SeriesResource($this->whenLoaded('series')),
        ];
    }
}
