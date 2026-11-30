<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Document;
use App\Models\DocumentApproval;
use App\Models\DocumentEmbedding;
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
    protected function authorizeTrashAccess(): void
    {
        /** @var \App\Models\User $user */
        $user = Auth::user();
        $canRestore = false;
        $canForceDelete = false;

        try {
            $canRestore = $user->hasPermissionTo('document.restore');
        } catch (Exception $e) {
        }
        try {
            $canForceDelete = $user->hasPermissionTo('document.force_delete');
        } catch (Exception $e) {
        }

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
        try {
            return $user->hasPermissionTo('document.force_delete');
        } catch (Exception $e) {
            return false;
        }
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

                $extraMsg = $restoredFoldersCount > 0
                    ? " (Silinmiş olan {$restoredFoldersCount} üst klasör de otomatik geri yüklendi.)"
                    : '';

                return back()->with('success', "♻️ [{$document->document_number}] {$document->title} belgesi başarıyla geri yüklendi.{$extraMsg}");
            }

            if ($type === 'folder') {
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
                        'user_id' => Auth::id(),
                        'event' => 'folder_restored',
                        'auditable_type' => Folder::class,
                        'auditable_id' => $folder->id,
                        'new_values' => ['name' => $folder->name],
                        'ip_address' => $request->ip(),
                        'user_agent' => $request->userAgent(),
                    ]);
                });

                return back()->with('success', "♻️ '{$folder->name}' klasörü başarıyla geri yüklendi.");
            }

            abort(400, 'Geçersiz kayıt türü.');
        } catch (Exception $e) {
            return back()->with('error', 'Geri yükleme hatası: ' . $e->getMessage());
        }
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
            'force_delete_reason.min' => 'İmha gerekçesi en az 5 karakter olmalıdır.',
        ]);

        try {
            if ($type === 'document') {
                $document = Document::onlyTrashed()
                    ->with([
                        'versions' => fn($vq) => $vq->withTrashed(),
                        'attachments.versions',
                    ])
                    ->findOrFail($id);

                $docId = $document->id;
                $docNumber = $document->document_number;
                $docTitle = $document->title;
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

                DB::transaction(function () use ($document, $docId, $docNumber, $docTitle, $validated, $request) {
                    DocumentEmbedding::where('document_id', $docId)->delete();
                    DocumentApproval::withTrashed()->where('document_id', $docId)->forceDelete();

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
                        'user_id' => Auth::id(),
                        'event' => 'document_force_deleted',
                        'auditable_type' => Document::class,
                        'auditable_id' => $docId,
                        'old_values' => [
                            'document_number' => $docNumber,
                            'title' => $docTitle,
                        ],
                        'new_values' => [
                            'reason' => $validated['force_delete_reason'],
                        ],
                        'ip_address' => $request->ip(),
                        'user_agent' => $request->userAgent(),
                    ]);
                });

                // Transaction başarıyla tamamlandıktan sonra fiziksel dosyaları diskten temizle
                foreach (array_unique($filePathsToDelete) as $path) {
                    if (Storage::disk('local')->exists($path)) {
                        Storage::disk('local')->delete($path);
                    }
                }

                return back()->with('success', "🔥 [{$docNumber}] {$docTitle} belgesi ve diskteki fiziksel kopyaları kalıcı olarak imha edildi.");
            }

            if ($type === 'folder') {
                $folder = Folder::onlyTrashed()->findOrFail($id);

                $hasDocs = Document::withTrashed()->where('folder_id', $folder->id)->exists();
                $hasChildren = Folder::withTrashed()->where('parent_id', $folder->id)->exists();

                if ($hasDocs || $hasChildren) {
                    return back()->with('error', 'Bu klasörün içinde hala belgeler veya alt klasörler bulunduğu için kalıcı olarak silinemez.');
                }

                $folderId = $folder->id;
                $folderName = $folder->name;

                DB::transaction(function () use ($folder, $folderId, $folderName, $validated, $request) {
                    $folder->departments()->detach();
                    $folder->specificUsers()->detach();
                    $folder->rolePermissions()->delete();
                    $folder->forceDelete();

                    AuditLog::create([
                        'user_id' => Auth::id(),
                        'event' => 'folder_force_deleted',
                        'auditable_type' => Folder::class,
                        'auditable_id' => $folderId,
                        'old_values' => ['name' => $folderName],
                        'new_values' => ['reason' => $validated['force_delete_reason']],
                        'ip_address' => $request->ip(),
                        'user_agent' => $request->userAgent(),
                    ]);
                });

                return back()->with('success', "🔥 '{$folderName}' klasörü kalıcı olarak imha edildi.");
            }

            abort(400, 'Geçersiz kayıt türü.');
        } catch (Exception $e) {
            return back()->with('error', 'Kalıcı imha hatası: ' . $e->getMessage());
        }
    }
}
