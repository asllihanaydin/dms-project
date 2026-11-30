<?php

namespace App\Http\Controllers;

use App\Models\SavedFilter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class SavedFilterController extends Controller
{
    /**
     * Kullanıcının mevcut arama/filtre kombinasyonunu isimlendirerek kaydeder.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'module' => 'nullable|string|in:documents,audit_logs',
            'filters_json' => 'nullable|string',
        ], [
            'name.required' => 'Lütfen kayıtlı filtre için bir isim girin.',
            'name.max' => 'Filtre adı en fazla 100 karakter olabilir.',
        ]);

        $allowedKeys = [
            'q',
            'status',
            'privacy',
            'department_id',
            'folder_id',
            'document_type_id',
            'tag_id',
            'is_locked',
            'review_due',
            'start_date',
            'end_date',
        ];

        $filters = [];

        if (!empty($validated['filters_json'])) {
            $decoded = json_decode($validated['filters_json'], true);
            if (is_array($decoded)) {
                foreach ($allowedKeys as $key) {
                    if (isset($decoded[$key]) && $decoded[$key] !== '' && $decoded[$key] !== null) {
                        $filters[$key] = (string) $decoded[$key];
                    }
                }
            }
        } else {
            foreach ($allowedKeys as $key) {
                $val = $request->input($key);
                if ($val !== null && $val !== '') {
                    $filters[$key] = (string) $val;
                }
            }
        }

        if (empty($filters)) {
            return back()->with('warning', 'Kaydedilecek aktif bir filtre kriteri bulunamadı. Lütfen önce en az bir filtre seçin.');
        }

        SavedFilter::create([
            'user_id' => Auth::id(),
            'name' => trim($validated['name']),
            'module' => $validated['module'] ?? 'documents',
            'filters_json' => $filters,
        ]);

        return back()->with('success', "'{$validated['name']}' filtresi hızlı erişim listenize kaydedildi.");
    }

    /**
     * Kullanıcının kendi kayıtlı filtresini siler (Strict IDOR Korumalı).
     */
    public function destroy(SavedFilter $savedFilter): RedirectResponse
    {
        if ((int) $savedFilter->user_id !== (int) Auth::id()) {
            abort(403, 'Bu kayıtlı filtreyi silme yetkiniz bulunmuyor.');
        }

        $filterName = $savedFilter->name;
        $savedFilter->delete();

        return back()->with('success', "'{$filterName}' kayıtlı filtresi silindi.");
    }
}
