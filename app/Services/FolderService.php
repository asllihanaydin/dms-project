<?php

namespace App\Services;

use App\Models\Folder;
use Illuminate\Support\Collection;
use Exception;

class FolderService
{
    /**
     * Frontend (Blade/Vue) için n-derinlikte klasör ağacını getirir.
     * Kullanım Alanı: Sol menüdeki TreeView veya Liste Ekranı.
     */
    public function getFolderTree(): Collection
    {
        // Sadece Root (Ana) klasörleri al (parent_id = null)
        // Ve içindeki tüm alt klasörleri childrenRecursive ile Eager Loading (N+1 engellenerek) çek.
        return Folder::whereNull('parent_id')
            ->with('childrenRecursive')
            ->get();
    }

    /**
     * Frontend'deki <select> (Açılır Menü) için düzleştirilmiş (Flat) liste getirir.
     * Çıktı Örneği: "Yönetim Kurulu > Bilgi Teknolojileri > Yazılım Geliştirme"
     * GÜVENLİK ZIRHI: Sadece kullanıcının upload yapabildiği ve departmanına açık klasörleri getirir!
     */
    public function getFlatFolderList(): array
    {
        /** @var \App\Models\User|null $user */
        $user = \Illuminate\Support\Facades\Auth::user();
        if (!$user) {
            return [];
        }

        // Tüm klasörlerin id -> [name, parent_id] haritasını tek sorguda belleğe al (Rekürsif parent N+1 sorgularını sıfırlar)
        $allFoldersMap = Folder::select(['id', 'name', 'parent_id'])->get()->keyBy('id');

        // Sadece Departman İzolasyonu scope'unu (visibleTo) geçenleri gerekli ilişkileriyle tek sorguda çek
        $folders = Folder::visibleTo($user)
            ->with(['departments', 'specificUsers', 'rolePermissions'])
            ->get();

        $isAdmin = $user->id === 1 || $user->hasAnyRole(['Super Admin', 'Admin']);
        $flatList = [];

        /** @var \App\Models\Folder $folder */
        foreach ($folders as $folder) {
            if ($isAdmin || $user->can('uploadDocument', $folder) || $user->can('update', $folder)) {
                $flatList[$folder->id] = $this->generateBreadcrumbFromMap($folder->id, $allFoldersMap);
            }
        }

        asort($flatList);
        return $flatList;
    }

    /**
     * Yeni bir klasör oluşturur.
     */
    public function createFolder(array $data): Folder
    {
        // Güvenlik: Eğer parent_id verilmişse, öyle bir klasör var mı kontrol et
        if (!empty($data['parent_id'])) {
            $parentExists = Folder::where('id', $data['parent_id'])->exists();
            if (!$parentExists) {
                throw new Exception("Seçilen üst klasör bulunamadı.");
            }
        }

        return Folder::create([
            'name' => $data['name'],
            'parent_id' => $data['parent_id'] ?? null,
        ]);
    }

    /**
     * Seçilen klasörün kendisi + tüm alt klasörlerinin ID listesini bellek içinde döngü korumalı hesaplar (Sıfır N+1).
     *
     * @return array<int, int>
     */
    public function getDescendantFolderIds(int $folderId): array
    {
        $childrenByParent = [];
        foreach (Folder::select(['id', 'parent_id'])->get() as $row) {
            if ($row->parent_id !== null) {
                $childrenByParent[(int) $row->parent_id][] = (int) $row->id;
            }
        }

        $result = [];
        $visited = [];
        $queue = [$folderId];

        while (!empty($queue)) {
            $current = array_shift($queue);
            if (isset($visited[$current])) {
                continue;
            }
            $visited[$current] = true;
            $result[] = $current;

            foreach ($childrenByParent[$current] ?? [] as $childId) {
                if (!isset($visited[$childId])) {
                    $queue[] = $childId;
                }
            }
        }

        return $result;
    }

    /**
     * Bellek İçi (In-Memory) Breadcrumb Üretici (Sıfır N+1 Sorgu ve Döngü Korumalı)
     */
    private function generateBreadcrumbFromMap(int $folderId, Collection $allFoldersMap): string
    {
        $segments = [];
        $currentId = $folderId;
        $visited = [];

        while ($currentId && isset($allFoldersMap[$currentId]) && !isset($visited[$currentId])) {
            $visited[$currentId] = true;
            $node = $allFoldersMap[$currentId];
            array_unshift($segments, $node->name);
            $currentId = $node->parent_id;
        }

        return implode(' > ', $segments);
    }
}
