<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\VideoUpload */
class VideoUploadResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'episode_id' => $this->episode_id,
            'original_filename' => $this->original_filename,
            'bunny_video_id' => $this->bunny_video_id,
            'bunny_library_id' => $this->bunny_library_id,
            'status' => $this->status?->value ?? $this->status,
            'progress_percent' => $this->progress_percent,
            'error_message' => $this->error_message,
            'completed_at' => $this->completed_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
