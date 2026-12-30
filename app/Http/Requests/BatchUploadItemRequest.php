<?php

namespace App\Http\Requests;

use App\Models\DocumentType;
use App\Models\SystemSetting;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BatchUploadItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        // JSON string olarak gelen dizileri (metadata, tags, approvers, notified_user_ids) otomatik çöz
        foreach (['metadata', 'tags', 'approvers', 'notified_user_ids'] as $jsonField) {
            $rawValue = $this->input($jsonField);
            if (is_string($rawValue) && $rawValue !== '') {
                $decoded = json_decode($rawValue, true);
                if (is_array($decoded)) {
                    $this->merge([$jsonField => $decoded]);
                }
            }
        }
    }

    public function rules(): array
    {
        $uploadSecurity = app(\App\Services\UploadFileSecurityService::class);
        $maxKb = $uploadSecurity->maxUploadCeilingKb();

        $privacyLevels = array_keys((array) SystemSetting::getByKey('privacy_levels', [
            'public' => 'Herkese Açık',
            'confidential' => 'Departmana Özel',
            'strictly_confidential' => 'Çok Gizli',
        ]));

        $mode = $this->input('mode', 'new');

        $rules = [
            'mode' => ['required', 'string', Rule::in(['new', 'revision'])],
            'file' => [
                'required',
                'file',
                'max:' . $maxKb,
                function ($attribute, $value, $fail) use ($uploadSecurity) {
                    if (!$value instanceof \Illuminate\Http\UploadedFile) {
                        return;
                    }
                    $error = $uploadSecurity->validateUploadedFile($value);
                    if ($error !== null) {
                        $fail($error);
                    }
                },
            ],
            'revision_type' => ['nullable', 'string', Rule::in(['minor', 'major'])],
            'revision_reason' => ['nullable', 'string', 'max:1000'],
            'title' => [$mode === 'new' ? 'required' : 'nullable', 'string', 'max:255'],
            'target_document_id' => [$mode === 'revision' ? 'required' : 'nullable', 'integer', 'exists:documents,id'],
            'folder_id' => [$mode === 'new' ? 'required' : 'nullable', 'integer', 'exists:folders,id'],
            'document_type_id' => [$mode === 'new' ? 'required' : 'nullable', 'integer', 'exists:document_types,id'],
            'related_department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'subject_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'privacy_level' => [$mode === 'new' ? 'required' : 'nullable', 'string', Rule::in($privacyLevels)],
            'is_indefinite' => ['nullable', 'boolean'],
            'review_at' => ['nullable', 'date'],
            'department_retention_years' => ['nullable', 'integer', 'min:0', 'max:100'],
            'archive_retention_years' => ['nullable', 'integer', 'min:0', 'max:100'],
            'validity_description' => ['nullable', 'string', 'max:1000'],
            'expire_at' => [
                'nullable',
                'date',
                function ($attribute, $value, $fail) use ($mode) {
                    if ($mode !== 'new') {
                        return;
                    }
                    $docTypeId = $this->input('document_type_id');
                    $isIndefinite = $this->boolean('is_indefinite');
                    if ($docTypeId && !$isIndefinite && empty($value)) {
                        $docType = DocumentType::find($docTypeId);
                        if ($docType && $docType->requires_expiration_date) {
                            $fail('Seçilen doküman tipi süreli olduğu için Geçerlilik Bitiş Tarihi girmeli veya "Süresiz" seçeneğini işaretlemelisiniz.');
                        }
                    }
                }
            ],
            'metadata' => ['nullable', 'array'],
            'tags' => ['nullable', 'array'],
            'approvers' => ['nullable', 'array'],
            'approvers.*.user_id' => ['required_with:approvers', 'integer', 'exists:users,id'],
            'approvers.*.step_order' => ['required_with:approvers', 'integer', 'min:1'],
            'approvers.*.role_type' => ['nullable', 'string', Rule::in(['reviewer', 'approver'])],
            'notified_user_ids' => ['nullable', 'array'],
            'allow_duplicate' => ['nullable', 'boolean'],
        ];

        // Seçilen doküman tipine ait özel alanları (custom_fields) doğrula
        if ($this->filled('document_type_id')) {
            $docType = DocumentType::find($this->input('document_type_id'));
            if ($docType && !empty($docType->custom_fields)) {
                $fields = is_string($docType->custom_fields)
                    ? json_decode($docType->custom_fields, true)
                    : $docType->custom_fields;

                if (is_array($fields)) {
                    foreach ($fields as $field) {
                        $fieldName = $field['name'] ?? null;
                        if (!$fieldName) {
                            continue;
                        }
                        $isRequired = $mode === 'new' && !empty($field['required']);
                        $fieldRules = [$isRequired ? 'required' : 'nullable'];
                        switch ($field['type'] ?? 'text') {
                            case 'number':
                            case 'integer':
                                $fieldRules[] = 'numeric';
                                break;
                            case 'date':
                                $fieldRules[] = 'date';
                                break;
                            case 'user':
                                $fieldRules[] = 'integer';
                                $fieldRules[] = 'exists:users,id';
                                break;
                            case 'select':
                                $fieldRules[] = 'string';
                                $fieldRules[] = 'max:255';
                                if (!empty($field['options']) && is_array($field['options'])) {
                                    $fieldRules[] = Rule::in($field['options']);
                                }
                                break;
                            default:
                                $fieldRules[] = 'string';
                                $fieldRules[] = 'max:65000';
                        }
                        $rules["metadata.{$fieldName}"] = $fieldRules;
                    }
                }
            }
        }

        return $rules;
    }

    public function attributes(): array
    {
        $attrs = [];
        if ($this->filled('document_type_id')) {
            $docType = DocumentType::find($this->input('document_type_id'));
            if ($docType && !empty($docType->custom_fields)) {
                $fields = is_string($docType->custom_fields)
                    ? json_decode($docType->custom_fields, true)
                    : $docType->custom_fields;

                if (is_array($fields)) {
                    foreach ($fields as $field) {
                        if (!empty($field['name']) && !empty($field['label'])) {
                            $attrs["metadata.{$field['name']}"] = $field['label'];
                        }
                    }
                }
            }
        }
        return $attrs;
    }

    public function messages(): array
    {
        $maxMb = (int) config('dms.uploads.max_single_file_size', 20);
        $maxVideoMb = (int) config('dms.uploads.max_video_file_size', 200);
        return [
            'file.required' => 'Yüklenecek fiziksel dosya bulunamadı.',
            'file.mimes' => 'Dosya formatı veya gerçek MIME içeriği sistem güvenlik kurallarına uygun değil.',
            'file.max' => "Dosya boyutu sınırını aşıyor (belgeler maks. {$maxMb} MB, videolar maks. {$maxVideoMb} MB).",
            'title.required' => 'Yeni belge için Belge Başlığı zorunludur.',
            'folder_id.required' => 'Yeni belge için Hedef Klasör seçimi zorunludur.',
            'document_type_id.required' => 'Yeni belge için Doküman Tipi seçimi zorunludur.',
            'privacy_level.required' => 'Yeni belge için Gizlilik Seviyesi seçimi zorunludur.',
            'target_document_id.required' => 'Revizyon modunda eşleştirilecek Hedef Belge seçilmelidir.',
            'revision_reason.required' => 'ISO 9001 kuralları gereği revizyon yüklerken Revizyon Açıklaması (en az 5 karakter) zorunludur.',
            'revision_reason.min' => 'Revizyon açıklaması en az 5 karakter olmalıdır.',
        ];
    }
}
