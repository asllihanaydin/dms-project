<?php

namespace App\Http\Controllers;

use App\Models\Folder;
use App\Models\User; // YENİ EKLENDİ
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth; // YENİ EKLENDİ

class FolderPermissionController extends Controller
{
    /**
     * AJAX için: Seçilen klasörün mevcut ROL yetkilerini JSON döner.
     */
    public function getPermissions(Folder $folder)
    {
        if (!Auth::user()->hasAnyRole(['Super Admin', 'Admin']) && !Auth::user()->can_manage_acl) {
            abort(403, 'Güvenlik ve Yetki Matrisini görüntüleme (ACL) izniniz bulunmamaktadır.');
        }

        // Yetkileri role_id anahtarıyla formatlayarak gönderiyoruz ki JS kolay okusun
        return response()->json(
            $folder->rolePermissions->keyBy('role_id')
        );
    }

    /**
     * Formdan gelen ROL matris verilerini veritabanına yazar (Sync)
     */
    public function sync(Request $request, Folder $folder)
    {
        // YENİ ACL KİLİDİ: Sadece Adminler veya ACL yöneticileri Rol Matrisini değiştirebilir!
        if (!Auth::user()->hasAnyRole(['Super Admin', 'Admin']) && !Auth::user()->can_manage_acl) {
            abort(403, 'Güvenlik ve Yetki Matrisini yönetme (ACL) izniniz bulunmamaktadır.');
        }

        $request->validate([
            'permissions' => 'nullable|array'
        ]);

        try {
            DB::transaction(function () use ($request, $folder) {
                $oldRoleIds = $folder->rolePermissions()->pluck('role_id')->toArray();

                // 1. Önce bu klasörün tüm eski yetkilerini temizle
                $folder->rolePermissions()->delete();

                // 2. Formdan seçili (checked) olarak gelen yeni yetkileri yaz
                if ($request->has('permissions')) {
                    foreach ($request->permissions as $roleId => $perms) {
                        $folder->rolePermissions()->create([
                            'role_id' => $roleId,
                            'can_view' => isset($perms['can_view']),
                            'can_upload' => isset($perms['can_upload']),
                            'can_create_subfolder' => isset($perms['can_create_subfolder']),
                            'can_manage' => isset($perms['can_manage']),
                        ]);
                    }
                }

                \App\Models\AuditLog::create([
                    'user_id' => Auth::id(),
                    'event' => 'permission_updated',
                    'auditable_type' => Folder::class,
                    'auditable_id' => $folder->id,
                    'old_values' => ['role_ids' => $oldRoleIds],
                    'new_values' => ['role_ids' => array_keys((array) $request->input('permissions', []))],
                    'ip_address' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                ]);
            });

            return back()->with('success', '✅ ' . $folder->name . ' klasörünün rol yetkileri başarıyla güncellendi.');
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('Klasör Yetki Matrisi Hatası: ' . $e->getMessage());
            return back()->with('error', 'Yetkiler kaydedilirken bir hata oluştu.');
        }
    }

    /**
     * YENİ: Klasöre yeni bir İSTİSNA KULLANICI yetkisi ekler (Granular ACL).
     */
    public function store(Request $request, Folder $folder)
    {
        // YENİ ACL KİLİDİ: Sadece Adminler veya ACL yöneticileri!
        if (!Auth::user()->hasAnyRole(['Super Admin', 'Admin']) && !Auth::user()->can_manage_acl) {
            abort(403, 'Güvenlik ve Yetki Matrisini yönetme (ACL) izniniz bulunmamaktadır.');
        }

        $request->validate([
            'user_id' => 'required|exists:users,id',
            'access_level' => 'required|in:read,upload,manage'
        ]);

        $existing = \App\Models\FolderUserPermission::where('user_id', $request->user_id)
            ->where('folder_id', $folder->id)
            ->first();
        $targetUser = User::find($request->user_id);

        \App\Models\FolderUserPermission::updateOrCreate(
            ['user_id' => $request->user_id, 'folder_id' => $folder->id],
            ['access_level' => $request->access_level]
        );

        \App\Models\AuditLog::create([
            'user_id' => Auth::id(),
            'event' => $existing ? 'permission_updated' : 'permission_granted',
            'auditable_type' => Folder::class,
            'auditable_id' => $folder->id,
            'old_values' => $existing ? [
                'user_id' => (int) $request->user_id,
                'user_name' => $targetUser?->name,
                'access_level' => $existing->access_level,
            ] : null,
            'new_values' => [
                'user_id' => (int) $request->user_id,
                'user_name' => $targetUser?->name,
                'access_level' => $request->access_level,
            ],
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return back()->with('success', 'Kullanıcıya klasör için özel yetki başarıyla tanımlandı.');
    }

    /**
     * YENİ: Klasörden İSTİSNA KULLANICI yetkisini siler (Granular ACL).
     */
    public function destroy(Request $request, Folder $folder, User $user)
    {
        // YENİ ACL KİLİDİ: Sadece Adminler veya ACL yöneticileri!
        if (!Auth::user()->hasAnyRole(['Super Admin', 'Admin']) && !Auth::user()->can_manage_acl) {
            abort(403, 'Güvenlik ve Yetki Matrisini yönetme (ACL) izniniz bulunmamaktadır.');
        }

        $existing = \App\Models\FolderUserPermission::where('folder_id', $folder->id)
            ->where('user_id', $user->id)
            ->first();

        $folder->specificUsers()->detach($user->id);

        \App\Models\AuditLog::create([
            'user_id' => Auth::id(),
            'event' => 'permission_revoked',
            'auditable_type' => Folder::class,
            'auditable_id' => $folder->id,
            'old_values' => [
                'user_id' => $user->id,
                'user_name' => $user->name,
                'access_level' => $existing?->access_level ?? 'read',
            ],
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return back()->with('success', 'Özel yetki başarıyla kaldırıldı.');
    }
}
