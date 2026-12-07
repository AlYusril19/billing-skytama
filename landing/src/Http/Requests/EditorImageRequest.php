<?php

namespace Landing\Http\Requests;

use Landing\Support\ImageStore;

/** Gambar yang disisipkan lewat editor teks kaya (field "file", format TinyMCE). */
class EditorImageRequest extends LandingRequest
{
    public function rules(): array
    {
        return ['file' => ImageStore::rules(true)];
    }

    public function attributes(): array
    {
        return ['file' => 'Gambar'];
    }

    public function messages(): array
    {
        return parent::messages() + ImageStore::messages('file');
    }
}
