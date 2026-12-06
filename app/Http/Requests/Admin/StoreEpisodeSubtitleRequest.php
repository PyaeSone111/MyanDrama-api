<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreEpisodeSubtitleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('episodes.manage');
    }

    public function rules(): array
    {
        $episode = $this->route('episode');

        return [
            'language' => [
                'required',
                'string',
                'max:16',
                Rule::in(array_keys(config('subtitles.languages', ['en' => 'English', 'my' => 'မြန်မာ']))),
                Rule::unique('episode_subtitles', 'language')
                    ->where(fn ($query) => $query
                        ->where('episode_id', $episode->id)
                        ->whereNull('deleted_at')),
            ],
            'label' => ['required', 'string', 'max:100'],
            'format' => ['nullable', 'string', 'max:16'],
            'file_path' => ['nullable', 'string', 'max:500'],
            'provider_track_id' => ['nullable', 'string', 'max:255'],
            'is_default' => ['sometimes', 'boolean'],
        ];
    }
}
