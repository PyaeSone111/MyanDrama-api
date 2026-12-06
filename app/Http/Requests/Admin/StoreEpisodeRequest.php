<?php

namespace App\Http\Requests\Admin;

use App\Enums\EpisodeAccessType;
use App\Enums\PublicationStatus;
use App\Enums\VideoProcessingStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreEpisodeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('episodes.manage') ?? false;
    }

    public function rules(): array
    {
        return [
            'episode_number' => ['nullable', 'integer', 'min:1'],
            'title' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'thumbnail_path' => ['nullable', 'string', 'max:255'],
            'bunny_video_id' => ['nullable', 'string', 'max:255'],
            'bunny_library_id' => ['nullable', 'string', 'max:255'],
            'duration_seconds' => ['nullable', 'integer', 'min:0'],
            'access_type' => ['nullable', Rule::enum(EpisodeAccessType::class)],
            'video_processing_status' => ['nullable', Rule::enum(VideoProcessingStatus::class)],
            'publication_status' => ['nullable', Rule::enum(PublicationStatus::class)],
            'release_date' => ['nullable', 'date'],
            'display_order' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
