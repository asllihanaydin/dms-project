<?php

namespace App\Services;

use App\Models\Document;
use App\Models\Folder;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * Belgenin "İlgili Departman" (related_department_id) değerini dinamik, güvenli ve deterministik
 * biçimde çözen merkezi otorite.
 *
 * Amaç:
 * - Çoklu departmana açık klasörlerde rastgele ilk departmanı (en küçük ID'li departmanı) atama hatasını önlemek.
 * - Standart kullanıcıların yüklediği belgeleri otomatik olarak kendi departmanına (veya tek departmanlı klasörse o klasörün departmanına) bağlamak.
 * - Standart kullanıcıların belgeyi başka bir departman adına kaydetmesini (spoofing) engellemek.
 * - Düzenleme/taşıma sırasında geçerli mevcut departmanı yanlışlıkla bozmamak.
 */
class DocumentDepartmentResolver
{
    /**
     * Kullanıcının yönetici (tüm departmanlar adına işlem yapabilir) yetkisine sahip olup olmadığını döndürür.
     */
    public function isDepartmentAdmin(?User $user): bool
    {
        if (!$user) {
            return false;
        }

        if ((int) $user->id === 1 || $user->hasAnyRole(['Super Admin', 'Admin'])) {
            return true;
        }

        try {
            if ($user->hasPermissionTo('document.manage_all')) {
                return true;
            }
        } catch (\Throwable $e) {
        }

        return false;
    }

    /**
     * Kullanıcının kendi departmanı ve aktif vekalet aldığı kişilerin departman ID listesini döndürür.
     *
     * @return array<int, int>
     */
    public function getAllowedDepartmentIdsForUser(?User $user): array
    {
        if (!$user) {
            return [];
        }

        $deptIds = [];
        if ($user->department_id) {
            $deptIds[] = (int) $user->department_id;
        }

        $delegatorIds = $user->getActiveDelegatorIds();
        if (!empty($delegatorIds)) {
            $delegatorDeptIds = User::whereIn('id', $delegatorIds)
                ->whereNotNull('department_id')
                ->pluck('department_id')
                ->map(fn($id) => (int) $id)
                ->all();
            $deptIds = array_merge($deptIds, $delegatorDeptIds);
        }

        return array_values(array_unique(array_filter($deptIds)));
    }

    /**
     * Belgenin ilgili departman ID'sini belirler.
     */
    public function resolve(
        ?Folder $folder,
        ?int $requestedDepartmentId = null,
        ?User $actor = null,
        ?string $privacyLevel = null,
        ?int $existingDepartmentId = null,
        bool $isCreating = true,
        bool $folderChanged = false,
        ?User $originalCreator = null,
        bool $explicitlyCleared = false
    ): ?int {
        $actor = $actor ?? (Auth::user() instanceof User ? Auth::user() : null);
        $isAdmin = $this->isDepartmentAdmin($actor);
        $allowedActorDeptIds = $this->getAllowedDepartmentIdsForUser($actor);

        $requested = $requestedDepartmentId && $requestedDepartmentId > 0 ? (int) $requestedDepartmentId : null;
        $existing = $existingDepartmentId && $existingDepartmentId > 0 ? (int) $existingDepartmentId : null;

        // Standart kullanıcı, kendi (veya vekil olduğu) departmanı dışındaki bir departmanı talep edemez.
        $sanitizedRequested = null;
        if ($requested !== null) {
            if ($isAdmin || in_array($requested, $allowedActorDeptIds, true)) {
                $sanitizedRequested = $requested;
            }
        }

        $folderDeptIds = [];
        if ($folder) {
            $folder->loadMissing('departments');
            $folderDeptIds = $folder->departments
                ->pluck('id')
                ->map(fn($id) => (int) $id)
                ->unique()
                ->values()
                ->all();
        }

        $folderDeptCount = count($folderDeptIds);

        // =====================================================================
        // SENARYO 1: TEK DEPARTMANA İZOLE KLASÖR
        // Klasör yalnızca 1 departmana aitse, içindeki belge de kesinlikle o departmana aittir.
        // =====================================================================
        if ($folderDeptCount === 1) {
            return $folderDeptIds[0];
        }

        // =====================================================================
        // SENARYO 2: ÇOKLU DEPARTMANA AÇIK (ORTAK) KLASÖR
        // Asla rastgele ->first() alma! Önce açık geçerli seçim, sonra mevcut geçerli değer,
        // sonra yükleyen kullanıcının kendi departmanı (klasör departmanlarıyla kesişiyorsa).
        // =====================================================================
        if ($folderDeptCount > 1) {
            // 2.1: Açıkça geçerli bir departman seçildiyse ve klasör departmanları içindeyse
            if ($sanitizedRequested !== null && in_array($sanitizedRequested, $folderDeptIds, true)) {
                return $sanitizedRequested;
            }

            // 2.2: Yönetici açıkça farklı bir departman seçtiyse saygı göster
            if ($isAdmin && $sanitizedRequested !== null) {
                return $sanitizedRequested;
            }

            // 2.3: Güncelleme sırasında klasör değişmediyse ve mevcut departman geçerliyse koru
            if (!$isCreating && !$folderChanged && $existing !== null && in_array($existing, $folderDeptIds, true)) {
                return $existing;
            }

            // 2.4: Aktörün kendi departmanı klasörün departmanları arasındaysa OTOMATİK onu ata
            if ($actor && $actor->department_id && in_array((int) $actor->department_id, $folderDeptIds, true)) {
                return (int) $actor->department_id;
            }

            // 2.5: Aktörün vekil olduğu bir departman klasörde varsa onu ata
            foreach ($allowedActorDeptIds as $allowedId) {
                if (in_array($allowedId, $folderDeptIds, true)) {
                    return $allowedId;
                }
            }

            // 2.6: Güncelleme/taşıma sırasında belgenin orijinal hazırlayanının departmanı klasörde varsa koru
            if ($originalCreator && $originalCreator->department_id && in_array((int) $originalCreator->department_id, $folderDeptIds, true)) {
                return (int) $originalCreator->department_id;
            }

            // 2.7: Klasör değişmediyse mevcut departmanı koru
            if (!$isCreating && !$folderChanged && $existing !== null) {
                return $existing;
            }

            // 2.8: Yükleyenin kendi departmanı varsa (örn. özel klasör yetkisiyle yükleme) yine kendi departmanını ata
            if ($isCreating && $actor && $actor->department_id) {
                return (int) $actor->department_id;
            }

            if ($originalCreator && $originalCreator->department_id) {
                return (int) $originalCreator->department_id;
            }

            return $folderDeptIds[0];
        }

        // =====================================================================
        // SENARYO 3: GLOBAL KLASÖR (departmansız) VEYA KLASÖRSÜZ BELGE
        // =====================================================================
        if ($sanitizedRequested !== null) {
            return $sanitizedRequested;
        }

        // Güncellemede yönetici açıkça "Genel (Departmansız)" seçtiyse ve gizlilik Departmana Özel değilse boş bırak
        if (!$isCreating && !$folderChanged && $isAdmin && $explicitlyCleared && $privacyLevel !== 'confidential') {
            return null;
        }

        // Güncellemede mevcut departman varsa ve klasör değişmediyse koru
        if (!$isCreating && !$folderChanged && $existing !== null) {
            return $existing;
        }

        // Yeni belgede:
        if ($isCreating) {
            // Standart kullanıcıların yüklediği tüm belgeler otomatik olarak kendi departmanına bağlanır
            if (!$isAdmin && $actor && $actor->department_id) {
                return (int) $actor->department_id;
            }

            // Admin dahi olsa "Departmana Özel (confidential)" belge yüklerken departman boş bırakıldıysa kendi departmanını ata
            if ($privacyLevel === 'confidential' && $actor && $actor->department_id) {
                return (int) $actor->department_id;
            }

            return null;
        }

        // Güncelleme / global klasöre taşıma:
        if ($existing !== null) {
            return $existing;
        }

        if ($privacyLevel === 'confidential') {
            if ($originalCreator && $originalCreator->department_id) {
                return (int) $originalCreator->department_id;
            }
            if ($actor && $actor->department_id) {
                return (int) $actor->department_id;
            }
        }

        return null;
    }

    /**
     * Mevcut bir belgenin (Document) kaydetme anındaki doğru departmanını hesaplar.
     */
    public function resolveForDocument(Document $document, ?User $actor = null): ?int
    {
        $folder = $document->folder_id
            ? Folder::with('departments')->find($document->folder_id)
            : null;

        $isCreating = !$document->exists;
        $folderChanged = !$isCreating && $document->isDirty('folder_id');
        $deptExplicitlyChanged = $isCreating
            ? ($document->related_department_id !== null)
            : $document->isDirty('related_department_id');

        $requestedDeptId = $deptExplicitlyChanged && $document->related_department_id
            ? (int) $document->related_department_id
            : null;
        $explicitlyCleared = !$isCreating && $deptExplicitlyChanged && empty($document->related_department_id);

        $existingDeptId = !$isCreating && $document->getOriginal('related_department_id')
            ? (int) $document->getOriginal('related_department_id')
            : null;

        $originalCreator = null;
        if (!$isCreating) {
            $firstVersion = $document->versions()->orderBy('id', 'asc')->with('createdBy')->first();
            $originalCreator = $firstVersion?->createdBy;
        }

        return $this->resolve(
            folder: $folder,
            requestedDepartmentId: $requestedDeptId,
            actor: $actor,
            privacyLevel: $document->privacy_level,
            existingDepartmentId: $existingDeptId,
            isCreating: $isCreating,
            folderChanged: $folderChanged,
            originalCreator: $originalCreator,
            explicitlyCleared: $explicitlyCleared
        );
    }
}
