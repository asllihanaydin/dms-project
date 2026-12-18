<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\DocumentType;
use App\Models\Folder;
use App\Models\FolderRolePermission;
use App\Services\ApprovalWorkflowTemplateService;
use App\Services\FolderService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RoleController extends Controller
{
    public function index()
    {
        $roles = Role::where('name', '!=', 'Super Admin')
            ->withCount(['users', 'permissions'])
            ->orderBy('hierarchy_level', 'desc')
            ->orderBy('name')
            ->get();

        $docTypeCounts = DB::table('role_category_permissions')
            ->select('role_id', DB::raw('COUNT(*) as total'))
            ->groupBy('role_id')
            ->pluck('total', 'role_id');

        $folderRuleCounts = FolderRolePermission::select('role_id', DB::raw('COUNT(*) as total'))
            ->groupBy('role_id')
            ->pluck('total', 'role_id');

        $protectedRoles = (array) config('dms.security.protected_roles', ['Super Admin', 'Admin']);

        return view('admin.roles.index', compact(
            'roles',
            'docTypeCounts',
            'folderRuleCounts',
            'protectedRoles'
        ));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name'            => 'required|string|max:255|unique:roles,name',
            'hierarchy_level' => 'required|integer|min:0|max:999',
        ], [
            'name.required'            => 'Rol adı zorunludur.',
            'name.unique'              => 'Bu isimde bir rol zaten mevcut.',
            'hierarchy_level.required' => 'Hiyerarşi seviyesi zorunludur.',
            'hierarchy_level.integer'  => 'Hiyerarşi seviyesi sayı olmalıdır.',
        ]);

        $role = Role::create([
            'name'            => trim($validated['name']),
            'guard_name'      => 'web',
            'hierarchy_level' => (int) $validated['hierarchy_level'],
        ]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        AuditLog::create([
            'user_id'        => Auth::id(),
            'event'          => 'role_created',
            'auditable_type' => Role::class,
            'auditable_id'   => $role->id,
            'new_values'     => ['name' => $role->name, 'hierarchy_level' => $role->hierarchy_level],
            'ip_address'     => $request->ip(),
            'user_agent'     => $request->userAgent(),
        ]);

        return back()->with('success', "Yeni rol ({$role->name}) başarıyla oluşturuldu.");
    }

    public function update(Request $request, Role $role)
    {
        if ($role->name === 'Super Admin') {
            return redirect()->route('admin.roles.index')
                ->with('error', 'Super Admin rolü düzenlenemez.');
        }

        $protectedRoles = (array) config('dms.security.protected_roles', ['Super Admin', 'Admin']);
        $isProtected = in_array($role->name, $protectedRoles, true);

        $validated = $request->validate([
            'name'            => 'required|string|max:255|unique:roles,name,' . $role->id,
            'hierarchy_level' => 'required|integer|min:0|max:999',
        ], [
            'name.required'            => 'Rol adı zorunludur.',
            'name.unique'              => 'Bu isimde başka bir rol zaten mevcut.',
            'hierarchy_level.required' => 'Hiyerarşi seviyesi zorunludur.',
        ]);

        $newName = trim($validated['name']);
        if ($isProtected && $newName !== $role->name) {
            return back()->with('error', 'Sistem için kritik olan kök rollerin adı değiştirilemez.');
        }

        $oldName = $role->name;
        $role->update([
            'name'            => $isProtected ? $role->name : $newName,
            'hierarchy_level' => (int) $validated['hierarchy_level'],
        ]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        AuditLog::create([
            'user_id'        => Auth::id(),
            'event'          => 'role_updated',
            'auditable_type' => Role::class,
            'auditable_id'   => $role->id,
            'old_values'     => ['name' => $oldName],
            'new_values'     => ['name' => $role->name, 'hierarchy_level' => $role->hierarchy_level],
            'ip_address'     => $request->ip(),
            'user_agent'     => $request->userAgent(),
        ]);

        return back()->with('success', 'Rol bilgileri başarıyla güncellendi.');
    }

    public function destroy(Request $request, Role $role)
    {
        $protectedRoles = (array) config('dms.security.protected_roles', ['Super Admin', 'Admin']);

        if (in_array($role->name, $protectedRoles, true)) {
            return back()->with('error', 'Sistem için kritik olan kök roller silinemez.');
        }

        $assignedCount = $role->users()->count();
        if ($assignedCount > 0) {
            return back()->with(
                'error',
                "'{$role->name}' rolüne atanmış {$assignedCount} kullanıcı bulunduğu için bu rol silinemez. Önce ilgili kullanıcıların rollerini değiştirin."
            );
        }

        $roleId = $role->id;
        $roleName = $role->name;
        $role->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        AuditLog::create([
            'user_id'        => Auth::id(),
            'event'          => 'role_deleted',
            'auditable_type' => Role::class,
            'auditable_id'   => $roleId,
            'old_values'     => ['name' => $roleName],
            'ip_address'     => $request->ip(),
            'user_agent'     => $request->userAgent(),
        ]);

        return back()->with('success', "'{$roleName}' rolü ve bu role bağlı tüm yetki tanımlamaları silindi.");
    }

    /**
     * MATRİS DETAY SAYFASI (4 Sekmeli UI İçin Veri Hazırlığı)
     */
    public function edit(Role $role, FolderService $folderService)
    {
        if ($role->name === 'Super Admin') {
            return redirect()->route('admin.roles.index')
                ->with('error', 'Super Admin rolünün matrisi değiştirilemez.');
        }

        ApprovalWorkflowTemplateService::ensurePermissionExists();
        \App\Services\FinancialMetadataService::ensurePermissionExists();

        $protectedRoles = (array) config('dms.security.protected_roles', ['Super Admin', 'Admin']);
        $isProtectedRole = in_array($role->name, $protectedRoles, true);
        $assignedUsersCount = $role->users()->count();

        // 1. Global İzinler
        $specialPermissions = Permission::where('name', 'not like', 'menu.%')
            ->orderBy('name')
            ->get();

        // 2. Menü İzinleri
        $menuPermissions = Permission::where('name', 'like', 'menu.%')
            ->orderBy('name')
            ->get();

        // 3. Doküman Tipleri
        $documentTypes = DocumentType::where('is_active', true)->orderBy('name')->get();
        $docTypeMatrix = DB::table('role_category_permissions')
            ->where('role_id', $role->id)
            ->get()
            ->keyBy('category');

        // 4. Klasörler (Hiyerarşik yol + mevcut rol kuralları)
        $foldersById = Folder::all()->keyBy('id');
        $flatFolders = $folderService->getFlatFolderList();
        $roleFolderPerms = FolderRolePermission::where('role_id', $role->id)
            ->get()
            ->keyBy('folder_id');

        return view('admin.roles.edit', compact(
            'role',
            'isProtectedRole',
            'assignedUsersCount',
            'specialPermissions',
            'menuPermissions',
            'documentTypes',
            'docTypeMatrix',
            'foldersById',
            'flatFolders',
            'roleFolderPerms'
        ));
    }
}
