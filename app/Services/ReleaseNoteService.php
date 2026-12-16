<?php

namespace App\Services;

use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

/**
 * %100 Dinamik, Hibrit (Git + Admin Panel) "Neler Yeni?" Sürüm Duyuruları Servisi (0 Migration).
 *
 * - Canlı katalog `system_settings` tablosunda `release_notes_catalog` anahtarı altında tutulur.
 * - Git deposundaki `config/release_notes.php` dosyasına eklenen yeni sürüm ID'leri (henüz içeri alınmamışsa)
 *   otomatik olarak tek seferlik canlı kataloğa aktarılır; Admin Panelden yapılan düzenleme ve silme işlemlerini asla ezmez.
 */
class ReleaseNoteService
{
    public const SETTING_KEY = 'release_notes_catalog';
    public const IMPORTED_IDS_KEY = 'release_notes_imported_git_ids';

    /** @var array<int, array<string, mixed>>|null */
    protected static ?array $cachedNotes = null;

    /**
     * Katalogdaki tüm sürüm duyurularını döndürür.
     * `config/release_notes.php` içinde yeni bir Git sürüm ID'si varsa otomatik senkronize eder.
     *
     * @return array<int, array<string, mixed>>
     */
    public function all(): array
    {
        if (self::$cachedNotes !== null) {
            return self::$cachedNotes;
        }

        $settings = SystemSetting::whereIn('key', [self::SETTING_KEY, self::IMPORTED_IDS_KEY])
            ->get()
            ->keyBy('key');

        $catalogSetting = $settings->get(self::SETTING_KEY);
        $importedSetting = $settings->get(self::IMPORTED_IDS_KEY);

        $notes = ($catalogSetting && is_array($catalogSetting->value))
            ? array_values($catalogSetting->value)
            : [];

        $importedIds = ($importedSetting && is_array($importedSetting->value))
            ? array_values(array_unique(array_map('strval', $importedSetting->value)))
            : [];

        $existingIds = array_values(array_filter(array_map(
            static fn ($n) => is_array($n) ? (string) ($n['id'] ?? '') : '',
            $notes
        )));

        $changed = false;
        $importedChanged = false;

        foreach ($this->readGitReleaseNotes() as $gitNote) {
            if (!is_array($gitNote)) {
                continue;
            }
            $gitId = trim((string) ($gitNote['id'] ?? ''));
            if ($gitId === '') {
                continue;
            }

            // Daha önce içeri alınmış Git kaydı:
            // - Admin Panelden silindiyse (existingIds'te yoksa) asla geri getirme.
            // - Admin Panelden manuel düzenlenmediyse (edited_in_admin !== true), dosyadaki metin güncellemelerini sessizce yansıt (ID aynı kaldığı için tekrar pop-up çıkmaz).
            if (in_array($gitId, $importedIds, true)) {
                foreach ($notes as $idx => $exNote) {
                    if (($exNote['id'] ?? '') !== $gitId) {
                        continue;
                    }
                    if (!empty($exNote['edited_in_admin'])) {
                        break;
                    }
                    $freshItems = $this->sanitizeItems((array) ($gitNote['items'] ?? []));
                    if (empty($freshItems)) {
                        break;
                    }
                    $freshTitle = trim((string) ($gitNote['title'] ?? $exNote['title'] ?? ''));
                    $freshSummary = trim((string) ($gitNote['summary'] ?? ''));
                    if (
                        ($exNote['title'] ?? '') !== $freshTitle ||
                        ($exNote['summary'] ?? '') !== $freshSummary ||
                        ($exNote['items'] ?? []) !== $freshItems
                    ) {
                        $notes[$idx]['title'] = $freshTitle;
                        $notes[$idx]['summary'] = $freshSummary;
                        $notes[$idx]['items'] = $freshItems;
                        $notes[$idx]['source'] = 'git';
                        $notes[$idx]['updated_at'] = now()->format('d.m.Y H:i');
                        $changed = true;
                    }
                    break;
                }
                continue;
            }

            // Mevcut katalogda zaten aynı ID varsa (ilk geçişten kalan kayıt) imported listesine işle ve düzenlenmediyse içeriği eşitle
            if (in_array($gitId, $existingIds, true)) {
                $importedIds[] = $gitId;
                $importedChanged = true;
                foreach ($notes as $idx => $exNote) {
                    if (($exNote['id'] ?? '') === $gitId && empty($exNote['edited_in_admin'])) {
                        $freshItems = $this->sanitizeItems((array) ($gitNote['items'] ?? []));
                        if (!empty($freshItems)) {
                            $notes[$idx]['title'] = trim((string) ($gitNote['title'] ?? $exNote['title'] ?? ''));
                            $notes[$idx]['summary'] = trim((string) ($gitNote['summary'] ?? ''));
                            $notes[$idx]['items'] = $freshItems;
                            $notes[$idx]['source'] = 'git';
                            $notes[$idx]['updated_at'] = now()->format('d.m.Y H:i');
                            $changed = true;
                        }
                        break;
                    }
                }
                continue;
            }

            $cleanItems = $this->sanitizeItems((array) ($gitNote['items'] ?? []));
            if (empty($cleanItems)) {
                continue;
            }

            $targetRoleIds = $this->resolveRoleIds(
                (array) ($gitNote['target_roles'] ?? []),
                (array) ($gitNote['target_role_ids'] ?? [])
            );

            $notes[] = [
                'id'              => $gitId,
                'version'         => trim((string) ($gitNote['version'] ?? 'v1.0')),
                'title'           => trim((string) ($gitNote['title'] ?? 'Sistem Güncellemesi')),
                'summary'         => trim((string) ($gitNote['summary'] ?? '')),
                'published_at'    => trim((string) ($gitNote['published_at'] ?? now()->format('Y-m-d'))),
                'is_active'       => !array_key_exists('is_active', $gitNote) || !empty($gitNote['is_active']),
                'show_popup'      => !array_key_exists('show_popup', $gitNote) || !empty($gitNote['show_popup']),
                'target_role_ids' => $targetRoleIds,
                'items'           => $cleanItems,
                'source'          => 'git',
                'updated_at'      => now()->format('d.m.Y H:i'),
            ];

            $importedIds[] = $gitId;
            $existingIds[] = $gitId;
            $changed = true;
            $importedChanged = true;
        }

        if ($changed) {
            $notes = $this->sortNotes($notes);
            $this->persist($notes);
        } else {
            self::$cachedNotes = $notes;
        }

        if ($importedChanged) {
            $this->persistImportedIds($importedIds);
        }

        return self::$cachedNotes;
    }

    public function find(string $id): ?array
    {
        foreach ($this->all() as $note) {
            if (($note['id'] ?? '') === $id) {
                return $note;
            }
        }
        return null;
    }

    public function clearCache(): void
    {
        self::$cachedNotes = null;
    }

    /**
     * `config/release_notes.php` dosyasını doğrudan okur (sunucuda config:cache eski kalsa bile anında günceli alır).
     *
     * @return array<int, array<string, mixed>>
     */
    protected function readGitReleaseNotes(): array
    {
        $path = base_path('config/release_notes.php');
        if (!is_file($path)) {
            return [];
        }

        $loaded = require $path;
        return is_array($loaded) ? $loaded : [];
    }

    /**
     * @param array<int, mixed> $roleNames
     * @param array<int, mixed> $roleIds
     * @return array<int, int>
     */
    protected function resolveRoleIds(array $roleNames, array $roleIds): array
    {
        $ids = array_map('intval', array_filter($roleIds, 'is_numeric'));

        $cleanNames = array_values(array_filter(array_map(
            static fn ($n) => trim((string) $n),
            $roleNames
        )));

        if (!empty($cleanNames)) {
            $matchedIds = Role::whereIn('name', $cleanNames)->pluck('id')->map(fn ($id) => (int) $id)->all();
            $ids = array_merge($ids, $matchedIds);
        }

        return array_values(array_unique($ids));
    }

    /**
     * @param array<int, mixed> $rawItems
     * @return array<int, array<string, string>>
     */
    protected function sanitizeItems(array $rawItems): array
    {
        $allowedBadges = ['new', 'improved', 'fix', 'security'];
        $cleanItems = [];

        foreach ($rawItems as $item) {
            if (!is_array($item)) {
                continue;
            }
            $title = trim((string) ($item['title'] ?? ''));
            if ($title === '') {
                continue;
            }
            $badge = in_array($item['badge'] ?? 'new', $allowedBadges, true) ? $item['badge'] : 'new';
            $actionUrl = trim((string) ($item['action_url'] ?? ''));
            // XSS güvenliği: yalnızca göreceli yol (/) veya http/https kabul et
            if ($actionUrl !== '' && !str_starts_with($actionUrl, '/') && !preg_match('#^https?://#i', $actionUrl)) {
                $actionUrl = '';
            }

            $cleanItems[] = [
                'badge'        => $badge,
                'title'        => $title,
                'description'  => trim((string) ($item['description'] ?? '')),
                'action_label' => trim((string) ($item['action_label'] ?? '')),
                'action_url'   => $actionUrl,
            ];
        }

        return $cleanItems;
    }

    /**
     * @param array<int, array<string, mixed>> $notes
     * @return array<int, array<string, mixed>>
     */
    protected function sortNotes(array $notes): array
    {
        usort($notes, static function (array $a, array $b) {
            return strcmp((string) ($b['published_at'] ?? ''), (string) ($a['published_at'] ?? ''));
        });

        return array_values($notes);
    }

    /**
     * @param array<int, array<string, mixed>> $notes
     */
    protected function persist(array $notes): void
    {
        $normalized = array_values($notes);
        SystemSetting::updateOrCreate(
            ['key' => self::SETTING_KEY],
            [
                'value'       => $normalized,
                'description' => 'Dinamik Neler Yeni / Sürüm Duyuruları Kataloğu',
            ]
        );
        self::$cachedNotes = $normalized;
    }

    /**
     * @param array<int, string> $importedIds
     */
    protected function persistImportedIds(array $importedIds): void
    {
        SystemSetting::updateOrCreate(
            ['key' => self::IMPORTED_IDS_KEY],
            [
                'value'       => array_values(array_unique($importedIds)),
                'description' => 'Git deposundan içeri alınmış sürüm duyurusu anahtarları',
            ]
        );
    }

    /**
     * Yeni sürüm duyurusu ekler veya mevcut olanı günceller (Admin Panel üzerinden).
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function saveNote(array $payload, ?string $existingId = null): array
    {
        $notes = $this->all();
        $id = $existingId ?: ('rel_' . Str::slug((string) ($payload['version'] ?? 'surum'), '_') . '_' . substr(md5((string) microtime(true)), 0, 5));

        $cleanItems = $this->sanitizeItems((array) ($payload['items'] ?? []));

        $existingSource = 'admin';
        foreach ($notes as $ex) {
            if (($ex['id'] ?? '') === $id && !empty($ex['source'])) {
                $existingSource = (string) $ex['source'];
                break;
            }
        }

        $record = [
            'id'              => $id,
            'version'         => trim((string) ($payload['version'] ?? 'v1.0')),
            'title'           => trim((string) ($payload['title'] ?? 'Sistem Güncellemesi')),
            'summary'         => trim((string) ($payload['summary'] ?? '')),
            'published_at'    => trim((string) ($payload['published_at'] ?? now()->format('Y-m-d'))),
            'is_active'       => !empty($payload['is_active']),
            'show_popup'      => !empty($payload['show_popup']),
            'target_role_ids' => array_values(array_unique(array_map('intval', array_filter((array) ($payload['target_role_ids'] ?? []), 'is_numeric')))),
            'items'           => $cleanItems,
            'source'          => $existingSource,
            'edited_in_admin' => true,
            'updated_at'      => now()->format('d.m.Y H:i'),
        ];

        $replaced = false;
        foreach ($notes as $idx => $existing) {
            if (($existing['id'] ?? '') === $id) {
                $notes[$idx] = $record;
                $replaced = true;
                break;
            }
        }
        if (!$replaced) {
            array_unshift($notes, $record);
        }

        $notes = $this->sortNotes($notes);
        $this->persist($notes);

        return $record;
    }

    public function toggleNote(string $id): ?array
    {
        $notes = $this->all();
        foreach ($notes as $idx => $item) {
            if (($item['id'] ?? '') === $id) {
                $notes[$idx]['is_active'] = empty($item['is_active']);
                $this->persist($notes);
                return $notes[$idx];
            }
        }
        return null;
    }

    public function deleteNote(string $id): bool
    {
        $notes = $this->all();
        $found = false;
        $filtered = [];
        foreach ($notes as $item) {
            if (($item['id'] ?? '') === $id) {
                $found = true;
                continue;
            }
            $filtered[] = $item;
        }
        if ($found) {
            $this->persist($filtered);
        }
        return $found;
    }

    /**
     * Giriş yapan kullanıcının rolüne göre görebileceği aktif sürüm duyurularını döndürür.
     *
     * @return array{notes: array<int, array<string, mixed>>, latest_id: ?string, latest_popup_id: ?string}
     */
    public function getPayloadForUser(User $user): array
    {
        $isSuperAdmin = $user->hasRole('Super Admin');
        $userRoleIds = $user->roles->pluck('id')->map(fn ($id) => (int) $id)->all();

        $visible = [];
        $latestPopupId = null;

        foreach ($this->all() as $note) {
            if (empty($note['is_active'])) {
                continue;
            }

            $targetRoleIds = array_map('intval', (array) ($note['target_role_ids'] ?? []));
            if (!empty($targetRoleIds) && !$isSuperAdmin) {
                $matched = !empty(array_intersect($userRoleIds, $targetRoleIds));
                if (!$matched) {
                    continue;
                }
            }

            $resolvedItems = [];
            foreach ((array) ($note['items'] ?? []) as $it) {
                $rawUrl = trim((string) ($it['action_url'] ?? ''));
                $resolvedUrl = '';
                if ($rawUrl !== '') {
                    $resolvedUrl = preg_match('#^https?://#i', $rawUrl) ? $rawUrl : url($rawUrl);
                }
                $resolvedItems[] = [
                    'badge'        => (string) ($it['badge'] ?? 'new'),
                    'title'        => (string) ($it['title'] ?? ''),
                    'description'  => (string) ($it['description'] ?? ''),
                    'action_label' => (string) ($it['action_label'] ?? ''),
                    'action_url'   => $resolvedUrl,
                ];
            }

            $publishedFormatted = (string) ($note['published_at'] ?? '');
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $publishedFormatted)) {
                $publishedFormatted = \Carbon\Carbon::parse($publishedFormatted)->format('d.m.Y');
            }

            $formatted = [
                'id'           => (string) $note['id'],
                'version'      => (string) ($note['version'] ?? ''),
                'title'        => (string) ($note['title'] ?? ''),
                'summary'      => (string) ($note['summary'] ?? ''),
                'published_at' => $publishedFormatted,
                'show_popup'   => !empty($note['show_popup']),
                'items'        => $resolvedItems,
            ];

            if ($latestPopupId === null && $formatted['show_popup']) {
                $latestPopupId = $formatted['id'];
            }

            $visible[] = $formatted;
        }

        return [
            'notes'           => $visible,
            'latest_id'       => $visible[0]['id'] ?? null,
            'latest_popup_id' => $latestPopupId,
        ];
    }
}
