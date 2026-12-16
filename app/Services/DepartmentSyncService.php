<?php

namespace App\Services;

use App\Models\Department;
use Illuminate\Support\Facades\DB;
use Exception;

class DepartmentSyncService
{
    protected MysApiService $mysApi;
    protected DepartmentDeduplicationService $dedup;

    public function __construct(MysApiService $mysApi, DepartmentDeduplicationService $dedup)
    {
        $this->mysApi = $mysApi;
        $this->dedup = $dedup;
    }

    /**
     * Departmanları MYS ile senkronize eder ve mükerrer kayıt oluşumunu engeller.
     * - MYS'den aynı isimde birden fazla departman gelirse en küçük ID kanonik kabul edilir.
     * - Eski hatalı senkronizasyonlardan kalma mükerrer yerel departmanlar kanonik ID'ye
     *   veri kayıpsız biçimde birleştirilir.
     */
    public function sync(): int
    {
        $rawDepartments = $this->mysApi->getDepartments();

        // Deterministik kanonik seçim için ID artan sırada işle
        usort($rawDepartments, fn($a, $b) => ((int) ($a['id'] ?? 0)) <=> ((int) ($b['id'] ?? 0)));

        $canonicalDepartments = [];
        $canonicalByName = [];
        $aliasToCanonical = [];

        foreach ($rawDepartments as $deptData) {
            $deptId = (int) ($deptData['id'] ?? 0);
            $cleanName = trim((string) preg_replace('/\s+/u', ' ', (string) ($deptData['name'] ?? '')));
            if ($deptId <= 0 || $cleanName === '') {
                continue;
            }

            $normName = $this->dedup->normalizeName($cleanName);
            if (isset($canonicalByName[$normName])) {
                // MYS tarafında aynı isimli mükerrer kayıt geldiyse ayrı satır açma, kanoniğe eşle
                $aliasToCanonical[$deptId] = $canonicalByName[$normName];
                continue;
            }

            $canonicalByName[$normName] = $deptId;
            $canonicalDepartments[$deptId] = [
                'id' => $deptId,
                'name' => $cleanName,
                'parent_id' => !empty($deptData['parent_id']) ? (int) $deptData['parent_id'] : null,
            ];
        }

        $syncedCount = 0;

        DB::transaction(function () use ($canonicalDepartments, $aliasToCanonical, &$syncedCount) {
            $parentUpdates = [];

            // 1. Tur: Kanonik departmanları MYS'deki birebir ID'siyle kaydet/güncelle
            foreach ($canonicalDepartments as $deptId => $deptData) {
                $department = Department::withTrashed()->find($deptId);

                if ($department) {
                    if ($department->trashed()) {
                        $department->restore();
                    }
                    // unit, requires_approval_on_upload gibi DMS'ye özel alanlar ezilmez
                    $department->name = $deptData['name'];
                    $department->save();
                } else {
                    $department = new Department();
                    $department->id = $deptId;
                    $department->name = $deptData['name'];
                    $department->save();
                }

                if (!empty($deptData['parent_id'])) {
                    $resolvedParent = $aliasToCanonical[$deptData['parent_id']] ?? $deptData['parent_id'];
                    if ($resolvedParent !== $deptId) {
                        $parentUpdates[$deptId] = $resolvedParent;
                    }
                }

                $syncedCount++;
            }

            // 2. Tur: MYS'de mükerrer olarak gelen ve yerelde eski kaydı bulunan ID'leri kanoniğe birleştir
            foreach ($aliasToCanonical as $dupId => $canonicalId) {
                if (Department::withTrashed()->where('id', $dupId)->exists()) {
                    $this->dedup->mergeDuplicateIntoCanonical($dupId, $canonicalId);
                }
            }

            // 3. Tur: Yalnızca veritabanında var olan Parent ID'leri güvenle güncelle
            $validDepartmentIds = Department::pluck('id')->flip();
            foreach ($parentUpdates as $id => $parentId) {
                if ($validDepartmentIds->has($parentId)) {
                    Department::where('id', $id)->update(['parent_id' => $parentId]);
                }
            }
        });

        // 4. Tur: Eski auto-increment hatasından kalmış aynı isimli yerel mükerrerleri de temizle
        $this->dedup->deduplicateAll(array_keys($canonicalDepartments), false);

        return $syncedCount;
    }
}