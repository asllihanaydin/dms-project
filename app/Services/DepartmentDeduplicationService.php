<?php

namespace App\Services;

use App\Models\Department;
use App\Models\SystemSetting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Mükerrer (tekrarlayan) departman kayıtlarını güvenli ve veri kayıpsız biçimde tespit edip
 * tek bir kanonik (asıl) departman kaydında birleştiren merkezi servis.
 *
 * - Aynı (departman adı + birim/tesis) çiftine sahip tekrarları birleştirir.
 * - Farklı birim/tesise (unit) sahip kayıtları (ör. KAPAK - Gaziantep vs KAPAK - Hendek) korur.
 * - Birleştirme sırasında users, documents, department_folder, departments.parent_id,
 *   process_templates, document_types, document_embeddings ve SystemSetting JSON referanslarını
 *   atomik transaction içinde kanonik ID'ye taşır.
 */
class DepartmentDeduplicationService
{
    /**
     * Türkçe duyarlı normalize isim + birim anahtarı üretir.
     */
    public function normalizeName(?string $name): string
    {
        $trimmed = trim((string) preg_replace('/\s+/u', ' ', (string) $name));
        return mb_strtoupper($trimmed, 'UTF-8');
    }

    public function normalizeGroupKey(?string $name, ?string $unit = null): string
    {
        $n = $this->normalizeName($name);
        $u = $this->normalizeName($unit);
        return $n . '||' . $u;
    }

    /**
     * Aktif departmanlar içindeki mükerrer grupları tespit eder.
     *
     * @param array<int, int> $preferredCanonicalIds MYS'den gelen kanonik ID'ler (öncelikli korunur)
     * @return array<int, array{
     *     key: string,
     *     name: string,
     *     unit: ?string,
     *     canonical_id: int,
     *     duplicate_ids: array<int, int>,
     *     users_affected: int,
     *     documents_affected: int,
     *     folders_affected: int
     * }>
     */
    public function findDuplicateGroups(array $preferredCanonicalIds = []): array
    {
        $preferredLookup = array_flip(array_map('intval', $preferredCanonicalIds));
        $departments = Department::orderBy('id', 'asc')->get();

        $grouped = [];
        foreach ($departments as $dept) {
            $key = $this->normalizeGroupKey($dept->name, $dept->unit);
            if ($this->normalizeName($dept->name) === '') {
                continue;
            }
            $grouped[$key][] = $dept;
        }

        $result = [];
        foreach ($grouped as $key => $items) {
            if (count($items) < 2) {
                continue;
            }

            // Kanonik ID seçimi:
            // 1) MYS kanonik listesinde olan en küçük ID
            // 2) Yoksa gruptaki en küçük ID
            $canonical = null;
            foreach ($items as $candidate) {
                if (isset($preferredLookup[(int) $candidate->id])) {
                    $canonical = $candidate;
                    break;
                }
            }
            if (!$canonical) {
                $canonical = $items[0];
            }

            $duplicateIds = [];
            foreach ($items as $item) {
                if ((int) $item->id !== (int) $canonical->id) {
                    $duplicateIds[] = (int) $item->id;
                }
            }

            $usersAffected = (int) DB::table('users')->whereIn('department_id', $duplicateIds)->count();
            $docsAffected = (int) DB::table('documents')->whereIn('related_department_id', $duplicateIds)->count();
            $foldersAffected = Schema::hasTable('department_folder')
                ? (int) DB::table('department_folder')->whereIn('department_id', $duplicateIds)->distinct('folder_id')->count('folder_id')
                : 0;

            $result[] = [
                'key' => $key,
                'name' => $canonical->name,
                'unit' => $canonical->unit,
                'canonical_id' => (int) $canonical->id,
                'duplicate_ids' => $duplicateIds,
                'users_affected' => $usersAffected,
                'documents_affected' => $docsAffected,
                'folders_affected' => $foldersAffected,
            ];
        }

        return $result;
    }

    /**
     * Tek bir mükerrer departman ID'sini kanonik departmana veri kayıpsız birleştirir.
     *
     * @return array<string, int>
     */
    public function mergeDuplicateIntoCanonical(int $duplicateId, int $canonicalId): array
    {
        if ($duplicateId === $canonicalId) {
            return ['users' => 0, 'documents' => 0, 'folders' => 0];
        }

        $stats = [
            'users' => 0,
            'documents' => 0,
            'folders' => 0,
            'children' => 0,
            'process_templates' => 0,
            'document_types' => 0,
            'embeddings' => 0,
        ];

        DB::transaction(function () use ($duplicateId, $canonicalId, &$stats) {
            $canonical = Department::withTrashed()->find($canonicalId);
            $duplicate = Department::withTrashed()->find($duplicateId);

            if (!$canonical || !$duplicate) {
                return;
            }

            if ($canonical->trashed()) {
                $canonical->restore();
            }

            // DMS'ye özel ayarları kaybetme
            if (!empty($duplicate->requires_approval_on_upload) && empty($canonical->requires_approval_on_upload)) {
                $canonical->requires_approval_on_upload = true;
                $canonical->save();
            }

            // 1. Kullanıcılar (soft-deleted dahil tüm kullanıcılar — FK restrict koruması)
            $stats['users'] = DB::table('users')
                ->where('department_id', $duplicateId)
                ->update(['department_id' => $canonicalId]);

            // 2. Belgeler
            $stats['documents'] = DB::table('documents')
                ->where('related_department_id', $duplicateId)
                ->update(['related_department_id' => $canonicalId]);

            // 3. Klasör-Departman pivot tablosu (unique [department_id, folder_id] korumalı)
            if (Schema::hasTable('department_folder')) {
                $folderIds = DB::table('department_folder')
                    ->where('department_id', $duplicateId)
                    ->pluck('folder_id')
                    ->all();

                foreach ($folderIds as $fid) {
                    $exists = DB::table('department_folder')
                        ->where('department_id', $canonicalId)
                        ->where('folder_id', $fid)
                        ->exists();

                    if (!$exists) {
                        DB::table('department_folder')->insert([
                            'department_id' => $canonicalId,
                            'folder_id' => $fid,
                        ]);
                    }
                    $stats['folders']++;
                }

                DB::table('department_folder')
                    ->where('department_id', $duplicateId)
                    ->delete();
            }

            // 4. Alt departman parent_id referansları
            $stats['children'] = DB::table('departments')
                ->where('parent_id', $duplicateId)
                ->where('id', '!=', $canonicalId)
                ->update(['parent_id' => $canonicalId]);

            // Kanonik departmanın parent_id'si yanlışlıkla duplicate'e bakıyorsa sıfırla
            DB::table('departments')
                ->where('id', $canonicalId)
                ->where('parent_id', $duplicateId)
                ->update(['parent_id' => null]);

            // 5. Süreç Şablonları (BPM)
            if (Schema::hasTable('process_templates') && Schema::hasColumn('process_templates', 'department_id')) {
                $stats['process_templates'] = DB::table('process_templates')
                    ->where('department_id', $duplicateId)
                    ->update(['department_id' => $canonicalId]);
            }

            // 6. Doküman Tipleri
            if (Schema::hasTable('document_types') && Schema::hasColumn('document_types', 'department_id')) {
                $stats['document_types'] = DB::table('document_types')
                    ->where('department_id', $duplicateId)
                    ->update(['department_id' => $canonicalId]);
            }

            // 7. RAG Embeddings
            if (Schema::hasTable('document_embeddings') && Schema::hasColumn('document_embeddings', 'department_id')) {
                $stats['embeddings'] = DB::table('document_embeddings')
                    ->where('department_id', $duplicateId)
                    ->update(['department_id' => $canonicalId]);
            }

            // 8. SystemSetting JSON ayarları (ISO standartları, onay şablonları)
            $this->remapDepartmentIdInSystemSettings($duplicateId, $canonicalId);

            // 9. Tüm FK bağlantıları taşındıktan sonra mükerrer kaydı kalıcı sil
            $duplicate->forceDelete();
        });

        return $stats;
    }

    /**
     * Tüm mükerrer departmanları tek seferde tespit eder ve $dryRun = false ise birleştirir.
     *
     * @param array<int, int> $preferredCanonicalIds
     * @return array{
     *     groups: array<int, array<string, mixed>>,
     *     merged_duplicates: int,
     *     users_reassigned: int,
     *     documents_reassigned: int,
     *     folders_reassigned: int
     * }
     */
    public function deduplicateAll(array $preferredCanonicalIds = [], bool $dryRun = true): array
    {
        $groups = $this->findDuplicateGroups($preferredCanonicalIds);
        $mergedCount = 0;
        $usersTotal = 0;
        $docsTotal = 0;
        $foldersTotal = 0;

        if (!$dryRun) {
            foreach ($groups as $group) {
                $canonicalId = (int) $group['canonical_id'];
                foreach ($group['duplicate_ids'] as $dupId) {
                    $stats = $this->mergeDuplicateIntoCanonical((int) $dupId, $canonicalId);
                    $mergedCount++;
                    $usersTotal += (int) ($stats['users'] ?? 0);
                    $docsTotal += (int) ($stats['documents'] ?? 0);
                    $foldersTotal += (int) ($stats['folders'] ?? 0);
                }
            }
        }

        return [
            'groups' => $groups,
            'merged_duplicates' => $mergedCount,
            'users_reassigned' => $usersTotal,
            'documents_reassigned' => $docsTotal,
            'folders_reassigned' => $foldersTotal,
        ];
    }

    /**
     * SystemSetting içindeki departman ID dizilerinde eski mükerrer ID'yi kanonik ID'ye yönlendirir.
     */
    private function remapDepartmentIdInSystemSettings(int $duplicateId, int $canonicalId): void
    {
        if (!Schema::hasTable('system_settings')) {
            return;
        }

        foreach (['iso_standards_catalog', 'approval_workflow_templates'] as $settingKey) {
            $setting = SystemSetting::where('key', $settingKey)->first();
            if (!$setting || !is_array($setting->value)) {
                continue;
            }

            $items = $setting->value;
            $changed = false;

            foreach ($items as $idx => $item) {
                if (!is_array($item) || empty($item['department_ids']) || !is_array($item['department_ids'])) {
                    continue;
                }

                $mapped = [];
                foreach ($item['department_ids'] as $rawId) {
                    $intId = (int) $rawId;
                    if ($intId === $duplicateId) {
                        $mapped[] = $canonicalId;
                        $changed = true;
                    } else {
                        $mapped[] = $intId;
                    }
                }

                $items[$idx]['department_ids'] = array_values(array_unique($mapped));
            }

            if ($changed) {
                $setting->value = $items;
                $setting->save();
            }
        }
    }
}
