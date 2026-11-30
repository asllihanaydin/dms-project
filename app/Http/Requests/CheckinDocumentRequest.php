<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CheckinDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Kullanıcı giriş yapmış mı? (Kilitleyen kişi kontrolünü Controller'da yapıyoruz)
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            // ZIRHLI DOSYA KONTROLÜ
            'file' => [
                'required',
                'file',
                'mimes:pdf,doc,docx,xls,xlsx,jpg,jpeg,png,zip,rar,html',
                'max:20480' // Maksimum 20 MB
            ],
            // Major (+1.0) veya Minor (+0.1) versiyon tipi
            'revision_type' => ['nullable', 'string', 'in:minor,major'],
            // ISO 9001: Yeni versiyon yüklerken revizyon nedeni zorunludur
            'revision_reason' => ['required', 'string', 'min:5', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'file.required' => 'Lütfen yeni versiyon için bir dosya seçin.',
            'file.mimes' => 'Sisteme sadece PDF, Word, Excel, Görsel, Arşiv ve HTML formatında belgeler yüklenebilir.',
            'file.max' => 'Yükleyeceğiniz dosya boyutu 20 MB sınırını aşamaz.',
            'revision_reason.required' => 'ISO 9001 kuralları gereği yeni versiyon yüklerken Revizyon Nedeni girilmesi zorunludur.',
            'revision_reason.min' => 'Revizyon nedeni en az 5 karakter olmalıdır.',
        ];
    }
}
