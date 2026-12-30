<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreDocumentRequest;
use App\Services\DocumentService;
use App\Services\FolderService;
use App\Services\DocumentApprovalService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;
use Exception;
use Illuminate\Support\Facades\Auth;
use App\Models\Document;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\Request;
use App\Services\DocumentSearchService;
use Illuminate\View\View;
use App\Models\Tag;
use App\Models\User;
use App\Models\SystemSetting;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use App\Models\DocumentReadLog;
use Illuminate\Http\JsonResponse;
use App\Models\AuditLog;
use App\Models\Department;
use App\Http\Requests\CheckinDocumentRequest;
use App\Models\DocumentType;
use App\Services\DocumentNumberService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use App\Services\DocumentStamperService;

class DocumentController extends Controller
{
    use AuthorizesRequests;
    /**
     * @var DocumentSearchService
     */
    protected DocumentSearchService $searchService;

    /**
     * @var DocumentService
     */
    protected DocumentService $documentService;

    /**
     * @var FolderService
     */
    protected FolderService $folderService;

    /**
     * @var DocumentApprovalService
     */
    protected DocumentApprovalService $approvalService;

    /**
     * @var DocumentNumberService
     */
    protected DocumentNumberService $numberService;

    /**
     * @var DocumentStamperService
     */
    protected DocumentStamperService $stamperService;


    /**
     * Dependency Injection (Bağımlılık Enjeksiyonu)
     * Tüm servislerimizi constructor üzerinden içeri alıyoruz.
     */
    public function __construct(
        DocumentService $documentService,
        DocumentSearchService $searchService,
        FolderService $folderService,
        DocumentApprovalService $approvalService,
        DocumentNumberService $numberService,
        DocumentStamperService $stamperService
    ) {
        $this->documentService = $documentService;
        $this->searchService = $searchService;
        $this->folderService = $folderService;
        $this->approvalService = $approvalService;
        $this->numberService = $numberService;
        $this->stamperService = $stamperService;
    }

    /**
     * Tüm belgeleri listeler, Full-Text Search araması yapar ve İstatistik Kartlarını döndürür.
     */
    public function index(Request $request)
    {
        $user = Auth::user();

        $keyword = $request->query('q');
        $status = $request->query('status');
        $privacy = $request->query('privacy');
        $departmentId = $request->query('department_id');
        $subjectUserId = $request->query('subject_user_id');
        $folderId = $request->query('folder_id');
        $includeSubfolders = !$request->has('include_subfolders') || $request->boolean('include_subfolders');
        $documentTypeId = $request->query('document_type_id');
        $tagId = $request->query('tag_id');
        $isLocked = $request->boolean('is_locked');
        $reviewDue = $request->boolean('review_due');
        $startDate = $request->query('start_date');
        $endDate = $request->query('end_date');
        $sort = (string) $request->query('sort', 'newest');

        // 1. İSTATİSTİKLER (N+1'siz, sadece count alır)
        $baseQuery = Document::authorizedForUser($user);

        $stats = (object) [
            'approved' => (clone $baseQuery)->whereIn('status', ['published', 'approved'])->count(),
            'rejected' => (clone $baseQuery)->where('status', 'rejected')->count(),
            'public'   => (clone $baseQuery)->where('privacy_level', 'public')->count(),
            'secret'   => (clone $baseQuery)->whereIn('privacy_level', ['confidential', 'strictly_confidential'])->count(),
        ];

        // 2. GELİŞMİŞ ARAMA, ALT KLASÖR FİLTRESİ, ÖZEL ALAN FİLTRESİ, SIRALAMA VE EAGER LOADING (N+1 Kalkanı)
        $filteredQuery = $this->buildFilteredDocumentsQuery($request, $user);
        $financialMetaService = app(\App\Services\FinancialMetadataService::class);
        $showFinancialSummary = ($documentTypeId || $folderId)
            && \App\Services\FinancialMetadataService::userCanViewFinancialSummary($user);
        $financialSummary = $showFinancialSummary
            ? $financialMetaService->computeFinancialSummary($filteredQuery)
            : null;

        $documents = $filteredQuery
            ->paginate(15)
            ->withQueryString(); // Sayfalamada mevcut filtreleri URL'de korur

        $privacyLevels = SystemSetting::getByKey('privacy_levels', [
            'public' => 'Herkese Açık',
            'confidential' => 'Departmana Özel',
            'strictly_confidential' => 'Çok Gizli'
        ]);

        if ($request->ajax() || $request->header('X-Requested-With') === 'XMLHttpRequest') {
            return view('documents.partials.list', compact('documents', 'keyword', 'financialSummary'))->render();
        }

        $departments = Department::orderBy('name')->get();
        $allEmployees = User::with('department:id,name')
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get(['id', 'name', 'registration_no', 'department_id', 'is_active']);
        $employeesForJs = $allEmployees->map(fn (User $u) => [
            'id' => $u->id,
            'name' => $u->name,
            'registration_no' => $u->registration_no,
            'department' => $u->department?->name,
            'is_active' => (bool) $u->is_active,
            'label' => $u->display_label . (!$u->is_active ? ' [Pasif]' : ''),
        ])->values()->all();
        $flatFolders = $this->folderService->getFlatFolderList();
        $documentTypes = DocumentType::where('is_active', true)->orderBy('name')->get();
        $docTypeFieldsMap = $documentTypes
            ->filter(fn($dt) => is_array($dt->custom_fields) && count($dt->custom_fields) > 0)
            ->mapWithKeys(fn($dt) => [(string) $dt->id => $dt->custom_fields])
            ->all();
        $tags = Tag::orderBy('name')->get();
        $savedFilters = \App\Models\SavedFilter::where('user_id', $user->id)
            ->where('module', 'documents')
            ->latest()
            ->get();

        return view('documents.index', compact(
            'documents',
            'keyword',
            'status',
            'privacy',
            'departmentId',
            'subjectUserId',
            'folderId',
            'includeSubfolders',
            'documentTypeId',
            'tagId',
            'isLocked',
            'reviewDue',
            'startDate',
            'endDate',
            'sort',
            'stats',
            'privacyLevels',
            'departments',
            'allEmployees',
            'employeesForJs',
            'flatFolders',
            'documentTypes',
            'docTypeFieldsMap',
            'financialSummary',
            'tags',
            'savedFilters'
        ));
    }

    /**
     * Aktif filtrelere uyan (ve kullanıcının yetkili olduğu) belgeleri Türkçe Excel uyumlu UTF-8 BOM CSV olarak dışa aktarır.
     */
    public function exportCsv(Request $request)
    {
        $user = Auth::user();
        $query = $this->buildFilteredDocumentsQuery($request, $user);
        $documentTypeId = $request->query('document_type_id') ? (int) $request->query('document_type_id') : null;
        $folderId = $request->query('folder_id') ? (int) $request->query('folder_id') : null;
        $financialMetaService = app(\App\Services\FinancialMetadataService::class);
        $metaColumns = $financialMetaService->collectExportMetadataColumns($query, $documentTypeId);
        $includeFinancialTotals = ($documentTypeId || $folderId)
            && \App\Services\FinancialMetadataService::userCanViewFinancialSummary($user);
        $financialSummary = $includeFinancialTotals
            ? $financialMetaService->computeFinancialSummary($query)
            : null;

        $statusLabels = [
            'draft'            => 'Taslak',
            'pending'          => 'Onay Bekliyor',
            'pending_approval' => 'Onay Bekliyor',
            'approved'         => 'Onaylandı',
            'published'        => 'Yayında',
            'rejected'         => 'Reddedildi',
            'archived'         => 'Arşivlendi',
        ];

        $privacyLabels = SystemSetting::getByKey('privacy_levels', [
            'public'                => 'Herkese Açık',
            'confidential'          => 'Departmana Özel',
            'strictly_confidential' => 'Çok Gizli',
        ]);

        $fileName = 'koksan_dms_belgeler_' . now()->format('Ymd_His') . '.csv';

        AuditLog::create([
            'user_id'        => $user->id,
            'event'          => 'documents_exported_csv',
            'auditable_type' => Document::class,
            'auditable_id'   => 0,
            'new_values'     => [
                'filters' => array_filter($request->only([
                    'q', 'status', 'privacy', 'department_id', 'subject_user_id', 'folder_id',
                    'include_subfolders', 'document_type_id', 'tag_id',
                    'is_locked', 'review_due', 'start_date', 'end_date', 'sort',
                    'meta', 'meta_min', 'meta_max',
                ]), static fn($v) => $v !== null && $v !== '' && $v !== []),
                'custom_columns_count' => count($metaColumns),
            ],
            'ip_address'     => $request->ip(),
            'user_agent'     => $request->userAgent(),
        ]);

        return response()->streamDownload(function () use ($query, $statusLabels, $privacyLabels, $metaColumns, $financialSummary) {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }

            // UTF-8 BOM: Excel'de Türkçe karakterlerin düzgün açılması için
            fwrite($out, "\xEF\xBB\xBF");

            $headers = [
                'Doküman Kodu',
                'Başlık',
                'Doküman Tipi',
                'Klasör',
                'İlgili Departman',
                'İlgili Personel (Özlük)',
                'Aktif Sürüm',
                'Statü',
                'Gizlilik',
                'Etiketler',
                'Yükleyen',
                'Oluşturma Tarihi',
                'Son Güncelleme',
                'Geçerlilik Bitiş',
                'Gözden Geçirme Tarihi',
                'Kilit Durumu',
            ];
            foreach ($metaColumns as $label) {
                $headers[] = $label;
            }
            fputcsv($out, $headers, ';');

            $metaKeys = array_keys($metaColumns);

            // 'user' tipindeki dinamik alanlar için tip haritası ve personel önbelleği
            $userFieldKeysByType = [];
            DocumentType::whereNotNull('custom_fields')->get(['id', 'custom_fields'])->each(function ($dt) use (&$userFieldKeysByType) {
                if (!is_array($dt->custom_fields)) {
                    return;
                }
                foreach ($dt->custom_fields as $f) {
                    if (strtolower((string) ($f['type'] ?? '')) === 'user' && !empty($f['name'])) {
                        $userFieldKeysByType[$dt->id][(string) $f['name']] = true;
                    }
                }
            });
            $userLabelCache = [];

            $query->chunk(300, function ($docs) use ($out, $statusLabels, $privacyLabels, $metaKeys, $userFieldKeysByType, &$userLabelCache) {
                // Chunk içindeki 'user' custom field ID'lerini tek sorguda çöz
                $missingUserIds = [];
                foreach ($docs as $doc) {
                    $uMap = $userFieldKeysByType[$doc->document_type_id] ?? [];
                    $docMeta = is_array($doc->metadata) ? $doc->metadata : [];
                    foreach ($uMap as $uKey => $_) {
                        $raw = $docMeta[$uKey] ?? null;
                        if (is_numeric($raw) && !isset($userLabelCache[(int) $raw])) {
                            $missingUserIds[] = (int) $raw;
                        }
                    }
                }
                if (!empty($missingUserIds)) {
                    User::withTrashed()->with('department:id,name')
                        ->whereIn('id', array_unique($missingUserIds))
                        ->get(['id', 'name', 'registration_no', 'department_id'])
                        ->each(function (User $u) use (&$userLabelCache) {
                            $userLabelCache[$u->id] = $u->display_label;
                        });
                }

                foreach ($docs as $doc) {
                    $statusText = $statusLabels[$doc->status] ?? strtoupper((string) $doc->status);
                    $privacyText = $privacyLabels[$doc->privacy_level] ?? strtoupper((string) $doc->privacy_level);
                    $tagNames = $doc->tags->pluck('name')->implode(', ');
                    $lockText = $doc->is_locked
                        ? ('Kilitli (' . ($doc->lockedBy?->name ?? 'Bilinmiyor') . ')')
                        : 'Açık';
                    $subjectLabel = $doc->subjectUser ? $doc->subjectUser->display_label : '-';

                    $row = [
                        $doc->document_number,
                        $doc->title,
                        $doc->documentType?->name ?? '-',
                        $doc->folder?->name ?? '-',
                        $doc->relatedDepartment?->name ?? '-',
                        $subjectLabel,
                        $doc->currentVersion ? ('v' . $doc->currentVersion->version_number) : '-',
                        $statusText,
                        $privacyText,
                        $tagNames !== '' ? $tagNames : '-',
                        $doc->currentVersion?->createdBy?->name ?? '-',
                        $doc->created_at?->format('d.m.Y H:i') ?? '-',
                        $doc->updated_at?->format('d.m.Y H:i') ?? '-',
                        $doc->expire_at ? \Carbon\Carbon::parse($doc->expire_at)->format('d.m.Y') : '-',
                        $doc->review_at ? \Carbon\Carbon::parse($doc->review_at)->format('d.m.Y') : '-',
                        $lockText,
                    ];

                    $docMeta = is_array($doc->metadata) ? $doc->metadata : [];
                    $uMap = $userFieldKeysByType[$doc->document_type_id] ?? [];
                    foreach ($metaKeys as $mKey) {
                        $mVal = $docMeta[$mKey] ?? null;
                        if (isset($uMap[$mKey]) && is_numeric($mVal)) {
                            $row[] = $userLabelCache[(int) $mVal] ?? ('Kullanıcı #' . $mVal);
                        } elseif (is_array($mVal)) {
                            $row[] = implode(', ', array_map('strval', $mVal));
                        } elseif ($mVal === null || $mVal === '') {
                            $row[] = '-';
                        } else {
                            $row[] = (string) $mVal;
                        }
                    }

                    fputcsv($out, $row, ';');
                }
            });

            // Finansal özet (döviz bazlı toplamlar) varsa Excel altına özet satırları ekle
            if (!empty($financialSummary['totals_by_currency'])) {
                fputcsv($out, [], ';');
                fputcsv($out, ['--- DÖVİZ BAZLI FİNANSAL ÖZET (' . ($financialSummary['amount_label'] ?? 'Toplam') . ') ---'], ';');
                fputcsv($out, ['Döviz Cinsi', 'Toplam Tutar', 'Belge Adedi'], ';');
                foreach ($financialSummary['totals_by_currency'] as $tot) {
                    fputcsv($out, [
                        $tot['currency'],
                        number_format((float) $tot['amount'], 2, ',', '.'),
                        (int) $tot['count'],
                    ], ';');
                }
            }

            fclose($out);
        }, $fileName, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * /documents ekranı ve CSV dışa aktarım için ortak yetkili sorgu oluşturucu.
     */
    private function buildFilteredDocumentsQuery(Request $request, $user)
    {
        $keyword = $request->query('q');
        $status = $request->query('status');
        $privacy = $request->query('privacy');
        $departmentId = $request->query('department_id');
        $subjectUserId = $request->query('subject_user_id');
        $folderId = $request->query('folder_id');
        $includeSubfolders = !$request->has('include_subfolders') || $request->boolean('include_subfolders');
        $documentTypeId = $request->query('document_type_id');
        $tagId = $request->query('tag_id');
        $isLocked = $request->boolean('is_locked');
        $reviewDue = $request->boolean('review_due');
        $startDate = $request->query('start_date');
        $endDate = $request->query('end_date');
        $sort = (string) $request->query('sort', 'newest');

        $query = Document::with([
            'folder.parent',
            'currentVersion.createdBy',
            'documentType',
            'relatedDepartment',
            'subjectUser.department',
            'tags',
            'lockedBy',
        ])
            ->authorizedForUser($user) // MUTLAK GÜVENLİK ZIRHI
            ->advancedSearch($keyword)
            ->when($status, function ($q) use ($status) {
                if (in_array($status, ['pending', 'pending_approval'], true)) {
                    $q->whereIn('status', ['pending', 'pending_approval']);
                } else {
                    $q->where('status', $status);
                }
            })
            ->when($privacy, function ($q) use ($privacy) {
                if ($privacy === 'secret') {
                    $q->whereIn('privacy_level', ['confidential', 'strictly_confidential']);
                } else {
                    $q->where('privacy_level', $privacy);
                }
            })
            ->when($departmentId, fn($q) => $q->where('related_department_id', (int) $departmentId))
            ->when($subjectUserId, fn($q) => $q->where('subject_user_id', (int) $subjectUserId))
            ->when($folderId, function ($q) use ($folderId, $includeSubfolders) {
                $targetFolderId = (int) $folderId;
                if ($includeSubfolders) {
                    $folderIds = $this->folderService->getDescendantFolderIds($targetFolderId);
                    $q->whereIn('folder_id', $folderIds);
                } else {
                    $q->where('folder_id', $targetFolderId);
                }
            })
            ->when($documentTypeId, fn($q) => $q->where('document_type_id', (int) $documentTypeId))
            ->when($tagId, fn($q) => $q->whereHas('tags', fn($tq) => $tq->where('tags.id', (int) $tagId)))
            ->when($isLocked, fn($q) => $q->where('is_locked', true))
            ->when($reviewDue, fn($q) => $q->whereNotNull('review_at')->whereDate('review_at', '<=', now()->addDays(30)->toDateString()))
            ->when($startDate, fn($q) => $q->whereDate('created_at', '>=', $startDate))
            ->when($endDate, fn($q) => $q->whereDate('created_at', '<=', $endDate));

        // Dinamik Özel Alan (custom_fields / metadata) Filtreleri
        app(\App\Services\FinancialMetadataService::class)->applyMetadataFilters($query, $request);

        return match ($sort) {
            'oldest'       => $query->orderBy('created_at', 'asc'),
            'updated_desc' => $query->orderBy('updated_at', 'desc'),
            'title_asc'    => $query->orderBy('title', 'asc'),
            'title_desc'   => $query->orderBy('title', 'desc'),
            'number_asc'   => $query->orderBy('document_number', 'asc'),
            'expire_asc'   => $query->orderByRaw('expire_at IS NULL ASC, expire_at ASC'),
            'review_asc'   => $query->orderByRaw('review_at IS NULL ASC, review_at ASC'),
            default        => $query->latest(),
        };
    }

    public function show(Document $document): View
    {
        // 1. Güvenlik Duvarı
        Gate::authorize('view', $document);

        // 2. N+1 Yıkıcı Eager Loading (Ana Veriler)
        $document->load([
            'folder',
            'currentVersion.createdBy',
            'versions.createdBy',
            'approvals.user',
            'tags',
            'documentType',
            'relatedDepartment',
            'subjectUser.department',
            'lockedBy',
            'outgoingRelations.targetDocument.currentVersion',
            'incomingRelations.sourceDocument.currentVersion',
            'externalShares.creator',
            'externalShares.revokedBy',
        ]);

        // --- FAZ 3: AKTİF SÜRÜM İZOLASYONU (Standart Okuyucu Daima is_current=true Görür) ---
        $activeVersion = $document->versions->where('is_current', true)->sortByDesc('id')->first()
            ?? $document->versions->sortByDesc('id')->first();
        $latestUploadedVersion = $document->versions->sortByDesc('id')->first();
        $pendingVersion = ($latestUploadedVersion && !$latestUploadedVersion->is_current)
            ? $latestUploadedVersion
            : null;

        /** @var User $user */
        $user = Auth::user();
        $canViewPendingVersion = $pendingVersion !== null && Gate::allows('viewPendingVersion', $document);
        $isPreviewingPending = $canViewPendingVersion && request()->boolean('preview_pending');

        $document->setRelation('currentVersion', $isPreviewingPending ? $pendingVersion : $activeVersion);

        // 3. Breadcrumb ve Kullanıcı Durumları
        $breadcrumb = $this->folderService->getFlatFolderList()[$document->folder_id] ?? ($document->folder->name ?? 'Ana Dizin');

        $isOwner = ($activeVersion && $activeVersion->created_by === $user->id)
            || ($latestUploadedVersion && $latestUploadedVersion->created_by === $user->id);

        // 4. Görüntüleme İzlenebilirliği (AuditLog: viewed)
        AuditLog::create([
            'user_id' => $user->id,
            'event' => 'viewed',
            'auditable_type' => Document::class,
            'auditable_id' => $document->id,
            'new_values' => ['version' => $document->currentVersion?->version_number ?? '1.0'],
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
        ]);

        // 5. İŞ MANTIĞINI SERVİSE DEVRET (Fat Controller'ı Engelleme ve IDE Uyarılarını Çözme)

        // A) Loglar
        $logs = $this->documentService->getDocumentLogsForUser($document, $user, $isOwner);
        $auditLogs = $logs['auditLogs'];
        $readLogs = $logs['readLogs'];

        // B) Sık Kullanılan E-Postalar (Suggestion)
        $frequentEmails = $this->documentService->getFrequentExternalEmails($user->id);

        // C) UYAP (.udf) Belge Özet Bilgisi (e-İmza & Mahkeme/Esas/Karar No)
        $udfInfo = null;
        $currentVerForUdf = $document->currentVersion;
        if ($currentVerForUdf) {
            $udfParser = app(\App\Services\UdfParserService::class);
            $secureStorage = app(\App\Services\SecureStorageService::class);
            if (
                $udfParser->isUdfFile($currentVerForUdf->file_path, $currentVerForUdf->original_file_name, $currentVerForUdf->mime_type)
                && $secureStorage->exists($currentVerForUdf->file_path)
            ) {
                $parsedUdf = $secureStorage->withDecryptedTempFile(
                    $currentVerForUdf->file_path,
                    fn (string $udfFullPath) => $udfParser->parse($udfFullPath),
                    'udf'
                );
                $udfInfo = [
                    'is_signed' => (bool) ($parsedUdf['is_signed'] ?? false),
                    'metadata' => (array) ($parsedUdf['metadata'] ?? []),
                ];
            }
        }

        $iso10013Compliance = app(\App\Services\Iso10013ComplianceService::class)->evaluateDocument($document, true);
        $headerMeta = $this->stamperService->getHeaderMetadata($document);
        $supportsControlledPdf = $document->currentVersion
            ? $this->stamperService->supportsControlledPdf(
                (string) ($document->currentVersion->mime_type ?? ''),
                (string) ($document->currentVersion->file_path ?? '')
            )
            : false;
        $ackSummary = app(\App\Services\DocumentAcknowledgmentService::class)->buildSummary($document, Auth::user());
        $canManageAck = $user->hasAnyRole(['Super Admin', 'Admin', 'Direktör', 'Müdür'])
            || $user->can('update', $document)
            || $isOwner;
        $ackDepartments = $canManageAck ? Department::orderBy('name')->get(['id', 'name']) : collect();
        $ackUserGroups = $canManageAck ? \App\Models\UserGroup::where('is_active', true)->withCount('members')->orderBy('name')->get(['id', 'name']) : collect();
        $ackEmployees = $canManageAck
            ? User::with('department:id,name')->where('is_active', true)->orderBy('name')->get(['id', 'name', 'registration_no', 'department_id'])
            : collect();
        $approvalTemplates = app(\App\Services\ApprovalWorkflowTemplateService::class)->getSelectableTemplates(
            Auth::user(),
            $document->related_department_id ? (int) $document->related_department_id : null,
            $document->document_type_id ? (int) $document->document_type_id : null
        );

        // Kişisel "Son Baktıklarım" geçmişine kaydet
        app(\App\Services\UserWorkspaceService::class)->recordVisit(Auth::user(), 'document', $document->id);

        return view('documents.show', compact(
            'document',
            'breadcrumb',
            'auditLogs',
            'readLogs',
            'isOwner',
            'frequentEmails',
            'activeVersion',
            'pendingVersion',
            'canViewPendingVersion',
            'isPreviewingPending',
            'udfInfo',
            'iso10013Compliance',
            'headerMeta',
            'supportsControlledPdf',
            'ackSummary',
            'canManageAck',
            'ackDepartments',
            'ackUserGroups',
            'ackEmployees',
            'approvalTemplates'
        ));
    }

    /**
     * Dinamik belge yükleme formunu gösterir.
     */
    public function create(): View
    {
        $flatFolders = $this->folderService->getFlatFolderList();

        $privacyLevels = SystemSetting::getByKey('privacy_levels', [
            'public' => 'Herkese Açık',
            'confidential' => 'Departmana Özel',
            'strictly_confidential' => 'Gizli'
        ]);

        $tags = Tag::orderBy('name')->get();

        $users = User::where('is_active', true)
            ->where('id', '!=', Auth::id())
            ->orderBy('name')
            ->get();

        $allEmployees = User::with('department:id,name')
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'registration_no', 'department_id']);

        /** @var User $user */
        $user = Auth::user();
        $deptResolver = app(\App\Services\DocumentDepartmentResolver::class);
        $canSelectAnyDepartment = $deptResolver->isDepartmentAdmin($user);
        if ($canSelectAnyDepartment) {
            $departments = Department::orderBy('name')->get();
        } else {
            $allowedDeptIds = $deptResolver->getAllowedDepartmentIdsForUser($user);
            $departments = !empty($allowedDeptIds)
                ? Department::whereIn('id', $allowedDeptIds)->orderBy('name')->get()
                : collect();
        }

        $documentTypes = DocumentType::where('is_active', true)
            ->visibleToUser($user)
            ->orderBy('name')
            ->get();
        $notifiableSuperiors = $this->documentService->getNotifiableSuperiors($user);
        $isoStandards = array_values(array_filter(
            app(\App\Services\IsoStandardCatalogService::class)->active(),
            static fn (array $s) => empty($s['is_core'])
        ));
        $approvalTemplates = app(\App\Services\ApprovalWorkflowTemplateService::class)->getSelectableTemplates(
            $user,
            $user->department_id ? (int) $user->department_id : null
        );

        return view('documents.create', compact('flatFolders', 'privacyLevels', 'tags', 'users', 'allEmployees', 'departments', 'canSelectAnyDepartment', 'documentTypes', 'notifiableSuperiors', 'isoStandards', 'approvalTemplates'));
    }

    /**
     * AJAX Personel Arama API'si (İlgili Personel & Dinamik 'user' Form Alanları İçin)
     */
    public function searchEmployees(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('q', ''));
        $includePassive = $request->boolean('include_passive');
        /** @var User $actor */
        $actor = Auth::user();
        $canSearchByTc = $actor && ($actor->hasAnyRole(['Super Admin', 'Admin']) || $actor->can('user.manage'));

        $users = User::with('department:id,name')
            ->when(!$includePassive, fn ($q) => $q->where('is_active', true))
            ->when($search !== '', function ($q) use ($search, $canSearchByTc) {
                $like = '%' . $search . '%';
                $q->where(function ($sq) use ($like, $canSearchByTc) {
                    $sq->where('name', 'like', $like)
                        ->orWhere('registration_no', 'like', $like)
                        ->orWhere('email', 'like', $like)
                        ->orWhereHas('department', fn ($dq) => $dq->where('name', 'like', $like));
                    if ($canSearchByTc) {
                        $sq->orWhere('tc_no', 'like', $like);
                    }
                });
            })
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->limit(25)
            ->get(['id', 'name', 'registration_no', 'department_id', 'is_active']);

        return response()->json([
            'items' => $users->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'registration_no' => $u->registration_no,
                'department' => $u->department?->name,
                'is_active' => (bool) $u->is_active,
                'label' => $u->display_label . (!$u->is_active ? ' [Pasif]' : ''),
            ])->values(),
        ]);
    }

    /**
     * AJAX İsteği: Seçilen Doküman Tipinin Dinamik Form Alanlarını (JSON) döner
     */
    public function getCustomFields(int|string $id): JsonResponse
    {
        $documentType = DocumentType::findOrFail($id);
        return response()->json($documentType->custom_fields ?? []);
    }

    /**
     * Formdan gelen devasa veriyi işler, belgeleri topluca kaydeder ve akışları başlatır.
     */
    public function store(StoreDocumentRequest $request): RedirectResponse
    {
        try {
            $data = $request->validated();

            $approvers = $request->input('approvers', []);
            $notifiedUsers = $request->input('notified_user_ids', []);
            $files = $request->file('files'); // Artık tek bir 'file' değil, array
            $documentsMeta = $request->input('documents'); // Dinamik kartlardan gelenler

            if (isset($data['tags']) && is_array($data['tags'])) {
                $tagIds = [];
                foreach ($data['tags'] as $tag) {
                    if (is_numeric($tag)) {
                        $tagIds[] = (int) $tag;
                    } else {
                        $newTag = Tag::firstOrCreate(['name' => $tag]);
                        $tagIds[] = $newTag->id;
                    }
                }
                $data['tags'] = $tagIds;
            }

            /** @var User $user */
            $user = Auth::user();

            // Tüm işlemi güvenle Service'e devret
            $createdDocs = $this->documentService->batchStore(
                $data,
                $files,
                $documentsMeta,
                $approvers,
                $notifiedUsers,
                $user,
                $request->ip() ?? '0.0.0.0',
                $request->userAgent() ?? 'Unknown'
            );

            $count = count($createdDocs);
            return redirect()->route('documents.index')
                ->with('success', "İşlem Başarılı! <strong>{$count} adet</strong> belge sisteme yüklendi ve otomatik numaralandırıldı.");
        } catch (Exception $e) {
            Log::error('DMS Genel Upload Hatası: ' . $e->getMessage(), [
                'user_id' => Auth::id()
            ]);

            return back()->withInput()->with('error', 'İşlem sırasında kritik bir hata oluştu: ' . $e->getMessage());
        }
    }

    /**
     * Belgeyi tarayıcıda önizletir (Inline) veya indirir.
     * Güvenlik: "Çok Gizli" belgelerde Dinamik Filigran uygulanır.
     */
    public function download(Request $request, Document $document, \App\Services\SecurityWatermarkService $watermarkService)
    {
        Gate::authorize('view', $document);

        // 1. ZEKİ VERSİYON SEÇİCİ VE AKTİF SÜRÜM İZOLASYONU
        $requestedVersionId = $request->query('v');
        $version = $requestedVersionId ? $document->versions()->find($requestedVersionId) : $document->currentVersion;

        // Eğer henüz hiçbir versiyon is_current=true değilse (yeni oluşturulmuş ve ilk onayını bekleyen belge)
        // yetkili kişinin (sahip/onaycı/admin) önizleme ve indirme yapabilmesi için son versiyona düş
        if (!$version && Gate::allows('viewPendingVersion', $document)) {
            $version = $document->versions()->latest('id')->first();
        }

        // Onay bekleyen (is_current = false ve en son yüklenen) taslak bir sürüm isteniyorsa,
        // standart okuyucuların (viewPendingVersion yetkisi olmayanların) erişimini engelle ve aktif sürümü göster
        if ($version && !$version->is_current) {
            $latestVersionId = $document->versions()->max('id');
            if ((int) $version->id === (int) $latestVersionId && !Gate::allows('viewPendingVersion', $document)) {
                $version = $document->currentVersion;
            }
        }

        $secureStorage = app(\App\Services\SecureStorageService::class);
        if (!$version || !$secureStorage->exists($version->file_path)) {
            abort(404, 'Dosya sistemde bulunamadı. Veritabanı ve klasör uyuşmuyor.');
        }

        $relativePath = (string) $version->file_path;
        $extension = pathinfo($relativePath, PATHINFO_EXTENSION);
        $cleanFilename = $document->document_number . '_v' . $version->version_number . '_' . Str::slug($document->title) . '.' . $extension;
        $mimeType = $secureStorage->resolveMimeType($relativePath, $version->mime_type, $version->original_file_name);

        $isHtmlFile = $mimeType === 'text/html' || in_array(strtolower($extension), ['html', 'htm']);
        $isForceDownloadFormat = $isHtmlFile || in_array(strtolower($extension), ['xml', 'eml', 'msg'], true);
        $udfParser = app(\App\Services\UdfParserService::class);
        $isUdfFile = $udfParser->isUdfFile($version->file_path, $version->original_file_name, $version->mime_type);
        $requestedFormat = strtolower((string) $request->query('format', ''));

        // XSS Koruması: HTML, XML ve e-posta (EML/MSG) dosyaları için tarayıcı içi önizlemeyi kapat, indirmeye zorla.
        $isDownload = $request->has('download') || $isForceDownloadFormat;
        $disposition = $isDownload ? 'attachment' : 'inline';

        // İndirme işlemi ise AuditLog'a 'downloaded' olarak kaydet (Önizleme iframe'i show metodunda 'viewed' olarak loglanır)
        if ($isDownload) {
            AuditLog::create([
                'user_id' => Auth::id(),
                'event' => 'downloaded',
                'auditable_type' => Document::class,
                'auditable_id' => $document->id,
                'new_values' => ['version' => $version->version_number],
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);
        }

        // =========================================================================
        // 0. UYAP (.UDF) DÖNÜŞTÜRME VE İNDİRME AKIŞI
        // =========================================================================
        if ($isUdfFile) {
            // Orijinal .udf (e-imzası bozulmamış) indirme istendiyse
            if ($isDownload && $requestedFormat !== 'pdf') {
                $udfFilename = preg_replace('/\.[^.]+$/', '', $cleanFilename) . '.udf';
                return $secureStorage->downloadResponse($relativePath, $udfFilename, [
                    'X-Content-Type-Options' => 'nosniff',
                    'Content-Type' => \App\Services\UdfParserService::MIME_TYPE,
                ], $request);
            }

            // Tarayıcı içi önizleme (inline) veya ?format=pdf indirmesi: .udf -> temiz A4 PDF
            try {
                $udfPdfBinary = $secureStorage->withDecryptedTempFile(
                    $relativePath,
                    fn (string $decryptedUdfPath) => $udfParser->renderAsPdf($decryptedUdfPath, $document),
                    'udf'
                );
                $pdfFilename = preg_replace('/\.[^.]+$/', '', $cleanFilename) . '.pdf';

                if ($document->privacy_level === 'strictly_confidential') {
                    $tmpUdfPdf = tempnam(sys_get_temp_dir(), 'dms_udf_');
                    try {
                        file_put_contents($tmpUdfPdf, $udfPdfBinary);
                        $watermarkText = sprintf("Erişim: %s - IP: %s - Tarih: %s", Auth::user()->name, $request->ip(), now()->format('d.m.Y H:i'));
                        $udfPdfBinary = $watermarkService->applyWatermark($tmpUdfPdf, 'application/pdf', $watermarkText);
                    } finally {
                        if ($tmpUdfPdf && file_exists($tmpUdfPdf)) {
                            @unlink($tmpUdfPdf);
                        }
                    }
                }

                return response($udfPdfBinary)
                    ->header('Content-Type', 'application/pdf')
                    ->header('X-Content-Type-Options', 'nosniff')
                    ->header('Content-Disposition', $disposition . '; filename="' . $pdfFilename . '"');
            } catch (Exception $e) {
                Log::error('UYAP UDF Önizleme Hatası: ' . $e->getMessage(), ['document_id' => $document->id]);
                return $secureStorage->downloadResponse($relativePath, preg_replace('/\.[^.]+$/', '', $cleanFilename) . '.udf', [
                    'X-Content-Type-Options' => 'nosniff',
                    'Content-Type' => \App\Services\UdfParserService::MIME_TYPE,
                ], $request);
            }
        }

        // =========================================================================
        // 1. ON-THE-FLY ISO ANTET BASIMI (PDF + İstenirse DOCX/XLSX/Görsel -> Antetli Kontrollü PDF)
        // =========================================================================
        $stampedPdfBinary = null;
        $effectiveMimeType = $mimeType;
        $effectiveFilename = $cleanFilename;

        if ($requestedFormat === 'controlled_pdf' && $this->stamperService->supportsControlledPdf($mimeType, $relativePath)) {
            try {
                $document->setRelation('currentVersion', $version);
                $stampedPdfBinary = $this->stamperService->renderControlledPdf($document);
                $effectiveMimeType = 'application/pdf';
                $effectiveFilename = preg_replace('/\.[^.]+$/', '', $cleanFilename) . '_antetli.pdf';
            } catch (Exception $e) {
                Log::error('Antetli Kontrollü PDF Üretim Hatası: ' . $e->getMessage(), ['document_id' => $document->id]);
            }
        } elseif ($mimeType === 'application/pdf' && !$document->shouldSkipIsoStamp()) {
            try {
                $document->setRelation('currentVersion', $version);
                $stampedPdfBinary = $this->stamperService->stampPdf($document);
            } catch (Exception $e) {
                Log::error('PDF Damgalama Hatası (On-the-fly): ' . $e->getMessage(), ['document_id' => $document->id]);
            }
        }

        // =========================================================================
        // 2. GÜVENLİK DUVARI: DATA LEAKAGE PREVENTION (DLP) - DİNAMİK FİLİGRAN
        // =========================================================================
        if ($document->privacy_level === 'strictly_confidential') {
            $supportedWatermarkMimes = ['application/pdf', 'image/jpeg', 'image/png', 'text/html'];

            if (in_array($effectiveMimeType, $supportedWatermarkMimes)) {
                $tmpStampedPath = null;
                try {
                    $watermarkText = sprintf("Erişim: %s - IP: %s - Tarih: %s", Auth::user()->name, $request->ip(), now()->format('d.m.Y H:i'));

                    if ($stampedPdfBinary !== null) {
                        $tmpStampedPath = tempnam(sys_get_temp_dir(), 'dms_stamp_');
                        file_put_contents($tmpStampedPath, $stampedPdfBinary);
                        $watermarkedContent = $watermarkService->applyWatermark($tmpStampedPath, $effectiveMimeType, $watermarkText);
                    } else {
                        $watermarkedContent = $secureStorage->withDecryptedTempFile(
                            $relativePath,
                            fn (string $decryptedPath) => $watermarkService->applyWatermark($decryptedPath, $effectiveMimeType, $watermarkText),
                            $extension
                        );
                    }

                    return response($watermarkedContent)
                        ->header('Content-Type', $isHtmlFile && $stampedPdfBinary === null ? 'application/octet-stream' : $effectiveMimeType)
                        ->header('X-Content-Type-Options', 'nosniff')
                        ->header('Content-Disposition', $disposition . '; filename="' . $effectiveFilename . '"');
                } catch (Exception $e) {
                    Log::error('DLP Güvenlik Filigranı Basım Hatası: ' . $e->getMessage());
                    abort(500, 'Güvenlik protokolü (Filigranlama) başarısız oldu. Veri sızıntısını önlemek amacıyla indirme işlemi durduruldu.');
                } finally {
                    if ($tmpStampedPath && file_exists($tmpStampedPath)) {
                        @unlink($tmpStampedPath);
                    }
                }
            }
        }

        // =========================================================================
        // 3. STANDART AKIŞ (On-the-fly Antetli PDF veya Diğer Dosyalar)
        // =========================================================================
        if ($stampedPdfBinary !== null) {
            return response($stampedPdfBinary)
                ->header('Content-Type', 'application/pdf')
                ->header('X-Content-Type-Options', 'nosniff')
                ->header('Content-Disposition', $disposition . '; filename="' . $effectiveFilename . '"');
        }

        // Antet basılamayan PDF veya PDF Dışı Dosyalar
        $uploadSecurity = app(\App\Services\UploadFileSecurityService::class);
        $isVideoStream = $uploadSecurity->isVideoExtension((string) $extension) || str_starts_with((string) $mimeType, 'video/');
        $streamMime = $isVideoStream
            ? $uploadSecurity->resolveCanonicalVideoMime((string) $extension, (string) $mimeType)
            : (string) $mimeType;

        if ($isDownload) {
            return $secureStorage->downloadResponse($relativePath, $cleanFilename, [
                'X-Content-Type-Options' => 'nosniff',
                'Content-Type' => $isHtmlFile ? 'application/octet-stream' : $streamMime,
            ], $request);
        }

        $inlineHeaders = [
            'Content-Type' => $streamMime,
            'Accept-Ranges' => 'bytes',
            'X-Content-Type-Options' => 'nosniff',
        ];
        if ($isVideoStream) {
            // Video URL'si doğrudan yeni sekmede açılsa bile tarayıcıda herhangi bir betik/HTML çalışmasını kesin engelle
            $inlineHeaders['Content-Security-Policy'] = "default-src 'none'; media-src 'self'; style-src 'unsafe-inline'; script-src 'none'; object-src 'none'";
            $inlineHeaders['Cross-Origin-Resource-Policy'] = 'same-origin';
        }

        return $secureStorage->streamResponse($relativePath, $request, $inlineHeaders, false, $cleanFilename);
    }

    /**
     * Belge üst verilerini (Metadata) düzenleme formunu gösterir.
     */
    public function edit(Document $document): View
    {
        // 1. ZIRH: Bu kullanıcının bu belgeyi güncelleme yetkisi var mı?
        Gate::authorize('update', $document);

        // 2. Form için gerekli tüm listeleri (Create metodundaki gibi) çekiyoruz
        $flatFolders = $this->folderService->getFlatFolderList();
        $privacyLevels = SystemSetting::getByKey('privacy_levels', [
            'public' => 'Herkese Açık',
            'confidential' => 'Departmana Özel',
            'strictly_confidential' => 'Çok Gizli'
        ]);
        $tags = Tag::orderBy('name')->get();
        /** @var User $user */
        $user = Auth::user();
        $canSelectAnyDepartment = app(\App\Services\DocumentDepartmentResolver::class)->isDepartmentAdmin($user);
        $departments = $canSelectAnyDepartment
            ? Department::orderBy('name')->get()
            : collect();
        $documentTypes = DocumentType::where('is_active', true)
            ->orderBy('name')->get();
        $allEmployees = User::with('department:id,name')
            ->where(function ($q) use ($document) {
                $q->where('is_active', true);
                if ($document->subject_user_id) {
                    $q->orWhere('id', $document->subject_user_id);
                }
            })
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get(['id', 'name', 'registration_no', 'department_id', 'is_active']);
        $employeesForJs = $allEmployees->map(fn (User $u) => [
            'id' => $u->id,
            'name' => $u->name,
            'registration_no' => $u->registration_no,
            'department' => $u->department?->name,
            'is_active' => (bool) $u->is_active,
            'label' => $u->display_label . (!$u->is_active ? ' [Pasif]' : ''),
        ])->values()->all();

        $isoCatalog = app(\App\Services\IsoStandardCatalogService::class);
        $isoStandards = array_values(array_filter(
            $isoCatalog->active(),
            static fn (array $s) => empty($s['is_core'])
        ));
        $autoMatchedIsoIds = array_values(array_map(
            static fn (array $s) => (string) $s['id'],
            $isoCatalog->resolveApplicableStandards($document)
        ));

        return view('documents.edit', compact(
            'document',
            'flatFolders',
            'privacyLevels',
            'tags',
            'departments',
            'canSelectAnyDepartment',
            'documentTypes',
            'allEmployees',
            'employeesForJs',
            'isoStandards',
            'autoMatchedIsoIds'
        ));
    }

    /**
     * Belge üst verilerini (Metadata) günceller ve klasör değiştiyse numarasını yeniden üretir.
     */
    public function update(Request $request, Document $document): RedirectResponse
    {
        // 1. ZIRH: İşlemi yapmadan önce yetkiyi tekrar doğrula
        Gate::authorize('update', $document);

        // 2. Gelen verileri doğrula (Validation)
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'folder_id' => 'required|exists:folders,id',
            'document_type_id' => 'required|exists:document_types,id',
            'related_department_id' => 'nullable|integer|exists:departments,id',
            'subject_user_id' => 'nullable|integer|exists:users,id',
            'privacy_level' => 'required|string',
            'department_retention_years' => 'nullable|integer|min:0',
            'archive_retention_years' => 'nullable|integer|min:0',
            'expire_at' => 'nullable|date',
            'review_at' => 'nullable|date',
            'tags' => 'nullable|array',
            'validity_description' => 'nullable|string|max:1000',
            'metadata' => 'nullable|array',
        ]);

        /** @var User $actor */
        $actor = Auth::user();
        $deptResolver = app(\App\Services\DocumentDepartmentResolver::class);
        $isDeptAdmin = $deptResolver->isDepartmentAdmin($actor);

        // GÜVENLİK ZIRHI: Klasör değiştiriliyorsa, kullanıcının hedef klasöre yükleme/yönetim yetkisi olmalı
        if ((int) $document->folder_id !== (int) $validated['folder_id'] && !$isDeptAdmin) {
            $targetFolder = \App\Models\Folder::findOrFail($validated['folder_id']);
            if (!$actor->can('uploadDocument', $targetFolder) && !$actor->can('update', $targetFolder)) {
                return back()->withInput()->with('error', 'Belgeyi seçilen hedef klasöre taşıma yetkiniz bulunmamaktadır.');
            }
        }

        try {
            DB::transaction(function () use ($validated, $document, $request) {
                // Eski durumları loglamak için saklayalım
                $oldFolderId = $document->folder_id;
                $oldDocumentNumber = $document->document_number;

                // Varsayılan olarak numara aynı kalır
                $newDocumentNumber = $oldDocumentNumber;

                // 4. ZEKİ NUMARA MOTORU: KLASÖR DEĞİŞTİ Mİ?
                if ($oldFolderId != $validated['folder_id']) {
                    // Evet! O zaman yeni klasörün sıradaki numarasını üret (Örn: IK-005 -> HUKUK-012)
                    $newDocumentNumber = app(DocumentNumberService::class)->generateNextNumber($validated['folder_id']);
                }

                $tagIds = [];
                if (isset($validated['tags']) && is_array($validated['tags'])) {
                    foreach ($validated['tags'] as $tag) {
                        if (is_numeric($tag)) {
                            // Eğer sayıysa, mevcut etikettir
                            $tagIds[] = (int) $tag;
                        } else {
                            // Eğer metinse, yeni bir etikettir. Yarat ve ID'sini al.
                            $newTag = Tag::firstOrCreate(['name' => $tag]);
                            $tagIds[] = $newTag->id;
                        }
                    }
                }

                $mergedMetadata = array_key_exists('metadata', $validated) ? $validated['metadata'] : $document->metadata;
                if (is_array($mergedMetadata)) {
                    if (($mergedMetadata['iso_origin'] ?? 'internal') !== 'external') {
                        $mergedMetadata['iso_origin'] = 'internal';
                        unset($mergedMetadata['iso_external_source']);
                    }
                    if (isset($mergedMetadata['iso_standards']) && is_array($mergedMetadata['iso_standards'])) {
                        $mergedMetadata['iso_standards'] = array_values(array_unique(array_filter(array_map('strval', $mergedMetadata['iso_standards']))));
                    } else {
                        unset($mergedMetadata['iso_standards']);
                    }
                }

                // 5. Belgeyi Güncelle (related_department_id DocumentDepartmentResolver ile güvenli biçimde çözümlenir)
                $updatePayload = [
                    'title' => $validated['title'],
                    'folder_id' => $validated['folder_id'],
                    'document_number' => $newDocumentNumber,
                    'document_type_id' => $validated['document_type_id'],
                    'subject_user_id' => !empty($validated['subject_user_id']) ? (int) $validated['subject_user_id'] : null,
                    'privacy_level' => $validated['privacy_level'],
                    'department_retention_years' => isset($validated['department_retention_years']) && $validated['department_retention_years'] !== '' ? (int) $validated['department_retention_years'] : 0,
                    'archive_retention_years' => isset($validated['archive_retention_years']) && $validated['archive_retention_years'] !== '' ? (int) $validated['archive_retention_years'] : 0,
                    'expire_at' => $validated['expire_at'] ?? null,
                    'review_at' => $validated['review_at'] ?? null,
                    'validity_description' => $validated['validity_description'] ?? null,
                    'metadata' => $mergedMetadata,
                ];

                if ($isDeptAdmin && $request->has('related_department_id')) {
                    $updatePayload['related_department_id'] = !empty($validated['related_department_id'])
                        ? (int) $validated['related_department_id']
                        : null;
                }

                $document->update($updatePayload);

                // 6. Etiketleri Güncelle (Sync: Eskileri siler, yenileri ekler)
                // Not: Değişen tüm alanlar (klasör ve doküman numarası dahil) Auditable trait tarafından tek kayıt olarak loglanır.
                $document->tags()->sync($tagIds);
            });

            return redirect()->route('documents.show', $document->id)
                ->with('success', 'Belge bilgileri başarıyla güncellendi.');
        } catch (Exception $e) {
            Log::error('Belge Güncelleme Hatası: ' . $e->getMessage());
            return back()->withInput()->with('error', 'Güncelleme sırasında bir hata oluştu: ' . $e->getMessage());
        }
    }

    /**
     * Belgeyi revizyon için kilitler (Check-out)
     */
    public function checkout(Request $request, Document $document): RedirectResponse
    {
        // YENİ YETKİ KONTROLÜ: Artık 'update' (Sadece admin/sahip) değil, 
        // 'checkout' (Matristeki can_edit yetkisi olanları da kapsayan) kuralı çalışacak.
        Gate::authorize('checkout', $document);

        try {
            $this->documentService->checkoutDocument(
                $document,
                Auth::id(),
                $request->ip() ?? '0.0.0.0',
                $request->userAgent() ?? 'Unknown'
            );

            return back()->with('success', 'Belge sizin adınıza kilitlendi. Artık yeni versiyon yükleyebilirsiniz.');
        } catch (Exception $e) {
            Log::error('DMS Checkout Hatası: ' . $e->getMessage(), ['doc_id' => $document->id]);
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * Yeni versiyonu (tekli veya çoklu geçmiş revizyonlar halinde) AJAX ile yükler ve kilidi açar (Check-in)
     */
    public function checkin(CheckinDocumentRequest $request, Document $document): JsonResponse
    {
        // 1. Güvenlik (Sadece kilitleyen veya Super Admin değiştirebilir)
        if ($document->locked_by !== Auth::id() && !Auth::user()->hasRole('Super Admin')) {
            return response()->json(['message' => 'Sadece belgeyi kilitleyen kişi yeni versiyon yükleyebilir.'], 403);
        }

        try {
            if ($request->hasFile('files')) {
                $files = $request->file('files');
                $versionNumbers = (array) $request->input('version_numbers', []);
                $revisionReasons = (array) $request->input('revision_reasons', []);
                $fallbackReason = $request->input('revision_reason');

                $entries = [];
                foreach ($files as $idx => $uploadedFile) {
                    $entries[] = [
                        'file' => $uploadedFile,
                        'version_number' => $versionNumbers[$idx] ?? null,
                        'revision_reason' => ($revisionReasons[$idx] ?? null) !== null && trim((string) $revisionReasons[$idx]) !== ''
                            ? trim((string) $revisionReasons[$idx])
                            : $fallbackReason,
                    ];
                }

                $createdVersions = $this->documentService->checkinMultipleVersions(
                    $document,
                    $entries,
                    Auth::id()
                );

                $count = count($createdVersions);
                return response()->json([
                    'success' => true,
                    'count' => $count,
                    'message' => $count > 1
                        ? "{$count} adet revizyon başarıyla yüklendi ve kilit kaldırıldı."
                        : 'Yeni versiyon başarıyla yüklendi ve kilit kaldırıldı.',
                ]);
            }

            // Tekil dosya geriye dönük uyumlu akış
            $this->documentService->checkinMultipleVersions(
                $document,
                [[
                    'file' => $request->file('file'),
                    'version_number' => $request->input('version_number'),
                    'revision_reason' => $request->input('revision_reason'),
                ]],
                Auth::id()
            );

            return response()->json([
                'success' => true,
                'count' => 1,
                'message' => 'Yeni versiyon başarıyla yüklendi ve kilit kaldırıldı.'
            ]);
        } catch (Exception $e) {
            Log::error('DMS Check-in Hatası: ' . $e->getMessage());
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    /**
     * Yönetici müdahalesi (Force Unlock - Zorunlu Gerekçeli ve Bildirimli)
     */
    public function forceUnlock(Request $request, Document $document): RedirectResponse
    {
        Gate::authorize('forceUnlock', $document);

        $validated = $request->validate([
            'force_unlock_reason' => ['required', 'string', 'min:5', 'max:1000'],
        ], [
            'force_unlock_reason.required' => 'Kilidi zorla açmak için en az 5 karakterlik gerekçe girmelisiniz.',
            'force_unlock_reason.min' => 'Kilit açma gerekçesi en az 5 karakter olmalıdır.',
        ]);

        try {
            $this->documentService->forceUnlock(
                $document,
                Auth::id(),
                $request->ip() ?? '0.0.0.0',
                $request->userAgent() ?? 'Unknown',
                $validated['force_unlock_reason']
            );

            return back()->with('success', 'Yönetici yetkisiyle belge kilidi zorla açıldı ve ilgili kullanıcıya bildirim gönderildi.');
        } catch (Exception $e) {
            Log::error('DMS Force Unlock Hatası: ' . $e->getMessage(), ['doc_id' => $document->id]);
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * ISO 9001 Uyumlu Önceki Sürüme Geri Dönme (Rollback / Promote-as-New-Version)
     */
    public function rollbackVersion(Request $request, Document $document, \App\Models\DocumentVersion $version): RedirectResponse
    {
        Gate::authorize('rollbackVersion', [$document, $version]);

        $validated = $request->validate([
            'rollback_reason' => ['required', 'string', 'min:5', 'max:1000'],
            'revision_type' => ['nullable', 'string', 'in:minor,major'],
        ], [
            'rollback_reason.required' => 'Önceki sürüme geri dönmek için en az 5 karakterlik gerekçe girilmesi zorunludur.',
            'rollback_reason.min' => 'Geri dönüş gerekçesi en az 5 karakter olmalıdır.',
        ]);

        try {
            $promoted = $this->documentService->rollbackToVersion(
                $document,
                $version,
                $validated['rollback_reason'],
                $validated['revision_type'] ?? 'minor',
                Auth::id(),
                $request->ip() ?? '0.0.0.0',
                $request->userAgent() ?? 'Unknown'
            );

            return back()->with(
                'success',
                "🔄 v{$version->version_number} sürümü ISO 9001 standartlarına uygun olarak yeni aktif sürüm (v{$promoted->version_number}) şeklinde geri yüklendi."
            );
        } catch (Exception $e) {
            Log::error('DMS Rollback Hatası: ' . $e->getMessage(), ['doc_id' => $document->id]);
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * JS Beacon tarafından tetiklenen okuma süresi loglayıcısı.
     */
    public function logTime(Request $request, Document $document): JsonResponse
    {
        Gate::authorize('view', $document);

        $duration = (int) $request->input('duration', 0);

        if ($duration > 0) {
            $duration = min($duration, 86400);
            DocumentReadLog::create([
                'document_id' => $document->id,
                'user_id' => Auth::id(),
                'duration_seconds' => $duration,
                'ip_address' => $request->ip()
            ]);
        }

        return response()->json(['status' => 'logged']);
    }

    /**
     * Hukuk Yöneticisi: Fiziksel belgeyi bir personele zimmetler (Teslim sürecini başlatır)
     */
    public function assignPhysicalCopy(Request $request, Document $document): RedirectResponse
    {
        // Yetki Kontrolü: Belge sahibi veya tam yetkili yöneticiler yapabilir
        if (!Auth::user()->hasRole('Super Admin') && !Auth::user()->hasPermissionTo('document.manage_all') && ($document->currentVersion && $document->currentVersion->created_by !== Auth::id())) {
            abort(403, 'Fiziksel zimmet işlemi için yetkiniz yok.');
        }

        $request->validate([
            'delivered_to_user_id' => 'required|exists:users,id'
        ]);

        $document->updateQuietly([
            'delivered_to_user_id' => $request->delivered_to_user_id,
            'physical_receipt_status' => 'pending', // Bekliyor
            'physical_location' => null // Yeni kişiye geçtiği için eski konumu sıfırla
        ]);

        $assignedUser = User::find($request->delivered_to_user_id);
        if ($assignedUser) {
            $assignedUser->notify(new \App\Notifications\PhysicalDocumentAssigned($document));
        }

        return back()->with('success', 'Fiziksel kopya zimmetleme işlemi başlatıldı. Karşı tarafın "Teslim Aldım" onayı bekleniyor.');
    }

    /**
     * Zimmetlenen Personel: Belgeyi teslim aldığını onaylar ve arşive koyar
     */
    public function confirmPhysicalReceipt(Request $request, Document $document): RedirectResponse
    {
        // Yetki: Sadece belgenin zimmetlendiği kişi bu onayı verebilir
        if (Auth::id() !== $document->delivered_to_user_id) {
            abort(403, 'Bu evrak size zimmetlenmemiş.');
        }

        $request->validate([
            'physical_location' => 'required|string|max:255'
        ]);

        $document->updateQuietly([
            'physical_location' => $request->physical_location,
            'physical_receipt_status' => 'received' // Teslim Alındı!
        ]);

        return back()->with('success', 'Fiziksel evrakı teslim aldınız ve arşiv konumu başarıyla kaydedildi.');
    }

    /**
     * Belgeyi güvenli bir şekilde siler (Soft Delete) ve loglar.
     */
    public function destroy(Request $request, Document $document)
    {
        // 1. Yetki Kontrolü (Policy)
        Gate::authorize('delete', $document);

        try {
            $folderId = $document->folder_id;

            // Soft Delete İşlemi (Auditable trait otomatik olarak 'delete' kaydını oluşturur)
            $document->delete();

            return redirect()->route('folders.show', $folderId)->with('success', '🗑️ Belge başarıyla sistem arşivine kaldırıldı.');
        } catch (Exception $e) {
            Log::error('Belge Silme Hatası: ' . $e->getMessage());
            return back()->with('error', 'Belge silinirken kritik bir hata oluştu.');
        }
    }

    /**
     * AJAX (Fetch) Sürükle-Bırak Belge Taşıma İşlemi
     */
    public function move(\App\Http\Requests\MoveDocumentRequest $request, Document $document): JsonResponse
    {
        try {
            // 1. ZIRH: Kullanıcının mevcut belgeyi düzenleme yetkisi var mı?
            Gate::authorize('update', $document);

            // 2. Hedef Klasörü Bul ve ZIRH-2: Kullanıcının bu klasöre yükleme yetkisi var mı?
            $targetFolder = \App\Models\Folder::findOrFail($request->validated('target_folder_id'));
            Gate::authorize('uploadDocument', $targetFolder);

            // 3. İş Mantığını Servise Devret (Transaction, Loglama, Numara Üretimi)
            $this->documentService->moveDocument(
                $document,
                $targetFolder,
                Auth::id(),
                $request->ip(),
                $request->userAgent()
            );

            // 4. Başarılı JSON Yanıtı (Sayfa yenilenmeyeceği için DOM manipülasyonunda kullanılacak)
            return response()->json([
                'success' => true,
                'message' => "Belge başarıyla '{$targetFolder->name}' klasörüne taşındı."
            ]);
        } catch (Exception $e) {
            Log::error('DMS Drag&Drop Taşıma Hatası: ' . $e->getMessage(), ['doc_id' => $document->id]);
            return response()->json([
                'success' => false,
                'message' => $e->getMessage()
            ], 400); // 400 Bad Request
        }
    }
    /**
     * Belgeyi Dış Paydaşlarla Paylaşır
     */
    public function shareExternal(Request $request, Document $document, DocumentService $documentService)
    {
        // 1. Yetki Kontrolü (Belgeyi düzenleyebilen/silebilen paylaşabilsin)
        $this->authorize('update', $document);

        // 2. Form Validasyonu
        $request->validate([
            'external_emails' => ['required', 'array', 'min:1'],
            'external_emails.*' => ['email'], // Dizi içindeki her bir eleman geçerli bir e-posta olmalı
            'external_note' => ['nullable', 'string', 'max:1000'],
            'external_expires_at' => ['nullable', 'date', 'after:today'],
            'external_pin' => ['nullable', 'string', 'min:4', 'max:12'],
            'external_max_views' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ], [
            'external_emails.required' => __('Lütfen en az bir geçerli e-posta adresi girin.'),
            'external_emails.*.email' => __('Girdiğiniz değerlerden biri geçerli bir e-posta adresi değil.'),
            'external_expires_at.after' => __('Geçerlilik tarihi bugünden sonraki bir tarih olmalıdır.'),
            'external_pin.min' => __('PIN kodu en az 4 karakter olmalıdır.'),
            'external_pin.max' => __('PIN kodu en fazla 12 karakter olmalıdır.'),
            'external_max_views.min' => __('Maksimum görüntüleme limiti en az 1 olmalıdır.'),
        ]);

        // 3. Service'e Paslama
        try {
            $pin = $request->filled('external_pin') ? trim((string) $request->input('external_pin')) : null;
            $maxViews = $request->filled('external_max_views') ? (int) $request->input('external_max_views') : null;

            $documentService->shareWithExternalStakeholders(
                $document,
                $request->external_emails,
                $request->external_note,
                $request->external_expires_at,
                Auth::id(),
                $pin,
                $maxViews
            );

            $successMsg = __('Belge, içindeki ek dosyalarla birlikte başarıyla dış paydaş(lar) ile paylaşıldı.');
            if ($pin !== null) {
                return back()
                    ->with('success', $successMsg)
                    ->with('shared_pin_notice', [
                        'pin' => $pin,
                        'emails' => implode(', ', $request->external_emails),
                        'doc_title' => $document->title,
                        'doc_number' => $document->document_number,
                    ]);
            }

            return back()->with('success', $successMsg);
        } catch (Exception $e) {
            return back()->with('error', $e->getMessage());
        }
    }
    /**
     * Geçmiş veya mevcut bir versiyonu günceller (Versiyon numarası, revizyon notu veya fiziksel dosya değiştirilebilir)
     */
    public function updateVersion(Request $request, Document $document, \App\Models\DocumentVersion $version): RedirectResponse
    {
        Gate::authorize('updateVersion', [$document, $version]);

        $uploadSecurity = app(\App\Services\UploadFileSecurityService::class);
        $maxKb = $uploadSecurity->maxUploadCeilingKb();

        $request->validate([
            'version_number' => [
                'nullable',
                'string',
                'max:20',
                'regex:/^[0-9]+(\.[0-9]+)?$/',
            ],
            'revision_reason' => 'nullable|string|max:1000',
            'file' => [
                'nullable',
                'file',
                'max:' . $maxKb,
                function ($attribute, $value, $fail) use ($uploadSecurity) {
                    if (!$value instanceof \Illuminate\Http\UploadedFile) {
                        return;
                    }
                    $error = $uploadSecurity->validateUploadedFile($value);
                    if ($error !== null) {
                        $fail($error);
                    }
                },
            ],
        ], [
            'version_number.regex' => 'Versiyon numarası geçerli bir formatta olmalıdır (Örn: 1.0, 1.1, 2.0).',
            'file.mimes' => 'Sisteme sadece izin verilen belge, görsel, video ve arşiv formatları eklenebilir.',
            'file.max' => 'Yükleyeceğiniz dosya boyutu izin verilen sınırı aşıyor (belgeler 20 MB, videolar 200 MB).',
        ]);

        try {
            $this->documentService->updateVersion(
                $document,
                $version,
                $request->input('revision_reason'),
                $request->file('file'),
                Auth::id(),
                $request->ip() ?? '0.0.0.0',
                $request->userAgent() ?? 'Unknown',
                $request->input('version_number')
            );

            $version->refresh();
            return back()->with('success', "v{$version->version_number} numaralı revizyon başarıyla güncellendi.");
        } catch (Exception $e) {
            Log::error('Versiyon Güncelleme Hatası: ' . $e->getMessage());
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * Spesifik bir versiyonu siler ve duruma göre Rollback yapar.
     */
    public function destroyVersion(Request $request, Document $document, \App\Models\DocumentVersion $version): RedirectResponse
    {
        // Adım 1'de yazdığımız Policy kuralı devreye giriyor
        Gate::authorize('deleteVersion', [$document, $version]);

        try {
            $this->documentService->deleteVersion(
                $document,
                $version,
                Auth::id(),
                $request->ip() ?? '0.0.0.0',
                $request->userAgent() ?? 'Unknown'
            );

            return back()->with('success', "Versiyon başarıyla silindi. (Eğer aktif versiyon silindiyse sistem bir öncekini otomatik devreye almıştır.)");
        } catch (Exception $e) {
            Log::error('Versiyon Silme Hatası: ' . $e->getMessage());
            return back()->with('error', $e->getMessage());
        }
    }
    /**
     * İki versiyonu karşılaştırıp sonucu döner.
     */
    public function compareVersions(Request $request, Document $document, \App\Models\DocumentVersion $version)
    {
        Gate::authorize('view', $document);

        // IDOR Koruması: Route'daki versiyonun kesinlikle bu belgeye ait olduğunu doğrula
        if ((int) $version->document_id !== (int) $document->id) {
            abort(404, 'Versiyon bu belgeye ait değil.');
        }

        try {
            $targetVersionId = $request->query('target_version');
            $targetVersion = $targetVersionId
                ? $document->versions()->find($targetVersionId)
                : $document->currentVersion;

            if (!$targetVersion) {
                throw new \Exception('Hedef versiyon bulunamadı.');
            }

            // Onay bekleyen (is_current=false ve en son yüklenen) taslak sürümlere yetkisiz erişim koruması
            $latestVersionId = (int) $document->versions()->max('id');
            $canViewPending = Gate::allows('viewPendingVersion', $document);
            foreach ([$version, $targetVersion] as $checkedVersion) {
                if (!$checkedVersion->is_current && (int) $checkedVersion->id === $latestVersionId && !$canViewPending) {
                    abort(403, 'Onay bekleyen taslak sürümü karşılaştırma yetkiniz bulunmamaktadır.');
                }
            }

            if ((int) $version->id === (int) $targetVersion->id) {
                throw new \Exception('Aynı versiyonlar karşılaştırılamaz.');
            }

            $compareService = app(\App\Services\DocumentCompareService::class);

            // Doğal semantik sürüm numarasına göre sırala (v2.0 < v10.0, v1.2 < v1.10)
            $cmp = version_compare((string) $version->version_number, (string) $targetVersion->version_number);
            if ($cmp === 0) {
                $cmp = (int) $version->id <=> (int) $targetVersion->id;
            }

            $oldVersion = $cmp < 0 ? $version : $targetVersion;
            $newVersion = $cmp < 0 ? $targetVersion : $version;

            $result = $compareService->compare($document, $oldVersion, $newVersion);
            return response()->json($result);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            throw $e;
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Diff Viewer Hatası: ' . $e->getMessage() . ' File: ' . $e->getFile() . ' Line: ' . $e->getLine());
            // Sunucudaki Nginx/Apache'nin 400/500 hatalarını yakalayıp HTML sayfaya çevirmesini engellemek için HTTP 200 (OK) dönüyoruz.
            return response()->json(['success' => false, 'message' => $e->getMessage()]);
        }
    }
}
