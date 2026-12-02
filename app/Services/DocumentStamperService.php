<?php

namespace App\Services;

use App\Models\Document;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use setasign\Fpdi\Tcpdf\Fpdi;
use Smalot\PdfParser\Parser as PdfParser;

class DocumentStamperService
{
    private const STAMP_MARKER = 'KOKSAN_DMS_STAMPED';

    /**
     * İndirilen/önizlenen PDF'in üzerine tek seferlik, taşmasız ISO Antetini basar.
     * - Ham (antetsiz) PDF: Sayfayı %88 küçültüp aşağı kaydırır (yOffset=32mm) ve tepeye antet basar.
     * - Eski sistemde (TCPDF ile) diske damgalı kaydedilmiş PDF: Sayfayı tekrar küçültmeden %100 korur,
     *   sadece tepedeki eski antet bandını (y=0..30mm) temiz beyaz maske ile kapatıp güncel ve taşmasız
     *   anteti tek seferlik olarak tam üstüne basar (Çift antet ve eski taşma sorununu kesin çözer).
     * - Harici olarak kendi antetine sahip (TCPDF dışı) PDF: Çift antet oluşmaması için dokunmadan döndürür.
     */
    public function stampPdf(Document $document): string
    {
        $version = $document->currentVersion;

        if (!$version || empty($version->file_path)) {
            throw new \Exception("Bu belgeye ait fiziksel bir dosya bulunamadı.");
        }

        $filePath = Storage::disk('local')->path($version->file_path);

        if (!file_exists($filePath)) {
            throw new \Exception("Fiziksel PDF dosyası diskte bulunamadı.");
        }

        $stampState = $this->detectStampState($filePath);

        // Harici bir araçla hazırlanmış ve kendi ISO antetini içeren PDF'e dokunma
        if ($stampState === 'external_header') {
            $rawContent = file_get_contents($filePath);
            if ($rawContent !== false) {
                return $rawContent;
            }
        }

        // Eski veya yeni DMS damgalı PDF ise: Sayfayı küçültmeden eski antetin üstünü temizle ve güncel anteti bas
        $replaceExistingDmsStamp = ($stampState === 'dms_stamped');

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

            $pdf->AddPage($size['orientation'], $size);

            $pageW = (float) $size['width'];
            $pageH = (float) $size['height'];

            if ($replaceExistingDmsStamp) {
                // Eski DMS damgalı PDF: Orijinal sayfa zaten %88 küçültülüp y=32mm'ye kaydırılmış durumda.
                // Tekrar küçültmeden %100 yerleştir ve tepedeki eski/taşmış antet bandını (0..30mm) beyaz maskeyle temizle.
                $pdf->useTemplate($templateId, 0, 0, $pageW, $pageH);
                $pdf->SetAlpha(1);
                $pdf->Rect(0, 0, $pageW, 30.5, 'F', [], [255, 255, 255]);
            } else {
                // Ham PDF: %88 küçültüp aşağı kaydır, üstte antet alanı aç
                $scale = 0.88;
                $newW = $pageW * $scale;
                $newH = $pageH * $scale;

                $xOffset = ($pageW - $newW) / 2;
                $yOffset = 32;

                $pdf->useTemplate($templateId, $xOffset, $yOffset, $newW, $newH);
            }

            // --- 2. ANTET ÇİZİMİ (TAŞMA KORUMALI, GÜNCEL METADATA İLE) ---
            $pdf->SetAlpha(1);
            $pdf->SetFillColor(255, 255, 255);
            $pdf->SetDrawColor(0, 0, 0);
            $pdf->SetLineWidth(0.3);
            $pdf->SetCellPaddings(1.2, 0.4, 1.2, 0.4);

            $x = 10;
            $y = 6;
            $h = 22;
            $usableW = max(160, $pageW - 20); // A4 dikey: 190mm, yatay: 277mm

            $w1 = 34; // Logo
            $w3 = 25; // Etiketler (Doküman No, Yayın Tarihi vb.)
            $w4 = 52; // Değerler (Uzun doküman kodları için geniş tutuldu)
            $w2 = max(50, $usableW - $w1 - $w3 - $w4); // Başlık (A4 dikey: 79mm)

            // Logo Hücresi
            $pdf->SetXY($x, $y);
            $pdf->Cell($w1, $h, '', 1, 0, 'C', true);
            $logoPath = public_path('assets/images/koksan-logo.jpg');
            if (file_exists($logoPath)) {
                $pdf->Image($logoPath, $x + 2, $y + 2, $w1 - 4, $h - 4, '', '', '', false, 300, '', false, false, 0, 'CM');
            } else {
                $pdf->SetXY($x, $y);
                $pdf->SetFont('dejavusans', 'B', 15);
                $pdf->SetTextColor(30, 58, 138);
                $pdf->Cell($w1, $h, "KÖKSAN", 0, 0, 'C', false);
            }

            // Başlık Hücresi
            $pdf->SetTextColor(0, 0, 0);
            $title = mb_strtoupper((string) $document->title, 'UTF-8');
            $pdf->SetFont('dejavusans', 'B', mb_strlen($title) > 50 ? 7 : 8.5);
            $pdf->MultiCell($w2, $h, $title, 1, 'C', true, 0, $x + $w1, $y, true, 0, false, true, $h, 'M');

            // Bilgi Satırları
            $publishDate = $document->created_at ? $document->created_at->format('d.m.Y') : now()->format('d.m.Y');
            $revNo = $version->version_number ?? '0';
            $revDate = $version->created_at ? $version->created_at->format('d.m.Y') : $publishDate;
            $rowH = $h / 4;
            $docNumberStr = trim((string) $document->document_number);
            $docNoFontSize = mb_strlen($docNumberStr) > 26 ? 6 : (mb_strlen($docNumberStr) > 18 ? 6.5 : 7);

            // 1. Satır: Doküman No (stretch = 1 => hücreden taşarsa otomatik yatay sığdırır)
            $pdf->SetXY($x + $w1 + $w2, $y);
            $pdf->SetFont('dejavusans', '', 7);
            $pdf->Cell($w3, $rowH, 'Doküman No', 1, 0, 'L', true, '', 1);
            $pdf->SetFont('dejavusans', 'B', $docNoFontSize);
            $pdf->Cell($w4, $rowH, $docNumberStr, 1, 0, 'L', true, '', 1);

            // 2. Satır: Yayın Tarihi
            $pdf->SetXY($x + $w1 + $w2, $y + $rowH);
            $pdf->SetFont('dejavusans', '', 7);
            $pdf->Cell($w3, $rowH, 'Yayın Tarihi', 1, 0, 'L', true, '', 1);
            $pdf->SetFont('dejavusans', 'B', 7);
            $pdf->Cell($w4, $rowH, $publishDate, 1, 0, 'L', true, '', 1);

            // 3. Satır: Rev. No / Tarihi
            $pdf->SetXY($x + $w1 + $w2, $y + ($rowH * 2));
            $pdf->SetFont('dejavusans', '', 7);
            $pdf->Cell($w3, $rowH, 'Rev. No / Tarihi', 1, 0, 'L', true, '', 1);
            $pdf->SetFont('dejavusans', 'B', 7);
            $pdf->Cell($w4, $rowH, $revNo . ' / ' . $revDate, 1, 0, 'L', true, '', 1);

            // 4. Satır: Sayfa No
            $pdf->SetXY($x + $w1 + $w2, $y + ($rowH * 3));
            $pdf->SetFont('dejavusans', '', 7);
            $pdf->Cell($w3, $rowH, 'Sayfa No', 1, 0, 'L', true, '', 1);
            $pdf->SetFont('dejavusans', 'B', 7);
            $pdf->Cell($w4, $rowH, $pageNo . ' / ' . $pageCount, 1, 0, 'L', true, '', 1);
        }

        return $pdf->Output('', 'S');
    }

    /**
     * Geriye dönük uyumluluk için boolean yardımcı metot.
     */
    public function isAlreadyStamped(string $filePath): bool
    {
        return $this->detectStampState($filePath) !== 'raw';
    }

    /**
     * PDF'in mevcut damga durumunu sınıflandırır:
     * - 'dms_stamped': KÖKSAN DMS (eski TCPDF veya yeni KOKSAN_DMS_STAMPED) tarafından damgalanmış
     * - 'external_header': Harici araçla üretilmiş ama kendi ISO antetine sahip
     * - 'raw': Ham, antetsiz PDF
     */
    public function detectStampState(string $filePath): string
    {
        try {
            $fileSize = @filesize($filePath);
            if ($fileSize === false || $fileSize === 0) {
                return 'raw';
            }

            // 1. Hızlı Binary Metadata Kontrolü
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

            // 2. İçerik Bazlı Kontrol (Makul boyutlu PDF'lerde)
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
                    $headerMatches = 0;
                    foreach (['doküman no', 'yayın tarihi', 'rev. no / tarihi', 'sayfa no'] as $label) {
                        if (str_contains($firstPageText, $label)) {
                            $headerMatches++;
                        }
                    }

                    if ($headerMatches >= 3) {
                        return 'external_header';
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning('PDF mevcut antet kontrolü sırasında uyarı: ' . $e->getMessage(), ['file' => $filePath]);
        }

        return 'raw';
    }
}
