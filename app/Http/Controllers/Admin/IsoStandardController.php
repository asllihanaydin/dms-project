<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\DocumentType;
use App\Models\SystemSetting;
use App\Services\FolderService;
use App\Services\IsoStandardCatalogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class IsoStandardController extends Controller
{
    public function __construct(
        protected IsoStandardCatalogService $catalogService,
        protected FolderService $folderService
    ) {}

    public function index(): View
    {
        $standards = $this->catalogService->all();
        $ruleDefinitions = IsoStandardCatalogService::getRuleDefinitions();
        $departments = Department::orderBy('name')->get(['id', 'name']);
        $departmentMap = $departments->pluck('name', 'id')->toArray();
        $flatFolders = $this->folderService->getFlatFolderList();
        $folderMap = [];
        foreach ($flatFolders as $fKey => $fVal) {
            if (is_object($fVal)) {
                $folderMap[(int) $fVal->id] = (string) ($fVal->indented_name ?? $fVal->name);
            } else {
                $folderMap[(int) $fKey] = (string) $fVal;
            }
        }
        $documentTypes = DocumentType::where('is_active', true)->orderBy('name')->get(['id', 'name']);
        $docTypeMap = $documentTypes->pluck('name', 'id')->toArray();
        $privacyLevels = SystemSetting::getByKey('privacy_levels', [
            'public'                => 'Herkese Açık',
            'internal'              => 'Kurum İçi',
            'confidential'          => 'Departmana Özel',
            'strictly_confidential' => 'Çok Gizli',
        ]);

        return view('admin.iso-standards.index', compact(
            'standards',
            'ruleDefinitions',
            'departments',
            'departmentMap',
            'flatFolders',
            'folderMap',
            'documentTypes',
            'docTypeMap',
            'privacyLevels'
        ));
    }

    public function store(Request $request): RedirectResponse
    {
        $payload = $this->validatePayload($request);
        $saved = $this->catalogService->saveStandard($payload, null);

        AuditLog::create([
            'user_id'        => Auth::id(),
            'event'          => 'iso_standard_created',
            'auditable_type' => SystemSetting::class,
            'auditable_id'   => 0,
            'new_values'     => ['id' => $saved['id'], 'code' => $saved['code'], 'rules_count' => count($saved['rules'])],
            'ip_address'     => $request->ip(),
            'user_agent'     => $request->userAgent(),
        ]);

        return redirect()->route('admin.iso-standards.index')
            ->with('success', "Yeni ISO standardı ({$saved['code']}) dinamik kataloğa eklendi.");
    }

    public function update(Request $request, string $standardId): RedirectResponse
    {
        if (!$this->catalogService->find($standardId)) {
            return redirect()->route('admin.iso-standards.index')
                ->with('error', 'Güncellenmek istenen ISO standardı bulunamadı.');
        }

        $payload = $this->validatePayload($request);
        $saved = $this->catalogService->saveStandard($payload, $standardId);

        AuditLog::create([
            'user_id'        => Auth::id(),
            'event'          => 'iso_standard_updated',
            'auditable_type' => SystemSetting::class,
            'auditable_id'   => 0,
            'new_values'     => [
                'id'            => $saved['id'],
                'code'          => $saved['code'],
                'departments'   => count($saved['department_ids']),
                'folders'       => count($saved['folder_ids']),
                'rules_count'   => count($saved['rules']),
            ],
            'ip_address'     => $request->ip(),
            'user_agent'     => $request->userAgent(),
        ]);

        return redirect()->route('admin.iso-standards.index')
            ->with('success', "{$saved['code']} kapsam ve kuralları başarıyla güncellendi.");
    }

    public function toggle(Request $request, string $standardId): RedirectResponse
    {
        $updated = $this->catalogService->toggleStandard($standardId);
        if (!$updated) {
            return redirect()->route('admin.iso-standards.index')
                ->with('error', 'Standart bulunamadı.');
        }

        if (!empty($updated['is_core'])) {
            return redirect()->route('admin.iso-standards.index')
                ->with('error', 'Çekirdek ISO 10013 standardı pasife alınamaz.');
        }

        $stateLabel = !empty($updated['is_active']) ? 'aktif' : 'pasif';
        return redirect()->route('admin.iso-standards.index')
            ->with('success', "{$updated['code']} {$stateLabel} duruma getirildi.");
    }

    public function destroy(Request $request, string $standardId): RedirectResponse
    {
        $existing = $this->catalogService->find($standardId);
        if (!$existing) {
            return redirect()->route('admin.iso-standards.index')
                ->with('error', 'Silinmek istenen standart bulunamadı.');
        }
        if (!empty($existing['is_core'])) {
            return redirect()->route('admin.iso-standards.index')
                ->with('error', 'Çekirdek ISO 10013 standardı silinemez.');
        }

        $this->catalogService->deleteStandard($standardId);

        AuditLog::create([
            'user_id'        => Auth::id(),
            'event'          => 'iso_standard_deleted',
            'auditable_type' => SystemSetting::class,
            'auditable_id'   => 0,
            'old_values'     => ['id' => $existing['id'], 'code' => $existing['code']],
            'ip_address'     => $request->ip(),
            'user_agent'     => $request->userAgent(),
        ]);

        return redirect()->route('admin.iso-standards.index')
            ->with('success', "{$existing['code']} katalogdan kaldırıldı.");
    }

    public function resetDefaults(Request $request): RedirectResponse
    {
        $catalog = $this->catalogService->resetToDefaults();

        AuditLog::create([
            'user_id'        => Auth::id(),
            'event'          => 'iso_standards_reset_defaults',
            'auditable_type' => SystemSetting::class,
            'auditable_id'   => 0,
            'new_values'     => ['standards_count' => count($catalog)],
            'ip_address'     => $request->ip(),
            'user_agent'     => $request->userAgent(),
        ]);

        return redirect()->route('admin.iso-standards.index')
            ->with('success', 'Varsayılan ISO standartları ve mevcut departman önerileri başarıyla yeniden senkronize edildi.');
    }

    /**
     * @return array<string, mixed>
     */
    protected function validatePayload(Request $request): array
    {
        $validated = $request->validate([
            'code'              => 'required|string|max:60',
            'name'              => 'required|string|max:160',
            'description'       => 'nullable|string|max:600',
            'badge_color'       => 'nullable|string|max:20',
            'is_active'         => 'nullable|boolean',
            'applies_globally'  => 'nullable|boolean',
            'department_ids'    => 'nullable|array',
            'department_ids.*'  => 'integer',
            'folder_ids'        => 'nullable|array',
            'folder_ids.*'      => 'integer',
            'document_type_ids' => 'nullable|array',
            'document_type_ids.*' => 'integer',
            'privacy_levels'    => 'nullable|array',
            'privacy_levels.*'  => 'string|max:60',
            'rules_json'        => 'nullable|string',
        ]);

        $rules = [];
        if (!empty($validated['rules_json'])) {
            $decoded = json_decode((string) $validated['rules_json'], true);
            if (is_array($decoded)) {
                $rules = $decoded;
            }
        }

        return [
            'code'              => $validated['code'],
            'name'              => $validated['name'],
            'description'       => $validated['description'] ?? '',
            'badge_color'       => $validated['badge_color'] ?? '#1d4ed8',
            'is_active'         => $request->boolean('is_active'),
            'applies_globally'  => $request->boolean('applies_globally'),
            'department_ids'    => $validated['department_ids'] ?? [],
            'folder_ids'        => $validated['folder_ids'] ?? [],
            'document_type_ids' => $validated['document_type_ids'] ?? [],
            'privacy_levels'    => $validated['privacy_levels'] ?? [],
            'rules'             => $rules,
        ];
    }
}
