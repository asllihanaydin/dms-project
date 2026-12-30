<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Document;
use App\Models\Folder;
use App\Models\Tag;
use App\Services\DocumentService;
use App\Services\DocumentStamperService;
use App\Services\SecurityWatermarkService;
use App\Services\UdfParserService;
use App\Services\VaultService;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use setasign\Fpdi\Tcpdf\Fpdi;
use ZipArchive;

class DocumentBulkActionController extends Controller
{
    /**
     * Seçilen belgeleri tek bir ZIP arşivi olarak indirir.
     * Güvenlik: Her belge için view yetkisi, Vault (Kasa) kilit durumu,
     * ISO antet basımı (PDF) ve DLP dinamik filigranı uygulanır.
     */
    public function downloadZip(
        Request $request,
        DocumentStamperService $stamperService,
        SecurityWatermarkService $watermarkService,
        VaultService $vaultService,
        UdfParserService $udfParser
    ) {
        $validated = $request->validate([
            'document_ids' => 'required|array|min:1|max:50',
            'document_ids.*' => 'integer|distinct',
        ], [
            'document_ids.required' => 'ZIP indirme işlemi için en az bir belge seçmelisiniz.',
            'document_ids.max' => 'Tek seferde en fazla 50 belge ZIP olarak indirilebilir.',
        ]);

        if (!class_exists(ZipArchive::class)) {
            return back()->with('error', 'Sunucuda ZIP arşivleme eklentisi (php-zip) aktif değil.');
        }

        $documents = Document::with(['currentVersion', 'versions', 'documentType'])
            ->whereIn('id', $validated['document_ids'])
            ->get();

        if ($documents->isEmpty()) {
            return back()->with('error', 'Seçilen belgeler bulunamadı.');
        }

        $zipPath = tempnam(sys_get_temp_dir(), 'dms_bulk_zip_');
        if ($zipPath === false) {
            return back()->with('error', 'Geçici arşiv dosyası oluşturulamadı.');
        }

        // Windows'ta ZipArchive için .zip uzantılı benzersiz dosya yolu oluştur
        @unlink($zipPath);
        $zipPath .= '.zip';

        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            return back()->with('error', 'ZIP arşivi başlatılamadı.');
        }

        $secureStorage = app(\App\Services\SecureStorageService::class);
        $user = Auth::user();
        $vaultUnlocked = $vaultService->isVaultUnlocked();
        $addedCount = 0;
        $skippedVault = 0;
        $skippedUnauthorized = 0;
        $skippedMissing = 0;
        $usedNames = [];
        $decryptedZipTemps = [];

        try {
            foreach ($documents as $document) {
                if (!Gate::allows('view', $document)) {
                    $skippedUnauthorized++;
                    continue;
                }

                // Çok Gizli Kasa (Vault) korumalı belgeler kasa açılmadan toplu ZIP içine alınamaz
                if ($document->requires_vault && !$vaultUnlocked) {
                    $skippedVault++;
                    continue;
                }

                $version = $document->currentVersion;
                if (!$version && Gate::allows('viewPendingVersion', $document)) {
                    $version = $document->versions->sortByDesc('id')->first();
                }

                if (!$version || !$secureStorage->exists($version->file_path)) {
                    $skippedMissing++;
                    continue;
                }

                $relativePath = (string) $version->file_path;
                $mimeType = $secureStorage->resolveMimeType($relativePath, $version->mime_type, $version->original_file_name);
                $extension = pathinfo($relativePath, PATHINFO_EXTENSION);

                $isUdf = $udfParser->isUdfFile($version->file_path, $version->original_file_name, $version->mime_type);
                if ($isUdf) {
                    $extension = 'udf';
                } elseif (empty($extension) && !empty($version->original_file_name)) {
                    $extension = pathinfo($version->original_file_name, PATHINFO_EXTENSION);
                }

                $baseName = trim((string) ($document->document_number ?: ('DOC-' . $document->id)))
                    . '_v' . $version->version_number
                    . '_' . Str::limit(Str::slug($document->title ?: 'belge'), 60, '');
                $entryName = $extension ? ($baseName . '.' . $extension) : $baseName;

                // ZIP içinde aynı isimli dosya çakışmasını önle
                $uniqueName = $entryName;
                $counter = 2;
                while (isset($usedNames[strtolower($uniqueName)])) {
                    $uniqueName = $extension
                        ? ($baseName . '_' . $counter . '.' . $extension)
                        : ($baseName . '_' . $counter);
                    $counter++;
                }
                $usedNames[strtolower($uniqueName)] = true;

                // PDF ise on-the-fly ISO antet basımı uygula (Orijinal Belge Koruma Aktifse Atlanır)
                $binaryContent = null;
                if (!$isUdf && $mimeType === 'application/pdf' && !$document->shouldSkipIsoStamp()) {
                    try {
                        $document->setRelation('currentVersion', $version);
                        $binaryContent = $stamperService->stampPdf($document);
                    } catch (Exception $e) {
                        Log::warning('Toplu ZIP PDF Damgalama Hatası: ' . $e->getMessage(), ['document_id' => $document->id]);
                    }
                }

                // Çok Gizli (strictly_confidential) belgelerde DLP dinamik filigran zorunluluğu
                if (!$isUdf && $document->privacy_level === 'strictly_confidential') {
                    $supportedWatermarkMimes = ['application/pdf', 'image/jpeg', 'image/png', 'text/html'];
                    if (in_array($mimeType, $supportedWatermarkMimes, true)) {
                        $tmpPath = null;
                        try {
                            $watermarkText = sprintf(
                                'Erişim: %s - IP: %s - Tarih: %s',
                                $user->name,
                                $request->ip(),
                                now()->format('d.m.Y H:i')
                            );
                            if ($binaryContent !== null) {
                                $tmpPath = tempnam(sys_get_temp_dir(), 'dms_zip_dlp_');
                                file_put_contents($tmpPath, $binaryContent);
                                $binaryContent = $watermarkService->applyWatermark($tmpPath, $mimeType, $watermarkText);
                            } else {
                                $binaryContent = $secureStorage->withDecryptedTempFile(
                                    $relativePath,
                                    fn (string $decryptedPath) => $watermarkService->applyWatermark($decryptedPath, $mimeType, $watermarkText),
                                    $extension
                                );
                            }
                        } catch (Exception $e) {
                            Log::error('Toplu ZIP DLP Filigran Hatası (Dosya atlandı): ' . $e->getMessage(), ['document_id' => $document->id]);
                            $skippedUnauthorized++;
                            continue;
                        } finally {
                            if ($tmpPath && file_exists($tmpPath)) {
                                @unlink($tmpPath);
                            }
                        }
                    }
                }

                if ($binaryContent !== null) {
                    $zip->addFromString($uniqueName, $binaryContent);
                } elseif ($secureStorage->isEncrypted($relativePath)) {
                    $decTemp = $secureStorage->resolveTempDirectory() . DIRECTORY_SEPARATOR . 'dms_bzip_' . bin2hex(random_bytes(10)) . ($extension ? ('.' . $extension) : '.tmp');
                    $secureStorage->decryptToPath($relativePath, $decTemp);
                    $decryptedZipTemps[] = $decTemp;
                    $zip->addFile($decTemp, $uniqueName);
                } else {
                    $zip->addFile($secureStorage->absolutePath($relativePath), $uniqueName);
                }

                AuditLog::create([
                    'user_id' => $user->id,
                    'event' => 'downloaded',
                    'auditable_type' => Document::class,
                    'auditable_id' => $document->id,
                    'new_values' => [
                        'version' => $version->version_number,
                        'bulk_zip' => true,
                    ],
                    'ip_address' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                ]);

                $addedCount++;
            }

            // Eğer bazı belgeler güvenlik/kasa nedeniyle atlandıysa ZIP içine bilgi notu ekle
            if ($addedCount > 0 && ($skippedVault > 0 || $skippedUnauthorized > 0 || $skippedMissing > 0)) {
                $notes = ["KÖKSAN DMS - Toplu İndirme Özet Raporu", str_repeat('-', 45)];
                $notes[] = "Oluşturulma Tarihi: " . now()->format('d.m.Y H:i:s');
                $notes[] = "İndiren Kullanıcı: " . $user->name;
                $notes[] = "Arşive Eklenen Belge Sayısı: {$addedCount}";
                if ($skippedVault > 0) {
                    $notes[] = "Atlanan (Kasa Şifresi Gerektiren): {$skippedVault} adet — Bu belgeleri önce Kasa şifrenizi doğrulayarak indiriniz.";
                }
                if ($skippedUnauthorized > 0) {
                    $notes[] = "Atlanan (Yetki / Güvenlik Kısıtlaması): {$skippedUnauthorized} adet";
                }
                if ($skippedMissing > 0) {
                    $notes[] = "Atlanan (Fiziksel Dosyası Bulunamayan): {$skippedMissing} adet";
                }
                $zip->addFromString('_INDIRME_OZETI.txt', implode(PHP_EOL, $notes));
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

            if ($skippedVault > 0) {
                return back()->with('warning', 'Seçilen belgeler Çok Gizli Kasa koruması altında. Toplu indirebilmek için önce Kasa şifrenizi doğrulamanız gerekir.');
            }

            return back()->with('error', 'Seçilen belgelerden indirilebilir veya yetkili olduğunuz bir dosya bulunamadı.');
        }

        $downloadName = 'koksan_dms_belgeler_' . now()->format('Ymd_His') . '.zip';

        return response()->download($zipPath, $downloadName, [
            'Content-Type' => 'application/zip',
            'X-Content-Type-Options' => 'nosniff',
        ])->deleteFileAfterSend(true);
    }

    /**
     * Seçilen belgeleri kurum içinde güvenli şekilde TEK PDF dosyasında birleştirir (Paketler).
     * PDF, Görsel (JPG/PNG/WEBP), Word (.docx), Excel (.xlsx), CSV, TXT ve UYAP (.udf) dosyalarını destekler.
     * Güvenlik: Yetki (view), Kasa (Vault), Orijinal Belge Koruma (skip_iso_stamp) ve DLP filigranı tam uygulanır.
     */
    public function mergePdf(
        Request $request,
        DocumentStamperService $stamperService,
        SecurityWatermarkService $watermarkService,
        VaultService $vaultService,
        UdfParserService $udfParser
    ) {
        $validated = $request->validate([
            'document_ids' => 'required|array|min:1|max:50',
            'document_ids.*' => 'integer|distinct',
        ], [
            'document_ids.required' => 'Tek PDF birleştirme için en az bir belge seçmelisiniz.',
            'document_ids.max' => 'Tek seferde en fazla 50 belge tek PDF olarak birleştirilebilir.',
        ]);

        $orderedIds = array_map('intval', $validated['document_ids']);
        $documentsById = Document::with(['currentVersion', 'versions', 'documentType'])
            ->whereIn('id', $orderedIds)
            ->get()
            ->keyBy('id');

        if ($documentsById->isEmpty()) {
            return back()->with('error', 'Seçilen belgeler bulunamadı.');
        }

        $user = Auth::user();
        $vaultUnlocked = $vaultService->isVaultUnlocked();

        $merger = new Fpdi();
        $merger->setPrintHeader(false);
        $merger->setPrintFooter(false);
        $merger->SetAutoPageBreak(false, 0);
        $merger->SetCreator('KOKSAN DMS');
        $merger->SetTitle('KÖKSAN DMS Birleşik Belge Paketi (' . now()->format('d.m.Y H:i') . ')');

        $mergedDocIds = [];
        $totalPages = 0;
        $skippedVault = 0;
        $skippedUnsupported = 0;
        $tempFilesToClean = [];

        try {
            foreach ($orderedIds as $docId) {
                /** @var Document|null $document */
                $document = $documentsById->get($docId);
                if (!$document) {
                    continue;
                }

                if (!Gate::allows('view', $document)) {
                    continue;
                }

                if ($document->requires_vault && !$vaultUnlocked) {
                    $skippedVault++;
                    continue;
                }

                $version = $document->currentVersion;
                if (!$version && Gate::allows('viewPendingVersion', $document)) {
                    $version = $document->versions->sortByDesc('id')->first();
                }

                $secureStorage = app(\App\Services\SecureStorageService::class);
                if (!$version || !$secureStorage->exists($version->file_path)) {
                    continue;
                }

                $relativePath = (string) $version->file_path;
                $mimeType = $secureStorage->resolveMimeType($relativePath, $version->mime_type, $version->original_file_name);
                $ext = strtolower(pathinfo((string) ($version->original_file_name ?: $version->file_path), PATHINFO_EXTENSION));
                $isUdf = $udfParser->isUdfFile($version->file_path, $version->original_file_name, $version->mime_type);
                $isImage = str_starts_with($mimeType, 'image/') || in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true);

                // Şifreli kaynak dosya ise işlem boyunca geçici çözülmüş kopya oluştur (finally bloğunda silinir)
                if ($secureStorage->isEncrypted($relativePath)) {
                    $physicalPath = $secureStorage->resolveTempDirectory() . DIRECTORY_SEPARATOR . 'dms_mrg_src_' . bin2hex(random_bytes(10)) . ($ext ? ('.' . $ext) : '.tmp');
                    $secureStorage->decryptToPath($relativePath, $physicalPath);
                    $tempFilesToClean[] = $physicalPath;
                } else {
                    $physicalPath = $secureStorage->absolutePath($relativePath);
                }

                $sourcePdfPath = null;
                $docPdfBinary = null;

                try {
                    $document->setRelation('currentVersion', $version);

                    if ($isUdf) {
                        $docPdfBinary = $udfParser->renderAsPdf($physicalPath, $document);
                    } elseif ($mimeType === 'application/pdf' || $ext === 'pdf') {
                        if ($document->shouldSkipIsoStamp()) {
                            $sourcePdfPath = $physicalPath;
                        } else {
                            try {
                                $docPdfBinary = $stamperService->stampPdf($document);
                            } catch (Exception $e) {
                                Log::warning('PDF Birleştirme damgalama atlandı, ham PDF kullanılıyor: ' . $e->getMessage(), ['document_id' => $document->id]);
                                $sourcePdfPath = $physicalPath;
                            }
                        }
                    } elseif ($isImage && $document->shouldSkipIsoStamp()) {
                        // Orijinal görseli ISO anteti basmadan temiz A4 sayfası olarak PDF'e çevir
                        $imgInfo = @getimagesize($physicalPath);
                        $imgW = $imgInfo ? (int) $imgInfo[0] : 800;
                        $imgH = $imgInfo ? (int) $imgInfo[1] : 600;
                        $orient = ($imgW > $imgH * 1.15) ? 'L' : 'P';

                        $imgPdf = new Fpdi($orient, 'mm', 'A4', true, 'UTF-8', false);
                        $imgPdf->setPrintHeader(false);
                        $imgPdf->setPrintFooter(false);
                        $imgPdf->SetAutoPageBreak(false, 0);
                        $imgPdf->AddPage($orient, 'A4');
                        $imgPdf->Image($physicalPath, 10, 10, $imgPdf->getPageWidth() - 20, $imgPdf->getPageHeight() - 20, '', '', '', false, 300, '', false, false, 0, 'CM', false, false);
                        $docPdfBinary = $imgPdf->Output('', 'S');
                    } elseif ($stamperService->supportsControlledPdf($mimeType, $physicalPath)) {
                        $docPdfBinary = $stamperService->renderControlledPdf($document);
                    } else {
                        $skippedUnsupported++;
                        continue;
                    }

                    // Binary üretildiyse geçici PDF dosyasına yaz
                    if ($docPdfBinary !== null) {
                        $tmpPdf = tempnam(sys_get_temp_dir(), 'dms_mrg_');
                        if ($tmpPdf === false) {
                            continue;
                        }
                        file_put_contents($tmpPdf, $docPdfBinary);
                        $tempFilesToClean[] = $tmpPdf;
                        $sourcePdfPath = $tmpPdf;
                    }

                    // Çok Gizli (strictly_confidential) belgelerde DLP dinamik filigran zorunluluğu
                    if ($sourcePdfPath !== null && $document->privacy_level === 'strictly_confidential') {
                        $watermarkText = sprintf(
                            'Erişim: %s - IP: %s - Tarih: %s',
                            $user->name,
                            $request->ip(),
                            now()->format('d.m.Y H:i')
                        );
                        $wmBinary = $watermarkService->applyWatermark($sourcePdfPath, 'application/pdf', $watermarkText);
                        $tmpWmPdf = tempnam(sys_get_temp_dir(), 'dms_mrg_wm_');
                        if ($tmpWmPdf === false) {
                            continue;
                        }
                        file_put_contents($tmpWmPdf, $wmBinary);
                        $tempFilesToClean[] = $tmpWmPdf;
                        $sourcePdfPath = $tmpWmPdf;
                    }

                    if ($sourcePdfPath === null || !file_exists($sourcePdfPath)) {
                        continue;
                    }

                    // FPDI ile her sayfayı orijinal boyutu ve yönüyle birleşik PDF'e ekle
                    $pageCount = $merger->setSourceFile($sourcePdfPath);
                    for ($p = 1; $p <= $pageCount; $p++) {
                        $tplId = $merger->importPage($p);
                        $size = $merger->getTemplateSize($tplId);
                        $w = max(10.0, (float) $size['width']);
                        $h = max(10.0, (float) $size['height']);
                        $orientation = ($w > $h) ? 'L' : 'P';
                        $merger->AddPage($orientation, [$w, $h]);
                        $merger->useTemplate($tplId, 0, 0, $w, $h);
                        $totalPages++;
                    }

                    $mergedDocIds[] = $document->id;

                    AuditLog::create([
                        'user_id' => $user->id,
                        'event' => 'documents_merged_pdf',
                        'auditable_type' => Document::class,
                        'auditable_id' => $document->id,
                        'new_values' => [
                            'version' => $version->version_number,
                            'merged_batch_count' => count($orderedIds),
                        ],
                        'ip_address' => $request->ip(),
                        'user_agent' => $request->userAgent(),
                    ]);
                } catch (Exception $e) {
                    Log::warning('Tek PDF birleştirme sırasında belge atlandı: ' . $e->getMessage(), [
                        'document_id' => $document->id,
                    ]);
                    $skippedUnsupported++;
                }
            }

            if (empty($mergedDocIds) || $totalPages === 0) {
                if ($skippedVault > 0) {
                    return back()->with('warning', 'Seçilen belgeler Çok Gizli Kasa koruması altında. Birleştirmek için önce Kasa şifrenizi doğrulayın.');
                }
                return back()->with('error', 'Seçilen belgeler arasında PDF olarak birleştirilebilecek uygun dosya bulunamadı (PDF, görsel, Word, Excel, CSV, TXT veya UYAP desteklenir).');
            }

            $mergedBinary = $merger->Output('', 'S');
            $downloadName = 'koksan_dms_birlesik_paket_' . count($mergedDocIds) . '_belge_' . now()->format('Ymd_His') . '.pdf';

            return response($mergedBinary, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="' . $downloadName . '"',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        } finally {
            foreach ($tempFilesToClean as $tmp) {
                if (file_exists($tmp)) {
                    @unlink($tmp);
                }
            }
        }
    }

    /**
     * Seçilen belgeleri toplu olarak hedef klasöre taşır.
     */
    public function move(Request $request, DocumentService $documentService)
    {
        $validated = $request->validate([
            'document_ids' => 'required|array|min:1|max:100',
            'document_ids.*' => 'integer|distinct',
            'target_folder_id' => 'required|integer|exists:folders,id',
        ], [
            'document_ids.required' => 'Taşıma işlemi için en az bir belge seçmelisiniz.',
            'target_folder_id.required' => 'Lütfen hedef bir klasör seçin.',
            'target_folder_id.exists' => 'Seçilen hedef klasör bulunamadı.',
        ]);

        $targetFolder = Folder::findOrFail($validated['target_folder_id']);

        if (!Gate::allows('uploadDocument', $targetFolder)) {
            return back()->with('error', 'Hedef klasöre belge yükleme/taşıma yetkiniz bulunmuyor.');
        }

        $documents = Document::whereIn('id', $validated['document_ids'])->get();
        $movedCount = 0;
        $skippedCount = 0;
        $userId = Auth::id();
        $ip = $request->ip() ?? '0.0.0.0';
        $ua = $request->userAgent() ?? 'Unknown';

        foreach ($documents as $document) {
            if (!Gate::allows('update', $document)) {
                $skippedCount++;
                continue;
            }

            if ((int) $document->folder_id === (int) $targetFolder->id) {
                $skippedCount++;
                continue;
            }

            try {
                $documentService->moveDocument($document, $targetFolder, $userId, $ip, $ua);
                $movedCount++;
            } catch (Exception $e) {
                Log::warning('Toplu Taşıma Atlandı: ' . $e->getMessage(), ['document_id' => $document->id]);
                $skippedCount++;
            }
        }

        if ($movedCount === 0) {
            return back()->with('warning', 'Hiçbir belge taşınamadı. Yetki, kilit durumu veya aynı klasör kısıtlamasını kontrol edin.');
        }

        $msg = "<strong>{$movedCount} adet</strong> belge <strong>{$targetFolder->name}</strong> klasörüne taşındı ve doküman numaraları güncellendi.";
        if ($skippedCount > 0) {
            $msg .= " ({$skippedCount} belge yetki, kilit veya aynı klasörde olma nedeniyle atlandı.)";
        }

        return back()->with('success', $msg);
    }

    /**
     * Seçilen belgelere toplu etiket ekler (mevcut etiketleri silmeden).
     */
    public function addTags(Request $request)
    {
        $validated = $request->validate([
            'document_ids' => 'required|array|min:1|max:100',
            'document_ids.*' => 'integer|distinct',
            'tag_ids' => 'nullable|array',
            'tag_ids.*' => 'integer|exists:tags,id',
            'new_tags' => 'nullable|string|max:255',
        ], [
            'document_ids.required' => 'Etiket eklemek için en az bir belge seçmelisiniz.',
        ]);

        $resolvedTagIds = array_map('intval', $validated['tag_ids'] ?? []);

        if (!empty($validated['new_tags'])) {
            $parts = array_filter(array_map('trim', explode(',', $validated['new_tags'])));
            foreach ($parts as $tagName) {
                if (mb_strlen($tagName) >= 2 && mb_strlen($tagName) <= 60) {
                    $tag = Tag::firstOrCreate(['name' => $tagName]);
                    $resolvedTagIds[] = $tag->id;
                }
            }
        }

        $resolvedTagIds = array_values(array_unique($resolvedTagIds));

        if (empty($resolvedTagIds)) {
            return back()->with('warning', 'Lütfen en az bir mevcut etiket seçin veya virgülle ayırarak yeni etiket adı girin.');
        }

        $documents = Document::whereIn('id', $validated['document_ids'])->get();
        $updatedCount = 0;
        $skippedCount = 0;
        $userId = Auth::id();

        foreach ($documents as $document) {
            if (!Gate::allows('update', $document)) {
                $skippedCount++;
                continue;
            }

            $document->tags()->syncWithoutDetaching($resolvedTagIds);

            AuditLog::create([
                'user_id' => $userId,
                'event' => 'bulk_tags_added',
                'auditable_type' => Document::class,
                'auditable_id' => $document->id,
                'new_values' => ['tag_ids' => $resolvedTagIds],
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            $updatedCount++;
        }

        if ($updatedCount === 0) {
            return back()->with('warning', 'Seçilen belgelerde etiket güncelleme yetkiniz bulunmuyor.');
        }

        $msg = "<strong>{$updatedCount} adet</strong> belgeye seçilen etiketler eklendi.";
        if ($skippedCount > 0) {
            $msg .= " ({$skippedCount} belge yetki nedeniyle atlandı.)";
        }

        return back()->with('success', $msg);
    }

    /**
     * Seçilen belgeleri toplu olarak Arşiv (Obsolete) statüsüne alır.
     */
    public function archive(Request $request)
    {
        $validated = $request->validate([
            'document_ids' => 'required|array|min:1|max:100',
            'document_ids.*' => 'integer|distinct',
            'archive_reason' => 'nullable|string|max:1000',
        ], [
            'document_ids.required' => 'Arşivlemek için en az bir belge seçmelisiniz.',
        ]);

        $reason = trim((string) ($validated['archive_reason'] ?? '')) ?: 'Toplu işlem ile arşive alındı.';
        $documents = Document::whereIn('id', $validated['document_ids'])->get();
        $archivedCount = 0;
        $skippedCount = 0;
        $userId = Auth::id();

        foreach ($documents as $document) {
            if (!Gate::allows('update', $document) || $document->status === 'archived') {
                $skippedCount++;
                continue;
            }

            $oldStatus = $document->status;

            $document->updateQuietly([
                'status' => 'archived',
                'is_locked' => false,
                'locked_by' => null,
                'locked_at' => null,
            ]);

            AuditLog::create([
                'user_id' => $userId,
                'event' => 'document_archived',
                'auditable_type' => Document::class,
                'auditable_id' => $document->id,
                'old_values' => ['status' => $oldStatus],
                'new_values' => [
                    'status' => 'archived',
                    'reason' => $reason,
                    'bulk_action' => true,
                ],
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            $archivedCount++;
        }

        if ($archivedCount === 0) {
            return back()->with('warning', 'Seçilen belgeler arşivlenemedi (zaten arşivlenmiş veya yetkiniz yok).');
        }

        $msg = "<strong>{$archivedCount} adet</strong> belge Arşiv (Geçersiz) statüsüne alındı.";
        if ($skippedCount > 0) {
            $msg .= " ({$skippedCount} belge atlandı.)";
        }

        return back()->with('success', $msg);
    }

    /**
     * Seçilen belgeleri toplu olarak çöp kutusuna gönderir (Soft Delete).
     */
    public function destroy(Request $request)
    {
        $validated = $request->validate([
            'document_ids' => 'required|array|min:1|max:100',
            'document_ids.*' => 'integer|distinct',
        ], [
            'document_ids.required' => 'Silmek için en az bir belge seçmelisiniz.',
        ]);

        $documents = Document::whereIn('id', $validated['document_ids'])->get();
        $deletedCount = 0;
        $skippedCount = 0;

        foreach ($documents as $document) {
            if (!Gate::allows('delete', $document)) {
                $skippedCount++;
                continue;
            }

            $document->delete();
            $deletedCount++;
        }

        if ($deletedCount === 0) {
            return back()->with('warning', 'Seçilen belgelerden hiçbirini silme yetkiniz bulunmuyor.');
        }

        $msg = "<strong>{$deletedCount} adet</strong> belge çöp kutusuna taşındı.";
        if ($skippedCount > 0) {
            $msg .= " ({$skippedCount} belge silme yetkisi olmadığı için atlandı.)";
        }

        return back()->with('success', $msg);
    }
}
