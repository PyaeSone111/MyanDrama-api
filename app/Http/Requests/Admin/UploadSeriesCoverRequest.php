<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class UploadSeriesCoverRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('series.manage') ?? false;
    }

    public function rules(): array
    {
        return [
            'cover' => [
                'required',
                'file',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:5120',
            ],
        ];
    }
}
