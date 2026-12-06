<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UploadEpisodeSubtitleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('episodes.manage') ?? false;
    }

    public function rules(): array
    {
        $languages = array_keys(config('subtitles.languages', ['en' => 'English', 'my' => 'မြန်မာ']));

        return [
            'language' => ['required', 'string', 'max:16', Rule::in($languages)],
            'label' => ['nullable', 'string', 'max:100'],
            'is_default' => ['sometimes', 'boolean'],
            'file' => [
                'required',
                'file',
                'max:'.(int) config('subtitles.max_upload_kb', 2048),
                'extensions:srt,txt',
            ],
        ];
    }
}
