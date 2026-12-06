<?php

namespace App\Http\Requests\Admin;

use App\Enums\PublicationStatus;
use App\Enums\ReleaseStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSeriesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('series.manage') ?? false;
    }

    public function rules(): array
    {
        $seriesId = $this->route('series')?->id;

        return [
            'title' => ['sometimes', 'string', 'max:255'],
            'title_my' => ['sometimes', 'nullable', 'string', 'max:255'],
            'original_title' => ['sometimes', 'nullable', 'string', 'max:255'],
            'slug' => ['sometimes', 'string', 'max:255', Rule::unique('series', 'slug')->ignore($seriesId)],
            'short_description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'description' => ['sometimes', 'nullable', 'string'],
            'cover_image_path' => ['sometimes', 'nullable', 'string', 'max:255'],
            'landscape_banner_path' => ['sometimes', 'nullable', 'string', 'max:255'],
            'trailer_video_id' => ['sometimes', 'nullable', 'string', 'max:255'],
            'original_language' => ['sometimes', 'nullable', 'string', 'max:16'],
            'subtitle_languages' => ['sometimes', 'nullable', 'array'],
            'country' => ['sometimes', 'nullable', 'string', 'max:64'],
            'release_year' => ['sometimes', 'nullable', 'integer', 'min:1900', 'max:2100'],
            'cast' => ['sometimes', 'nullable', 'string'],
            'director' => ['sometimes', 'nullable', 'string', 'max:255'],
            'expected_total_episodes' => ['sometimes', 'integer', 'min:0'],
            'free_episode_count' => ['sometimes', 'integer', 'min:0'],
            'publication_status' => ['sometimes', Rule::enum(PublicationStatus::class)],
            'release_status' => ['sometimes', Rule::enum(ReleaseStatus::class)],
            'is_featured' => ['sometimes', 'boolean'],
            'is_recommended' => ['sometimes', 'boolean'],
            'trending_override' => ['sometimes', 'boolean'],
            'display_order' => ['sometimes', 'integer', 'min:0'],
            'category_ids' => ['sometimes', 'array'],
            'category_ids.*' => ['integer', 'exists:categories,id'],
            'tag_ids' => ['sometimes', 'array'],
            'tag_ids.*' => ['integer', 'exists:tags,id'],
            'tags' => ['sometimes', 'array'],
            'tags.*' => ['string', 'max:80'],
        ];
    }
}
