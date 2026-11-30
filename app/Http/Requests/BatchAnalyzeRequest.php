<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class BatchAnalyzeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'files' => ['required', 'array', 'min:1', 'max:200'],
            'files.*.client_id' => ['required', 'string', 'max:100'],
            'files.*.name' => ['required', 'string', 'max:255'],
            'files.*.size' => ['nullable', 'integer', 'min:0'],
            'files.*.type' => ['nullable', 'string', 'max:150'],
        ];
    }

    public function messages(): array
    {
        return [
            'files.required' => 'Analiz edilecek en az bir dosya bilgisi gönderilmelidir.',
            'files.max' => 'Tek seferde en fazla 200 dosya analiz edilebilir.',
        ];
    }
}
