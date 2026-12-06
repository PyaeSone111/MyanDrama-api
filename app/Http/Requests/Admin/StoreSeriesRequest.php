<?php

namespace App\Http\Requests\Admin;

use App\Enums\PublicationStatus;
use App\Enums\ReleaseStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSeriesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('series.manage') ?? false;
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'title_my' => ['nullable', 'string', 'max:255'],
            'original_title' => ['nullable', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255', 'unique:series,slug'],
            'short_description' => ['nullable', 'string', 'max:500'],
            'description' => ['nullable', 'string'],
            'cover_image_path' => ['nullable', 'string', 'max:255'],
            'landscape_banner_path' => ['nullable', 'string', 'max:255'],
            'trailer_video_id' => ['nullable', 'string', 'max:255'],
            'original_language' => ['nullable', 'string', 'max:16'],
            'subtitle_languages' => ['nullable', 'array'],
            'country' => ['nullable', 'string', 'max:64'],
            'release_year' => ['nullable', 'integer', 'min:1900', 'max:2100'],
            'cast' => ['nullable', 'string'],
            'director' => ['nullable', 'string', 'max:255'],
            'expected_total_episodes' => ['nullable', 'integer', 'min:0'],
            'free_episode_count' => ['nullable', 'integer', 'min:0'],
            'publication_status' => ['nullable', Rule::enum(PublicationStatus::class)],
            'release_status' => ['nullable', Rule::enum(ReleaseStatus::class)],
            'is_featured' => ['sometimes', 'boolean'],
            'is_recommended' => ['sometimes', 'boolean'],
            'trending_override' => ['sometimes', 'boolean'],
            'display_order' => ['nullable', 'integer', 'min:0'],
            'category_ids' => ['nullable', 'array'],
            'category_ids.*' => ['integer', 'exists:categories,id'],
            'tag_ids' => ['nullable', 'array'],
            'tag_ids.*' => ['integer', 'exists:tags,id'],
            'tags' => ['nullable', 'array'],
            'tags.*' => ['string', 'max:80'],
        ];
    }
}
