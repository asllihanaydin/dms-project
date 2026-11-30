<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StartWorkflowRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Sadece belgeyi düzenleme veya revize etme (checkout / update) yetkisi olanlar akış başlatabilir.
        $document = $this->route('document');
        $user = $this->user();

        if (!$user || !$document) {
            return false;
        }

        return $user->can('checkout', $document) || $user->can('update', $document);
    }

    public function rules(): array
    {
        return [
            // approvers dizisi zorunludur ve en az 1 kişi olmalıdır.
            'approvers' => ['required', 'array', 'min:1'],
            'approvers.*.user_id' => ['required', 'integer', 'exists:users,id'],
            'approvers.*.step_order' => ['required', 'integer', 'min:1'],
            'approvers.*.role_type' => ['nullable', 'string', 'in:reviewer,approver'],
            'auto_publish_on_approval' => ['nullable', 'boolean'],
        ];
    }
    
    public function messages(): array
    {
        return [
            'approvers.required' => 'Onay akışını başlatmak için en az bir onaycı seçmelisiniz.',
            'approvers.*.user_id.exists' => 'Seçilen onaycılardan biri sistemde bulunamadı.',
        ];
    }
}
