<?php

namespace App\Services;

use App\Models\Document;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Mpdf\Mpdf;
use PhpOffice\PhpWord\IOFactory as PhpWordIOFactory;
use setasign\Fpdi\Tcpdf\Fpdi;
use Smalot\PdfParser\Parser as PdfParser;
use ZipArchive;

class DocumentStamperService
{
    private const STAMP_MARKER = 'KOKSAN_DMS_STAMPED';

    /**
     * Kurumsal ISO 10013 / ISO 9001 Doküman Anteti için tek doğruluk kaynağı.
     * Hem önizleme şablonu hem PDF damgalayıcı hem de DOCX/XLSX/Görsel PDF çıktısı bu metodu kullanır.
     *
     * @return array<string, mixed>
     */
    public function getHeaderMetadata(Document $document): array
    {
        $document->loadMissing([
            'currentVersion.createdBy',
            'documentType',
            'relatedDepartment',
            'folder',
            'approvals.user',
        ]);

        $version = $document->currentVersion;
        $publishDate = $document->created_at ? $document->created_at->format('d.m.Y') : now()->format('d.m.Y');
        $revRaw = $version?->version_number ?? '1.0';
        $revNo = str_starts_with(strtolower((string) $revRaw), 'v') ? (string) $revRaw : ('v' . $revRaw);
        $revDate = $version?->created_at ? $version->created_at->format('d.m.Y') : $publishDate;

        $lastApproval = $document->approvals
            ->where('status', 'approved')
            ->sortByDesc('updated_at')
            ->first();
        $approverName = $lastApproval?->user?->name
            ?? (in_array((string) $document->status, ['published', 'approved'], true) ? 'Sistem / Yönetici Onaylı' : 'Onay Bekliyor');

        $status = (string) ($document->status ?? 'published');
        $isWarningStatus = !in_array($status, ['published', 'approved'], true);
        $printedAt = now()->format('d.m.Y H:i');

        $footerText = match ($status) {
            'archived' => "ISO 10013 Md. 4.4.5 — BU DOKÜMAN YÜRÜRLÜKTEN KALDIRILMIŞTIR (GEÇERSİZ KOPYA) — Yalnızca tarihsel kayıt amaçlıdır. ({$printedAt})",
            'rejected' => "ISO 10013 Md. 4.3.4 — REDDEDİLMİŞ DOKÜMAN — Yürürlükte değildir, operasyonel amaçla kullanılamaz. ({$printedAt})",
            'draft', 'pending', 'pending_approval' => "ISO 10013 Md. 4.3.4 — ONAYLANMAMIŞ TASLAK / ONAY BEKLEYEN SÜRÜM — Yürürlükte değildir. ({$printedAt})",
            default => "ISO 10013:2021 — Elektronik ortamda kontrollü dokümandır. Basılı kopyalar \"KONTROLSÜZ KOPYADIR\". (Çıktı: {$printedAt})",
        };

        $logoPath = public_path('assets/images/koksan-logo.jpg');
        $estimatedPageCount = $this->estimateDocumentPageCount($version);
        $verifyUrl = ($version && $document->id)
            ? route('documents.verify-copy', [
                'document' => $document->id,
                'version'  => $version->id,
                'sig'      => \App\Http\Controllers\Iso10013Controller::generateCopySignature((int) $document->id, (int) $version->id),
            ])
            : null;

        return [
            'document_number'   => trim((string) $document->document_number),
            'title'             => trim((string) $document->title),
            'document_type'     => (string) ($document->documentType?->name ?? 'Genel Doküman'),
            'department'        => (string) ($document->relatedDepartment?->name ?? '-'),
            'folder'            => (string) ($document->folder?->name ?? '-'),
            'publish_date'      => $publishDate,
            'rev_no'            => $revNo,
            'rev_date'          => $revDate,
            'preparer'          => (string) ($version?->createdBy?->name ?? 'Sistem'),
            'approver'          => (string) $approverName,
            'review_date'       => $document->review_at ? Carbon::parse($document->review_at)->format('d.m.Y') : '-',
            'expire_date'       => $document->expire_at ? Carbon::parse($document->expire_at)->format('d.m.Y') : '-',
            'status'            => $status,
            'status_text'       => (string) $document->status_text,
            'privacy_text'      => (string) $document->privacy_level_text,
            'is_warning_status' => $isWarningStatus,
            'footer_text'       => $footerText,
            'logo_path'         => $logoPath,
            'logo_exists'       => file_exists($logoPath),
            'page_count'        => $estimatedPageCount,
            'verify_url'        => $verifyUrl,
        ];
    }

    /**
     * Çok sayfalı belge formatlarında (DOCX, XLSX) hızlı sayfa/çalışma sayfası sayısı tahmini.
     * Görsellerde (JPG/PNG vb.) null döner.
     */
    private function estimateDocumentPageCount($version): ?int
    {
        if (!$version || empty($version->file_path)) {
            return null;
        }
        $mime = strtolower((string) ($version->mime_type ?? ''));
        $ext = strtolower(pathinfo((string) $version->file_path, PATHINFO_EXTENSION));
        if (str_starts_with($mime, 'image/') || in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true)) {
            return null;
        }

        $secureStorage = app(SecureStorageService::class);
        if (!$secureStorage->exists($version->file_path)) {
            return null;
        }

        return $secureStorage->withDecryptedTempFile($version->file_path, function (string $filePath) use ($ext, $mime): ?int {
            if ($ext === 'docx' || str_contains($mime, 'wordprocessingml')) {
                $zip = new ZipArchive();
                if ($zip->open($filePath) === true) {
                    try {
                        $appXml = $zip->getFromName('docProps/app.xml');
                        if ($appXml !== false && preg_match('/<Pages>(\d+)<\/Pages>/i', $appXml, $m) && (int) $m[1] > 0) {
                            return (int) $m[1];
                        }
                        $docXml = $zip->getFromName('word/document.xml');
                        if ($docXml !== false) {
                            $plainLen = mb_strlen(trim(strip_tags($docXml)), 'UTF-8');
                            return max(1, (int) ceil($plainLen / 2600));
                        }
                    } finally {
                        $zip->close();
                    }
                }
                return 1;
            }

            if ($ext === 'xlsx' || str_contains($mime, 'spreadsheetml')) {
                $zip = new ZipArchive();
                if ($zip->open($filePath) === true) {
                    try {
                        $totalA4Pages = 0;
                        $sheetIdx = 1;
                        while (($sheetXml = $zip->getFromName("xl/worksheets/sheet{$sheetIdx}.xml")) !== false) {
                            $rowMatches = preg_match_all('/<row\b/i', $sheetXml);
                            $rowsInSheet = max(1, (int) $rowMatches);
                            // A4 Yatay (Landscape) sayfada ortalama 26 tablo satırı
                            $totalA4Pages += max(1, (int) ceil($rowsInSheet / 26));
                            $sheetIdx++;
                        }
                        if ($totalA4Pages > 0) {
                            return $totalA4Pages;
                        }
                    } finally {
                        $zip->close();
                    }
                }
                return 1;
            }

            return null;
        }, $ext);
    }

    /**
     * Bu dosya türünün Antetli Kontrollü PDF çıktısı destekleniyor mu?
     */
    public function supportsControlledPdf(string $mimeType, string $filePath = ''): bool
    {
        $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
        if (str_contains($mimeType, 'pdf') || $ext === 'pdf') {
            return true;
        }
        if (in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'docx', 'xlsx', 'csv', 'txt'], true)) {
            return true;
        }
        return str_starts_with($mimeType, 'image/')
            || str_contains($mimeType, 'wordprocessingml')
            || str_contains($mimeType, 'spreadsheetml')
            || $mimeType === 'text/plain'
            || $mimeType === 'text/csv';
    }

    /**
     * PDF, Word (.docx), Excel (.xlsx), Görsel (.jpg/.png/.webp), CSV veya TXT belgelerini
     * KÖKSAN logolu Kurumsal ISO Anteti + Sayfa No + ISO 10013 Altbilgisi ile PDF'e dönüştürür.
     */
    public function renderControlledPdf(Document $document): string
    {
        $version = $document->currentVersion;
        if (!$version || empty($version->file_path)) {
            throw new \Exception('Bu belgeye ait fiziksel bir dosya bulunamadı.');
        }

        $secureStorage = app(SecureStorageService::class);
        if (!$secureStorage->exists($version->file_path)) {
            throw new \Exception('Fiziksel dosya diskte bulunamadı.');
        }

        $mime = strtolower((string) ($version->mime_type ?? ''));
        $ext = strtolower(pathinfo((string) $version->file_path, PATHINFO_EXTENSION));
        if ($ext === '' && !empty($version->original_file_name)) {
            $ext = strtolower(pathinfo((string) $version->original_file_name, PATHINFO_EXTENSION));
        }

        if ($mime === 'application/pdf' || $ext === 'pdf') {
            return $this->stampPdf($document);
        }

        $meta = $this->getHeaderMetadata($document);

        return $secureStorage->withDecryptedTempFile($version->file_path, function (string $filePath) use ($mime, $ext, $document, $meta): string {
            if (str_starts_with($mime, 'image/') || in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true)) {
                return $this->renderImageAsControlledPdf($filePath, $document, $meta);
            }

            if ($ext === 'docx' || str_contains($mime, 'wordprocessingml')) {
                $bodyHtml = $this->convertDocxToHtml($filePath);
                return $this->renderHtmlWithCorporateHeaderPdf($bodyHtml, $document, $meta, 'P');
            }

            if ($ext === 'xlsx' || str_contains($mime, 'spreadsheetml')) {
                $bodyHtml = $this->convertXlsxToHtml($filePath);
                return $this->renderHtmlWithCorporateHeaderPdf($bodyHtml, $document, $meta, 'L');
            }

            if ($ext === 'csv' || $mime === 'text/csv') {
                $bodyHtml = $this->convertCsvToHtml($filePath);
                return $this->renderHtmlWithCorporateHeaderPdf($bodyHtml, $document, $meta, 'L');
            }

            if ($ext === 'txt' || $mime === 'text/plain') {
                $raw = (string) (@file_get_contents($filePath) ?: '');
                $bodyHtml = '<pre style="font-family: DejaVu Sans, sans-serif; font-size: 9pt; white-space: pre-wrap; line-height: 1.5;">' . e($raw) . '</pre>';
                return $this->renderHtmlWithCorporateHeaderPdf($bodyHtml, $document, $meta, 'P');
            }

            throw new \Exception('Bu dosya formatı için otomatik antetli PDF dönüştürme desteklenmiyor (' . strtoupper($ext ?: $mime) . ').');
        }, $ext);
    }

    /**
     * İndirilen/önizlenen PDF'in üzerine tek seferlik, taşmasız KÖKSAN Kurumsal ISO Antetini basar.
     */
    public function stampPdf(Document $document): string
    {
        $version = $document->currentVersion;

        if (!$version || empty($version->file_path)) {
            throw new \Exception('Bu belgeye ait fiziksel bir dosya bulunamadı.');
        }

        $secureStorage = app(SecureStorageService::class);
        if (!$secureStorage->exists($version->file_path)) {
            throw new \Exception('Fiziksel PDF dosyası diskte bulunamadı.');
        }

        return $secureStorage->withDecryptedTempFile($version->file_path, function (string $filePath) use ($document): string {
            $stampState = $this->detectStampState($filePath);

            // Harici bir araçla hazırlanmış ve kendi ISO antetini içeren PDF'e dokunma
            if ($stampState === 'external_header') {
                $rawContent = file_get_contents($filePath);
                if ($rawContent !== false) {
                    return $rawContent;
                }
            }

            $replaceExistingDmsStamp = ($stampState === 'dms_stamped');
            $meta = $this->getHeaderMetadata($document);

            $pdf = new Fpdi();
            $pdf->setPrintHeader(false);
            $pdf->setPrintFooter(false);
            $pdf->SetAutoPageBreak(false, 0);
            $pdf->SetCreator('KOKSAN DMS');
            $pdf->SetKeywords(self::STAMP_MARKER);

            $pageCount = $pdf->setSourceFile($filePath);

            for ($pageNo = 1; $pageNo <= $pageCount; $pageNo++) {
                $templateId = $pdf->importPage($pageNo);
                $size = $pdf->getTemplateSize($templateId);

                $srcW = (float) $size['width'];
                $srcH = (float) $size['height'];
                $orientation = ($srcW > $srcH) ? 'L' : 'P';

                // Tüm sayfaları standart A4 (210x297mm Dikey veya 297x210mm Yatay) boyutuna normalize et
                $pdf->AddPage($orientation, 'A4');
                $pageW = (float) $pdf->getPageWidth();
                $pageH = (float) $pdf->getPageHeight();

                $isAlreadyA4 = abs($srcW - $pageW) <= 4.0 && abs($srcH - $pageH) <= 4.0;

                if ($replaceExistingDmsStamp && $isAlreadyA4) {
                    $pdf->useTemplate($templateId, 0, 0, $pageW, $pageH);
                    $pdf->SetAlpha(1);
                    $pdf->Rect(0, 0, $pageW, 30.5, 'F', [], [255, 255, 255]);
                    $pdf->Rect(0, $pageH - 9.5, $pageW, 9.5, 'F', [], [255, 255, 255]);
                } else {
                    // Kaynak sayfayı (A4, Letter, A3 vb.) oranını bozmadan A4 antet ve altbilgi arasına sığdır
                    $availW = $pageW - 18.0;
                    $availH = $pageH - 41.5; // üst antet (30.5mm) + altbilgi (11mm)
                    $scale = min($availW / max(1.0, $srcW), $availH / max(1.0, $srcH));
                    $newW = $srcW * $scale;
                    $newH = $srcH * $scale;

                    $xOffset = ($pageW - $newW) / 2.0;
                    $yOffset = 30.5 + max(0.0, ($availH - $newH) / 2.0);

                    $pdf->useTemplate($templateId, $xOffset, $yOffset, $newW, $newH);
                }

                // 1. KÖKSAN Kurumsal ISO Antet Tablosu + Kontrol Şeridi
                $this->drawCorporateHeaderTcpdf($pdf, $meta, $pageNo, $pageCount, $pageW);

                // 2. ISO 10013:2021 Altbilgi Şeridi
                $this->drawIso10013Footer($pdf, $document, $pageW, $pageH, $meta);

                // 3. Diyagonal Durum Damgası (yalnızca taslak/onay bekleyen/arşiv/reddedilmiş belgelerde)
                $this->drawIso10013StatusWatermark($pdf, $document, $pageW, $pageH);
            }

            return $pdf->Output('', 'S');
        }, 'pdf');
    }

    /**
     * TCPDF/FPDI sayfasının tepesine KÖKSAN logolu Kurumsal ISO Antetini ve ince onay/kontrol şeridini çizer.
     *
     * @param array<string, mixed> $meta
     */
    private function drawCorporateHeaderTcpdf(Fpdi $pdf, array $meta, int $pageNo, int $pageCount, float $pageW, bool $showPageNo = true): void
    {
        $pdf->SetAlpha(1);
        $pdf->SetFillColor(255, 255, 255);
        $pdf->SetDrawColor(30, 41, 59);
        $pdf->SetLineWidth(0.28);
        $pdf->SetCellPaddings(1.2, 0.4, 1.2, 0.4);

        $x = 10;
        $y = 5.5;
        $h = 22.0;
        $usableW = max(160, $pageW - 20);

        $w1 = 30; // Logo
        $w3 = 23; // Etiketler
        $w4 = 47; // Değerler
        $hasQr = !empty($meta['verify_url']);
        $wQr = $hasQr ? 22 : 0; // Güncel Sürüm Doğrulama QR Kodu
        $w2 = max(44, $usableW - $w1 - $w3 - $w4 - $wQr); // Başlık + Tip/Departman

        // Logo Hücresi
        $pdf->SetXY($x, $y);
        $pdf->Cell($w1, $h, '', 1, 0, 'C', true);
        if (!empty($meta['logo_exists']) && !empty($meta['logo_path'])) {
            $pdf->Image((string) $meta['logo_path'], $x + 2, $y + 2, $w1 - 4, $h - 4, '', '', '', false, 300, '', false, false, 0, 'CM');
        } else {
            $pdf->SetXY($x, $y);
            $pdf->SetFont('dejavusans', 'B', 15);
            $pdf->SetTextColor(30, 58, 138);
            $pdf->Cell($w1, $h, 'KÖKSAN', 0, 0, 'C', false);
        }

        // Orta Hücre: Doküman Başlığı + Altında Tip / Departman
        $pdf->SetXY($x + $w1, $y);
        $pdf->Cell($w2, $h, '', 1, 0, 'C', true);

        $pdf->SetTextColor(15, 23, 42);
        $title = mb_strtoupper((string) $meta['title'], 'UTF-8');
        $pdf->SetFont('dejavusans', 'B', mb_strlen($title) > 55 ? 7 : 8.5);
        $pdf->MultiCell($w2 - 2, 14.5, $title, 0, 'C', false, 0, $x + $w1 + 1, $y + 1, true, 0, false, true, 14.5, 'M');

        $subLine = trim((string) $meta['document_type']) . ' · ' . trim((string) $meta['department']);
        $pdf->SetXY($x + $w1 + 1, $y + 16.2);
        $pdf->SetFont('dejavusans', '', 6.3);
        $pdf->SetTextColor(71, 85, 105);
        $pdf->Cell($w2 - 2, 4.8, $subLine, 0, 0, 'C', false, '', 1);

        // Sağ Hücre: Kontrollü Künye Tablosu (Belgelerde 4 satır + Sayfa No; Görsellerde 3 satır)
        $pdf->SetTextColor(15, 23, 42);
        $rowH = $h / ($showPageNo ? 4 : 3);
        $docNumberStr = (string) $meta['document_number'];
        $docNoFontSize = mb_strlen($docNumberStr) > 26 ? 6 : (mb_strlen($docNumberStr) > 18 ? 6.5 : 7);

        // 1. Satır: Doküman No
        $pdf->SetXY($x + $w1 + $w2, $y);
        $pdf->SetFillColor(248, 250, 252);
        $pdf->SetFont('dejavusans', '', 6.8);
        $pdf->Cell($w3, $rowH, 'Doküman No', 1, 0, 'L', true, '', 1);
        $pdf->SetFillColor(255, 255, 255);
        $pdf->SetFont('dejavusans', 'B', $docNoFontSize);
        $pdf->Cell($w4, $rowH, $docNumberStr, 1, 0, 'L', true, '', 1);

        // 2. Satır: Yayın Tarihi
        $pdf->SetXY($x + $w1 + $w2, $y + $rowH);
        $pdf->SetFillColor(248, 250, 252);
        $pdf->SetFont('dejavusans', '', 6.8);
        $pdf->Cell($w3, $rowH, 'Yayın Tarihi', 1, 0, 'L', true, '', 1);
        $pdf->SetFillColor(255, 255, 255);
        $pdf->SetFont('dejavusans', 'B', 7);
        $pdf->Cell($w4, $rowH, (string) $meta['publish_date'], 1, 0, 'L', true, '', 1);

        // 3. Satır: Rev. No / Tarihi
        $pdf->SetXY($x + $w1 + $w2, $y + ($rowH * 2));
        $pdf->SetFillColor(248, 250, 252);
        $pdf->SetFont('dejavusans', '', 6.8);
        $pdf->Cell($w3, $rowH, 'Rev. No / Tarihi', 1, 0, 'L', true, '', 1);
        $pdf->SetFillColor(255, 255, 255);
        $pdf->SetFont('dejavusans', 'B', 7);
        $pdf->Cell($w4, $rowH, $meta['rev_no'] . ' / ' . $meta['rev_date'], 1, 0, 'L', true, '', 1);

        // 4. Satır: Sayfa No (Yalnızca çok sayfalı dokümanlarda; görsellerde basılmaz)
        if ($showPageNo) {
            $pdf->SetXY($x + $w1 + $w2, $y + ($rowH * 3));
            $pdf->SetFillColor(248, 250, 252);
            $pdf->SetFont('dejavusans', '', 6.8);
            $pdf->Cell($w3, $rowH, 'Sayfa No', 1, 0, 'L', true, '', 1);
            $pdf->SetFillColor(255, 255, 255);
            $pdf->SetFont('dejavusans', 'B', 7);
            $pdf->Cell($w4, $rowH, $pageNo . ' / ' . $pageCount, 1, 0, 'L', true, '', 1);
        }

        // 5. Sağ Uç: Güncel Sürüm Doğrulama QR Kodu (ISO 10013 Md. 4.4.2 / 4.4.5)
        if ($hasQr) {
            $qrX = $x + $w1 + $w2 + $w3 + $w4;
            $pdf->SetXY($qrX, $y);
            $pdf->SetFillColor(255, 255, 255);
            $pdf->Cell($wQr, $h, '', 1, 0, 'C', true);
            $pdf->write2DBarcode(
                (string) $meta['verify_url'],
                'QRCODE,M',
                $qrX + 2.8,
                $y + 1.0,
                16.4,
                16.4,
                ['border' => false, 'padding' => 0, 'fgcolor' => [15, 23, 42], 'bgcolor' => false],
                'N'
            );
            $pdf->SetXY($qrX, $y + 17.8);
            $pdf->SetFont('dejavusans', 'B', 4.8);
            $pdf->SetTextColor(30, 58, 138);
            $pdf->Cell($wQr, 3.6, 'Sürüm Doğrula', 0, 0, 'C', false, '', 1);
        }
        $pdf->SetTextColor(0, 0, 0);
    }

    /**
     * Görsel dosyayı (JPG/PNG/GIF/WEBP) KÖKSAN Antetli A4 Kontrollü PDF'e dönüştürür.
     *
     * @param array<string, mixed> $meta
     */
    private function renderImageAsControlledPdf(string $filePath, Document $document, array $meta): string
    {
        $imgInfo = @getimagesize($filePath);
        $imgW = $imgInfo ? (int) $imgInfo[0] : 800;
        $imgH = $imgInfo ? (int) $imgInfo[1] : 600;
        $orientation = ($imgW > $imgH * 1.15) ? 'L' : 'P';

        $pdf = new Fpdi($orientation, 'mm', 'A4', true, 'UTF-8', false);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetAutoPageBreak(false, 0);
        $pdf->SetCreator('KOKSAN DMS');
        $pdf->SetKeywords(self::STAMP_MARKER);
        $pdf->AddPage($orientation, 'A4');

        $pageW = (float) $pdf->getPageWidth();
        $pageH = (float) $pdf->getPageHeight();

        $this->drawCorporateHeaderTcpdf($pdf, $meta, 1, 1, $pageW, false);

        // Görseli antet (30mm) ile altbilgi (pageH - 11mm) arasına oranını bozmadan ortala
        $boxX = 12;
        $boxY = 31;
        $boxW = $pageW - 24;
        $boxH = $pageH - 43;

        $pdf->Image($filePath, $boxX, $boxY, $boxW, $boxH, '', '', '', false, 300, '', false, false, 0, 'CM', false, false);

        $this->drawIso10013Footer($pdf, $document, $pageW, $pageH, $meta);
        $this->drawIso10013StatusWatermark($pdf, $document, $pageW, $pageH);

        return $pdf->Output('', 'S');
    }

    /**
     * HTML içeriğini mPDF ile her sayfada tekrarlayan KÖKSAN Kurumsal ISO Anteti + Sayfa No + Altbilgi ile PDF'e çevirir.
     *
     * @param array<string, mixed> $meta
     */
    private function renderHtmlWithCorporateHeaderPdf(string $bodyHtml, Document $document, array $meta, string $orientation = 'P'): string
    {
        $tmpDir = storage_path('app/mpdf_tmp');
        if (!is_dir($tmpDir)) {
            @mkdir($tmpDir, 0775, true);
        }

        $mpdf = new Mpdf([
            'mode'          => 'utf-8',
            'format'        => $orientation === 'L' ? 'A4-L' : 'A4',
            'margin_left'   => 10,
            'margin_right'  => 10,
            'margin_top'    => 32,
            'margin_bottom' => 14,
            'margin_header' => 5,
            'margin_footer' => 5,
            'default_font'  => 'dejavusans',
            'tempDir'       => $tmpDir,
        ]);

        $mpdf->SetCreator('KOKSAN DMS');
        $mpdf->SetKeywords(self::STAMP_MARKER);
        $mpdf->SetTitle($meta['document_number'] . ' - ' . $meta['title']);

        $logoCellHtml = (!empty($meta['logo_exists']) && !empty($meta['logo_path']))
            ? '<img src="' . e((string) $meta['logo_path']) . '" style="max-height: 17mm; max-width: 30mm;" />'
            : '<strong style="color:#1e3a8a; font-size:13pt;">KÖKSAN</strong>';

        $qrDataUri = !empty($meta['verify_url']) ? $this->generateQrImageDataUri((string) $meta['verify_url']) : null;
        $qrCellHtml = $qrDataUri
            ? '<td rowspan="4" width="11%" align="center" valign="middle" style="border: 0.6pt solid #1e293b; padding: 1mm; background: #ffffff;">'
                . '<img src="' . $qrDataUri . '" style="width: 15.5mm; height: 15.5mm;" />'
                . '<div style="font-size: 5pt; font-weight: bold; color: #1e3a8a; margin-top: 1px;">Sürüm Doğrula</div>'
                . '</td>'
            : '';

        $headerHtml = '
            <table width="100%" cellspacing="0" cellpadding="0" style="border-collapse: collapse; font-family: dejavusans; font-size: 7.5pt; color: #0f172a;">
                <tr>
                    <td rowspan="4" width="16%" align="center" valign="middle" style="border: 0.6pt solid #1e293b; padding: 2mm; background: #ffffff;">' . $logoCellHtml . '</td>
                    <td rowspan="4" width="' . ($qrDataUri ? '37%' : '46%') . '" align="center" valign="middle" style="border: 0.6pt solid #1e293b; padding: 2mm; background: #ffffff;">
                        <div style="font-size: 9pt; font-weight: bold; color: #0f172a;">' . e(mb_strtoupper((string) $meta['title'], 'UTF-8')) . '</div>
                        <div style="font-size: 6.8pt; color: #475569; margin-top: 2px;">' . e($meta['document_type']) . ' · ' . e($meta['department']) . '</div>
                    </td>
                    <td width="14%" style="border: 0.6pt solid #1e293b; padding: 1mm 1.5mm; background: #f8fafc;">Doküman No</td>
                    <td width="22%" style="border: 0.6pt solid #1e293b; padding: 1mm 1.5mm; font-weight: bold;">' . e($meta['document_number']) . '</td>
                    ' . $qrCellHtml . '
                </tr>
                <tr>
                    <td style="border: 0.6pt solid #1e293b; padding: 1mm 1.5mm; background: #f8fafc;">Yayın Tarihi</td>
                    <td style="border: 0.6pt solid #1e293b; padding: 1mm 1.5mm; font-weight: bold;">' . e($meta['publish_date']) . '</td>
                </tr>
                <tr>
                    <td style="border: 0.6pt solid #1e293b; padding: 1mm 1.5mm; background: #f8fafc;">Rev. No / Tarihi</td>
                    <td style="border: 0.6pt solid #1e293b; padding: 1mm 1.5mm; font-weight: bold;">' . e($meta['rev_no'] . ' / ' . $meta['rev_date']) . '</td>
                </tr>
                <tr>
                    <td style="border: 0.6pt solid #1e293b; padding: 1mm 1.5mm; background: #f8fafc;">Sayfa No</td>
                    <td style="border: 0.6pt solid #1e293b; padding: 1mm 1.5mm; font-weight: bold;">{PAGENO} / {nbpg}</td>
                </tr>
            </table>';

        $footerColor = !empty($meta['is_warning_status']) ? '#b91c1c' : '#64748b';
        $footerBorder = !empty($meta['is_warning_status']) ? '#dc2626' : '#cbd5e1';
        $footerHtml = '<div style="border-top: 0.5pt solid ' . $footerBorder . '; padding-top: 1.5mm; text-align: center; font-family: dejavusans; font-size: 6.8pt; color: ' . $footerColor . '; font-weight: ' . (!empty($meta['is_warning_status']) ? 'bold' : 'normal') . ';">'
            . e($meta['footer_text'])
            . '</div>';

        $mpdf->SetHTMLHeader($headerHtml);
        $mpdf->SetHTMLFooter($footerHtml);

        // Yürürlük dışı belgelerde diyagonal durum damgası
        $watermarkText = match ((string) $meta['status']) {
            'archived' => 'YÜRÜRLÜKTEN KALDIRILDI',
            'rejected' => 'REDDEDİLDİ — GEÇERSİZ',
            'draft'    => 'TASLAK — ONAYSIZ',
            'pending', 'pending_approval' => 'ONAY BEKLİYOR',
            default    => null,
        };
        if ($watermarkText !== null) {
            $mpdf->SetWatermarkText($watermarkText, 0.13);
            $mpdf->showWatermarkText = true;
        }

        $styledBody = '<style>
            body { font-family: dejavusans, sans-serif; font-size: 9pt; color: #1e293b; line-height: 1.45; }
            table { border-collapse: collapse; width: 100%; margin: 6px 0 12px 0; }
            th, td { border: 0.5pt solid #cbd5e1; padding: 4px 6px; font-size: 8pt; vertical-align: top; }
            th { background: #f1f5f9; font-weight: bold; }
            h1, h2, h3 { color: #0f172a; margin: 8px 0 5px 0; }
            p { margin: 4px 0; }
            img { max-width: 100%; height: auto; }
        </style>' . $bodyHtml;

        $mpdf->WriteHTML($styledBody);

        return (string) $mpdf->Output('', 'S');
    }

    /**
     * TCPDF yerleşik 2D QR üreticisini kullanarak harici paket gerektirmeden Data URI PNG/SVG QR üretir.
     */
    private function generateQrImageDataUri(string $url): ?string
    {
        try {
            if (!class_exists(\TCPDF2DBarcode::class)) {
                $barcodeFile = base_path('vendor/tecnickcom/tcpdf/tcpdf_barcodes_2d.php');
                if (file_exists($barcodeFile)) {
                    require_once $barcodeFile;
                }
            }
            if (!class_exists(\TCPDF2DBarcode::class)) {
                return null;
            }
            $qr = new \TCPDF2DBarcode($url, 'QRCODE,M');
            $pngData = $qr->getBarcodePngData(4, 4, [15, 23, 42]);
            if (is_string($pngData) && $pngData !== '') {
                return 'data:image/png;base64,' . base64_encode($pngData);
            }
            $svgData = $qr->getBarcodeSVGcode(3, 3, '#0f172a');
            if (is_string($svgData) && $svgData !== '') {
                return 'data:image/svg+xml;base64,' . base64_encode($svgData);
            }
        } catch (\Throwable $e) {
            Log::warning('QR Kod oluşturulamadı: ' . $e->getMessage());
        }
        return null;
    }

    /**
     * DOCX dosyasını mPDF'e uygun temiz HTML gövdesine çevirir (PhpWord + güvenli XML fallback).
     */
    private function convertDocxToHtml(string $filePath): string
    {
        try {
            $phpWord = PhpWordIOFactory::load($filePath);
            $writer = PhpWordIOFactory::createWriter($phpWord, 'HTML');
            ob_start();
            $writer->save('php://output');
            $fullHtml = (string) ob_get_clean();

            // Sadece <body> içeriğini çek (mPDF'in kendi başlık/stilleriyle çakışmaması için)
            if (preg_match('/<body[^>]*>(.*?)<\/body>/is', $fullHtml, $m)) {
                $body = trim($m[1]);
                if ($body !== '') {
                    return $body;
                }
            }
        } catch (\Throwable $e) {
            Log::warning('PhpWord HTML dönüştürme fallback devreye girdi: ' . $e->getMessage());
        }

        // Güvenli XML Fallback: paragraflar ve tabloları doğrudan oku
        $zip = new ZipArchive();
        if ($zip->open($filePath) !== true) {
            return '<p>Word belgesi içeriği okunamadı.</p>';
        }
        try {
            $xmlStr = $zip->getFromName('word/document.xml');
            if ($xmlStr === false) {
                return '<p>Word belgesi metin katmanı boş.</p>';
            }
            $xml = @simplexml_load_string($xmlStr);
            if ($xml === false) {
                return '<p>' . nl2br(e(strip_tags($xmlStr))) . '</p>';
            }
            $xml->registerXPathNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
            $html = '';
            foreach ($xml->xpath('//w:body/*') ?: [] as $node) {
                $name = $node->getName();
                if ($name === 'p') {
                    $texts = [];
                    foreach ($node->xpath('.//w:t') ?: [] as $t) {
                        $texts[] = (string) $t;
                    }
                    $line = trim(implode('', $texts));
                    if ($line !== '') {
                        $html .= '<p>' . e($line) . '</p>';
                    }
                } elseif ($name === 'tbl') {
                    $html .= '<table>';
                    foreach ($node->xpath('.//w:tr') ?: [] as $tr) {
                        $html .= '<tr>';
                        foreach ($tr->xpath('./w:tc') ?: [] as $tc) {
                            $cellTexts = [];
                            foreach ($tc->xpath('.//w:t') ?: [] as $t) {
                                $cellTexts[] = (string) $t;
                            }
                            $html .= '<td>' . e(trim(implode(' ', $cellTexts))) . '</td>';
                        }
                        $html .= '</tr>';
                    }
                    $html .= '</table>';
                }
            }
            return $html !== '' ? $html : '<p>Belge içeriği boş görünüyor.</p>';
        } finally {
            $zip->close();
        }
    }

    /**
     * XLSX dosyasının çalışma sayfalarını mPDF için temiz HTML tablolarına dönüştürür.
     */
    private function convertXlsxToHtml(string $filePath): string
    {
        $zip = new ZipArchive();
        if ($zip->open($filePath) !== true) {
            return '<p>Excel dosyası açılamadı.</p>';
        }

        try {
            // 1. Paylaşılan metin tablosu
            $sharedStrings = [];
            $ssXml = $zip->getFromName('xl/sharedStrings.xml');
            if ($ssXml !== false) {
                $ss = @simplexml_load_string($ssXml);
                if ($ss !== false) {
                    foreach ($ss->si as $si) {
                        if (isset($si->t)) {
                            $sharedStrings[] = (string) $si->t;
                        } else {
                            $parts = [];
                            foreach ($si->r as $r) {
                                $parts[] = (string) $r->t;
                            }
                            $sharedStrings[] = implode('', $parts);
                        }
                    }
                }
            }

            // 2. Sayfa isimlerini workbook.xml'den çek
            $sheetNames = [];
            $wbXml = $zip->getFromName('xl/workbook.xml');
            if ($wbXml !== false) {
                $wb = @simplexml_load_string($wbXml);
                if ($wb !== false && isset($wb->sheets->sheet)) {
                    foreach ($wb->sheets->sheet as $sh) {
                        $sheetNames[] = (string) ($sh['name'] ?? 'Sayfa');
                    }
                }
            }

            $html = '';
            $sheetIdx = 1;
            while (($sheetXml = $zip->getFromName("xl/worksheets/sheet{$sheetIdx}.xml")) !== false) {
                $sheetTitle = $sheetNames[$sheetIdx - 1] ?? ("Sayfa {$sheetIdx}");
                $sx = @simplexml_load_string($sheetXml);
                if ($sx === false || !isset($sx->sheetData->row)) {
                    $sheetIdx++;
                    continue;
                }

                $rows = [];
                $maxCols = 0;
                $rowCount = 0;
                foreach ($sx->sheetData->row as $row) {
                    if ($rowCount >= 400) {
                        break; // Aşırı dev dosyalarda PDF belleğini koru
                    }
                    $rowCells = [];
                    foreach ($row->c as $cell) {
                        $ref = (string) ($cell['r'] ?? '');
                        $colLetters = preg_replace('/[^A-Z]/', '', strtoupper($ref));
                        $colIndex = $this->excelColToIndex($colLetters);
                        $type = (string) ($cell['t'] ?? '');
                        $val = '';
                        if ($type === 's') {
                            $idx = (int) ($cell->v ?? -1);
                            $val = $sharedStrings[$idx] ?? '';
                        } elseif ($type === 'inlineStr') {
                            $val = (string) ($cell->is->t ?? '');
                        } else {
                            $val = (string) ($cell->v ?? '');
                        }
                        $rowCells[$colIndex] = $val;
                        if ($colIndex + 1 > $maxCols) {
                            $maxCols = $colIndex + 1;
                        }
                    }
                    if (!empty(array_filter($rowCells, static fn ($v) => trim((string) $v) !== ''))) {
                        $rows[] = $rowCells;
                        $rowCount++;
                    }
                }

                $maxCols = min($maxCols, 24);
                if (!empty($rows) && $maxCols > 0) {
                    if ($sheetIdx > 1) {
                        $html .= '<pagebreak />';
                    }
                    $html .= '<div style="font-weight:bold; font-size:9.5pt; color:#1e3a8a; margin-bottom:5px;">Çalışma Sayfası: ' . e($sheetTitle) . '</div>';
                    $html .= '<table>';
                    foreach ($rows as $rIdx => $rCells) {
                        $tag = $rIdx === 0 ? 'th' : 'td';
                        $html .= '<tr>';
                        for ($c = 0; $c < $maxCols; $c++) {
                            $html .= "<{$tag}>" . e((string) ($rCells[$c] ?? '')) . "</{$tag}>";
                        }
                        $html .= '</tr>';
                    }
                    $html .= '</table>';
                }

                $sheetIdx++;
            }

            return $html !== '' ? $html : '<p>Excel dosyasında görüntülenebilir veri bulunamadı.</p>';
        } finally {
            $zip->close();
        }
    }

    private function excelColToIndex(string $letters): int
    {
        $index = 0;
        $len = strlen($letters);
        for ($i = 0; $i < $len; $i++) {
            $index = $index * 26 + (ord($letters[$i]) - ord('A') + 1);
        }
        return max(0, $index - 1);
    }

    private function convertCsvToHtml(string $filePath): string
    {
        $fh = @fopen($filePath, 'r');
        if (!$fh) {
            return '<p>CSV dosyası okunamadı.</p>';
        }
        $html = '<table>';
        $rowIdx = 0;
        try {
            while (($row = fgetcsv($fh, 0, ';')) !== false && $rowIdx < 400) {
                if (count($row) === 1 && str_contains((string) $row[0], ',')) {
                    $row = str_getcsv((string) $row[0]);
                }
                $tag = $rowIdx === 0 ? 'th' : 'td';
                $html .= '<tr>';
                foreach ($row as $cell) {
                    $clean = preg_replace('/^\xEF\xBB\xBF/', '', (string) $cell) ?? (string) $cell;
                    $html .= "<{$tag}>" . e($clean) . "</{$tag}>";
                }
                $html .= '</tr>';
                $rowIdx++;
            }
        } finally {
            fclose($fh);
        }
        return $html . '</table>';
    }

    /**
     * ISO 10013:2021 Md. 4.3.2 & 4.4.5 altbilgi bandını her sayfanın altına taşmasız çizer.
     *
     * @param array<string, mixed>|null $meta
     */
    private function drawIso10013Footer(Fpdi $pdf, Document $document, float $pageW, float $pageH, ?array $meta = null): void
    {
        $meta = $meta ?? $this->getHeaderMetadata($document);
        $footerText = (string) $meta['footer_text'];
        $isWarningStatus = !empty($meta['is_warning_status']);

        $pdf->SetAlpha(1);
        $pdf->SetDrawColor($isWarningStatus ? 220 : 180, $isWarningStatus ? 38 : 190, $isWarningStatus ? 38 : 200);
        $pdf->SetLineWidth(0.25);
        $lineY = $pageH - 8.2;
        $pdf->Line(10, $lineY, $pageW - 10, $lineY);

        $pdf->SetXY(10, $pageH - 7.4);
        $pdf->SetFont('dejavusans', $isWarningStatus ? 'B' : '', 6.5);
        if ($isWarningStatus) {
            $pdf->SetTextColor(185, 28, 28);
        } else {
            $pdf->SetTextColor(90, 100, 115);
        }
        $pdf->Cell($pageW - 20, 5.2, $footerText, 0, 0, 'C', false, '', 1);
        $pdf->SetTextColor(0, 0, 0);
    }

    /**
     * Yürürlükte olmayan (taslak, onay bekleyen, arşiv/geçersiz, reddedilmiş) PDF'lere yarı saydam diyagonal durum damgası basar.
     */
    private function drawIso10013StatusWatermark(Fpdi $pdf, Document $document, float $pageW, float $pageH): void
    {
        $status = (string) ($document->status ?? 'published');

        $stampConfig = match ($status) {
            'archived' => ['text' => 'YÜRÜRLÜKTEN KALDIRILDI', 'rgb' => [185, 28, 28], 'size' => 30],
            'rejected' => ['text' => 'REDDEDİLDİ — GEÇERSİZ', 'rgb' => [185, 28, 28], 'size' => 30],
            'draft'    => ['text' => 'TASLAK — ONAYSIZ', 'rgb' => [180, 83, 9], 'size' => 34],
            'pending', 'pending_approval' => ['text' => 'ONAY BEKLİYOR', 'rgb' => [180, 83, 9], 'size' => 36],
            default    => null,
        };

        if ($stampConfig === null) {
            return;
        }

        $cx = $pageW / 2;
        $cy = $pageH / 2;

        $pdf->StartTransform();
        $pdf->SetAlpha(0.14);
        $pdf->SetTextColor($stampConfig['rgb'][0], $stampConfig['rgb'][1], $stampConfig['rgb'][2]);
        $pdf->SetFont('dejavusans', 'B', $stampConfig['size']);
        $pdf->Rotate(42, $cx, $cy);
        $pdf->SetXY(0, $cy - 12);
        $pdf->Cell($pageW, 24, $stampConfig['text'], 0, 0, 'C', false, '', 1);
        $pdf->StopTransform();
        $pdf->SetAlpha(1);
        $pdf->SetTextColor(0, 0, 0);
    }

    /**
     * Geriye dönük uyumluluk için boolean yardımcı metot.
     */
    public function isAlreadyStamped(string $filePath): bool
    {
        return $this->detectStampState($filePath) !== 'raw';
    }

    /**
     * PDF'in mevcut damga durumunu sınıflandırır.
     */
    public function detectStampState(string $filePath): string
    {
        try {
            $fileSize = @filesize($filePath);
            if ($fileSize === false || $fileSize === 0) {
                return 'raw';
            }

            $head = @file_get_contents($filePath, false, null, 0, min(65536, $fileSize)) ?: '';
            $tailOffset = max(0, $fileSize - 65536);
            $tail = $tailOffset > 0 ? (@file_get_contents($filePath, false, null, $tailOffset) ?: '') : '';
            $metaChunk = $head . "\n" . $tail;

            if (
                str_contains($metaChunk, self::STAMP_MARKER) ||
                str_contains($metaChunk, mb_convert_encoding(self::STAMP_MARKER, 'UTF-16BE', 'UTF-8'))
            ) {
                return 'dms_stamped';
            }

            $hasTcpdfSignature = (bool) preg_match('/TCPDF\s+\d/i', $metaChunk)
                || str_contains($metaChunk, mb_convert_encoding('TCPDF', 'UTF-16BE', 'UTF-8'));

            if ($hasTcpdfSignature) {
                return 'dms_stamped';
            }

            if ($fileSize <= 15 * 1024 * 1024 && class_exists(PdfParser::class)) {
                $parser = new PdfParser();
                $parsed = $parser->parseFile($filePath);
                $details = $parsed->getDetails();

                $producer = (string) ($details['Producer'] ?? '');
                $creator = (string) ($details['Creator'] ?? '');
                $keywords = (string) ($details['Keywords'] ?? '');

                if (
                    str_contains($keywords, self::STAMP_MARKER) ||
                    stripos($producer, 'TCPDF') !== false ||
                    stripos($creator, 'TCPDF') !== false ||
                    stripos($creator, 'KOKSAN DMS') !== false
                ) {
                    return 'dms_stamped';
                }

                $pages = $parsed->getPages();
                if (!empty($pages)) {
                    $firstPageText = mb_strtolower($pages[0]->getText(), 'UTF-8');
                    $hasDocNoLabel = str_contains($firstPageText, 'doküman no') || str_contains($firstPageText, 'dokuman no');
                    $hasRevLabel = str_contains($firstPageText, 'rev. no')
                        || str_contains($firstPageText, 'revizyon no')
                        || str_contains($firstPageText, 'yayın tarihi')
                        || str_contains($firstPageText, 'yayin tarihi');

                    if ($hasDocNoLabel && $hasRevLabel) {
                        return 'external_header';
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning('PDF damga durumu kontrol edilemedi: ' . $e->getMessage());
        }

        return 'raw';
    }
}
