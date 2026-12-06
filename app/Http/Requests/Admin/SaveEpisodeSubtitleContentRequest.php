<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class SaveEpisodeSubtitleContentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('episodes.manage') ?? false;
    }

    public function rules(): array
    {
        return [
            'content' => ['required', 'string', 'max:2000000'],
        ];
    }
}
