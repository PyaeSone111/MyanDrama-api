<?php

namespace App\Http\Requests\Admin;

use App\Enums\EpisodeAccessType;
use App\Enums\PublicationStatus;
use App\Enums\ReleaseStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BulkImportSeriesRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return ($user?->can('series.manage') && $user?->can('episodes.manage')) ?? false;
    }

    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1', 'max:30'],
            'items.*.client_key' => ['required', 'string', 'max:80'],
            'items.*.title' => ['required', 'string', 'max:255'],
            'items.*.title_my' => ['nullable', 'string', 'max:255'],
            'items.*.original_title' => ['nullable', 'string', 'max:255'],
            'items.*.slug' => ['nullable', 'string', 'max:255'],
            'items.*.short_description' => ['nullable', 'string', 'max:500'],
            'items.*.description' => ['nullable', 'string'],
            'items.*.free_episode_count' => ['nullable', 'integer', 'min:0'],
            'items.*.expected_total_episodes' => ['nullable', 'integer', 'min:0'],
            'items.*.publication_status' => ['nullable', Rule::enum(PublicationStatus::class)],
            'items.*.release_status' => ['nullable', Rule::enum(ReleaseStatus::class)],
            'items.*.category_ids' => ['nullable', 'array'],
            'items.*.category_ids.*' => ['integer', 'exists:categories,id'],
            'items.*.tag_ids' => ['nullable', 'array'],
            'items.*.tag_ids.*' => ['integer', 'exists:tags,id'],
            'items.*.tags' => ['nullable', 'array'],
            'items.*.tags.*' => ['string', 'max:80'],
            'items.*.episodes' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.episodes.*.client_key' => ['required', 'string', 'max:80'],
            'items.*.episodes.*.episode_number' => ['required', 'integer', 'min:1'],
            'items.*.episodes.*.title' => ['nullable', 'string', 'max:255'],
            'items.*.episodes.*.access_type' => ['nullable', Rule::enum(EpisodeAccessType::class)],
            'items.*.episodes.*.description' => ['nullable', 'string'],
        ];
    }
}
