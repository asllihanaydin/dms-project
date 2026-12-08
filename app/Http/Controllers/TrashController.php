<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Document;
use App\Models\DocumentApproval;
use App\Models\DocumentEmbedding;
use App\Models\DocumentExternalShare;
use App\Models\DocumentPhysicalMovement;
use App\Models\DocumentReadLog;
use App\Models\DocumentRelation;
use App\Models\Folder;
use App\Services\DocumentNumberService;
use Exception;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class TrashController extends Controller
{
    protected function hasHardDeletePermission(\App\Models\User $user): bool
    {
        foreach (['document.hard_delete', 'document.force_delete'] as $permissionName) {
            try {
                if ($user->hasPermissionTo($permissionName)) {
                    return true;
                }
            } catch (Exception $e) {
                // İzin tanımlı değilse diğer isimle devam et
            }
        }

        return false;
    }

    protected function authorizeTrashAccess(): void
    {
        /** @var \App\Models\User $user */
        $user = Auth::user();
        $canRestore = false;

        try {
            $canRestore = $user->hasPermissionTo('document.restore');
        } catch (Exception $e) {
        }

        $canForceDelete = $this->hasHardDeletePermission($user);

        if ($user->id !== 1 && !$user->hasAnyRole(['Super Admin', 'Admin']) && !$canRestore && !$canForceDelete) {
            abort(403, 'Çöp Kutusu (Recycle Bin) yönetim ekranına erişim yetkiniz bulunmamaktadır.');
        }
    }

    protected function canForceDeleteItems(): bool
    {
        /** @var \App\Models\User $user */
        $user = Auth::user();
        if ($user->id === 1 || $user->hasRole('Super Admin')) {
            return true;
        }

        return $this->hasHardDeletePermission($user);
    }

    public function index(Request $request): View
    {
        $this->authorizeTrashAccess();

        $q = trim((string) $request->query('q', ''));

        $trashedDocuments = Document::onlyTrashed()
            ->with([
                'folder' => fn($fq) => $fq->withTrashed(),
                'documentType',
                'currentVersion.createdBy',
            ])
            ->when($q !== '', function ($query) use ($q) {
                $query->where(function ($sub) use ($q) {
                    $sub->where('title', 'like', "%{$q}%")
                        ->orWhere('document_number', 'like', "%{$q}%");
                });
            })
            ->orderByDesc('deleted_at')
            ->paginate(20, ['*'], 'docs_page')
            ->withQueryString();

        $trashedFolders = Folder::onlyTrashed()
            ->with([
                'parent' => fn($pq) => $pq->withTrashed(),
                'departments',
            ])
            ->when($q !== '', fn($query) => $query->where('name', 'like', "%{$q}%"))
            ->orderByDesc('deleted_at')
            ->paginate(20, ['*'], 'folders_page')
            ->withQueryString();

        $canForceDelete = $this->canForceDeleteItems();

        return view('trash.index', compact('trashedDocuments', 'trashedFolders', 'q', 'canForceDelete'));
    }

    public function restore(Request $request, string $type, int $id): RedirectResponse
    {
        $this->authorizeTrashAccess();

        try {
            if ($type === 'document') {
                $result = $this->restoreSingleDocument($id);
                $extraMsg = $result['restored_folders'] > 0
                    ? " (Silinmiş olan {$result['restored_folders']} üst klasör de otomatik geri yüklendi.)"
                    : '';

                return back()->with('success', "♻️ [{$result['document_number']}] {$result['title']} belgesi başarıyla geri yüklendi.{$extraMsg}");
            }

            if ($type === 'folder') {
                $folderName = $this->restoreSingleFolder($id, $request);
                return back()->with('success', "♻️ '{$folderName}' klasörü başarıyla geri yüklendi.");
            }

            abort(400, 'Geçersiz kayıt türü.');
        } catch (Exception $e) {
            return back()->with('error', 'Geri yükleme hatası: ' . $e->getMessage());
        }
    }

    public function bulkRestore(Request $request): RedirectResponse
    {
        $this->authorizeTrashAccess();

        $validated = $request->validate([
            'type'  => ['required', 'in:document,folder'],
            'ids'   => ['required', 'array', 'min:1', 'max:200'],
            'ids.*' => ['integer'],
        ], [
            'ids.required' => 'Lütfen geri yüklemek için en az bir kayıt seçin.',
            'ids.min'      => 'Lütfen geri yüklemek için en az bir kayıt seçin.',
        ]);

        $ids = array_values(array_unique(array_map('intval', $validated['ids'])));
        $restored = 0;
        $restoredParentFolders = 0;
        $failed = 0;

        foreach ($ids as $id) {
            try {
                if ($validated['type'] === 'document') {
                    $res = $this->restoreSingleDocument($id);
                    $restoredParentFolders += $res['restored_folders'];
                    $restored++;
                } else {
                    $this->restoreSingleFolder($id, $request);
                    $restored++;
                }
            } catch (Exception $e) {
                $failed++;
            }
        }

        if ($restored === 0) {
            return back()->with('error', 'Seçilen kayıtlar geri yüklenemedi (kayıtlar artık çöp kutusunda bulunmuyor olabilir).');
        }

        $label = $validated['type'] === 'document' ? 'belge' : 'klasör';
        $msg = "♻️ {$restored} {$label} başarıyla geri yüklendi.";
        if ($restoredParentFolders > 0) {
            $msg .= " (Bağlı {$restoredParentFolders} üst klasör de otomatik geri yüklendi.)";
        }
        if ($failed > 0) {
            $msg .= " ({$failed} kayıt atlandı.)";
        }

        return back()->with('success', $msg);
    }

    public function forceDelete(Request $request, string $type, int $id): RedirectResponse
    {
        if (!$this->canForceDeleteItems()) {
            abort(403, 'Kalıcı imha (Force Delete) işlemi yalnızca Super Admin veya özel yetkili kullanıcılar tarafından yapılabilir.');
        }

        $validated = $request->validate([
            'force_delete_reason' => ['required', 'string', 'min:5', 'max:500'],
        ], [
            'force_delete_reason.required' => 'Kalıcı imha için en az 5 karakterlik imha gerekçesi girilmesi zorunludur.',
            'force_delete_reason.min'      => 'İmha gerekçesi en az 5 karakter olmalıdır.',
        ]);

        try {
            if ($type === 'document') {
                $res = $this->forceDeleteSingleDocument($id, $validated['force_delete_reason'], $request);
                return back()->with('success', "🔥 [{$res['document_number']}] {$res['title']} belgesi ve diskteki fiziksel kopyaları kalıcı olarak imha edildi.");
            }

            if ($type === 'folder') {
                $res = $this->forceDeleteSingleFolder($id, $validated['force_delete_reason'], $request);
                if (!$res['deleted']) {
                    return back()->with('error', $res['message']);
                }
                return back()->with('success', "🔥 '{$res['name']}' klasörü kalıcı olarak imha edildi.");
            }

            abort(400, 'Geçersiz kayıt türü.');
        } catch (Exception $e) {
            return back()->with('error', 'Kalıcı imha hatası: ' . $e->getMessage());
        }
    }

    public function bulkForceDelete(Request $request): RedirectResponse
    {
        if (!$this->canForceDeleteItems()) {
            abort(403, 'Kalıcı imha (Force Delete) işlemi yalnızca Super Admin veya özel yetkili kullanıcılar tarafından yapılabilir.');
        }

        $validated = $request->validate([
            'type'                => ['required', 'in:document,folder'],
            'ids'                 => ['required', 'array', 'min:1', 'max:200'],
            'ids.*'               => ['integer'],
            'force_delete_reason' => ['required', 'string', 'min:5', 'max:500'],
        ], [
            'ids.required'                 => 'Lütfen kalıcı imha için en az bir kayıt seçin.',
            'ids.min'                      => 'Lütfen kalıcı imha için en az bir kayıt seçin.',
            'force_delete_reason.required' => 'Kalıcı imha için en az 5 karakterlik imha gerekçesi girilmesi zorunludur.',
            'force_delete_reason.min'      => 'İmha gerekçesi en az 5 karakter olmalıdır.',
        ]);

        $ids = array_values(array_unique(array_map('intval', $validated['ids'])));
        $deletedCount = 0;
        $skippedNonEmpty = 0;
        $failedCount = 0;

        if ($validated['type'] === 'document') {
            foreach ($ids as $id) {
                try {
                    $this->forceDeleteSingleDocument($id, $validated['force_delete_reason'], $request);
                    $deletedCount++;
                } catch (Exception $e) {
                    $failedCount++;
                }
            }
        } else {
            // Alt klasör + üst klasör birlikte seçildiyse önce yaprak (alt) klasörler imha edilsin diye çoklu geçiş yap
            $remaining = $ids;
            $maxPasses = min(count($remaining) + 1, 10);
            for ($pass = 0; $pass < $maxPasses && !empty($remaining); $pass++) {
                $nextRemaining = [];
                $progressInPass = false;

                foreach ($remaining as $id) {
                    try {
                        $res = $this->forceDeleteSingleFolder($id, $validated['force_delete_reason'], $request);
                        if ($res['deleted']) {
                            $deletedCount++;
                            $progressInPass = true;
                        } else {
                            $nextRemaining[] = $id;
                        }
                    } catch (Exception $e) {
                        $failedCount++;
                    }
                }

                $remaining = $nextRemaining;
                if (!$progressInPass) {
                    break;
                }
            }

            $skippedNonEmpty = count($remaining);
        }

        if ($deletedCount === 0) {
            if ($skippedNonEmpty > 0) {
                return back()->with('error', "Seçilen {$skippedNonEmpty} klasörün içinde hâlâ belgeler veya alt klasörler bulunduğu için kalıcı olarak imha edilemedi.");
            }
            return back()->with('error', 'Seçilen kayıtlar kalıcı olarak imha edilemedi.');
        }

        $label = $validated['type'] === 'document' ? 'belge' : 'klasör';
        $msg = "🔥 {$deletedCount} {$label} kalıcı olarak imha edildi.";
        if ($skippedNonEmpty > 0) {
            $msg .= " (İçinde belge/alt klasör bulunan {$skippedNonEmpty} klasör güvenlik gereği atlandı.)";
        }
        if ($failedCount > 0) {
            $msg .= " ({$failedCount} kayıt işlenemedi.)";
        }

        return back()->with('success', $msg);
    }

    /**
     * @return array{document_number: string, title: string, restored_folders: int}
     */
    private function restoreSingleDocument(int $id): array
    {
        $document = Document::onlyTrashed()
            ->with(['folder' => fn($fq) => $fq->withTrashed()])
            ->findOrFail($id);

        $restoredFoldersCount = 0;

        DB::transaction(function () use ($document, &$restoredFoldersCount) {
            // Üst klasör(ler) silinmişse zincirleme geri yükle
            $currFolder = $document->folder;
            while ($currFolder) {
                if ($currFolder->trashed()) {
                    $currFolder->restore();
                    $restoredFoldersCount++;
                }
                $currFolder = $currFolder->parent_id
                    ? Folder::withTrashed()->find($currFolder->parent_id)
                    : null;
            }

            // Doküman numarası çakışması varsa yeni numara üret
            $conflictExists = Document::where('document_number', $document->document_number)
                ->where('id', '!=', $document->id)
                ->exists();

            if ($conflictExists && $document->folder_id) {
                $document->document_number = app(DocumentNumberService::class)->generateNextNumber($document->folder_id);
                $document->saveQuietly();
            }

            $document->restore();
        });

        return [
            'document_number'  => (string) $document->document_number,
            'title'            => (string) $document->title,
            'restored_folders' => $restoredFoldersCount,
        ];
    }

    private function restoreSingleFolder(int $id, Request $request): string
    {
        $folder = Folder::onlyTrashed()->findOrFail($id);

        DB::transaction(function () use ($folder, $request) {
            $currParent = $folder->parent_id ? Folder::withTrashed()->find($folder->parent_id) : null;
            while ($currParent) {
                if ($currParent->trashed()) {
                    $currParent->restore();
                }
                $currParent = $currParent->parent_id ? Folder::withTrashed()->find($currParent->parent_id) : null;
            }

            $folder->restore();

            AuditLog::create([
                'user_id'        => Auth::id(),
                'event'          => 'folder_restored',
                'auditable_type' => Folder::class,
                'auditable_id'   => $folder->id,
                'new_values'     => ['name' => $folder->name],
                'ip_address'     => $request->ip(),
                'user_agent'     => $request->userAgent(),
            ]);
        });

        return (string) $folder->name;
    }

    /**
     * @return array{document_number: string, title: string}
     */
    private function forceDeleteSingleDocument(int $id, string $reason, Request $request): array
    {
        $document = Document::onlyTrashed()
            ->with([
                'versions' => fn($vq) => $vq->withTrashed(),
                'attachments.versions',
            ])
            ->findOrFail($id);

        $docId = $document->id;
        $docNumber = (string) $document->document_number;
        $docTitle = (string) $document->title;
        $filePathsToDelete = [];

        foreach ($document->versions as $ver) {
            if (!empty($ver->file_path)) {
                $filePathsToDelete[] = $ver->file_path;
            }
        }

        foreach ($document->attachments as $att) {
            foreach ($att->versions as $attVer) {
                if (!empty($attVer->file_path)) {
                    $filePathsToDelete[] = $attVer->file_path;
                }
            }
        }

        DB::transaction(function () use ($document, $docId, $docNumber, $docTitle, $reason, $request) {
            DocumentEmbedding::where('document_id', $docId)->delete();
            DocumentApproval::withTrashed()->where('document_id', $docId)->forceDelete();
            DocumentExternalShare::where('document_id', $docId)->delete();
            DocumentReadLog::where('document_id', $docId)->delete();
            DocumentRelation::where('source_document_id', $docId)
                ->orWhere('target_document_id', $docId)
                ->delete();
            DocumentPhysicalMovement::where('document_id', $docId)->delete();
            DB::table('document_user_favorites')->where('document_id', $docId)->delete();

            foreach ($document->attachments as $att) {
                $att->versions()->delete();
                $att->delete();
            }

            $document->tags()->detach();
            $document->specificUsers()->detach();
            $document->notifiedUsers()->detach();
            $document->versions()->withTrashed()->forceDelete();

            // Not: AuditLog kayıtlarına kesinlikle dokunulmaz (ISO 27001 Immutability)
            $document->forceDelete();

            AuditLog::create([
                'user_id'        => Auth::id(),
                'event'          => 'document_force_deleted',
                'auditable_type' => Document::class,
                'auditable_id'   => $docId,
                'old_values'     => [
                    'document_number' => $docNumber,
                    'title'           => $docTitle,
                ],
                'new_values'     => [
                    'reason' => $reason,
                ],
                'ip_address'     => $request->ip(),
                'user_agent'     => $request->userAgent(),
            ]);
        });

        // Transaction başarıyla tamamlandıktan sonra fiziksel dosyaları diskten temizle
        foreach (array_unique($filePathsToDelete) as $path) {
            if (Storage::disk('local')->exists($path)) {
                Storage::disk('local')->delete($path);
            }
        }

        return [
            'document_number' => $docNumber,
            'title'           => $docTitle,
        ];
    }

    /**
     * @return array{deleted: bool, name: string, message: string}
     */
    private function forceDeleteSingleFolder(int $id, string $reason, Request $request): array
    {
        $folder = Folder::onlyTrashed()->findOrFail($id);

        $hasDocs = Document::withTrashed()->where('folder_id', $folder->id)->exists();
        $hasChildren = Folder::withTrashed()->where('parent_id', $folder->id)->exists();

        if ($hasDocs || $hasChildren) {
            return [
                'deleted' => false,
                'name'    => (string) $folder->name,
                'message' => 'Bu klasörün içinde hala belgeler veya alt klasörler bulunduğu için kalıcı olarak silinemez.',
            ];
        }

        $folderId = $folder->id;
        $folderName = (string) $folder->name;

        DB::transaction(function () use ($folder, $folderId, $folderName, $reason, $request) {
            DocumentExternalShare::where('folder_id', $folderId)->delete();
            $folder->departments()->detach();
            $folder->specificUsers()->detach();
            $folder->rolePermissions()->delete();
            $folder->forceDelete();

            AuditLog::create([
                'user_id'        => Auth::id(),
                'event'          => 'folder_force_deleted',
                'auditable_type' => Folder::class,
                'auditable_id'   => $folderId,
                'old_values'     => ['name' => $folderName],
                'new_values'     => ['reason' => $reason],
                'ip_address'     => $request->ip(),
                'user_agent'     => $request->userAgent(),
            ]);
        });

        return [
            'deleted' => true,
            'name'    => $folderName,
            'message' => '',
        ];
    }
}
