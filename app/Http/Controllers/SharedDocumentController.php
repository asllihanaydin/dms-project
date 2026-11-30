<?php

namespace App\Http\Controllers;

use App\Models\DocumentExternalShare;
use App\Models\AuditLog;
use App\Models\Document;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Illuminate\Support\Facades\Storage;

class SharedDocumentController extends Controller
{
    /**
     * Dış paydaşlar için jeton kontrollü döküman izleme ekranı.
     */
    public function show(string $token, Request $request)
    {
        // 1. Eager Loading ile 'versions', 'versions.createdBy' ve 'attachments.currentVersion' ilişkilerini çekiyoruz
        $share = DocumentExternalShare::with(['document.versions.createdBy', 'document.attachments.currentVersion', 'creator'])
            ->where('token', $token)
            ->where(function ($query) {
                $query->whereNull('expires_at')
                    ->orWhere('expires_at', '>', now());
            })
            ->first();

        if (!$share || !$share->document || !$share->document->status) {
            abort(404, 'Geçersiz veya süresi dolmuş güvenli erişim jetonu.');
        }

        $document = $share->document;
        $currentVersion = $document->currentVersion;
        $attachments = $document->attachments;
        
        // 2. Tüm versiyonları en yeniden en eskiye sıralayarak alıyoruz
        $versions = $document->versions->sortByDesc('version_number');

        if (!$currentVersion) {
            abort(404, 'Dokümana ait güncel bir fiziksel versiyon bulunamadı.');
        }

        // --- DIŞ PAYLAŞIM AUDIT LOGGING ---
        AuditLog::create([
            'user_id' => $share->created_by,
            'event' => 'guest_external_view',
            'auditable_type' => Document::class,
            'auditable_id' => $document->id,
            'new_values' => [
                'accessed_by_email' => $share->email,
                'token' => $token,
                'version' => $currentVersion->version_number
            ],
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        // 3. 'versions' değişkenini compact içine ekledik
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

        if ($share->isExpired()) {
            abort(403, 'Bu bağlantının süresi dolmuştur.');
        }

        $document = $share->document;
        if (!$document) {
            abort(404, 'Belge bulunamadı.');
        }

        $versionId = $request->query('v'); // URL'den ?v=15 parametresini yakala

        // Güvenlik: İstenen versiyon ID'si var mı ve GERÇEKTEN bu dokümana mı ait?
        if ($versionId) {
            $versionToDownload = $document->versions()->where('id', $versionId)->firstOrFail();
        } else {
            // Parametre yoksa aktif/güncel versiyonu ver
            $versionToDownload = $document->currentVersion;
        }

        if (!$versionToDownload || !Storage::disk('local')->exists($versionToDownload->file_path)) {
            abort(404, 'Fiziksel dosya sunucuda bulunamadı.');
        }

        $path = Storage::disk('local')->path($versionToDownload->file_path);
        $extension = pathinfo($path, PATHINFO_EXTENSION);
        $mimeType = Storage::disk('local')->mimeType($versionToDownload->file_path);
        $downloadName = $versionToDownload->original_file_name ?? ($document->document_number . '_v' . $versionToDownload->version_number . '.' . $extension);

        $isHtml = $mimeType === 'text/html' || in_array(strtolower($extension), ['html', 'htm']);
        $isDownload = $request->has('download') || $request->has('v') || $isHtml || (!str_contains((string) $mimeType, 'pdf') && !str_starts_with((string) $mimeType, 'image/'));
        $disposition = $isDownload ? 'attachment' : 'inline';

        // --- DIŞ PAYLAŞIM İNDİRME AUDIT LOGGING ---
        if ($isDownload) {
            AuditLog::create([
                'user_id' => $share->created_by,
                'event' => 'guest_external_download',
                'auditable_type' => Document::class,
                'auditable_id' => $document->id,
                'new_values' => [
                    'accessed_by_email' => $share->email,
                    'token' => $token,
                    'version' => $versionToDownload->version_number
                ],
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);
        }

        // 1. On-the-fly ISO Antet Basımı (PDF Dosyaları İçin)
        $stampedPdfBinary = null;
        if ($mimeType === 'application/pdf') {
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
                    $sourceForWatermark = $path;
                    if ($stampedPdfBinary !== null) {
                        $tmpStampedPath = tempnam(sys_get_temp_dir(), 'dms_ext_stamp_');
                        file_put_contents($tmpStampedPath, $stampedPdfBinary);
                        $sourceForWatermark = $tmpStampedPath;
                    }

                    $watermarkedContent = $watermarkService->applyWatermark($sourceForWatermark, $mimeType, $watermarkText);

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
            return Storage::disk('local')->download(
                $versionToDownload->file_path,
                $downloadName,
                [
                    'X-Content-Type-Options' => 'nosniff',
                    'Content-Type' => $isHtml ? 'application/octet-stream' : $mimeType,
                ]
            );
        }

        return response()->file($path, [
            'Content-Type' => $mimeType,
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline; filename="' . $downloadName . '"',
        ]);
    }

    public function downloadAttachment(string $token, int $attachmentId, Request $request)
    {
        $share = DocumentExternalShare::where('token', $token)->firstOrFail();

        if ($share->isExpired()) {
            abort(403, 'Bu bağlantının süresi dolmuştur.');
        }

        // Dış paydaşın indirmek istediği ek, gerçekten paylaşılan dokümana mı ait?
        $attachment = \App\Models\DocumentAttachment::with('currentVersion')
            ->where('id', $attachmentId)
            ->where('document_id', $share->document_id)
            ->firstOrFail();

        $currentVersion = $attachment->currentVersion;

        if (!$currentVersion || !Storage::disk('local')->exists($currentVersion->file_path)) {
            abort(404, 'Ek belge dosyası sunucuda bulunamadı.');
        }

        AuditLog::create([
            'user_id' => $share->created_by,
            'event' => 'guest_external_attachment_download',
            'auditable_type' => Document::class,
            'auditable_id' => $share->document_id,
            'new_values' => [
                'accessed_by_email' => $share->email,
                'attachment_id' => $attachment->id,
                'attachment_title' => $attachment->title,
                'version' => $currentVersion->version_number
            ],
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return Storage::disk('local')->download(
            $currentVersion->file_path,
            $currentVersion->original_name ?? $attachment->title,
            ['X-Content-Type-Options' => 'nosniff']
        );
    }
}
