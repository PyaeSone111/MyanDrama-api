<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateEpisodeSubtitleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('episodes.manage');
    }

    public function rules(): array
    {
        $subtitle = $this->route('subtitle');

        return [
            'language' => [
                'sometimes',
                'string',
                'max:16',
                Rule::unique('episode_subtitles', 'language')
                    ->ignore($subtitle->id)
                    ->where(fn ($query) => $query
                        ->where('episode_id', $subtitle->episode_id)
                        ->whereNull('deleted_at')),
            ],
            'label' => ['sometimes', 'string', 'max:100'],
            'format' => ['nullable', 'string', 'max:16'],
            'file_path' => ['nullable', 'string', 'max:500'],
            'provider_track_id' => ['nullable', 'string', 'max:255'],
            'is_default' => ['sometimes', 'boolean'],
        ];
    }
}
