<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\DocumentType;
use App\Models\UserGroup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;

class DocumentTypeController extends Controller
{
    /**
     * Doküman tipleri listesini, ilişkili departmanları ve belge sayılarını getirir.
     */
    public function index()
    {
        $documentTypes = DocumentType::with(['department', 'expiryNotifyGroup'])
            ->withCount('documents')
            ->orderBy('name')
            ->get();

        $departments = Department::orderBy('unit')->orderBy('name')->get();
        $userGroups = UserGroup::where('is_active', true)->orderBy('name')->get();

        return view('admin.document-types.index', compact('documentTypes', 'departments', 'userGroups'));
    }

    /**
     * Yeni doküman tipi ve dinamik form şablonunu kaydeder.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name'                   => 'required|string|max:255|unique:document_types,name',
            'department_id'          => 'nullable|integer|exists:departments,id',
            'expiry_notify_group_id' => 'nullable|integer|exists:user_groups,id',
            'custom_fields'          => 'nullable|array',
        ], [
            'name.required' => 'Doküman tipi adı zorunludur.',
            'name.unique'   => 'Bu isimde bir doküman tipi zaten mevcut.',
        ]);

        $fields = $this->processCustomFields($request->input('custom_fields'));

        $docType = DocumentType::create([
            'name'                     => trim($validated['name']),
            'department_id'            => $validated['department_id'] ?? null,
            'custom_fields'            => empty($fields) ? null : $fields,
            'requires_expiration_date' => $request->boolean('requires_expiration_date'),
            'is_form_based'            => $request->boolean('is_form_based'),
            'skip_iso_stamp'           => $request->boolean('skip_iso_stamp'),
            'expiry_notify_group_id'   => !empty($validated['expiry_notify_group_id']) ? (int) $validated['expiry_notify_group_id'] : null,
            'is_active'                => true,
        ]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        AuditLog::create([
            'user_id'        => Auth::id(),
            'event'          => 'document_type_created',
            'auditable_type' => DocumentType::class,
            'auditable_id'   => $docType->id,
            'new_values'     => [
                'name'          => $docType->name,
                'department_id' => $docType->department_id,
                'fields_count'  => count($fields),
            ],
            'ip_address'     => $request->ip(),
            'user_agent'     => $request->userAgent(),
        ]);

        return back()->with('success', "Yeni doküman tipi ({$docType->name}) başarıyla oluşturuldu.");
    }

    /**
     * Mevcut doküman tipini günceller ve yeniden adlandırıldıysa matris kurallarını senkronize tutar.
     */
    public function update(Request $request, DocumentType $documentType): RedirectResponse
    {
        $validated = $request->validate([
            'name'                   => 'required|string|max:255|unique:document_types,name,' . $documentType->id,
            'department_id'          => 'nullable|integer|exists:departments,id',
            'expiry_notify_group_id' => 'nullable|integer|exists:user_groups,id',
            'custom_fields'          => 'nullable|array',
        ], [
            'name.required' => 'Doküman tipi adı zorunludur.',
            'name.unique'   => 'Bu isimde başka bir doküman tipi zaten mevcut.',
        ]);

        $oldName = $documentType->name;
        $newName = trim($validated['name']);
        $fields = $this->processCustomFields($request->input('custom_fields'));

        DB::transaction(function () use ($documentType, $oldName, $newName, $validated, $fields, $request) {
            $documentType->update([
                'name'                     => $newName,
                'department_id'            => $validated['department_id'] ?? null,
                'custom_fields'            => empty($fields) ? null : $fields,
                'requires_expiration_date' => $request->boolean('requires_expiration_date'),
                'is_form_based'            => $request->boolean('is_form_based'),
                'skip_iso_stamp'           => $request->boolean('skip_iso_stamp'),
                'expiry_notify_group_id'   => !empty($validated['expiry_notify_group_id']) ? (int) $validated['expiry_notify_group_id'] : null,
            ]);

            if ($oldName !== $newName) {
                DB::table('role_category_permissions')
                    ->where('category', $oldName)
                    ->update(['category' => $newName, 'updated_at' => now()]);
            }
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        AuditLog::create([
            'user_id'        => Auth::id(),
            'event'          => 'document_type_updated',
            'auditable_type' => DocumentType::class,
            'auditable_id'   => $documentType->id,
            'old_values'     => ['name' => $oldName],
            'new_values'     => [
                'name'          => $newName,
                'department_id' => $documentType->department_id,
                'fields_count'  => count($fields),
            ],
            'ip_address'     => $request->ip(),
            'user_agent'     => $request->userAgent(),
        ]);

        return back()->with('success', 'Doküman tipi ve form alanları başarıyla güncellendi.');
    }

    /**
     * Doküman tipini siler (Bağlı belge varsa engeller; bağlı matris ve yetkileri temizler).
     */
    public function destroy(Request $request, DocumentType $documentType): RedirectResponse
    {
        $docCount = $documentType->documents()->count();
        if ($docCount > 0) {
            return back()->with(
                'error',
                "'{$documentType->name}' doküman tipine bağlı {$docCount} belge bulunduğu için silinemez. Önce ilgili belgelerin türünü değiştirin."
            );
        }

        $typeId = $documentType->id;
        $typeName = $documentType->name;

        DB::transaction(function () use ($documentType, $typeName) {
            DB::table('role_category_permissions')->where('category', $typeName)->delete();
            $documentType->delete();
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        AuditLog::create([
            'user_id'        => Auth::id(),
            'event'          => 'document_type_deleted',
            'auditable_type' => DocumentType::class,
            'auditable_id'   => $typeId,
            'old_values'     => ['name' => $typeName],
            'ip_address'     => $request->ip(),
            'user_agent'     => $request->userAgent(),
        ]);

        return back()->with('success', "'{$typeName}' doküman tipi ve bağlı tüm yetki kuralları silindi.");
    }

    /**
     * Arayüzden gelen dinamik form verisini temizler ve JSON'a hazırlar.
     */
    private function processCustomFields(?array $customFields): array
    {
        $fields = [];
        $seenKeys = [];
        if ($customFields) {
            foreach ($customFields as $field) {
                if (!is_array($field)) {
                    continue;
                }
                $label = trim((string) ($field['label'] ?? ''));
                $rawName = trim((string) ($field['name'] ?? ''));
                if ($label === '' || $rawName === '') {
                    continue;
                }
                $slugKey = Str::slug($rawName, '_');
                if ($slugKey === '' || isset($seenKeys[$slugKey])) {
                    continue;
                }
                $seenKeys[$slugKey] = true;

                $allowedTypes = ['text', 'number', 'date', 'textarea', 'select', 'user'];
                $type = in_array($field['type'] ?? 'text', $allowedTypes, true) ? $field['type'] : 'text';

                $fieldItem = [
                    'label'       => $label,
                    'name'        => $slugKey,
                    'type'        => $type,
                    'placeholder' => trim((string) ($field['placeholder'] ?? '')),
                    'required'    => !empty($field['required']),
                ];

                if ($type === 'select') {
                    $rawOptions = $field['options'] ?? ($field['options_text'] ?? '');
                    if (is_array($rawOptions)) {
                        $parsedOptions = $rawOptions;
                    } else {
                        $parsedOptions = preg_split('/[\r\n,;]+/', (string) $rawOptions) ?: [];
                    }
                    $cleanOptions = array_values(array_unique(array_filter(array_map(
                        static fn ($opt) => Str::limit(trim((string) $opt), 120, ''),
                        $parsedOptions
                    ), static fn ($opt) => $opt !== '')));

                    $fieldItem['options'] = array_slice($cleanOptions, 0, 50);
                }

                $fields[] = $fieldItem;
            }
        }
        return $fields;
    }
}
