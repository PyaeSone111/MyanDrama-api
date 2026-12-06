<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class ImportBunnyVideoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('bunny.manage')
            || $this->user()?->can('episodes.manage');
    }

    public function rules(): array
    {
        return [
            'bunny_video_id' => ['required', 'string', 'max:255'],
        ];
    }
}
