<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Document;
use App\Models\Folder;
use App\Models\FolderRolePermission;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

class UserPermissionExplorerController extends Controller
{
    /**
     * Ana Ekranı Render Eder
     */
    public function index(Request $request)
    {
        if (!Auth::user()->hasRole('Super Admin')) {
            abort(403, 'Bu ekrana sadece Super Admin yetkisine sahip kullanıcılar erişebilir.');
        }

        $departments = Department::orderBy('name')->get(['id', 'name']);
        $roles = Role::orderBy('hierarchy_level', 'desc')->get(['id', 'name']);
        $users = User::with(['department:id,name', 'roles:id,name'])
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'registration_no', 'department_id', 'is_active']);

        return view('settings.permission-explorer', compact('departments', 'roles', 'users'));
    }

    /**
     * AJAX Endpoint: Seçilen kullanıcının tam yetki röntgenini döndürür.
     */
    public function getUserDetails(User $user)
    {
        /** @var \App\Models\User $admin */
        $admin = Auth::user();

        if (!$admin->hasRole('Super Admin')) {
            return response()->json(['error' => 'Yetkisiz erişim.'], 403);
        }

        $user->load([
            'department:id,name,unit',
            'roles.permissions',
            'permissions',
            'specificFolders.departments:id,name',
        ]);

        $isSuperAdmin = $user->hasRole('Super Admin');
        $roleIds = $user->roles->pluck('id')->all();

        // 1. AKTİF VEKALETLER (Devralınan & Verilen)
        $incomingDelegations = $user->receivedDelegations()
            ->with(['delegator.department:id,name', 'delegator.roles:id,name'])
            ->where('is_active', true)
            ->where('start_date', '<=', now())
            ->where('end_date', '>=', now())
            ->whereHas('delegator', fn ($q) => $q->where('is_active', true)->whereNull('deleted_at'))
            ->get();

        $formattedDelegators = $incomingDelegations->map(function ($del) {
            $d = $del->delegator;
            return [
                'name'       => $d?->name ?? 'Bilinmeyen',
                'department' => $d?->department?->name ?? 'Departman Yok',
                'roles'      => $d ? $d->roles->pluck('name')->implode(', ') : '-',
                'end_date'   => $del->end_date?->format('d.m.Y H:i') ?? '-',
                'reason'     => $del->reason ?? '',
            ];
        })->values()->all();

        $outgoingDelegations = $user->givenDelegations()
            ->with(['proxy.department:id,name'])
            ->where('is_active', true)
            ->where('start_date', '<=', now())
            ->where('end_date', '>=', now())
            ->whereHas('proxy', fn ($q) => $q->where('is_active', true)->whereNull('deleted_at'))
            ->get()
            ->map(function ($del) {
                $p = $del->proxy;
                return [
                    'name'       => $p?->name ?? 'Bilinmeyen',
                    'department' => $p?->department?->name ?? 'Departman Yok',
                    'end_date'   => $del->end_date?->format('d.m.Y H:i') ?? '-',
                    'reason'     => $del->reason ?? '',
                ];
            })->values()->all();

        // 2. KRİTİK / YÜKSEK YETKİLER (->values() ile gerçek JSON dizisi garantili!)
        $criticalMap = [
            'system.destroy'                      => 'Sistemi İmha Etme (Çok Kritik)',
            'system.settings'                     => 'Sistem Ayarlarını Değiştirme',
            'user.manage'                         => 'Kullanıcı Havuzunu Yönetme',
            'department.manage'                   => 'Departmanları Yönetme',
            'document.view_all'                   => 'Tüm Belgeleri Görme (Departman Duvarını Aşar)',
            'document.manage_all'                 => 'Tüm Belgeleri Yönetme',
            'document.force_unlock'               => 'Kilitli Belgeleri Zorla Açma',
            'document.force_delete'               => 'Çöp Kutusundan Kalıcı İmha',
            'document.hard_delete'                => 'Belge Kalıcı Silme',
            'document.view_strictly_confidential' => 'Çok Gizli Belgeleri Görme',
            'notify.global'                       => 'Tüm Şirkete Toplu Bildirim Gönderme',
        ];

        $allPerms = $user->getAllPermissions();
        $userDangerousPerms = $allPerms
            ->filter(fn ($p) => array_key_exists($p->name, $criticalMap))
            ->map(fn ($p) => [
                'code'  => $p->name,
                'label' => $criticalMap[$p->name],
            ])
            ->values()
            ->all();

        // 3. MENÜ ERİŞİMLERİ
        $menuLabelMap = [
            'menu.dashboard'          => 'Ana Ekran',
            'menu.documents'          => 'Doküman Modülü',
            'menu.folders'            => 'Klasör Modülü',
            'menu.tasks'              => 'Görevler',
            'menu.tasks_archive'      => 'Görev Arşivi',
            'menu.reports'            => 'Sistem Raporları',
            'menu.analytics'          => 'Sistem Analitiği',
            'menu.executive_cockpit'  => 'Yönetici Kokpiti',
            'menu.users'              => 'Kullanıcı İşlemleri',
            'menu.user_groups'        => 'Zorunlu Kullanıcı Grupları',
            'menu.settings'           => 'Sistem Ayarları Paneli',
            'menu.process_templates'  => 'Süreç Şablonları',
            'menu.approval_templates' => 'Onay Akışı Şablonları Yönetimi',
        ];

        $menuPermissions = $allPerms
            ->filter(fn ($p) => str_starts_with($p->name, 'menu.'))
            ->map(fn ($p) => [
                'code'  => $p->name,
                'label' => $menuLabelMap[$p->name] ?? $p->name,
            ])
            ->sortBy('label')
            ->values()
            ->all();

        // 4. BELGE TÜRÜ MATRİSİ (Kullanıcının tüm rollerinin birleşimi)
        $docTypeMatrix = [];
        if (!empty($roleIds)) {
            $rows = DB::table('role_category_permissions')
                ->whereIn('role_id', $roleIds)
                ->get();

            foreach ($rows as $r) {
                $cat = (string) $r->category;
                if (!isset($docTypeMatrix[$cat])) {
                    $docTypeMatrix[$cat] = [
                        'category'            => $cat,
                        'can_view'            => false,
                        'can_create'          => false,
                        'can_edit'            => false,
                        'can_delete'          => false,
                        'can_manage_versions' => false,
                    ];
                }
                $docTypeMatrix[$cat]['can_view'] = $docTypeMatrix[$cat]['can_view'] || (bool) $r->can_view;
                $docTypeMatrix[$cat]['can_create'] = $docTypeMatrix[$cat]['can_create'] || (bool) $r->can_create;
                $docTypeMatrix[$cat]['can_edit'] = $docTypeMatrix[$cat]['can_edit'] || (bool) $r->can_edit;
                $docTypeMatrix[$cat]['can_delete'] = $docTypeMatrix[$cat]['can_delete'] || (bool) $r->can_delete;
                $docTypeMatrix[$cat]['can_manage_versions'] = $docTypeMatrix[$cat]['can_manage_versions'] || (bool) $r->can_manage_versions;
            }
        }
        ksort($docTypeMatrix);

        // 5. İSTİSNAİ BİREYSEL KLASÖR ERİŞİMLERİ (folder_user_permissions)
        $accessLabels = [
            'read'   => 'Görüntüleme',
            'view'   => 'Görüntüleme',
            'upload' => 'Belge Yükleme',
            'edit'   => 'Düzenleme',
            'manage' => 'Tam Yönetim',
        ];

        $userDeptId = $user->department_id;
        $formattedExternalFolders = [];

        /** @var Collection<int, Folder> $specificFolders */
        $specificFolders = $user->specificFolders;
        foreach ($specificFolders as $folder) {
            $isGlobal = $folder->departments->isEmpty();
            $isOutsideDept = !$isGlobal && !$folder->departments->contains('id', $userDeptId);
            $lvl = strtolower((string) ($folder->pivot->access_level ?? 'read'));

            $formattedExternalFolders[] = [
                'id'           => $folder->id,
                'name'         => $folder->name,
                'prefix'       => $folder->prefix,
                'access_level' => $lvl,
                'access_label' => $accessLabels[$lvl] ?? $lvl,
                'scope_label'  => $isGlobal ? 'Tüm Şirket' : ($isOutsideDept ? 'Departman Dışı Özel' : 'Kendi Departmanı'),
                'is_external'  => $isOutsideDept,
            ];
        }

        // 6. ROL BAZLI KLASÖR MATRİS KURALLARI (folder_role_permissions)
        $folderRoleRules = [];
        if (!empty($roleIds)) {
            $frpRows = FolderRolePermission::whereIn('role_id', $roleIds)->get();
            $folderMap = Folder::whereIn('id', $frpRows->pluck('folder_id')->unique())->get(['id', 'name', 'prefix'])->keyBy('id');
            foreach ($frpRows as $frp) {
                $f = $folderMap->get($frp->folder_id);
                if (!$f) {
                    continue;
                }
                $fid = (int) $f->id;
                if (!isset($folderRoleRules[$fid])) {
                    $folderRoleRules[$fid] = [
                        'id'                   => $fid,
                        'name'                 => $f->name,
                        'prefix'               => $f->prefix,
                        'can_view'             => false,
                        'can_upload'           => false,
                        'can_create_subfolder' => false,
                        'can_manage'           => false,
                    ];
                }
                $folderRoleRules[$fid]['can_view'] = $folderRoleRules[$fid]['can_view'] || (bool) $frp->can_view;
                $folderRoleRules[$fid]['can_upload'] = $folderRoleRules[$fid]['can_upload'] || (bool) $frp->can_upload;
                $folderRoleRules[$fid]['can_create_subfolder'] = $folderRoleRules[$fid]['can_create_subfolder'] || (bool) $frp->can_create_subfolder;
                $folderRoleRules[$fid]['can_manage'] = $folderRoleRules[$fid]['can_manage'] || (bool) $frp->can_manage;
            }
        }

        // 7. BİREYSEL BELGE ERİŞİMLERİ (document_user_permissions)
        $specificDocuments = DB::table('document_user_permissions')
            ->join('documents', 'documents.id', '=', 'document_user_permissions.document_id')
            ->where('document_user_permissions.user_id', $user->id)
            ->whereNull('documents.deleted_at')
            ->select('documents.id', 'documents.document_number', 'documents.title', 'document_user_permissions.access_level')
            ->limit(50)
            ->get()
            ->map(function ($row) use ($accessLabels) {
                $lvl = strtolower((string) ($row->access_level ?? 'read'));
                return [
                    'id'              => $row->id,
                    'document_number' => $row->document_number,
                    'title'           => $row->title,
                    'access_level'    => $lvl,
                    'access_label'    => $accessLabels[$lvl] ?? $lvl,
                    'url'             => route('documents.show', $row->id),
                ];
            })->values()->all();

        $formattedRoles = $user->roles->map(fn ($r) => [
            'id'              => $r->id,
            'name'            => $r->name,
            'hierarchy_level' => (int) ($r->hierarchy_level ?? 0),
            'edit_url'        => $r->name !== 'Super Admin' ? route('admin.roles.edit', $r->id) : null,
        ])->values()->all();

        return response()->json([
            'basic_info' => [
                'id'              => $user->id,
                'name'            => $user->name,
                'email'           => $user->email,
                'registration_no' => $user->registration_no ?: '-',
                'is_active'       => (bool) $user->is_active,
                'is_super_admin'  => $isSuperAdmin,
                'last_login_at'   => $user->last_login_at?->format('d.m.Y H:i') ?? 'Hiç giriş yapmamış',
                'department'      => $user->department ? ($user->department->unit ? "[{$user->department->unit}] {$user->department->name}" : $user->department->name) : 'Departman Atanmamış',
            ],
            'hierarchy_level'         => (int) ($user->roles->max('hierarchy_level') ?? 0),
            'roles'                   => $formattedRoles,
            'dangerous_permissions'   => $userDangerousPerms,
            'menu_permissions'        => $menuPermissions,
            'doc_type_matrix'         => array_values($docTypeMatrix),
            'delegators'              => $formattedDelegators,
            'outgoing_delegations'    => $outgoingDelegations,
            'external_folders'        => $formattedExternalFolders,
            'folder_role_permissions' => array_values($folderRoleRules),
            'specific_documents'      => $specificDocuments,
        ]);
    }
}
