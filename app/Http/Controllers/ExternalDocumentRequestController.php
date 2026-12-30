<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\ExternalDocumentRequest;
use App\Models\Folder;
use App\Models\SystemSetting;
use App\Models\User;
use App\Notifications\ExternalDocumentRequestNotification;
use App\Services\FolderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ExternalDocumentRequestController extends Controller
{
    public function __construct(
        protected FolderService $folderService
    ) {}

    /**
     * Kurumsal Dış Paydaştan Belge Talep Merkezi (Tüm Departmanlar İçin Ortak).
     */
    public function index(Request $request): View
    {
        /** @var User $user */
        $user = Auth::user();
        $isGlobalManager = $user->id === 1
            || $user->hasAnyRole(['Super Admin', 'Admin'])
            || $user->hasPermissionTo('document.manage_all');

        $keyword = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', 'all');
        $preselectFolderId = $request->query('folder_id') ? (int) $request->query('folder_id') : null;
        $openCreateModal = $request->boolean('new') || $preselectFolderId !== null;

        $baseQuery = ExternalDocumentRequest::query();
        if (!$isGlobalManager) {
            $baseQuery->where(function ($q) use ($user) {
                $q->where('created_by', $user->id)
                    ->orWhereHas('folder', fn($fq) => $fq->visibleTo($user));
            });
        }

        $now = now();
        $stats = (object) [
            'total' => (clone $baseQuery)->count(),
            'active' => (clone $baseQuery)
                ->whereNull('revoked_at')
                ->where(fn($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', $now))
                ->where(fn($q) => $q->where('max_files', 0)->orWhereColumn('uploaded_count', '<', 'max_files'))
                ->count(),
            'uploaded_files' => (int) (clone $baseQuery)->sum('uploaded_count'),
            'pending_approvals' => Document::where('status', 'pending_approval')
                ->whereIn('id', function ($sub) use ($baseQuery) {
                    $sub->select('document_id')
                        ->from('external_document_request_submissions')
                        ->whereIn('request_id', (clone $baseQuery)->select('id'));
                })
                ->count(),
            'pin_protected' => (clone $baseQuery)->whereNotNull('access_pin')->count(),
        ];

        $requests = (clone $baseQuery)
            ->with([
                'folder:id,name',
                'documentType:id,name',
                'subjectUser:id,name,registration_no',
                'creator:id,name',
                'revokedBy:id,name',
                'submissions.document:id,document_number,title,status',
            ])
            ->when($keyword !== '', function ($q) use ($keyword) {
                $q->where(function ($sq) use ($keyword) {
                    $sq->where('title', 'like', "%{$keyword}%")
                        ->orWhere('recipient_name', 'like', "%{$keyword}%")
                        ->orWhere('recipient_email', 'like', "%{$keyword}%")
                        ->orWhere('note', 'like', "%{$keyword}%")
                        ->orWhereHas('folder', fn($fq) => $fq->where('name', 'like', "%{$keyword}%"));
                });
            })
            ->when($status === 'active', function ($q) use ($now) {
                $q->whereNull('revoked_at')
                    ->where(fn($sq) => $sq->whereNull('expires_at')->orWhere('expires_at', '>', $now))
                    ->where(fn($sq) => $sq->where('max_files', 0)->orWhereColumn('uploaded_count', '<', 'max_files'));
            })
            ->when($status === 'revoked', fn($q) => $q->whereNotNull('revoked_at'))
            ->when($status === 'expired', fn($q) => $q->whereNull('revoked_at')->whereNotNull('expires_at')->where('expires_at', '<=', $now))
            ->when($status === 'completed', fn($q) => $q->whereNull('revoked_at')->where('max_files', '>', 0)->whereColumn('uploaded_count', '>=', 'max_files'))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        $flatFolders = $this->folderService->getFlatFolderList();
        $documentTypes = DocumentType::where('is_active', true)->visibleToUser($user)->orderBy('name')->get();
        $allEmployees = User::with('department:id,name')
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'registration_no', 'department_id']);
        $defaultKvkkText = ExternalDocumentRequest::DEFAULT_KVKK_TEXT;
        $privacyLevels = SystemSetting::getByKey('privacy_levels', [
            'public' => 'Herkese Açık',
            'confidential' => 'Departmana Özel',
            'strictly_confidential' => 'Çok Gizli',
        ]);

        return view('external_requests.index', compact(
            'requests',
            'stats',
            'keyword',
            'status',
            'flatFolders',
            'documentTypes',
            'allEmployees',
            'defaultKvkkText',
            'privacyLevels',
            'preselectFolderId',
            'openCreateModal',
            'isGlobalManager'
        ));
    }

    /**
     * Yeni güvenli dış belge talep bağlantısı oluşturur.
     */
    public function store(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = Auth::user();

        $privacyKeys = array_keys((array) SystemSetting::getByKey('privacy_levels', [
            'public' => 'Herkese Açık',
            'confidential' => 'Departmana Özel',
            'strictly_confidential' => 'Çok Gizli',
        ]));

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'folder_id' => ['required', 'integer', 'exists:folders,id'],
            'document_type_id' => ['nullable', 'integer', 'exists:document_types,id'],
            'subject_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'privacy_level' => ['required', 'string', Rule::in($privacyKeys)],
            'recipient_name' => ['nullable', 'string', 'max:255'],
            'recipient_email' => ['required', 'email', 'max:255'],
            'note' => ['nullable', 'string', 'max:2000'],
            'require_kvkk_consent' => ['nullable', 'boolean'],
            'kvkk_consent_text' => ['nullable', 'string', 'max:6000'],
            'requested_items_text' => ['nullable', 'string', 'max:3000'],
            'expires_at' => ['nullable', 'date', 'after:now'],
            'max_files' => ['nullable', 'integer', 'min:1', 'max:100'],
            'use_pin' => ['nullable', 'boolean'],
            'access_pin' => ['nullable', 'string', 'min:4', 'max:20'],
            'send_email' => ['nullable', 'boolean'],
        ], [
            'title.required' => 'Talep başlığı zorunludur (Örn: ABC Ltd. Cari Açılış Evrakları).',
            'folder_id.required' => 'Belgelerin düşeceği hedef klasörü seçmelisiniz.',
            'recipient_email.required' => 'Dış paydaşın e-posta adresi zorunludur.',
            'recipient_email.email' => 'Geçerli bir e-posta adresi giriniz.',
            'expires_at.after' => 'Son geçerlilik tarihi gelecekte bir tarih olmalıdır.',
        ]);

        $folder = Folder::findOrFail((int) $validated['folder_id']);
        $isAdmin = $user->id === 1 || $user->hasAnyRole(['Super Admin', 'Admin']);
        if (!$isAdmin && !Gate::allows('uploadDocument', $folder) && !Gate::allows('update', $folder)) {
            abort(403, 'Bu klasöre dış paydaş belge talebi oluşturma yetkiniz bulunmuyor.');
        }

        // İstenen evrak kalemlerini satır veya virgül bazlı temiz diziye çevir
        $requestedItems = [];
        $rawItems = trim((string) ($validated['requested_items_text'] ?? ''));
        if ($rawItems !== '') {
            $lines = preg_split('/[\r\n,;]+/', $rawItems) ?: [];
            foreach ($lines as $line) {
                $clean = trim($line);
                if ($clean !== '') {
                    $requestedItems[] = Str::limit($clean, 120, '');
                }
            }
            $requestedItems = array_values(array_unique(array_slice($requestedItems, 0, 25)));
        }

        // PIN oluşturma (Varsayılan olarak güvenli 6 haneli PIN)
        $usePin = $request->boolean('use_pin', true);
        $plainPin = null;
        if ($usePin) {
            $customPin = trim((string) ($validated['access_pin'] ?? ''));
            $plainPin = $customPin !== '' ? $customPin : (string) random_int(100000, 999999);
        }

        $expiresAt = !empty($validated['expires_at'])
            ? \Carbon\Carbon::parse($validated['expires_at'])->endOfDay()
            : now()->addDays(7);

        $requireKvkk = $request->boolean('require_kvkk_consent');
        $kvkkText = trim((string) ($validated['kvkk_consent_text'] ?? ''));

        $docReq = ExternalDocumentRequest::create([
            'token' => Str::random(64),
            'title' => trim($validated['title']),
            'folder_id' => $folder->id,
            'document_type_id' => !empty($validated['document_type_id']) ? (int) $validated['document_type_id'] : null,
            'related_department_id' => $user->department_id,
            'subject_user_id' => !empty($validated['subject_user_id']) ? (int) $validated['subject_user_id'] : null,
            'privacy_level' => $validated['privacy_level'],
            'recipient_name' => trim((string) ($validated['recipient_name'] ?? '')) ?: null,
            'recipient_email' => strtolower(trim($validated['recipient_email'])),
            'note' => trim((string) ($validated['note'] ?? '')) ?: null,
            'require_kvkk_consent' => $requireKvkk,
            'kvkk_consent_text' => $requireKvkk ? ($kvkkText !== '' ? $kvkkText : ExternalDocumentRequest::DEFAULT_KVKK_TEXT) : null,
            'requested_items' => !empty($requestedItems) ? $requestedItems : null,
            'access_pin' => $plainPin !== null ? Hash::make($plainPin) : null,
            'access_pin_encrypted' => $plainPin !== null ? Crypt::encryptString($plainPin) : null,
            'max_files' => (int) ($validated['max_files'] ?? 20),
            'uploaded_count' => 0,
            'expires_at' => $expiresAt,
            'created_by' => $user->id,
        ]);

        AuditLog::create([
            'user_id' => $user->id,
            'event' => 'external_request_created',
            'auditable_type' => Folder::class,
            'auditable_id' => $folder->id,
            'new_values' => [
                'request_id' => $docReq->id,
                'title' => $docReq->title,
                'recipient_email' => $docReq->recipient_email,
                'subject_user_id' => $docReq->subject_user_id,
                'require_kvkk_consent' => (bool) $docReq->require_kvkk_consent,
                'has_pin' => $plainPin !== null,
                'max_files' => $docReq->max_files,
                'expires_at' => $docReq->expires_at?->toDateTimeString(),
            ],
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        $mailStatusText = '';
        if ($request->boolean('send_email', true)) {
            try {
                Notification::route('mail', $docReq->recipient_email)
                    ->notify(new ExternalDocumentRequestNotification($docReq->id));
                $mailStatusText = ' Davet e-postası gönderim kuyruğuna alındı.';
            } catch (\Throwable $e) {
                Log::warning('Dış belge talep maili gönderilemedi: ' . $e->getMessage(), ['request_id' => $docReq->id]);
                $mailStatusText = ' (E-posta gönderilemedi, bağlantıyı aşağıdan kopyalayıp iletebilirsiniz.)';
            }
        }

        return redirect()
            ->route('external-requests.index')
            ->with('success', "Güvenli belge talep bağlantısı oluşturuldu.{$mailStatusText}")
            ->with('created_request_flash', [
                'id' => $docReq->id,
                'title' => $docReq->title,
                'recipient_email' => $docReq->recipient_email,
                'portal_url' => $docReq->portal_url,
                'plain_pin' => $plainPin,
                'expires_formatted' => $docReq->expires_at?->format('d.m.Y H:i') ?? 'Süresiz',
            ]);
    }

    public function revoke(Request $request, ExternalDocumentRequest $externalRequest): RedirectResponse
    {
        $this->authorizeManage($externalRequest);

        $reason = trim((string) $request->input('revoke_reason', '')) ?: 'Yetkili tarafından iptal edildi.';
        $externalRequest->update([
            'revoked_at' => now(),
            'revoked_by' => Auth::id(),
            'revoke_reason' => $reason,
        ]);

        AuditLog::create([
            'user_id' => Auth::id(),
            'event' => 'external_request_revoked',
            'auditable_type' => Folder::class,
            'auditable_id' => $externalRequest->folder_id,
            'new_values' => [
                'request_id' => $externalRequest->id,
                'recipient_email' => $externalRequest->recipient_email,
                'reason' => $reason,
            ],
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return back()->with('success', "<strong>{$externalRequest->title}</strong> belge talep bağlantısı anında iptal edildi.");
    }

    public function reactivate(Request $request, ExternalDocumentRequest $externalRequest): RedirectResponse
    {
        $this->authorizeManage($externalRequest);

        $updates = [
            'revoked_at' => null,
            'revoked_by' => null,
            'revoke_reason' => null,
        ];
        if ($externalRequest->isExpired()) {
            $updates['expires_at'] = now()->addDays(7);
        }

        $externalRequest->update($updates);

        AuditLog::create([
            'user_id' => Auth::id(),
            'event' => 'external_request_reactivated',
            'auditable_type' => Folder::class,
            'auditable_id' => $externalRequest->folder_id,
            'new_values' => ['request_id' => $externalRequest->id],
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return back()->with('success', "<strong>{$externalRequest->title}</strong> bağlantısı yeniden aktifleştirildi.");
    }

    public function revealPin(Request $request, ExternalDocumentRequest $externalRequest): JsonResponse
    {
        $this->authorizeManage($externalRequest);

        $pin = $externalRequest->getDecryptedPin();
        if ($pin === null) {
            return response()->json(['success' => false, 'message' => 'Bu talepte kayıtlı bir PIN kodu bulunmuyor.'], 404);
        }

        AuditLog::create([
            'user_id' => Auth::id(),
            'event' => 'external_request_pin_revealed',
            'auditable_type' => Folder::class,
            'auditable_id' => $externalRequest->folder_id,
            'new_values' => ['request_id' => $externalRequest->id],
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return response()->json(['success' => true, 'pin' => $pin]);
    }

    public function regeneratePin(Request $request, ExternalDocumentRequest $externalRequest): JsonResponse
    {
        $this->authorizeManage($externalRequest);

        $newPin = (string) random_int(100000, 999999);
        $externalRequest->update([
            'access_pin' => Hash::make($newPin),
            'access_pin_encrypted' => Crypt::encryptString($newPin),
        ]);

        AuditLog::create([
            'user_id' => Auth::id(),
            'event' => 'external_request_pin_regenerated',
            'auditable_type' => Folder::class,
            'auditable_id' => $externalRequest->folder_id,
            'new_values' => ['request_id' => $externalRequest->id],
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return response()->json(['success' => true, 'pin' => $newPin]);
    }

    protected function authorizeManage(ExternalDocumentRequest $docReq): void
    {
        /** @var User $user */
        $user = Auth::user();
        $isGlobal = $user->id === 1
            || $user->hasAnyRole(['Super Admin', 'Admin'])
            || $user->hasPermissionTo('document.manage_all');

        if ($isGlobal || (int) $docReq->created_by === (int) $user->id) {
            return;
        }

        if ($docReq->folder && (Gate::allows('uploadDocument', $docReq->folder) || Gate::allows('update', $docReq->folder))) {
            return;
        }

        abort(403, 'Bu belge talebini yönetme yetkiniz bulunmuyor.');
    }
}
