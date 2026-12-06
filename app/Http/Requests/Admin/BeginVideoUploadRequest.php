<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class BeginVideoUploadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('bunny.manage')
            || $this->user()?->can('episodes.manage');
    }

    public function rules(): array
    {
        return [
            'title' => ['nullable', 'string', 'max:255'],
            'original_filename' => ['nullable', 'string', 'max:255'],
        ];
    }
}
