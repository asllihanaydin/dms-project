<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Document;
use App\Models\DocumentAttachment;
use App\Models\DocumentExternalShare;
use App\Models\Folder;
use App\Services\DocumentStamperService;
use App\Services\SecurityWatermarkService;
use App\Services\UdfParserService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use ZipArchive;

class SharedFolderController extends Controller
{
    private function pinSessionKey(DocumentExternalShare $share): string
    {
        return 'shared_pin_verified_' . $share->id;
    }

    private function resolveShare(string $token): DocumentExternalShare
    {
        $share = DocumentExternalShare::with(['folder', 'creator'])
            ->where('token', $token)
            ->whereNotNull('folder_id')
            ->first();

        if (!$share || !$share->folder) {
            abort(404, 'Geçersiz veya kaldırılmış güvenli klasör paylaşım bağlantısı.');
        }

        return $share;
    }

    private function ensureShareAccessible(DocumentExternalShare $share, bool $checkViewLimit = false): void
    {
        if ($share->isRevoked()) {
            abort(403, 'Bu klasör paylaşım bağlantısı yetkili tarafından iptal edilmiştir.');
        }

        if ($share->isExpired()) {
            abort(403, 'Bu klasör paylaşım bağlantısının geçerlilik süresi dolmuştur.');
        }

        if ($checkViewLimit && $share->isViewLimitReached()) {
            abort(403, 'Bu klasör paylaşım bağlantısının maksimum görüntüleme limitine ulaşılmıştır.');
        }
    }

    private function getAllowedFolderIds(DocumentExternalShare $share): array
    {
        if (!$share->folder) {
            return [];
        }

        if (!$share->include_subfolders) {
            return [(int) $share->folder_id];
        }

        // Güvenlik: Yalnızca paylaşımı oluşturan kullanıcının görme yetkisi olan alt klasörler dahil edilir
        if ($share->creator) {
            return $share->folder->getVisibleSubtreeFolderIds($share->creator, true);
        }

        return [(int) $share->folder_id];
    }

    /**
     * Paylaşılan klasör kapsamında misafire açılabilir belge sorgusunu oluşturur:
     * - Yalnızca yetkili alt klasörler
     * - Reddedilmiş ve Çok Gizli Kasa (requires_vault) belgeleri HARİÇ
     * - Paylaşımı oluşturan kullanıcının görme yetkisi (authorizedForUser) ile sınırlı
     */
    private function shareableDocumentsQuery(DocumentExternalShare $share, array $allowedFolderIds)
    {
        $query = Document::whereIn('folder_id', $allowedFolderIds)
            ->whereNotIn('status', ['rejected'])
            ->where(function ($q) {
                $q->where('requires_vault', false)->orWhereNull('requires_vault');
            })
            ->whereHas('currentVersion');

        if ($share->creator) {
            $query->authorizedForUser($share->creator);
        }

        return $query;
    }

    /**
     * Klasör paylaşımı için PIN doğrulaması.
     */
    public function verifyPin(string $token, Request $request)
    {
        $share = $this->resolveShare($token);
        $this->ensureShareAccessible($share, true);

        $request->validate([
            'pin' => ['required', 'string', 'max:20'],
        ], [
            'pin.required' => 'Lütfen erişim PIN kodunu giriniz.',
        ]);

        if (!$share->verifyPin((string) $request->input('pin'))) {
            AuditLog::create([
                'user_id' => $share->created_by,
                'event' => 'guest_external_pin_failed',
                'auditable_type' => Folder::class,
                'auditable_id' => $share->folder_id,
                'new_values' => [
                    'accessed_by_email' => $share->email,
                    'share_id' => $share->id,
                ],
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            return back()->withErrors(['pin' => 'Girdiğiniz PIN kodu hatalı. Lütfen kontrol edip tekrar deneyin.']);
        }

        $request->session()->put($this->pinSessionKey($share), true);

        return redirect()->route('shared.folder.show', $token);
    }

    /**
     * Dış paydaş için klasör ve alt klasör ağacı görüntüleyici ekranı.
     */
    public function show(string $token, Request $request)
    {
        $share = $this->resolveShare($token);
        $isNavigatingSubfolder = $request->filled('sub') || $request->filled('q');
        $this->ensureShareAccessible($share, !$isNavigatingSubfolder);

        if ($share->hasPin() && !$request->session()->get($this->pinSessionKey($share), false)) {
            return view('folders.shared-pin', [
                'share' => $share,
                'folder' => $share->folder,
                'token' => $token,
            ]);
        }

        $rootFolder = $share->folder;
        $allowedFolderIds = $this->getAllowedFolderIds($share);

        $requestedSubId = $request->query('sub') ? (int) $request->query('sub') : (int) $rootFolder->id;
        if (!in_array($requestedSubId, $allowedFolderIds, true)) {
            abort(403, 'İstenen alt klasör bu paylaşım kapsamı dışındadır.');
        }

        $activeFolder = $requestedSubId === (int) $rootFolder->id
            ? $rootFolder
            : Folder::findOrFail($requestedSubId);

        // Paylaşım kökü → aktif alt klasör arası göreceli breadcrumb
        $relativeBreadcrumbs = collect();
        $cursor = $activeFolder;
        while ($cursor) {
            $relativeBreadcrumbs->prepend($cursor);
            if ((int) $cursor->id === (int) $rootFolder->id) {
                break;
            }
            $cursor = $cursor->parent;
        }

        $searchQuery = trim((string) $request->query('q', ''));

        // Alt klasörler (yalnızca include_subfolders aktifse ve paylaşan kişinin yetkili olduğu alt klasörler)
        $subfolders = $share->include_subfolders
            ? $activeFolder->children()
                ->whereIn('id', $allowedFolderIds)
                ->withCount('children')
                ->orderBy('name')
                ->get()
            : collect();

        // Arama varsa tüm paylaşılan yetkili ağaçta ara; yoksa aktif klasörün yetkili belgelerini listele
        $documentsQuery = $this->shareableDocumentsQuery($share, $allowedFolderIds)
            ->with(['currentVersion', 'versions', 'documentType', 'attachments.currentVersion', 'folder']);

        if ($searchQuery !== '') {
            $documentsQuery->where(function ($q) use ($searchQuery) {
                $q->where('title', 'like', '%' . $searchQuery . '%')
                    ->orWhere('document_number', 'like', '%' . $searchQuery . '%');
            });
        } else {
            $documentsQuery->where('folder_id', $activeFolder->id);
        }

        $documents = $documentsQuery->latest()->get();

        // Toplam istatistikler
        $totalSubfolderCount = max(0, count($allowedFolderIds) - 1);
        $totalDocumentCount = $this->shareableDocumentsQuery($share, $allowedFolderIds)->count();

        // Erişim sayacı: Kök açılışta view_count artır, alt klasör geçişinde yalnızca son erişim bilgisini tazele
        if (!$isNavigatingSubfolder) {
            DocumentExternalShare::where('id', $share->id)->update([
                'view_count' => $share->view_count + 1,
                'last_accessed_at' => now(),
                'last_accessed_ip' => $request->ip(),
            ]);
            $share->view_count++;

            AuditLog::create([
                'user_id' => $share->created_by,
                'event' => 'guest_external_folder_view',
                'auditable_type' => Folder::class,
                'auditable_id' => $rootFolder->id,
                'new_values' => [
                    'accessed_by_email' => $share->email,
                    'share_id' => $share->id,
                    'view_count' => $share->view_count,
                ],
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);
        } else {
            DocumentExternalShare::where('id', $share->id)->update([
                'last_accessed_at' => now(),
                'last_accessed_ip' => $request->ip(),
            ]);
        }

        return view('folders.shared-view', compact(
            'share',
            'token',
            'rootFolder',
            'activeFolder',
            'relativeBreadcrumbs',
            'subfolders',
            'documents',
            'searchQuery',
            'totalSubfolderCount',
            'totalDocumentCount'
        ));
    }

    /**
     * Paylaşılan klasör içindeki tekil bir belgeyi önizler veya indirir.
     */
    public function documentStream(
        string $token,
        Document $document,
        Request $request,
        SecurityWatermarkService $watermarkService,
        DocumentStamperService $stamperService,
        UdfParserService $udfParser
    ) {
        $share = $this->resolveShare($token);
        $this->ensureShareAccessible($share, false);

        if ($share->hasPin() && !$request->session()->get($this->pinSessionKey($share), false)) {
            return redirect()->route('shared.folder.show', $token);
        }

        $allowedFolderIds = $this->getAllowedFolderIds($share);
        $isAllowedDoc = $this->shareableDocumentsQuery($share, $allowedFolderIds)
            ->where('id', $document->id)
            ->exists();
        if (!$isAllowedDoc) {
            abort(403, 'Bu belge paylaşılan klasör kapsamı dışındadır veya kasa koruması altındadır.');
        }

        $versionId = $request->query('v');
        $version = $versionId
            ? $document->versions()->where('id', $versionId)->firstOrFail()
            : $document->currentVersion;

        $secureStorage = app(\App\Services\SecureStorageService::class);
        if (!$version || !$secureStorage->exists($version->file_path)) {
            abort(404, 'Fiziksel dosya sunucuda bulunamadı.');
        }

        $relativePath = (string) $version->file_path;
        $extension = pathinfo($relativePath, PATHINFO_EXTENSION);
        $mimeType = $secureStorage->resolveMimeType($relativePath, $version->mime_type, $version->original_file_name);
        $downloadName = $version->original_file_name ?? ($document->document_number . '_v' . $version->version_number . '.' . $extension);

        $isHtml = $mimeType === 'text/html' || in_array(strtolower($extension), ['html', 'htm'], true);
        $isForceDownloadFormat = $isHtml || in_array(strtolower($extension), ['xml', 'eml', 'msg'], true);
        $uploadSecurity = app(\App\Services\UploadFileSecurityService::class);
        $isVideo = $uploadSecurity->isVideoExtension((string) $extension) || str_starts_with((string) $mimeType, 'video/');
        $streamMime = $isVideo ? $uploadSecurity->resolveCanonicalVideoMime((string) $extension, (string) $mimeType) : (string) $mimeType;
        $isUdf = $udfParser->isUdfFile($version->file_path, $version->original_file_name, $version->mime_type);
        $isInlinePreview = $request->boolean('preview') && !$isForceDownloadFormat;
        $isDownload = !$isInlinePreview && ($request->boolean('download') || $isForceDownloadFormat || (!str_contains((string) $mimeType, 'pdf') && !str_starts_with((string) $mimeType, 'image/') && !$isVideo && !$isUdf));
        $disposition = $isDownload ? 'attachment' : 'inline';

        if ($isDownload) {
            DocumentExternalShare::where('id', $share->id)->update([
                'download_count' => $share->download_count + 1,
                'last_accessed_at' => now(),
                'last_accessed_ip' => $request->ip(),
            ]);

            AuditLog::create([
                'user_id' => $share->created_by,
                'event' => 'guest_external_download',
                'auditable_type' => Document::class,
                'auditable_id' => $document->id,
                'new_values' => [
                    'accessed_by_email' => $share->email,
                    'share_id' => $share->id,
                    'folder_share_id' => $share->folder_id,
                    'version' => $version->version_number,
                ],
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);
        }

        // UYAP (.udf)
        if ($isUdf) {
            if ($isDownload) {
                $udfName = preg_replace('/\.[^.]+$/', '', $downloadName) . '.udf';
                return $secureStorage->downloadResponse($relativePath, $udfName, [
                    'X-Content-Type-Options' => 'nosniff',
                    'Content-Type' => UdfParserService::MIME_TYPE,
                ], $request);
            }
            try {
                $udfPdfBinary = $secureStorage->withDecryptedTempFile(
                    $relativePath,
                    fn (string $decryptedUdfPath) => $udfParser->renderAsPdf($decryptedUdfPath, $document),
                    'udf'
                );
                $pdfName = preg_replace('/\.[^.]+$/', '', $downloadName) . '.pdf';

                if ($document->privacy_level === 'strictly_confidential') {
                    $tmpUdf = tempnam(sys_get_temp_dir(), 'dms_fudf_');
                    try {
                        file_put_contents($tmpUdf, $udfPdfBinary);
                        $wm = sprintf('Dış Erişim: %s - IP: %s - Tarih: %s', $share->email, $request->ip(), now()->format('d.m.Y H:i'));
                        $udfPdfBinary = $watermarkService->applyWatermark($tmpUdf, 'application/pdf', $wm);
                    } finally {
                        if ($tmpUdf && file_exists($tmpUdf)) {
                            @unlink($tmpUdf);
                        }
                    }
                }

                return response($udfPdfBinary)
                    ->header('Content-Type', 'application/pdf')
                    ->header('X-Content-Type-Options', 'nosniff')
                    ->header('Content-Disposition', 'inline; filename="' . $pdfName . '"');
            } catch (\Exception $e) {
                Log::error('Klasör Dış Paylaşım UYAP Önizleme Hatası: ' . $e->getMessage(), ['document_id' => $document->id]);
            }
        }

        // PDF ISO Antet Basımı (Orijinal Belge Koruma Aktifse Atlanır)
        $stampedPdfBinary = null;
        if ($mimeType === 'application/pdf' && !$document->shouldSkipIsoStamp()) {
            try {
                $document->setRelation('currentVersion', $version);
                $stampedPdfBinary = $stamperService->stampPdf($document);
            } catch (\Exception $e) {
                Log::error('Klasör Dış Paylaşım PDF Antet Hatası: ' . $e->getMessage(), ['document_id' => $document->id]);
            }
        }

        // DLP Dinamik Filigran
        if ($document->privacy_level === 'strictly_confidential') {
            $supportedMimes = ['application/pdf', 'image/jpeg', 'image/png', 'text/html'];
            if (in_array($mimeType, $supportedMimes, true)) {
                $tmpPath = null;
                try {
                    $wm = sprintf('Dış Erişim: %s - IP: %s - Tarih: %s', $share->email, $request->ip(), now()->format('d.m.Y H:i'));
                    if ($stampedPdfBinary !== null) {
                        $tmpPath = tempnam(sys_get_temp_dir(), 'dms_fstamp_');
                        file_put_contents($tmpPath, $stampedPdfBinary);
                        $content = $watermarkService->applyWatermark($tmpPath, $mimeType, $wm);
                    } else {
                        $content = $secureStorage->withDecryptedTempFile(
                            $relativePath,
                            fn (string $decryptedPath) => $watermarkService->applyWatermark($decryptedPath, $mimeType, $wm),
                            $extension
                        );
                    }

                    return response($content)
                        ->header('Content-Type', $isHtml ? 'application/octet-stream' : $mimeType)
                        ->header('X-Content-Type-Options', 'nosniff')
                        ->header('Content-Disposition', $disposition . '; filename="' . $downloadName . '"');
                } catch (\Exception $e) {
                    Log::error('Klasör Dış Paylaşım DLP Hatası: ' . $e->getMessage());
                    abort(500, 'Güvenlik protokolü (Filigranlama) başarısız oldu.');
                } finally {
                    if ($tmpPath && file_exists($tmpPath)) {
                        @unlink($tmpPath);
                    }
                }
            }
        }

        if ($stampedPdfBinary !== null) {
            return response($stampedPdfBinary)
                ->header('Content-Type', 'application/pdf')
                ->header('X-Content-Type-Options', 'nosniff')
                ->header('Content-Disposition', $disposition . '; filename="' . $downloadName . '"');
        }

        if ($isDownload) {
            return $secureStorage->downloadResponse(
                $relativePath,
                $downloadName,
                [
                    'X-Content-Type-Options' => 'nosniff',
                    'Content-Type' => $isHtml ? 'application/octet-stream' : $streamMime,
                ],
                $request
            );
        }

        $inlineHeaders = [
            'Content-Type' => $streamMime,
            'Accept-Ranges' => 'bytes',
            'X-Content-Type-Options' => 'nosniff',
        ];
        if ($isVideo) {
            $inlineHeaders['Content-Security-Policy'] = "default-src 'none'; media-src 'self'; style-src 'unsafe-inline'; script-src 'none'; object-src 'none'";
            $inlineHeaders['Cross-Origin-Resource-Policy'] = 'same-origin';
        }

        return $secureStorage->streamResponse($relativePath, $request, $inlineHeaders, false, $downloadName);
    }

    /**
     * Paylaşılan klasördeki bir belgenin ek dosyasını indirir.
     */
    public function downloadAttachment(string $token, Document $document, int $attachmentId, Request $request)
    {
        $share = $this->resolveShare($token);
        $this->ensureShareAccessible($share, false);

        if ($share->hasPin() && !$request->session()->get($this->pinSessionKey($share), false)) {
            return redirect()->route('shared.folder.show', $token);
        }

        $allowedFolderIds = $this->getAllowedFolderIds($share);
        $isAllowedDoc = $this->shareableDocumentsQuery($share, $allowedFolderIds)
            ->where('id', $document->id)
            ->exists();
        if (!$isAllowedDoc) {
            abort(403, 'Bu belge paylaşılan klasör kapsamı dışındadır veya kasa koruması altındadır.');
        }

        $attachment = DocumentAttachment::with('currentVersion')
            ->where('id', $attachmentId)
            ->where('document_id', $document->id)
            ->firstOrFail();

        $secureStorage = app(\App\Services\SecureStorageService::class);
        $currentVersion = $attachment->currentVersion;
        if (!$currentVersion || !$secureStorage->exists($currentVersion->file_path)) {
            abort(404, 'Ek belge dosyası sunucuda bulunamadı.');
        }

        DocumentExternalShare::where('id', $share->id)->update([
            'download_count' => $share->download_count + 1,
            'last_accessed_at' => now(),
            'last_accessed_ip' => $request->ip(),
        ]);

        AuditLog::create([
            'user_id' => $share->created_by,
            'event' => 'guest_external_attachment_download',
            'auditable_type' => Document::class,
            'auditable_id' => $document->id,
            'new_values' => [
                'accessed_by_email' => $share->email,
                'share_id' => $share->id,
                'attachment_id' => $attachment->id,
                'attachment_title' => $attachment->title,
            ],
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        $attMime = $secureStorage->resolveMimeType($currentVersion->file_path, $currentVersion->mime_type, $currentVersion->original_name);

        return $secureStorage->downloadResponse(
            $currentVersion->file_path,
            $currentVersion->original_name ?? $attachment->title,
            [
                'X-Content-Type-Options' => 'nosniff',
                'Content-Type' => $attMime,
            ],
            $request
        );
    }

    /**
     * Paylaşılan klasörün tamamını (alt klasör hiyerarşisini koruyarak) tek ZIP olarak indirir.
     */
    public function downloadZip(
        string $token,
        Request $request,
        DocumentStamperService $stamperService,
        SecurityWatermarkService $watermarkService,
        UdfParserService $udfParser
    ) {
        $share = $this->resolveShare($token);
        $this->ensureShareAccessible($share, false);

        if ($share->hasPin() && !$request->session()->get($this->pinSessionKey($share), false)) {
            return redirect()->route('shared.folder.show', $token);
        }

        if (!class_exists(ZipArchive::class)) {
            abort(500, 'Sunucuda ZIP arşivleme eklentisi aktif değil.');
        }

        $rootFolder = $share->folder;
        $allowedFolderIds = $this->getAllowedFolderIds($share);

        // Her klasör ID'si için köke göre göreceli yol haritası oluştur
        $foldersMap = Folder::whereIn('id', $allowedFolderIds)->get()->keyBy('id');
        $relativePathForFolder = function (int $folderId) use ($foldersMap, $rootFolder): string {
            $segments = [];
            $curr = $foldersMap->get($folderId);
            $guard = 0;
            while ($curr && $guard < 25) {
                $guard++;
                if ((int) $curr->id === (int) $rootFolder->id) {
                    break;
                }
                array_unshift($segments, Str::slug($curr->name) ?: ('klasor_' . $curr->id));
                $curr = $curr->parent_id ? $foldersMap->get($curr->parent_id) : null;
            }
            return implode('/', $segments);
        };

        $documents = $this->shareableDocumentsQuery($share, $allowedFolderIds)
            ->with(['currentVersion'])
            ->limit(100)
            ->get();

        if ($documents->isEmpty()) {
            return back()->with('warning', 'Bu klasörde indirilebilecek belge bulunmuyor.');
        }

        $zipPath = tempnam(sys_get_temp_dir(), 'dms_fzip_');
        @unlink($zipPath);
        $zipPath .= '.zip';

        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            abort(500, 'ZIP arşivi oluşturulamadı.');
        }

        $secureStorage = app(\App\Services\SecureStorageService::class);
        $addedCount = 0;
        $usedPaths = [];
        $decryptedZipTemps = [];

        try {
            foreach ($documents as $doc) {
                $version = $doc->currentVersion;
                if (!$version || !$secureStorage->exists($version->file_path)) {
                    continue;
                }

                $relativePath = (string) $version->file_path;
                $mimeType = $secureStorage->resolveMimeType($relativePath, $version->mime_type, $version->original_file_name);
                $ext = pathinfo($relativePath, PATHINFO_EXTENSION);
                $isUdf = $udfParser->isUdfFile($version->file_path, $version->original_file_name, $version->mime_type);
                if ($isUdf) {
                    $ext = 'udf';
                } elseif (empty($ext) && !empty($version->original_file_name)) {
                    $ext = pathinfo($version->original_file_name, PATHINFO_EXTENSION);
                }

                $subDir = $relativePathForFolder((int) $doc->folder_id);
                $baseName = trim((string) ($doc->document_number ?: ('DOC-' . $doc->id)))
                    . '_v' . $version->version_number
                    . '_' . Str::limit(Str::slug($doc->title ?: 'belge'), 55, '');
                $fileName = $ext ? ($baseName . '.' . $ext) : $baseName;
                $zipEntry = $subDir !== '' ? ($subDir . '/' . $fileName) : $fileName;

                $uniqueEntry = $zipEntry;
                $counter = 2;
                while (isset($usedPaths[strtolower($uniqueEntry)])) {
                    $altName = $ext ? ($baseName . '_' . $counter . '.' . $ext) : ($baseName . '_' . $counter);
                    $uniqueEntry = $subDir !== '' ? ($subDir . '/' . $altName) : $altName;
                    $counter++;
                }
                $usedPaths[strtolower($uniqueEntry)] = true;

                $binary = null;
                if (!$isUdf && $mimeType === 'application/pdf' && !$doc->shouldSkipIsoStamp()) {
                    try {
                        $doc->setRelation('currentVersion', $version);
                        $binary = $stamperService->stampPdf($doc);
                    } catch (\Exception $e) {
                        Log::warning('Klasör ZIP PDF Damgalama Hatası: ' . $e->getMessage(), ['document_id' => $doc->id]);
                    }
                }

                if (!$isUdf && $doc->privacy_level === 'strictly_confidential') {
                    $supported = ['application/pdf', 'image/jpeg', 'image/png', 'text/html'];
                    if (in_array($mimeType, $supported, true)) {
                        $tmp = null;
                        try {
                            $wm = sprintf('Dış Erişim: %s - IP: %s - Tarih: %s', $share->email, $request->ip(), now()->format('d.m.Y H:i'));
                            if ($binary !== null) {
                                $tmp = tempnam(sys_get_temp_dir(), 'dms_fzip_dlp_');
                                file_put_contents($tmp, $binary);
                                $binary = $watermarkService->applyWatermark($tmp, $mimeType, $wm);
                            } else {
                                $binary = $secureStorage->withDecryptedTempFile(
                                    $relativePath,
                                    fn (string $decryptedPath) => $watermarkService->applyWatermark($decryptedPath, $mimeType, $wm),
                                    $ext
                                );
                            }
                        } catch (\Exception $e) {
                            Log::error('Klasör ZIP DLP Filigran Hatası (atlandı): ' . $e->getMessage(), ['document_id' => $doc->id]);
                            continue;
                        } finally {
                            if ($tmp && file_exists($tmp)) {
                                @unlink($tmp);
                            }
                        }
                    }
                }

                if ($binary !== null) {
                    $zip->addFromString($uniqueEntry, $binary);
                } elseif ($secureStorage->isEncrypted($relativePath)) {
                    $decTemp = $secureStorage->resolveTempDirectory() . DIRECTORY_SEPARATOR . 'dms_fzip_' . bin2hex(random_bytes(10)) . ($ext ? ('.' . $ext) : '.tmp');
                    $secureStorage->decryptToPath($relativePath, $decTemp);
                    $decryptedZipTemps[] = $decTemp;
                    $zip->addFile($decTemp, $uniqueEntry);
                } else {
                    $zip->addFile($secureStorage->absolutePath($relativePath), $uniqueEntry);
                }
                $addedCount++;
            }
        } finally {
            $zip->close();
            foreach ($decryptedZipTemps as $decTmp) {
                if (is_file($decTmp)) {
                    @unlink($decTmp);
                }
            }
        }

        if ($addedCount === 0) {
            if (file_exists($zipPath)) {
                @unlink($zipPath);
            }
            abort(404, 'İndirilebilir dosya bulunamadı.');
        }

        DocumentExternalShare::where('id', $share->id)->update([
            'download_count' => $share->download_count + 1,
            'last_accessed_at' => now(),
            'last_accessed_ip' => $request->ip(),
        ]);

        AuditLog::create([
            'user_id' => $share->created_by,
            'event' => 'guest_external_folder_zip_download',
            'auditable_type' => Folder::class,
            'auditable_id' => $rootFolder->id,
            'new_values' => [
                'accessed_by_email' => $share->email,
                'share_id' => $share->id,
                'document_count' => $addedCount,
            ],
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        $zipFilename = Str::slug($rootFolder->name ?: 'klasor') . '_' . now()->format('Ymd_His') . '.zip';

        return response()->download($zipPath, $zipFilename, [
            'Content-Type' => 'application/zip',
            'X-Content-Type-Options' => 'nosniff',
        ])->deleteFileAfterSend(true);
    }
}
