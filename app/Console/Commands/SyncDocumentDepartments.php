<?php

namespace App\Console\Commands;

use App\Models\Department;
use App\Models\Document;
use App\Models\Folder;
use App\Services\DocumentDepartmentResolver;
use Illuminate\Console\Command;

class SyncDocumentDepartments extends Command
{
    protected $signature = 'dms:sync-departments
        {--apply : Değişiklikleri veritabanına uygular (verilmezse yalnızca güvenli önizleme/rapor üretir)}
        {--sync-subfolders : Kök klasör ile departmanı uyuşmayan alt klasörleri de kök klasöre eşitler}';

    protected $description = 'Klasör departman mirasını ve belgelerin related_department_id değerlerini denetler; istenirse güvenli biçimde düzeltir.';

    public function handle(DocumentDepartmentResolver $resolver): int
    {
        $apply = (bool) $this->option('apply');
        $syncSubfolders = (bool) $this->option('sync-subfolders');

        $this->info($apply
            ? '=== KÖKSAN DMS DEPARTMAN SENKRONİZASYONU (UYGULAMA MODU) ==='
            : '=== KÖKSAN DMS DEPARTMAN GÜVENLİK DENETİMİ (SALT-OKUNUR ÖNİZLEME / DRY-RUN) ===');

        $deptNames = Department::pluck('name', 'id')->all();

        // 1. ÇOKLU DEPARTMANA BAĞLI KLASÖRLERİ RAPORLA
        $multiDeptFolders = Folder::with('departments')
            ->get()
            ->filter(fn(Folder $f) => $f->departments->count() > 1);

        if ($multiDeptFolders->isNotEmpty()) {
            $this->warn("\n[!] Birden fazla departmana bağlı {$multiDeptFolders->count()} klasör tespit edildi:");
            $rows = [];
            foreach ($multiDeptFolders as $folder) {
                $rows[] = [
                    $folder->id,
                    $folder->parent_id ?? 'KÖK',
                    $folder->name,
                    $folder->departments->map(fn($d) => "#{$d->id} {$d->name}")->implode(', '),
                ];
            }
            $this->table(['Klasör ID', 'Üst', 'Klasör Adı', 'Bağlı Departmanlar'], $rows);
        } else {
            $this->line("\n[OK] Birden fazla departmana bağlı klasör bulunamadı.");
        }

        // 2. KÖK KLASÖR İLE ALT KLASÖR DEPARTMAN UYUMSUZLUĞU DENETİMİ
        $allFolders = Folder::with('departments')->get()->keyBy('id');
        $mismatchedFolders = [];
        foreach ($allFolders as $folder) {
            if (!$folder->parent_id) {
                continue;
            }
            $root = $folder;
            $guard = 0;
            while ($root->parent_id && isset($allFolders[$root->parent_id]) && $guard < 30) {
                $root = $allFolders[$root->parent_id];
                $guard++;
            }
            $rootDeptIds = $root->departments->pluck('id')->map(fn($id) => (int) $id)->sort()->values()->all();
            $subDeptIds = $folder->departments->pluck('id')->map(fn($id) => (int) $id)->sort()->values()->all();
            if ($rootDeptIds !== $subDeptIds) {
                $mismatchedFolders[] = [
                    'folder' => $folder,
                    'root' => $root,
                    'root_dept_ids' => $rootDeptIds,
                    'sub_dept_ids' => $subDeptIds,
                ];
            }
        }

        if (!empty($mismatchedFolders)) {
            $this->warn("\n[!] Kök klasörüyle departman listesi uyuşmayan " . count($mismatchedFolders) . " alt klasör tespit edildi:");
            $fRows = [];
            foreach ($mismatchedFolders as $item) {
                $fRows[] = [
                    $item['folder']->id,
                    $item['folder']->name,
                    $item['root']->name,
                    implode(', ', array_map(fn($id) => $deptNames[$id] ?? "#{$id}", $item['sub_dept_ids'])) ?: 'Global',
                    implode(', ', array_map(fn($id) => $deptNames[$id] ?? "#{$id}", $item['root_dept_ids'])) ?: 'Global',
                ];

                if ($apply && $syncSubfolders) {
                    if (!empty($item['root_dept_ids'])) {
                        $item['folder']->departments()->sync($item['root_dept_ids']);
                    } else {
                        $item['folder']->departments()->detach();
                    }
                }
            }
            $this->table(['Klasör ID', 'Alt Klasör', 'Kök Klasör', 'Mevcut Departmanlar', 'Kök Departmanları'], $fRows);

            if ($apply && $syncSubfolders) {
                $this->info('Alt klasör departmanları kök klasörlerle eşitlendi.');
            } elseif (!$syncSubfolders) {
                $this->line('Not: Alt klasörleri kök klasörlerle eşitlemek için komutu --apply --sync-subfolders ile çalıştırabilirsiniz.');
            }
        } else {
            $this->line("\n[OK] Tüm alt klasörlerin departman mirası kök klasörleriyle uyumlu.");
        }

        // 3. BELGELERİN related_department_id DENETİMİ VE DÜZELTİLMESİ
        $changes = [];
        $fixedCount = 0;

        Document::with(['folder.departments', 'relatedDepartment'])
            ->chunkById(100, function ($documents) use ($resolver, $deptNames, $apply, &$changes, &$fixedCount) {
                foreach ($documents as $document) {
                    /** @var Document $document */
                    $firstVersion = $document->versions()->orderBy('id', 'asc')->with('createdBy')->first();
                    $creator = $firstVersion?->createdBy;

                    $folder = $document->folder;
                    $folderDeptIds = $folder
                        ? $folder->departments->pluck('id')->map(fn($id) => (int) $id)->unique()->values()->all()
                        : [];

                    $currentDeptId = $document->related_department_id ? (int) $document->related_department_id : null;
                    $creatorDeptId = $creator && $creator->department_id ? (int) $creator->department_id : null;

                    // İdeal departmanı hesapla:
                    // 1) Tek departmanlı izole klasör -> o departman
                    // 2) Çoklu departmanlı klasör -> hazırlayanın departmanı klasörde varsa KESİNLİKLE hazırlayanın departmanı!
                    // 3) Global klasör -> hazırlayanın departmanı (eğer mevcut boşsa veya confidential ise)
                    if (count($folderDeptIds) === 1) {
                        $expectedDeptId = $folderDeptIds[0];
                    } elseif (count($folderDeptIds) > 1) {
                        if ($creatorDeptId && in_array($creatorDeptId, $folderDeptIds, true)) {
                            $expectedDeptId = $creatorDeptId;
                        } elseif ($currentDeptId && in_array($currentDeptId, $folderDeptIds, true)) {
                            $expectedDeptId = $currentDeptId;
                        } else {
                            $expectedDeptId = $resolver->resolve(
                                folder: $folder,
                                requestedDepartmentId: null,
                                actor: $creator,
                                privacyLevel: $document->privacy_level,
                                existingDepartmentId: $currentDeptId,
                                isCreating: true,
                                folderChanged: false,
                                originalCreator: $creator
                            );
                        }
                    } else {
                        // Global klasör
                        if ($currentDeptId !== null) {
                            $expectedDeptId = $currentDeptId;
                        } elseif ($document->privacy_level === 'confidential' && $creatorDeptId) {
                            $expectedDeptId = $creatorDeptId;
                        } else {
                            $expectedDeptId = null;
                        }
                    }

                    if ($expectedDeptId !== $currentDeptId) {
                        $changes[] = [
                            $document->id,
                            $document->document_number,
                            mb_strimwidth((string) $document->title, 0, 36, '...'),
                            $folder?->name ?? '-',
                            $creator?->name ?? 'Sistem',
                            $currentDeptId ? ($deptNames[$currentDeptId] ?? "#{$currentDeptId}") : 'Genel (NULL)',
                            $expectedDeptId ? ($deptNames[$expectedDeptId] ?? "#{$expectedDeptId}") : 'Genel (NULL)',
                        ];

                        if ($apply) {
                            $document->related_department_id = $expectedDeptId;
                            $document->saveQuietly();
                            $fixedCount++;
                        }
                    }
                }
            });

        if (!empty($changes)) {
            $this->warn("\n[!] Departman eşleşmesi düzeltilecek " . count($changes) . " belge tespit edildi:");
            $this->table(
                ['ID', 'Belge No', 'Başlık', 'Klasör', 'Hazırlayan', 'Mevcut Departman', 'Doğru Departman'],
                $changes
            );

            if ($apply) {
                $this->info("\nToplam {$fixedCount} adet belgenin departman bilgisi başarıyla düzeltildi.");
            } else {
                $this->comment("\nBu bir SALT-OKUNUR önizlemedir (hiçbir kayıt değiştirilmedi).");
                $this->comment('Düzeltmeleri uygulamak için: php artisan dms:sync-departments --apply');
            }
        } else {
            $this->info("\n[OK] Tüm belgelerin departman bilgileri tutarlı durumda.");
        }

        return self::SUCCESS;
    }
}
