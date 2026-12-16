<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CheckinDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        $uploadSecurity = app(\App\Services\UploadFileSecurityService::class);

        $fileRules = [
            'file',
            'max:20480', // Dosya başına maksimum 20 MB
            function ($attribute, $value, $fail) use ($uploadSecurity) {
                if (!$value instanceof \Illuminate\Http\UploadedFile) {
                    return;
                }
                $error = $uploadSecurity->validateUploadedFile($value);
                if ($error !== null) {
                    $fail($error);
                }
            },
        ];

        // Çoklu revizyon yüklemesi (files[]) gönderildiyse
        if ($this->hasFile('files')) {
            return [
                'files' => ['required', 'array', 'min:1', 'max:20'],
                'files.*' => array_merge(['required'], $fileRules),
                'version_numbers' => ['nullable', 'array'],
                'version_numbers.*' => ['nullable', 'string', 'max:20', 'regex:/^[vV]?[0-9]+(\.[0-9]+)?$/'],
                'revision_reasons' => ['nullable', 'array'],
                'revision_reasons.*' => ['nullable', 'string', 'max:1000'],
                'revision_reason' => ['nullable', 'string', 'max:1000'],
            ];
        }

        // Geriye dönük uyumlu tekli revizyon yüklemesi (file)
        return [
            'file' => array_merge(['required'], $fileRules),
            'version_number' => ['nullable', 'string', 'max:20', 'regex:/^[vV]?[0-9]+(\.[0-9]+)?$/'],
            'revision_type' => ['nullable', 'string', 'in:minor,major'],
            'revision_reason' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'file.required' => 'Lütfen yeni versiyon için en az bir dosya seçin.',
            'file.mimes' => 'Sisteme sadece PDF, Word, Excel, Görsel, Arşiv ve HTML formatında belgeler yüklenebilir.',
            'file.max' => 'Yükleyeceğiniz dosya boyutu 20 MB sınırını aşamaz.',
            'files.required' => 'Lütfen yüklemek için en az bir revizyon dosyası seçin.',
            'files.max' => 'Tek seferde en fazla 20 adet revizyon dosyası yükleyebilirsiniz.',
            'files.*.mimes' => 'Sisteme sadece PDF, Word, Excel, Görsel, Arşiv ve HTML formatında belgeler yüklenebilir.',
            'files.*.max' => 'Dosyalardan biri 20 MB boyut sınırını aşıyor.',
            'version_number.regex' => 'Revizyon numarası geçerli formatta olmalıdır (Örn: 2, 3, 1.1).',
            'version_numbers.*.regex' => 'Revizyon numaraları geçerli formatta olmalıdır (Örn: 2, 3, 1.1).',
        ];
    }
}
