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
            'include_subfolders',
            'document_type_id',
            'tag_id',
            'is_locked',
            'review_due',
            'start_date',
            'end_date',
            'sort',
        ];
        $nestedMetaKeys = ['meta', 'meta_min', 'meta_max'];

        $filters = [];

        if (!empty($validated['filters_json'])) {
            $decoded = json_decode($validated['filters_json'], true);
            if (is_array($decoded)) {
                foreach ($allowedKeys as $key) {
                    if (isset($decoded[$key]) && $decoded[$key] !== '' && $decoded[$key] !== null && !is_array($decoded[$key])) {
                        $filters[$key] = (string) $decoded[$key];
                    }
                }
                foreach ($nestedMetaKeys as $nKey) {
                    if (isset($decoded[$nKey]) && is_array($decoded[$nKey])) {
                        $cleanNested = [];
                        foreach ($decoded[$nKey] as $mKey => $mVal) {
                            $mKeyStr = trim((string) $mKey);
                            $mValStr = trim((string) $mVal);
                            if (preg_match('/^[a-zA-Z0-9_]{1,64}$/', $mKeyStr) && $mValStr !== '') {
                                $cleanNested[$mKeyStr] = $mValStr;
                            }
                        }
                        if (!empty($cleanNested)) {
                            $filters[$nKey] = $cleanNested;
                        }
                    }
                }
            }
        } else {
            foreach ($allowedKeys as $key) {
                $val = $request->input($key);
                if ($val !== null && $val !== '' && !is_array($val)) {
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
            'filters' => $filters,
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
