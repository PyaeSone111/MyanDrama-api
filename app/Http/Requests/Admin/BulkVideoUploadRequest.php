<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class BulkVideoUploadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('bunny.manage')
            || $this->user()?->can('episodes.manage');
    }

    public function rules(): array
    {
        return [
            'episode_ids' => ['required', 'array', 'min:1'],
            'episode_ids.*' => ['required', 'uuid', 'exists:episodes,uuid'],
        ];
    }
}
