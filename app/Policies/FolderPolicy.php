<?php

namespace App\Policies;

use App\Models\Folder;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class FolderPolicy
{
    use HandlesAuthorization;

    /**
     * ŞART 1: GLOBAL BYPASS (Kullanıcının Kendisi Super Admin veya Admin ise)
     */
    public function before(User $user, $ability)
    {
        if ($user->hasAnyRole(['Super Admin', 'Admin'])) {
            return true;
        }
    }

    /**
     * ANA ZIRH: Mantıksal OR Pipeline (Zincirleme Doğrulama ve Vekalet Mirası)
     */
    private function checkMatrix(User $user, Folder $folder, string $permissionColumn): bool
    {
        // 0. VEKALET KİMLİK KARTLARI VE RAM HAZIRLIĞI
        $delegatorIds = $user->getActiveDelegatorIds();
        $allUserIds = array_values(array_unique(array_merge([$user->id], $delegatorIds)));
        $delegators = collect(); // Standartta boş koleksiyon

        if (!empty($delegatorIds)) {
            // N+1 Koruması: Vekalet verenleri rolleri ve izinleriyle birlikte RAM'e al
            $delegators = User::with('roles', 'permissions')->whereIn('id', $delegatorIds)->get();

            // =========================================================================
            // PIPELINE HALKASI 0: VEKALET MİRASI (DELEGATOR GLOBAL BYPASS)
            // GÜVENLİK ZIRHI: Admin/Super Admin vekaleti klasör silme/yönetme (can_manage)
            // yetkisini miras vermez; yalnızca görüntüleme, yükleme ve alt klasör açmayı açar.
            // =========================================================================
            if ($permissionColumn !== 'can_manage') {
                $hasAdminOrGodDelegator = $delegators->contains(function (User $d) use ($permissionColumn) {
                    $hasGlobalView = false;

                    // Sadece görüntüleme (view) isteği varsa, vekalet verenin view_all yetkisine bak
                    if ($permissionColumn === 'can_view') {
                        try {
                            $hasGlobalView = $d->hasPermissionTo('document.view_all');
                        } catch (\Exception $e) {
                            // Spatie izni henüz oluşturulmamışsa sessizce yut
                        }
                    }

                    // Vekalet veren kişi Admin ise (veya klasör görüntüleme için view_all varsa) TRUE dön
                    return $d->hasAnyRole(['Super Admin', 'Admin']) || $hasGlobalView;
                });

                if ($hasAdminOrGodDelegator) {
                    return true;
                }
            }
        }

        // =========================================================================
        // PIPELINE HAZIRLIK: Vekalet edenlerin departman ve rollerini havuza at
        // (Üstteki Admin bypassından geçemeyen STANDART personeller arası vekalet için)
        // =========================================================================
        $allDeptIds = array_filter(array_merge([$user->department_id], $delegators->pluck('department_id')->toArray()));
        $userRoleIds = array_merge($user->roles->pluck('id')->toArray(), $delegators->flatMap->roles->pluck('id')->toArray());

        // =========================================================================
        // PIPELINE HALKASI 1: İSTİSNA KULLANICI (GRANULAR ACL) DOĞRULAMASI
        // can_manage yalnızca kullanıcının kendi istisna iznine, diğerleri vekalet verene de bakar.
        // =========================================================================
        $accessLevelMap = [
            'can_view' => ['read', 'upload', 'manage'],
            'can_upload' => ['upload', 'manage'],
            'can_create_subfolder' => ['upload', 'manage'],
            'can_manage' => ['manage']
        ];

        $aclUserIds = $permissionColumn === 'can_manage' ? [$user->id] : $allUserIds;
        $specificPermissions = $folder->specificUsers()->whereIn('user_id', $aclUserIds)->get();
        if ($specificPermissions->isNotEmpty()) {
            $allowedLevels = $accessLevelMap[$permissionColumn] ?? [];
            foreach ($specificPermissions as $specificPermission) {
                if (in_array($specificPermission->pivot->access_level, $allowedLevels, true)) {
                    return true; // İstisna Kullanıcı tanımlanmış. Tüm kuralları ezer!
                }
            }
        }

        // =========================================================================
        // PIPELINE HALKASI 2: KESİN DEPARTMAN İZOLASYONU (Ana Kapı — Folder::scopeVisibleTo ve FolderController::show ile %100 uyumlu)
        // =========================================================================
        $isGlobalFolder = $folder->departments()->count() === 0;
        $isMyDepartment = !empty($allDeptIds)
            && $folder->departments()->whereIn('departments.id', $allDeptIds)->exists();

        if (!$isGlobalFolder && !$isMyDepartment) {
            // Granular VIP izni olmayan ve klasörün departmanlarında bulunmayan kullanıcıya kesin ret!
            return false;
        }

        // =========================================================================
        // PIPELINE HALKASI 3: DİNAMİK ROL MATRİSİ (Departman Duvarını Geçtikten Sonra İç Kilit)
        // =========================================================================
        $hasRoleRestrictions = $folder->rolePermissions()->exists();

        if ($hasRoleRestrictions) {
            return $folder->rolePermissions()
                ->whereIn('role_id', $userRoleIds)
                ->where($permissionColumn, true)
                ->exists();
        }

        // Matris kısıtı yoksa kendi departman klasöründe (veya global klasörde) standart işlemler serbest
        if (in_array($permissionColumn, ['can_view', 'can_upload', 'can_create_subfolder'])) {
            return true;
        }

        // Hiçbir şart sağlanmadıysa erişim reddedilir (403)
        return false;
    }

    /**
     * YETKİ METOTLARI (Hepsi tertemiz ve tek satır!)
     */
    public function view(User $user, Folder $folder): bool
    {
        // Kullanıcının kendi (bireysel) bypass kontrolü
        try {
            if ($user->hasPermissionTo('document.view_all')) {
                return true;
            }
        } catch (\Spatie\Permission\Exceptions\PermissionDoesNotExist $e) {
        }

        // Vekalet ve diğer kontroller zırha devredildi
        return $this->checkMatrix($user, $folder, 'can_view');
    }

    public function uploadDocument(User $user, Folder $folder): bool
    {
        return $this->checkMatrix($user, $folder, 'can_upload');
    }

    public function createSubfolder(User $user, Folder $folder): bool
    {
        return $this->checkMatrix($user, $folder, 'can_create_subfolder');
    }

    public function update(User $user, Folder $folder): bool
    {
        return $this->checkMatrix($user, $folder, 'can_manage');
    }

    public function delete(User $user, Folder $folder): bool
    {
        return $this->checkMatrix($user, $folder, 'can_manage');
    }
}
