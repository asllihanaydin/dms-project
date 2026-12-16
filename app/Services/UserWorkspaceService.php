<?php

namespace App\Services;

use App\Models\Document;
use App\Models\Folder;
use App\Models\SystemSetting;
use App\Models\User;
use Carbon\Carbon;
use Throwable;

/**
 * Kişisel Çalışma Masası Servisi — "Son Baktıklarım" & "Sabitlenen Klasörler" (0 Migration).
 *
 * Her kullanıcının sabitlediği klasörler ve son gezdiği belge/klasörler `system_settings`
 * tablosunda `user_workspace_{user_id}` anahtarında tutulur; her okumada güncel yetkilerle
 * (Folder::visibleTo / Document::authorizedForUser) filtrelenir.
 */
class UserWorkspaceService
{
    public const SETTING_PREFIX = 'user_workspace_';
    public const MAX_PINNED_FOLDERS = 8;
    public const MAX_RECENT_ITEMS = 8;

    /** @var array<int, array<string, mixed>> */
    protected static array $requestCache = [];

    protected function settingKey(int $userId): string
    {
        return self::SETTING_PREFIX . $userId;
    }

    /**
     * @return array{pinned_folder_ids: array<int, int>, recent_items: array<int, array<string, mixed>>}
     */
    protected function readRaw(int $userId): array
    {
        $row = SystemSetting::where('key', $this->settingKey($userId))->first();
        $val = ($row && is_array($row->value)) ? $row->value : [];

        $pinned = array_values(array_unique(array_map('intval', array_filter((array) ($val['pinned_folder_ids'] ?? []), 'is_numeric'))));
        $recent = is_array($val['recent_items'] ?? null) ? array_values($val['recent_items']) : [];

        return [
            'pinned_folder_ids' => $pinned,
            'recent_items'      => $recent,
        ];
    }

    /**
     * @param array{pinned_folder_ids: array<int, int>, recent_items: array<int, array<string, mixed>>} $data
     */
    protected function persistRaw(int $userId, array $data): void
    {
        SystemSetting::updateOrCreate(
            ['key' => $this->settingKey($userId)],
            [
                'value'       => [
                    'pinned_folder_ids' => array_values(array_unique(array_map('intval', $data['pinned_folder_ids']))),
                    'recent_items'      => array_values($data['recent_items']),
                ],
                'description' => "Kullanıcı #{$userId} kişisel çalışma masası (sabitlenen klasörler ve son bakılanlar)",
            ]
        );
        unset(self::$requestCache[$userId]);
    }

    public function clearCache(?int $userId = null): void
    {
        if ($userId === null) {
            self::$requestCache = [];
        } else {
            unset(self::$requestCache[$userId]);
        }
    }

    /**
     * Belge veya klasör ziyaretini kullanıcının "Son Baktıklarım" listesinin en üstüne kaydeder.
     */
    public function recordVisit(User $user, string $type, int $id): void
    {
        if (!in_array($type, ['document', 'folder'], true) || $id <= 0) {
            return;
        }

        try {
            $raw = $this->readRaw($user->id);
            $filtered = array_values(array_filter(
                $raw['recent_items'],
                static fn ($item) => is_array($item) && !(($item['type'] ?? '') === $type && (int) ($item['id'] ?? 0) === $id)
            ));

            array_unshift($filtered, [
                'type'       => $type,
                'id'         => $id,
                'visited_at' => now()->toIso8601String(),
            ]);

            $raw['recent_items'] = array_slice($filtered, 0, self::MAX_RECENT_ITEMS);
            $this->persistRaw($user->id, $raw);
        } catch (Throwable $e) {
            // Ziyaret kaydı asla sayfa açılışını engellememeli
        }
    }

    /**
     * Klasörü sabitler veya sabitlemesini kaldırır.
     *
     * @return array{pinned: bool, limit_reached?: bool, message: string, pinned_ids: array<int, int>, folder: array<string, mixed>}
     */
    public function togglePinnedFolder(User $user, Folder $folder): array
    {
        $raw = $this->readRaw($user->id);
        $ids = $raw['pinned_folder_ids'];
        $folderId = (int) $folder->id;

        if (in_array($folderId, $ids, true)) {
            $ids = array_values(array_filter($ids, static fn ($id) => $id !== $folderId));
            $raw['pinned_folder_ids'] = $ids;
            $this->persistRaw($user->id, $raw);

            return [
                'pinned'     => false,
                'message'    => "\"{$folder->name}\" sabitlenen klasörlerden kaldırıldı.",
                'pinned_ids' => $ids,
                'folder'     => [
                    'id'   => $folder->id,
                    'name' => $folder->name,
                    'url'  => route('folders.show', $folder->id),
                ],
            ];
        }

        if (count($ids) >= self::MAX_PINNED_FOLDERS) {
            return [
                'pinned'        => false,
                'limit_reached' => true,
                'message'       => 'En fazla ' . self::MAX_PINNED_FOLDERS . ' klasör sabitleyebilirsiniz. Yeni klasör eklemek için mevcutlardan birini kaldırın.',
                'pinned_ids'    => $ids,
                'folder'        => [
                    'id'   => $folder->id,
                    'name' => $folder->name,
                    'url'  => route('folders.show', $folder->id),
                ],
            ];
        }

        $ids[] = $folderId;
        $raw['pinned_folder_ids'] = $ids;
        $this->persistRaw($user->id, $raw);

        return [
            'pinned'     => true,
            'message'    => "\"{$folder->name}\" sol menüye ve çalışma masanıza sabitlendi.",
            'pinned_ids' => $ids,
            'folder'     => [
                'id'   => $folder->id,
                'name' => $folder->name,
                'url'  => route('folders.show', $folder->id),
            ],
        ];
    }

    public function clearRecent(User $user): void
    {
        $raw = $this->readRaw($user->id);
        $raw['recent_items'] = [];
        $this->persistRaw($user->id, $raw);
    }

    /**
     * Kullanıcının yetkili olduğu sabitlenen klasörleri ve son baktığı belge/klasörleri döndürür (N+1'siz).
     *
     * @return array{pinned_folder_ids: array<int, int>, pinned_folders: array<int, array<string, mixed>>, recent_items: array<int, array<string, mixed>>}
     */
    public function getWorkspaceData(User $user): array
    {
        if (isset(self::$requestCache[$user->id])) {
            return self::$requestCache[$user->id];
        }

        $raw = $this->readRaw($user->id);
        $pinnedIds = $raw['pinned_folder_ids'];
        $rawRecent = $raw['recent_items'];

        // Yetkili klasör ID'lerini tek sorguda çöz (hem sabitlenenler hem son gezilen klasörler için)
        $recentFolderIds = [];
        $recentDocIds = [];
        foreach ($rawRecent as $item) {
            if (!is_array($item)) {
                continue;
            }
            $id = (int) ($item['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            if (($item['type'] ?? '') === 'folder') {
                $recentFolderIds[] = $id;
            } elseif (($item['type'] ?? '') === 'document') {
                $recentDocIds[] = $id;
            }
        }

        $allFolderIds = array_values(array_unique(array_merge($pinnedIds, $recentFolderIds)));
        $foldersById = collect();
        if (!empty($allFolderIds)) {
            $foldersById = Folder::visibleTo($user)
                ->with('parent:id,name')
                ->whereIn('id', $allFolderIds)
                ->get(['id', 'name', 'parent_id'])
                ->keyBy('id');
        }

        $docsById = collect();
        if (!empty($recentDocIds)) {
            $docsById = Document::authorizedForUser($user)
                ->with('folder:id,name')
                ->whereIn('id', $recentDocIds)
                ->get(['id', 'document_number', 'title', 'folder_id', 'status'])
                ->keyBy('id');
        }

        $pinnedFolders = [];
        $validPinnedIds = [];
        foreach ($pinnedIds as $fid) {
            /** @var Folder|null $f */
            $f = $foldersById->get($fid);
            if (!$f) {
                continue;
            }
            $validPinnedIds[] = $f->id;
            $pinnedFolders[] = [
                'id'          => $f->id,
                'name'        => $f->name,
                'parent_name' => $f->parent?->name,
                'url'         => route('folders.show', $f->id),
            ];
        }

        $recentItems = [];
        foreach ($rawRecent as $item) {
            if (!is_array($item)) {
                continue;
            }
            $type = (string) ($item['type'] ?? '');
            $id = (int) ($item['id'] ?? 0);
            $visitedAt = !empty($item['visited_at']) ? Carbon::parse($item['visited_at']) : null;
            $visitedHuman = $visitedAt ? $visitedAt->diffForHumans() : '';

            if ($type === 'folder') {
                /** @var Folder|null $f */
                $f = $foldersById->get($id);
                if (!$f) {
                    continue;
                }
                $recentItems[] = [
                    'type'          => 'folder',
                    'id'            => $f->id,
                    'code'          => null,
                    'title'         => $f->name,
                    'sub'           => $f->parent ? ('Klasör · ' . $f->parent->name) : 'Ana Klasör',
                    'url'           => route('folders.show', $f->id),
                    'visited_human' => $visitedHuman,
                ];
            } elseif ($type === 'document') {
                /** @var Document|null $d */
                $d = $docsById->get($id);
                if (!$d) {
                    continue;
                }
                $recentItems[] = [
                    'type'          => 'document',
                    'id'            => $d->id,
                    'code'          => $d->document_number,
                    'title'         => $d->title,
                    'sub'           => $d->folder?->name ?? 'Ana Dizin',
                    'url'           => route('documents.show', $d->id),
                    'visited_human' => $visitedHuman,
                ];
            }
        }

        return self::$requestCache[$user->id] = [
            'pinned_folder_ids' => $validPinnedIds,
            'pinned_folders'    => $pinnedFolders,
            'recent_items'      => $recentItems,
        ];
    }
}
