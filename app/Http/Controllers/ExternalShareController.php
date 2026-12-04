<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Document;
use App\Models\DocumentExternalShare;
use App\Models\Folder;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class ExternalShareController extends Controller
{
    /**
     * Kurumsal Dış Paylaşım Kontrol Merkezi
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
        $pinFilter = (string) $request->query('pin', 'all');
        $shareType = (string) $request->query('type', 'all');

        $baseQuery = DocumentExternalShare::query();

        if (!$isGlobalManager) {
            $baseQuery->where(function ($q) use ($user) {
                $q->where('created_by', $user->id)
                    ->orWhereHas('document', function ($dq) use ($user) {
                        $dq->authorizedForUser($user);
                    })
                    ->orWhereHas('folder', function ($fq) use ($user) {
                        $fq->visibleTo($user);
                    });
            });
        }

        // KPI Özetleri
        $now = now();
        $stats = (object) [
            'total' => (clone $baseQuery)->count(),
            'active' => (clone $baseQuery)
                ->whereNull('revoked_at')
                ->where(fn($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', $now))
                ->where(fn($q) => $q->whereNull('max_views')->orWhereColumn('view_count', '<', 'max_views'))
                ->count(),
            'revoked' => (clone $baseQuery)->whereNotNull('revoked_at')->count(),
            'pin_protected' => (clone $baseQuery)->whereNotNull('access_pin')->count(),
            'total_views' => (int) (clone $baseQuery)->sum('view_count'),
            'total_downloads' => (int) (clone $baseQuery)->sum('download_count'),
        ];

        $shares = (clone $baseQuery)
            ->with(['document.documentType', 'document.folder', 'folder', 'creator', 'revokedBy'])
            ->when($shareType === 'document', fn($q) => $q->whereNotNull('document_id'))
            ->when($shareType === 'folder', fn($q) => $q->whereNotNull('folder_id')->whereNull('document_id'))
            ->when($keyword !== '', function ($q) use ($keyword) {
                $q->where(function ($sq) use ($keyword) {
                    $sq->where('email', 'like', '%' . $keyword . '%')
                        ->orWhere('personal_note', 'like', '%' . $keyword . '%')
                        ->orWhere('last_accessed_ip', 'like', '%' . $keyword . '%')
                        ->orWhereHas('document', function ($dq) use ($keyword) {
                            $dq->where('title', 'like', '%' . $keyword . '%')
                                ->orWhere('document_number', 'like', '%' . $keyword . '%');
                        })
                        ->orWhereHas('folder', function ($fq) use ($keyword) {
                            $fq->where('name', 'like', '%' . $keyword . '%');
                        });
                });
            })
            ->when($status === 'active', function ($q) use ($now) {
                $q->whereNull('revoked_at')
                    ->where(fn($sq) => $sq->whereNull('expires_at')->orWhere('expires_at', '>', $now))
                    ->where(fn($sq) => $sq->whereNull('max_views')->orWhereColumn('view_count', '<', 'max_views'));
            })
            ->when($status === 'revoked', fn($q) => $q->whereNotNull('revoked_at'))
            ->when($status === 'expired', function ($q) use ($now) {
                $q->whereNull('revoked_at')
                    ->whereNotNull('expires_at')
                    ->where('expires_at', '<=', $now);
            })
            ->when($status === 'limit_reached', function ($q) use ($now) {
                $q->whereNull('revoked_at')
                    ->where(fn($sq) => $sq->whereNull('expires_at')->orWhere('expires_at', '>', $now))
                    ->whereNotNull('max_views')
                    ->whereColumn('view_count', '>=', 'max_views');
            })
            ->when($pinFilter === 'protected', fn($q) => $q->whereNotNull('access_pin'))
            ->when($pinFilter === 'unprotected', fn($q) => $q->whereNull('access_pin'))
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('external_shares.index', compact(
            'shares',
            'stats',
            'keyword',
            'status',
            'pinFilter',
            'shareType',
            'isGlobalManager'
        ));
    }

    /**
     * Dış paylaşım bağlantısını anında iptal eder (Revoke).
     */
    public function revoke(Request $request, DocumentExternalShare $share): RedirectResponse
    {
        $this->authorizeManageShare($share);

        $validated = $request->validate([
            'revoke_reason' => ['nullable', 'string', 'max:255'],
        ]);

        if ($share->isRevoked()) {
            return back()->with('info', 'Bu paylaşım bağlantısı zaten iptal edilmiş.');
        }

        $reason = trim((string) ($validated['revoke_reason'] ?? '')) ?: 'Yetkili tarafından manuel olarak iptal edildi.';

        $share->update([
            'revoked_at' => now(),
            'revoked_by' => Auth::id(),
            'revoke_reason' => $reason,
        ]);

        AuditLog::create([
            'user_id' => Auth::id(),
            'event' => 'external_share_revoked',
            'auditable_type' => $share->isFolderShare() ? Folder::class : Document::class,
            'auditable_id' => $share->isFolderShare() ? $share->folder_id : $share->document_id,
            'new_values' => [
                'share_id' => $share->id,
                'email' => $share->email,
                'revoke_reason' => $reason,
            ],
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return back()->with('success', "<strong>{$share->email}</strong> için oluşturulan dış paylaşım bağlantısı anında iptal edildi.");
    }

    /**
     * İptal edilmiş dış paylaşım bağlantısını yeniden aktifleştirir.
     */
    public function reactivate(Request $request, DocumentExternalShare $share): RedirectResponse
    {
        $this->authorizeManageShare($share);

        $share->update([
            'revoked_at' => null,
            'revoked_by' => null,
            'revoke_reason' => null,
        ]);

        AuditLog::create([
            'user_id' => Auth::id(),
            'event' => 'external_share_reactivated',
            'auditable_type' => $share->isFolderShare() ? Folder::class : Document::class,
            'auditable_id' => $share->isFolderShare() ? $share->folder_id : $share->document_id,
            'new_values' => [
                'share_id' => $share->id,
                'email' => $share->email,
            ],
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return back()->with('success', "<strong>{$share->email}</strong> paylaşım bağlantısı yeniden aktifleştirildi.");
    }

    /**
     * Paylaşımın geçerlilik süresi, görüntüleme limiti ve PIN ayarlarını günceller.
     */
    public function update(Request $request, DocumentExternalShare $share): RedirectResponse
    {
        $this->authorizeManageShare($share);

        $validated = $request->validate([
            'expires_at' => ['nullable', 'date'],
            'max_views' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'new_pin' => ['nullable', 'string', 'min:4', 'max:12'],
            'clear_pin' => ['nullable', 'boolean'],
        ], [
            'new_pin.min' => 'PIN kodu en az 4 karakter olmalıdır.',
            'new_pin.max' => 'PIN kodu en fazla 12 karakter olmalıdır.',
            'max_views.min' => 'Maksimum görüntüleme limiti en az 1 olmalıdır.',
        ]);

        $updateData = [
            'expires_at' => !empty($validated['expires_at'])
                ? \Illuminate\Support\Carbon::parse($validated['expires_at'])
                : null,
            'max_views' => !empty($validated['max_views'])
                ? (int) $validated['max_views']
                : null,
        ];

        $pinAction = 'unchanged';
        if ($request->boolean('clear_pin')) {
            $updateData['access_pin'] = null;
            $updateData['access_pin_encrypted'] = null;
            $pinAction = 'removed';
        } elseif (!empty($validated['new_pin'])) {
            $cleanPin = trim($validated['new_pin']);
            $updateData['access_pin'] = Hash::make($cleanPin);
            $updateData['access_pin_encrypted'] = Crypt::encryptString($cleanPin);
            $pinAction = 'updated';
        }

        $share->update($updateData);

        AuditLog::create([
            'user_id' => Auth::id(),
            'event' => 'external_share_updated',
            'auditable_type' => $share->isFolderShare() ? Folder::class : Document::class,
            'auditable_id' => $share->isFolderShare() ? $share->folder_id : $share->document_id,
            'new_values' => [
                'share_id' => $share->id,
                'email' => $share->email,
                'expires_at' => $share->expires_at?->toDateTimeString(),
                'max_views' => $share->max_views,
                'pin_action' => $pinAction,
            ],
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return back()->with('success', "<strong>{$share->email}</strong> paylaşım güvenlik ayarları güncellendi.");
    }

    /**
     * Yetkili kullanıcının şifreli saklanan PIN kodunu tekrar görüntülemesini sağlar (AuditLog kayıtlı).
     */
    public function revealPin(Request $request, DocumentExternalShare $share): JsonResponse
    {
        $this->authorizeManageShare($share);

        if (!$share->hasPin()) {
            return response()->json([
                'success' => false,
                'message' => 'Bu paylaşımda PIN koruması aktif değil.',
            ]);
        }

        $plainPin = $share->getDecryptedPin();

        if ($plainPin === null) {
            return response()->json([
                'success' => false,
                'needs_regenerate' => true,
                'message' => 'Bu paylaşımın eski PIN kodu geri okunamıyor. Aşağıdan tek tıkla yeni bir PIN üretebilirsiniz.',
            ]);
        }

        AuditLog::create([
            'user_id' => Auth::id(),
            'event' => 'external_share_pin_revealed',
            'auditable_type' => $share->isFolderShare() ? Folder::class : Document::class,
            'auditable_id' => $share->isFolderShare() ? $share->folder_id : $share->document_id,
            'new_values' => [
                'share_id' => $share->id,
                'email' => $share->email,
            ],
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return response()->json([
            'success' => true,
            'pin' => $plainPin,
            'email' => $share->email,
        ]);
    }

    /**
     * Tek tıkla yeni 6 haneli PIN üretir, günceller ve yetkili kullanıcıya gösterir.
     */
    public function regeneratePin(Request $request, DocumentExternalShare $share): JsonResponse
    {
        $this->authorizeManageShare($share);

        $newPin = (string) random_int(100000, 999999);

        $share->update([
            'access_pin' => Hash::make($newPin),
            'access_pin_encrypted' => Crypt::encryptString($newPin),
        ]);

        AuditLog::create([
            'user_id' => Auth::id(),
            'event' => 'external_share_pin_regenerated',
            'auditable_type' => $share->isFolderShare() ? Folder::class : Document::class,
            'auditable_id' => $share->isFolderShare() ? $share->folder_id : $share->document_id,
            'new_values' => [
                'share_id' => $share->id,
                'email' => $share->email,
            ],
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return response()->json([
            'success' => true,
            'pin' => $newPin,
            'email' => $share->email,
            'message' => 'Yeni 6 haneli erişim PIN kodu oluşturuldu.',
        ]);
    }

    private function authorizeManageShare(DocumentExternalShare $share): void
    {
        /** @var User $user */
        $user = Auth::user();

        if ($user->id === 1 || $user->hasAnyRole(['Super Admin', 'Admin']) || $user->hasPermissionTo('document.manage_all')) {
            return;
        }

        if ((int) $share->created_by === (int) $user->id) {
            return;
        }

        if ($share->document && Gate::allows('update', $share->document)) {
            return;
        }

        if ($share->folder && Gate::allows('update', $share->folder)) {
            return;
        }

        abort(403, 'Bu dış paylaşım bağlantısını yönetme yetkiniz bulunmuyor.');
    }
}
