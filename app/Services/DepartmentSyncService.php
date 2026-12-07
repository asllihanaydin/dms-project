<?php

namespace App\Services;

use App\Models\Department;
use Illuminate\Support\Facades\DB;
use Exception;

class DepartmentSyncService
{
    protected MysApiService $mysApi;

    public function __construct(MysApiService $mysApi)
    {
        $this->mysApi = $mysApi;
    }

    /**
     * Departmanları senkronize eder.
     */
    public function sync(): int
    {
        $departments = $this->mysApi->getDepartments();
        $syncedCount = 0;

        DB::transaction(function () use ($departments, &$syncedCount) {
            $parentUpdates = [];

            // 1. Tur: Tüm departmanları MYS'deki birebir ID'siyle kaydet/güncelle
            // (Department::$fillable içinde 'id' olmadığı için updateOrCreate yeni kayıtlarda
            // ID'yi düşürüp auto-increment atıyordu; bu nedenle ID açıkça atanır.)
            foreach ($departments as $deptData) {
                $deptId = (int) $deptData['id'];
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

                // İlişkiyi hafızaya al
                if (!empty($deptData['parent_id'])) {
                    $parentUpdates[$deptId] = (int) $deptData['parent_id'];
                }

                $syncedCount++;
            }

            // 2. Tur: Yalnızca veritabanında var olan Parent ID'leri güvenle güncelle
            $validDepartmentIds = Department::pluck('id')->flip();
            foreach ($parentUpdates as $id => $parentId) {
                if ($validDepartmentIds->has($parentId)) {
                    Department::where('id', $id)->update(['parent_id' => $parentId]);
                }
            }
        });

        return $syncedCount;
    }
}