<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Document;
use App\Models\DocumentExternalShare;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class SharedDocumentController extends Controller
{
    private function pinSessionKey(DocumentExternalShare $share): string
    {
        return 'shared_pin_verified_' . $share->id;
    }

    private function ensureShareAccessible(DocumentExternalShare $share, bool $checkViewLimit = false): void
    {
        if ($share->isRevoked()) {
            abort(403, 'Bu paylaşım bağlantısı belge yetkilisi tarafından iptal edilmiştir.');
        }

        if ($share->isExpired()) {
            abort(403, 'Bu paylaşım bağlantısının geçerlilik süresi dolmuştur.');
        }

        if ($checkViewLimit && $share->isViewLimitReached()) {
            abort(403, 'Bu paylaşım bağlantısının maksimum görüntüleme limitine ulaşılmıştır.');
        }
    }

    /**
     * Dış paydaşlar için PIN doğrulama işlemi.
     */
    public function verifyPin(string $token, Request $request)
    {
        $share = DocumentExternalShare::with('document')
            ->where('token', $token)
            ->first();

        if (!$share || !$share->document || !$share->document->status) {
            abort(404, 'Geçersiz güvenli erişim bağlantısı.');
        }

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
                'auditable_type' => Document::class,
                'auditable_id' => $share->document_id,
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

        return redirect()->route('shared.document.show', $token);
    }

    /**
     * Dış paydaşlar için jeton kontrollü doküman izleme ekranı.
     */
    public function show(string $token, Request $request)
    {
        $share = DocumentExternalShare::with([
            'document.versions.createdBy',
            'document.attachments.currentVersion',
            'creator',
        ])
            ->where('token', $token)
            ->first();

        if (!$share || !$share->document || !$share->document->status) {
            abort(404, 'Geçersiz veya kaldırılmış güvenli erişim bağlantısı.');
        }

        $this->ensureShareAccessible($share, true);

        // PIN koruması aktifse ve bu oturumda henüz doğrulanmadıysa PIN ekranına yönlendir
        if ($share->hasPin() && !$request->session()->get($this->pinSessionKey($share), false)) {
            return view('documents.shared-pin', [
                'share' => $share,
                'document' => $share->document,
                'token' => $token,
            ]);
        }

        $document = $share->document;
        $currentVersion = $document->currentVersion;
        $attachments = $document->attachments;
        $versions = $document->versions->sortByDesc('version_number');

        if (!$currentVersion) {
            abort(404, 'Dokümana ait güncel bir fiziksel versiyon bulunamadı.');
        }

        // Erişim sayacı ve son erişim bilgilerini güncelle
        DocumentExternalShare::where('id', $share->id)->update([
            'view_count' => $share->view_count + 1,
            'last_accessed_at' => now(),
            'last_accessed_ip' => $request->ip(),
        ]);
        $share->view_count++;
        $share->last_accessed_at = now();
        $share->last_accessed_ip = $request->ip();

        // --- DIŞ PAYLAŞIM AUDIT LOGGING ---
        AuditLog::create([
            'user_id' => $share->created_by,
            'event' => 'guest_external_view',
            'auditable_type' => Document::class,
            'auditable_id' => $document->id,
            'new_values' => [
                'accessed_by_email' => $share->email,
                'share_id' => $share->id,
                'token' => $token,
                'version' => $currentVersion->version_number,
                'view_count' => $share->view_count,
            ],
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return view('documents.shared-view', compact('document', 'currentVersion', 'share', 'attachments', 'versions', 'token'));
    }

    /**
     * Dış paydaşlar için Ana Doküman veya Spesifik Bir Versiyon İndirme / Önizleme
     */
    public function download(
        string $token,
        Request $request,
        \App\Services\SecurityWatermarkService $watermarkService,
        \App\Services\DocumentStamperService $stamperService
    ) {
        $share = DocumentExternalShare::where('token', $token)->firstOrFail();

        $this->ensureShareAccessible($share, false);

        // PIN doğrulaması olmadan doğrudan indirme linkine erişimi engelle
        if ($share->hasPin() && !$request->session()->get($this->pinSessionKey($share), false)) {
            return redirect()->route('shared.document.show', $token);
        }

        $document = $share->document;
        if (!$document) {
            abort(404, 'Belge bulunamadı.');
        }

        $versionId = $request->query('v');

        if ($versionId) {
            $versionToDownload = $document->versions()->where('id', $versionId)->firstOrFail();
        } else {
            $versionToDownload = $document->currentVersion;
        }

        $secureStorage = app(\App\Services\SecureStorageService::class);
        if (!$versionToDownload || !$secureStorage->exists($versionToDownload->file_path)) {
            abort(404, 'Fiziksel dosya sunucuda bulunamadı.');
        }

        $relativePath = (string) $versionToDownload->file_path;
        $extension = pathinfo($relativePath, PATHINFO_EXTENSION);
        $mimeType = $secureStorage->resolveMimeType($relativePath, $versionToDownload->mime_type, $versionToDownload->original_file_name);
        $downloadName = $versionToDownload->original_file_name ?? ($document->document_number . '_v' . $versionToDownload->version_number . '.' . $extension);

        $isHtml = $mimeType === 'text/html' || in_array(strtolower($extension), ['html', 'htm'], true);
        $isForceDownloadFormat = $isHtml || in_array(strtolower($extension), ['xml', 'eml', 'msg'], true);
        $uploadSecurity = app(\App\Services\UploadFileSecurityService::class);
        $isVideo = $uploadSecurity->isVideoExtension((string) $extension) || str_starts_with((string) $mimeType, 'video/');
        $streamMime = $isVideo ? $uploadSecurity->resolveCanonicalVideoMime((string) $extension, (string) $mimeType) : (string) $mimeType;
        $udfParser = app(\App\Services\UdfParserService::class);
        $isUdf = $udfParser->isUdfFile($versionToDownload->file_path, $versionToDownload->original_file_name, $versionToDownload->mime_type);
        $isInlinePreviewRequest = $request->boolean('preview') && !$isForceDownloadFormat;
        $isDownload = !$isInlinePreviewRequest && ($request->has('download') || $request->has('v') || $isForceDownloadFormat || (!str_contains((string) $mimeType, 'pdf') && !str_starts_with((string) $mimeType, 'image/') && !$isVideo && !$isUdf));
        $disposition = $isDownload ? 'attachment' : 'inline';

        // --- DIŞ PAYLAŞIM İNDİRME SAYACI & AUDIT LOGGING ---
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
                    'token' => $token,
                    'version' => $versionToDownload->version_number,
                ],
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);
        }

        // 0. UYAP (.UDF) Dış Paylaşım Önizleme (PDF) veya Orijinal .UDF İndirme
        if ($isUdf) {
            if ($isDownload) {
                $udfName = preg_replace('/\.[^.]+$/', '', $downloadName) . '.udf';
                return $secureStorage->downloadResponse($relativePath, $udfName, [
                    'X-Content-Type-Options' => 'nosniff',
                    'Content-Type' => \App\Services\UdfParserService::MIME_TYPE,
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
                    $tmpUdfPdf = tempnam(sys_get_temp_dir(), 'dms_ext_udf_');
                    try {
                        file_put_contents($tmpUdfPdf, $udfPdfBinary);
                        $watermarkText = sprintf("Dış Erişim: %s - IP: %s - Tarih: %s", $share->email, $request->ip(), now()->format('d.m.Y H:i'));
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
                    ->header('Content-Disposition', 'inline; filename="' . $pdfName . '"');
            } catch (\Exception $e) {
                \Illuminate\Support\Facades\Log::error('Dış Paylaşım UYAP Önizleme Hatası: ' . $e->getMessage(), ['document_id' => $document->id]);
            }
        }

        // 1. On-the-fly ISO Antet Basımı (PDF Dosyaları İçin — Resmi/Orijinal Belge Koruma Aktifse Atlanır)
        $stampedPdfBinary = null;
        if ($mimeType === 'application/pdf' && !$document->shouldSkipIsoStamp()) {
            try {
                $document->setRelation('currentVersion', $versionToDownload);
                $stampedPdfBinary = $stamperService->stampPdf($document);
            } catch (\Exception $e) {
                \Illuminate\Support\Facades\Log::error('Dış Paylaşım ISO Antet Hatası: ' . $e->getMessage(), ['document_id' => $document->id]);
            }
        }

        // 2. DLP Dinamik Filigran Koruması (Çok Gizli Belgeler İçin)
        if ($document->privacy_level === 'strictly_confidential') {
            $supportedWatermarkMimes = ['application/pdf', 'image/jpeg', 'image/png', 'text/html'];
            if (in_array($mimeType, $supportedWatermarkMimes)) {
                $tmpStampedPath = null;
                try {
                    $watermarkText = sprintf("Dış Erişim: %s - IP: %s - Tarih: %s", $share->email, $request->ip(), now()->format('d.m.Y H:i'));
                    if ($stampedPdfBinary !== null) {
                        $tmpStampedPath = tempnam(sys_get_temp_dir(), 'dms_ext_stamp_');
                        file_put_contents($tmpStampedPath, $stampedPdfBinary);
                        $watermarkedContent = $watermarkService->applyWatermark($tmpStampedPath, $mimeType, $watermarkText);
                    } else {
                        $watermarkedContent = $secureStorage->withDecryptedTempFile(
                            $relativePath,
                            fn (string $decryptedPath) => $watermarkService->applyWatermark($decryptedPath, $mimeType, $watermarkText),
                            $extension
                        );
                    }

                    return response($watermarkedContent)
                        ->header('Content-Type', $isHtml ? 'application/octet-stream' : $mimeType)
                        ->header('X-Content-Type-Options', 'nosniff')
                        ->header('Content-Disposition', $disposition . '; filename="' . $downloadName . '"');
                } catch (\Exception $e) {
                    \Illuminate\Support\Facades\Log::error('Dış Paylaşım DLP Filigran Hatası: ' . $e->getMessage());
                    abort(500, 'Güvenlik protokolü (Filigranlama) başarısız oldu.');
                } finally {
                    if ($tmpStampedPath && file_exists($tmpStampedPath)) {
                        @unlink($tmpStampedPath);
                    }
                }
            }
        }

        // 3. Antetli PDF İndirme / Önizleme
        if ($stampedPdfBinary !== null) {
            return response($stampedPdfBinary)
                ->header('Content-Type', 'application/pdf')
                ->header('X-Content-Type-Options', 'nosniff')
                ->header('Content-Disposition', $disposition . '; filename="' . $downloadName . '"');
        }

        // 4. Diğer Dosyalar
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

    public function downloadAttachment(string $token, int $attachmentId, Request $request)
    {
        $share = DocumentExternalShare::where('token', $token)->firstOrFail();

        $this->ensureShareAccessible($share, false);

        if ($share->hasPin() && !$request->session()->get($this->pinSessionKey($share), false)) {
            return redirect()->route('shared.document.show', $token);
        }

        $attachment = \App\Models\DocumentAttachment::with('currentVersion')
            ->where('id', $attachmentId)
            ->where('document_id', $share->document_id)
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
            'auditable_id' => $share->document_id,
            'new_values' => [
                'accessed_by_email' => $share->email,
                'share_id' => $share->id,
                'attachment_id' => $attachment->id,
                'attachment_title' => $attachment->title,
                'version' => $currentVersion->version_number,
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
}
