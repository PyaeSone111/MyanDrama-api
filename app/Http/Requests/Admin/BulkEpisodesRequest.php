<?php

namespace App\Http\Requests\Admin;

use App\Enums\EpisodeAccessType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BulkEpisodesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('episodes.manage') ?? false;
    }

    public function rules(): array
    {
        if ($this->routeIs('*.bulkStore') || $this->is('*/episodes/bulk')) {
            return [
                'episodes' => ['required', 'array', 'min:1'],
                'episodes.*.episode_number' => ['nullable', 'integer', 'min:1'],
                'episodes.*.title' => ['nullable', 'string', 'max:255'],
                'episodes.*.description' => ['nullable', 'string'],
                'episodes.*.access_type' => ['nullable', Rule::enum(EpisodeAccessType::class)],
                'episodes.*.bunny_video_id' => ['nullable', 'string', 'max:255'],
                'episodes.*.bunny_library_id' => ['nullable', 'string', 'max:255'],
                'episodes.*.duration_seconds' => ['nullable', 'integer', 'min:0'],
            ];
        }

        return [
            'episode_ids' => ['required', 'array', 'min:1'],
            'episode_ids.*' => ['string'],
            'access_type' => [
                Rule::requiredIf(fn () => $this->is('*/episodes/bulk-access')),
                Rule::enum(EpisodeAccessType::class),
            ],
        ];
    }
}
