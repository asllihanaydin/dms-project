<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\DocumentType;
use App\Models\Folder;
use App\Models\FolderRolePermission;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RoleMatrixController extends Controller
{
    protected function guardSuperAdmin(Role $role): ?RedirectResponse
    {
        if ($role->name === 'Super Admin') {
            return redirect()->route('admin.roles.index')
                ->with('error', 'Super Admin rolünün yetki matrisi değiştirilemez.');
        }

        return null;
    }

    /**
     * 1. GLOBAL YETKİLERİ GÜNCELLE
     */
    public function updateGlobal(Request $request, Role $role)
    {
        if ($resp = $this->guardSuperAdmin($role)) {
            return $resp;
        }

        // Spatie'de syncPermissions yaparken Menü yetkilerini koruyoruz
        $requestedGlobals = array_values(array_filter((array) $request->input('permissions', []), 'is_string'));
        $existingMenus = $role->permissions()->where('name', 'like', 'menu.%')->pluck('name')->toArray();

        $validGlobals = Permission::whereIn('name', $requestedGlobals)
            ->where('name', 'not like', 'menu.%')
            ->pluck('name')
            ->toArray();

        $role->syncPermissions(array_merge($validGlobals, $existingMenus));
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        AuditLog::create([
            'user_id'        => Auth::id(),
            'event'          => 'role_matrix_global_updated',
            'auditable_type' => Role::class,
            'auditable_id'   => $role->id,
            'new_values'     => ['role' => $role->name, 'permissions' => $validGlobals],
            'ip_address'     => $request->ip(),
            'user_agent'     => $request->userAgent(),
        ]);

        return back()
            ->with('success', 'Global sistem yetkileri başarıyla güncellendi.')
            ->with('active_tab', 'tab-global');
    }

    /**
     * 2. DOKÜMAN TİPİ MATRİSİNİ GÜNCELLE
     */
    public function updateDocumentType(Request $request, Role $role)
    {
        if ($resp = $this->guardSuperAdmin($role)) {
            return $resp;
        }

        $permissions = (array) $request->input('permissions', []);
        $docTypesById = DocumentType::all()->keyBy('id');
        $docTypesByName = DocumentType::all()->keyBy('name');

        $savedCount = 0;

        DB::transaction(function () use ($role, $permissions, $docTypesById, $docTypesByName, &$savedCount) {
            DB::table('role_category_permissions')->where('role_id', $role->id)->delete();

            $insertData = [];
            $seenCategories = [];

            foreach ($permissions as $key => $actions) {
                if (!is_array($actions)) {
                    continue;
                }

                // Öncelikli olarak ID ile tam belge türü adını çöz (nokta/alt çizgi/boşluk bozulmasını önler)
                $categoryName = null;
                if (is_numeric($key) && $docTypesById->has((int) $key)) {
                    $categoryName = $docTypesById->get((int) $key)->name;
                } else {
                    $candidate = str_replace('_', ' ', (string) $key);
                    if ($docTypesByName->has($candidate)) {
                        $categoryName = $candidate;
                    } elseif ($docTypesByName->has((string) $key)) {
                        $categoryName = (string) $key;
                    }
                }

                if ($categoryName === null || isset($seenCategories[$categoryName])) {
                    continue;
                }

                $canView = isset($actions['can_view']) ? 1 : 0;
                $canCreate = isset($actions['can_create']) ? 1 : 0;
                $canEdit = isset($actions['can_edit']) ? 1 : 0;
                $canDelete = isset($actions['can_delete']) ? 1 : 0;
                $canManageVersions = isset($actions['can_manage_versions']) ? 1 : 0;

                if (!$canView && !$canCreate && !$canEdit && !$canDelete && !$canManageVersions) {
                    continue;
                }

                $seenCategories[$categoryName] = true;
                $insertData[] = [
                    'role_id'             => $role->id,
                    'category'            => $categoryName,
                    'can_view'            => $canView,
                    'can_create'          => $canCreate,
                    'can_edit'            => $canEdit,
                    'can_delete'          => $canDelete,
                    'can_manage_versions' => $canManageVersions,
                    'created_at'          => now(),
                    'updated_at'          => now(),
                ];
            }

            if (!empty($insertData)) {
                DB::table('role_category_permissions')->insert($insertData);
                $savedCount = count($insertData);
            }
        });

        AuditLog::create([
            'user_id'        => Auth::id(),
            'event'          => 'role_matrix_doctype_updated',
            'auditable_type' => Role::class,
            'auditable_id'   => $role->id,
            'new_values'     => ['role' => $role->name, 'rules_count' => $savedCount],
            'ip_address'     => $request->ip(),
            'user_agent'     => $request->userAgent(),
        ]);

        return back()
            ->with('success', 'Doküman tipine özel yetki matrisi başarıyla güncellendi.')
            ->with('active_tab', 'tab-doctype');
    }

    /**
     * 3. MENÜ ERİŞİM MATRİSİNİ GÜNCELLE
     */
    public function updateMenu(Request $request, Role $role)
    {
        if ($resp = $this->guardSuperAdmin($role)) {
            return $resp;
        }

        $requestedMenus = array_values(array_filter((array) $request->input('menu_permissions', []), 'is_string'));

        // Global yetkileri koruyarak sadece menü yetkilerini güncelliyoruz
        $existingGlobals = $role->permissions()->where('name', 'not like', 'menu.%')->pluck('name')->toArray();
        $validMenus = Permission::whereIn('name', $requestedMenus)
            ->where('name', 'like', 'menu.%')
            ->pluck('name')
            ->toArray();

        $role->syncPermissions(array_merge($existingGlobals, $validMenus));
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        AuditLog::create([
            'user_id'        => Auth::id(),
            'event'          => 'role_matrix_menu_updated',
            'auditable_type' => Role::class,
            'auditable_id'   => $role->id,
            'new_values'     => ['role' => $role->name, 'menus' => $validMenus],
            'ip_address'     => $request->ip(),
            'user_agent'     => $request->userAgent(),
        ]);

        return back()
            ->with('success', 'Menü ve navigasyon erişimleri başarıyla güncellendi.')
            ->with('active_tab', 'tab-menu');
    }

    /**
     * 4. KLASÖR YETKİ MATRİSİNİ GÜNCELLE
     */
    public function updateFolder(Request $request, Role $role)
    {
        if ($resp = $this->guardSuperAdmin($role)) {
            return $resp;
        }

        $folderPermissions = (array) $request->input('folder_permissions', []);
        $validFolderIds = Folder::pluck('id')->flip();
        $savedCount = 0;

        DB::transaction(function () use ($role, $folderPermissions, $validFolderIds, &$savedCount) {
            FolderRolePermission::where('role_id', $role->id)->delete();

            $insertData = [];
            foreach ($folderPermissions as $folderId => $perms) {
                if (!is_numeric($folderId) || !$validFolderIds->has((int) $folderId) || !is_array($perms)) {
                    continue;
                }

                $canView = isset($perms['can_view']) ? 1 : 0;
                $canUpload = isset($perms['can_upload']) ? 1 : 0;
                $canCreateSubfolder = isset($perms['can_create_subfolder']) ? 1 : 0;
                $canManage = isset($perms['can_manage']) ? 1 : 0;

                if (!$canView && !$canUpload && !$canCreateSubfolder && !$canManage) {
                    continue;
                }

                $insertData[] = [
                    'folder_id'            => (int) $folderId,
                    'role_id'              => $role->id,
                    'can_view'             => $canView,
                    'can_upload'           => $canUpload,
                    'can_create_subfolder' => $canCreateSubfolder,
                    'can_manage'           => $canManage,
                    'created_at'           => now(),
                    'updated_at'           => now(),
                ];
            }

            if (!empty($insertData)) {
                FolderRolePermission::insert($insertData);
                $savedCount = count($insertData);
            }
        });

        AuditLog::create([
            'user_id'        => Auth::id(),
            'event'          => 'role_matrix_folder_updated',
            'auditable_type' => Role::class,
            'auditable_id'   => $role->id,
            'new_values'     => ['role' => $role->name, 'folder_rules_count' => $savedCount],
            'ip_address'     => $request->ip(),
            'user_agent'     => $request->userAgent(),
        ]);

        return back()
            ->with('success', 'Klasör yetkileri başarıyla güncellendi.')
            ->with('active_tab', 'tab-folder');
    }
}
