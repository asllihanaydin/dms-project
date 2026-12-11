<?php

namespace App\Services;

use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * %100 Dinamik, Veritabanı Tabanlı Onay Akışı Şablonları Servisi (0 Migration, Sıfır Hardcode).
 *
 * Tüm onay rotası şablonları `system_settings` tablosunda `approval_workflow_templates`
 * anahtarı altında tutulur; Admin Panelden istenildiği gibi oluşturulur, düzenlenir,
 * departman/belge türüne göre kapsamlandırılır veya pasife alınır.
 */
class ApprovalWorkflowTemplateService
{
    public const SETTING_KEY = 'approval_workflow_templates';
    public const MANAGE_PERMISSION = 'menu.approval_templates';

    /** @var array<int, array<string, mixed>>|null */
    protected static ?array $cachedTemplates = null;

    protected static bool $permissionEnsured = false;

    /**
     * `menu.approval_templates` yetkisinin veritabanında mevcut olmasını garanti eder.
     * İlk kez oluşturulduğunda yalnızca Admin rolüne varsayılan olarak atanır (Super Admin zaten Gate::before ile yetkilidir);
     * sonrasında Roller ve Yetkiler ekranından tamamen dinamik olarak yönetilir.
     */
    public static function ensurePermissionExists(): void
    {
        if (self::$permissionEnsured) {
            return;
        }

        $existing = Permission::where('name', self::MANAGE_PERMISSION)
            ->where('guard_name', 'web')
            ->first();

        if (!$existing) {
            $perm = Permission::create([
                'name'       => self::MANAGE_PERMISSION,
                'guard_name' => 'web',
            ]);

            $adminRole = Role::where('name', 'Admin')->first();
            if ($adminRole) {
                $adminRole->givePermissionTo($perm);
            }

            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }

        self::$permissionEnsured = true;
    }

    /**
     * Katalogdaki tüm onay şablonlarını döndürür.
     *
     * @return array<int, array<string, mixed>>
     */
    public function all(): array
    {
        if (self::$cachedTemplates !== null) {
            return self::$cachedTemplates;
        }

        $setting = SystemSetting::where('key', self::SETTING_KEY)->first();
        if (!$setting || !is_array($setting->value)) {
            self::$cachedTemplates = [];
            return [];
        }

        self::$cachedTemplates = array_values($setting->value);
        return self::$cachedTemplates;
    }

    /**
     * Yalnızca aktif şablonları döndürür.
     *
     * @return array<int, array<string, mixed>>
     */
    public function active(): array
    {
        return array_values(array_filter($this->all(), static fn (array $t) => !empty($t['is_active'])));
    }

    public function find(string $id): ?array
    {
        foreach ($this->all() as $tpl) {
            if (($tpl['id'] ?? '') === $id) {
                return $tpl;
            }
        }
        return null;
    }

    public function clearCache(): void
    {
        self::$cachedTemplates = null;
    }

    /**
     * @param array<int, array<string, mixed>> $templates
     */
    protected function persist(array $templates): void
    {
        $normalized = array_values($templates);
        SystemSetting::updateOrCreate(
            ['key' => self::SETTING_KEY],
            [
                'value'       => $normalized,
                'description' => 'Dinamik Çok Adımlı Onay Akışı Şablonları',
            ]
        );
        self::$cachedTemplates = $normalized;
    }

    /**
     * Yeni onay şablonu oluşturur veya mevcut şablonu günceller.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function saveTemplate(array $payload, ?string $existingId = null): array
    {
        $templates = $this->all();
        $id = $existingId ?: ('wf_' . Str::slug((string) ($payload['name'] ?? 'sablon'), '_'));
        if ($id === 'wf_') {
            $id = 'wf_' . uniqid();
        }

        if ($existingId === null) {
            $baseId = $id;
            $suffix = 2;
            while ($this->find($id) !== null) {
                $id = $baseId . '_' . $suffix++;
            }
        }

        $cleanSteps = [];
        foreach ((array) ($payload['steps'] ?? []) as $step) {
            $userId = (int) ($step['user_id'] ?? 0);
            if ($userId <= 0) {
                continue;
            }
            $roleType = ($step['role_type'] ?? 'approver') === 'reviewer' ? 'reviewer' : 'approver';
            $stepOrder = max(1, (int) ($step['step_order'] ?? 1));

            $cleanSteps[] = [
                'user_id'    => $userId,
                'role_type'  => $roleType,
                'step_order' => $stepOrder,
            ];
        }

        // Adımları step_order sırasına göre diz
        usort($cleanSteps, static fn (array $a, array $b) => $a['step_order'] <=> $b['step_order']);

        $record = [
            'id'                       => $id,
            'name'                     => trim((string) ($payload['name'] ?? 'Onay Şablonu')),
            'description'              => trim((string) ($payload['description'] ?? '')),
            'is_active'                => !empty($payload['is_active']),
            'auto_publish_on_approval' => !empty($payload['auto_publish_on_approval']),
            'department_ids'           => array_values(array_unique(array_map('intval', array_filter((array) ($payload['department_ids'] ?? []), 'is_numeric')))),
            'document_type_ids'        => array_values(array_unique(array_map('intval', array_filter((array) ($payload['document_type_ids'] ?? []), 'is_numeric')))),
            'steps'                    => $cleanSteps,
            'updated_at'               => now()->format('d.m.Y H:i'),
        ];

        $replaced = false;
        foreach ($templates as $idx => $item) {
            if (($item['id'] ?? '') === $id) {
                $templates[$idx] = $record;
                $replaced = true;
                break;
            }
        }
        if (!$replaced) {
            $templates[] = $record;
        }

        $this->persist($templates);
        return $record;
    }

    public function toggleTemplate(string $id): ?array
    {
        $templates = $this->all();
        foreach ($templates as $idx => $item) {
            if (($item['id'] ?? '') === $id) {
                $templates[$idx]['is_active'] = empty($item['is_active']);
                $this->persist($templates);
                return $templates[$idx];
            }
        }
        return null;
    }

    public function deleteTemplate(string $id): bool
    {
        $templates = $this->all();
        $found = false;
        $filtered = [];
        foreach ($templates as $item) {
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
     * Kullanıcı, departman ve belge türü bağlamına göre kullanılabilir aktif şablonları
     * güncel aktif kullanıcı isimleriyle zenginleştirilmiş biçimde döndürür.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getSelectableTemplates(User $user, ?int $departmentId = null, ?int $documentTypeId = null): array
    {
        $activeTemplates = $this->active();
        if (empty($activeTemplates)) {
            return [];
        }

        $isAdmin = $user->hasAnyRole(['Super Admin', 'Admin']);
        $userDeptId = $user->department_id ? (int) $user->department_id : null;

        // Tüm şablonlarda geçen kullanıcı ID'lerini tek sorguda çöz
        $allUserIds = [];
        foreach ($activeTemplates as $tpl) {
            foreach ((array) ($tpl['steps'] ?? []) as $st) {
                if (!empty($st['user_id'])) {
                    $allUserIds[] = (int) $st['user_id'];
                }
            }
        }
        $activeUsersMap = !empty($allUserIds)
            ? User::whereIn('id', array_unique($allUserIds))
                ->where('is_active', true)
                ->get(['id', 'name'])
                ->keyBy('id')
            : collect();

        $results = [];

        foreach ($activeTemplates as $tpl) {
            $deptIds = array_map('intval', (array) ($tpl['department_ids'] ?? []));
            $typeIds = array_map('intval', (array) ($tpl['document_type_ids'] ?? []));

            // Departman kapsamı tanımlıysa: Admin veya ilgili departman / belge departmanı görebilir
            $deptAllowed = empty($deptIds)
                || $isAdmin
                || ($userDeptId !== null && in_array($userDeptId, $deptIds, true))
                || ($departmentId !== null && in_array($departmentId, $deptIds, true));

            if (!$deptAllowed) {
                continue;
            }

            $isRecommended = (!empty($deptIds) && $departmentId !== null && in_array($departmentId, $deptIds, true))
                || (!empty($typeIds) && $documentTypeId !== null && in_array($documentTypeId, $typeIds, true));

            $resolvedSteps = [];
            $skippedSelf = false;
            foreach ((array) ($tpl['steps'] ?? []) as $st) {
                $uid = (int) ($st['user_id'] ?? 0);
                if ($uid === (int) $user->id) {
                    $skippedSelf = true;
                    continue;
                }
                $uObj = $activeUsersMap->get($uid);
                if (!$uObj) {
                    continue; // Pasif veya silinmiş kullanıcıyı güvenle atla
                }
                $resolvedSteps[] = [
                    'user_id'    => $uid,
                    'user_name'  => (string) $uObj->name,
                    'role_type'  => ($st['role_type'] ?? 'approver') === 'reviewer' ? 'reviewer' : 'approver',
                    'step_order' => max(1, (int) ($st['step_order'] ?? 1)),
                ];
            }

            if (empty($resolvedSteps)) {
                continue;
            }

            $results[] = [
                'id'                       => (string) $tpl['id'],
                'name'                     => (string) $tpl['name'],
                'description'              => (string) ($tpl['description'] ?? ''),
                'auto_publish_on_approval' => !empty($tpl['auto_publish_on_approval']),
                'department_ids'           => $deptIds,
                'document_type_ids'        => $typeIds,
                'is_recommended'           => $isRecommended,
                'skipped_self'             => $skippedSelf,
                'steps'                    => $resolvedSteps,
            ];
        }

        // Önerilen şablonları en üste al
        usort($results, static function (array $a, array $b) {
            if ($a['is_recommended'] !== $b['is_recommended']) {
                return $a['is_recommended'] ? -1 : 1;
            }
            return strcasecmp($a['name'], $b['name']);
        });

        return $results;
    }
}
