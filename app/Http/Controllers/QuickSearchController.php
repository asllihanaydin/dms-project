<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\Folder;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

class QuickSearchController extends Controller
{
    /**
     * Global Hızlı Arama ve Komut Paleti (Ctrl+K) API'si.
     * Yalnızca kullanıcının yetkili olduğu belgeler, klasörler ve menü sayfalarını döndürür.
     */
    public function search(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = Auth::user();
        $q = trim((string) $request->query('q', ''));
        $qLower = mb_strtolower($q, 'UTF-8');

        // 1. Yetkiye göre filtrelenmiş Hızlı Sayfa / Komut Kısayolları
        $allCommands = [
            ['label' => 'Ana Ekran (Gösterge Paneli)', 'sub' => 'Genel özet ve bekleyen işler', 'url' => route('dashboard'), 'icon' => 'home', 'perm' => 'menu.dashboard'],
            ['label' => 'Onay Merkezim', 'sub' => 'Bekleyen onaylar, başlattığım akışlar ve karar geçmişi', 'url' => route('approvals.index'), 'icon' => 'check-square', 'perm' => null],
            ['label' => 'Yeni Belge Yükle', 'sub' => 'Toplu belge veya revizyon yükle', 'url' => route('documents.create'), 'icon' => 'upload-cloud', 'perm' => 'menu.documents'],
            ['label' => 'Tüm Belgeler', 'sub' => 'Belge listesi ve gelişmiş arama', 'url' => route('documents.index'), 'icon' => 'file-text', 'perm' => 'menu.documents'],
            ['label' => 'Doküman Ana Listesi (ISO 10013)', 'sub' => 'Denetim paketi ve ISO ana kayıt listesi', 'url' => route('documents.master-list'), 'icon' => 'clipboard-check', 'perm' => 'menu.documents'],
            ['label' => 'Belge ve Sözleşme Takvimi', 'sub' => 'Geçerlilik ve gözden geçirme takvimi', 'url' => route('documents.calendar'), 'icon' => 'calendar', 'perm' => 'menu.documents'],
            ['label' => 'Belge Talep Merkezi (Dış Yükleme)', 'sub' => 'Tedarikçi, avukat, banka ve adaylardan PIN korumalı belge toplama', 'url' => route('external-requests.index'), 'icon' => 'inbox', 'perm' => 'menu.documents'],
            ['label' => 'Klasör Ağacı', 'sub' => 'Klasör hiyerarşisi ve toplu bilgilendirme', 'url' => route('folders.index'), 'icon' => 'folder-tree', 'perm' => 'menu.folders'],
            ['label' => 'Vekalet Yönetimi', 'sub' => 'İzin ve rapor dönemlerinde yetki devri', 'url' => route('profile.delegations'), 'icon' => 'users', 'perm' => null],
            ['label' => 'Sistem Analitiği & Özel Raporlar', 'sub' => 'Dinamik grafik ve gösterge paneli', 'url' => route('analytics.index'), 'icon' => 'pie-chart', 'perm' => 'menu.analytics'],
            ['label' => 'Tesis ve Departmanlar', 'sub' => 'Departman ve onay kuralları yönetimi', 'url' => route('admin.departments.index'), 'icon' => 'building-2', 'perm' => 'menu.settings', 'admin_only' => true],
            ['label' => 'Doküman Tipleri ve Formlar', 'sub' => 'Özel form alanları ve belge şablonları', 'url' => route('admin.document-types.index'), 'icon' => 'file-type', 'perm' => 'menu.settings', 'admin_only' => true],
            ['label' => 'Roller ve Yetki Matrisleri', 'sub' => 'Rol hiyerarşisi ve 4 boyutlu yetkiler', 'url' => route('admin.roles.index'), 'icon' => 'shield', 'perm' => 'menu.settings', 'admin_only' => true],
            ['label' => 'Gizlilik Seviyeleri', 'sub' => 'Dinamik kurumsal gizlilik seviyeleri', 'url' => route('admin.settings.index'), 'icon' => 'lock', 'perm' => 'menu.settings', 'admin_only' => true],
            ['label' => 'ISO Standartları & Kurallar', 'sub' => 'Çoklu ISO kural motoru yönetimi', 'url' => route('admin.iso-standards.index'), 'icon' => 'award', 'perm' => 'menu.settings', 'admin_only' => true],
            ['label' => 'Onay Akışı Şablonları', 'sub' => 'Tek tıkla sıralı/paralel onay rotaları', 'url' => route('admin.approval-templates.index'), 'icon' => 'git-merge', 'perm' => 'menu.approval_templates'],
            ['label' => 'Sürüm Duyuruları (Neler Yeni?)', 'sub' => 'Kullanıcılara yenilik duyurusu yayınla ve yönet', 'url' => route('admin.release-notes.index'), 'icon' => 'sparkles', 'perm' => 'menu.settings', 'admin_only' => true],
            ['label' => 'Global Kanıt ve Log Merkezi', 'sub' => 'ISO 27001 değiştirilemez denetim izleri', 'url' => route('system.logs.index'), 'icon' => 'shield-alert', 'super_admin_only' => true],
            ['label' => 'Kullanıcı Yetki Röntgeni', 'sub' => 'Kullanıcı bazlı tam erişim analizi', 'url' => route('settings.permissions.explorer'), 'icon' => 'scan-line', 'super_admin_only' => true],
        ];

        $isAdmin = $user->hasAnyRole(['Super Admin', 'Admin']);
        $isSuperAdmin = $user->hasRole('Super Admin');

        $commands = [];
        foreach ($allCommands as $cmd) {
            if (!empty($cmd['super_admin_only']) && !$isSuperAdmin) {
                continue;
            }
            if (!empty($cmd['admin_only']) && !$isAdmin) {
                continue;
            }
            if (!empty($cmd['perm']) && !$user->can($cmd['perm'])) {
                continue;
            }

            if ($qLower === '' || str_contains(mb_strtolower($cmd['label'] . ' ' . $cmd['sub'], 'UTF-8'), $qLower)) {
                $commands[] = [
                    'label' => $cmd['label'],
                    'sub'   => $cmd['sub'],
                    'url'   => $cmd['url'],
                    'icon'  => $cmd['icon'],
                ];
            }
        }
        $commands = array_slice($commands, 0, $q === '' ? 8 : 5);

        // 2. Belgeler (Yetki kalkanıyla — Başlık, Kod ve OCR İçeriği + Google tarzı eşleşen özet)
        $documents = [];
        if ($user->can('menu.documents')) {
            $snippetSvc = $q !== '' ? app(\App\Services\SearchSnippetService::class) : null;

            $docQuery = Document::authorizedForUser($user)
                ->with(['folder:id,name', 'currentVersion:id,document_id,version_number', 'tags:id,name', 'documentType:id,name,custom_fields'])
                ->latest('updated_at');

            if ($q !== '') {
                $docQuery->advancedSearch($q);
            }

            $documents = $docQuery->limit($q === '' ? 5 : 8)
                ->get(['id', 'document_number', 'title', 'status', 'folder_id', 'document_type_id', 'ocr_text', 'metadata', 'validity_description'])
                ->map(function (Document $d) use ($snippetSvc, $q) {
                    $snip = $snippetSvc ? $snippetSvc->buildDocumentSnippet($d, $q) : null;
                    return [
                        'id'              => $d->id,
                        'document_number' => $d->document_number,
                        'title'           => $d->title,
                        'version'         => $d->currentVersion?->version_number ? 'v' . $d->currentVersion->version_number : '',
                        'folder'          => $d->folder?->name ?? 'Ana Dizin',
                        'status'          => $d->status,
                        'snippet_html'    => $snip ? $snip['html'] : null,
                        'snippet_source'  => $snip ? $snip['source_label'] : null,
                        'url'             => route('documents.show', $d->id),
                    ];
                })->values()->all();
        }

        // 3. Klasörler (FolderPolicy ile yetki kontrollü)
        $folders = [];
        if ($user->can('menu.folders') && $q !== '') {
            $candidates = Folder::where(function ($sub) use ($q) {
                $sub->where('name', 'like', "%{$q}%")
                    ->orWhere('prefix', 'like', "%{$q}%");
            })->orderBy('name')->limit(20)->get();

            foreach ($candidates as $f) {
                if ($user->can('view', $f)) {
                    $folders[] = [
                        'id'     => $f->id,
                        'name'   => $f->name,
                        'prefix' => $f->prefix,
                        'url'    => route('folders.show', $f->id),
                    ];
                    if (count($folders) >= 5) {
                        break;
                    }
                }
            }
        }

        return response()->json([
            'query'     => $q,
            'documents' => $documents,
            'folders'   => $folders,
            'commands'  => $commands,
        ]);
    }

    /**
     * Belge Listesi Sağ Yan Önizleme Çekmecesi (/documents/{document}/quick-preview)
     */
    public function quickPreview(Document $document): JsonResponse
    {
        Gate::authorize('view', $document);

        $document->load([
            'folder:id,name',
            'relatedDepartment:id,name',
            'documentType:id,name',
            'tags:id,name',
            'currentVersion.createdBy' => fn ($q) => $q->withTrashed()->select('id', 'name'),
        ]);

        $version = $document->currentVersion ?? $document->versions()->latest('id')->first();
        $origName = (string) ($version?->original_file_name ?? $version?->file_path ?? '');
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        $isImage = in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true);
        $isVideo = app(\App\Services\UploadFileSecurityService::class)->isVideoExtension($ext)
            || str_starts_with((string) ($version?->mime_type ?? ''), 'video/');
        $videoMime = $isVideo
            ? app(\App\Services\UploadFileSecurityService::class)->resolveCanonicalVideoMime($ext, (string) ($version?->mime_type ?: 'video/mp4'))
            : null;
        $isInlinePdf = in_array($ext, ['pdf', 'udf'], true);

        $statusMap = [
            'draft'            => ['label' => 'Taslak', 'color' => '#475569', 'bg' => '#f1f5f9'],
            'pending_approval' => ['label' => 'Onay Bekliyor', 'color' => '#b45309', 'bg' => '#fef3c7'],
            'pending'          => ['label' => 'Onay Bekliyor', 'color' => '#b45309', 'bg' => '#fef3c7'],
            'approved'         => ['label' => 'Onaylandı', 'color' => '#166534', 'bg' => '#dcfce7'],
            'published'        => ['label' => 'Yayında', 'color' => '#166534', 'bg' => '#dcfce7'],
            'rejected'         => ['label' => 'Reddedildi', 'color' => '#b91c1c', 'bg' => '#fee2e2'],
            'archived'         => ['label' => 'Arşivlendi', 'color' => '#64748b', 'bg' => '#e2e8f0'],
        ];
        $st = $statusMap[$document->status] ?? ['label' => ucfirst((string) $document->status), 'color' => '#334155', 'bg' => '#f1f5f9'];

        $privacyLevels = SystemSetting::getByKey('privacy_levels', [
            'public'                => 'Herkese Açık',
            'internal'              => 'Kurum İçi',
            'confidential'          => 'Departmana Özel',
            'strictly_confidential' => 'Çok Gizli',
        ]);

        $supportsControlledPdf = in_array($ext, ['pdf', 'docx', 'xlsx', 'xls', 'csv', 'txt', 'jpg', 'jpeg', 'png', 'webp', 'udf'], true);

        return response()->json([
            'id'                    => $document->id,
            'document_number'       => $document->document_number,
            'title'                 => $document->title,
            'status'                => $document->status,
            'status_label'          => $st['label'],
            'status_color'          => $st['color'],
            'status_bg'             => $st['bg'],
            'version_number'        => $version?->version_number ? 'v' . $version->version_number : '-',
            'extension'             => strtoupper($ext ?: '-'),
            'is_image'              => $isImage,
            'is_video'              => $isVideo,
            'video_mime'            => $videoMime,
            'is_inline_pdf'         => $isInlinePdf,
            'folder_name'           => $document->folder?->name ?? 'Ana Dizin',
            'department_name'       => $document->relatedDepartment?->name ?? '-',
            'document_type_name'    => $document->documentType?->name ?? '-',
            'privacy_label'         => $privacyLevels[$document->privacy_level] ?? $document->privacy_level,
            'created_by'            => $version?->createdBy?->name ?? 'Sistem',
            'updated_at'            => $document->updated_at?->format('d.m.Y H:i') ?? '-',
            'expire_at'             => $document->expire_at ? $document->expire_at->format('d.m.Y') : 'Süresiz',
            'review_at'             => $document->review_at ? $document->review_at->format('d.m.Y') : '-',
            'tags'                  => $document->tags->pluck('name')->values()->all(),
            'preview_url'           => $version ? route('documents.download', $document->id) : null,
            'download_url'          => $version ? route('documents.download', ['document' => $document->id, 'download' => 1]) : null,
            'controlled_pdf_url'    => ($version && $supportsControlledPdf)
                ? route('documents.download', ['document' => $document->id, 'format' => 'controlled_pdf', 'download' => 1])
                : null,
            'show_url'              => route('documents.show', $document->id),
            'edit_url'              => Gate::allows('update', $document) ? route('documents.edit', $document->id) : null,
        ]);
    }
}
