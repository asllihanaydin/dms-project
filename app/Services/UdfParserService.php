<?php

namespace App\Services;

use App\Models\Document;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use ZipArchive;

class UdfParserService
{
    public const MIME_TYPE = 'application/vnd.uyap.udf';

    /**
     * Bir dosya yolu veya orijinal dosya adının UYAP (.udf) dosyası olup olmadığını belirler.
     */
    public function isUdfFile(?string $filePath = null, ?string $originalName = null, ?string $mimeType = null): bool
    {
        if ($mimeType === self::MIME_TYPE) {
            return true;
        }

        if ($originalName && strtolower(pathinfo($originalName, PATHINFO_EXTENSION)) === 'udf') {
            return true;
        }

        if ($filePath && strtolower(pathinfo($filePath, PATHINFO_EXTENSION)) === 'udf') {
            return true;
        }

        return false;
    }

    /**
     * Yüklenen .udf dosyasının gerçekten geçerli bir UYAP belgesi (ZIP içinde content.xml veya UYAP XML)
     * olup olmadığını doğrular. Sahte uzantılı zararlı dosyaları engeller.
     */
    public function validateUdfUpload(UploadedFile $file): bool
    {
        $realPath = $file->getRealPath();
        if (!$realPath || !file_exists($realPath)) {
            return false;
        }

        return $this->readContentXml($realPath) !== null;
    }

    /**
     * Bir .udf dosyasını ayrıştırır: düz metin, güvenli HTML, e-imza durumu ve hukuki üst verileri döner.
     *
     * @return array{
     *     text: string,
     *     html: string,
     *     is_signed: bool,
     *     metadata: array<string, string>
     * }
     */
    public function parse(string $filePath): array
    {
        $result = [
            'text' => '',
            'html' => '',
            'is_signed' => false,
            'metadata' => [],
        ];

        if (!file_exists($filePath)) {
            return $result;
        }

        $isSigned = false;
        $xmlString = $this->readContentXml($filePath, $isSigned);
        $result['is_signed'] = $isSigned;

        if ($xmlString === null || trim($xmlString) === '') {
            return $result;
        }

        // UTF-8 normalizasyonu
        $xmlString = $this->ensureUtf8($xmlString);

        $prevUseErrors = libxml_use_internal_errors(true);
        try {
            $dom = new \DOMDocument('1.0', 'UTF-8');
            // XXE koruması: LIBXML_NONET dış kaynak erişimini engeller
            $loaded = $dom->loadXML($xmlString, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_COMPACT);

            if (!$loaded) {
                libxml_clear_errors();
                return $result;
            }

            $xpath = new \DOMXPath($dom);
            $contentNode = $xpath->query('/template/content')->item(0)
                ?? $xpath->query('//content')->item(0);

            $rawText = $contentNode ? (string) $contentNode->textContent : '';
            $rawText = str_replace(["\r\n", "\r"], "\n", $rawText);
            $result['text'] = trim($rawText);

            // Biçimli HTML üret (elements/paragraph yapısı varsa kullan, yoksa temiz satır kırılımı)
            $elementsNode = $xpath->query('/template/elements')->item(0);
            $renderedHtml = $elementsNode && $rawText !== ''
                ? $this->buildHtmlFromElements($elementsNode, $rawText)
                : '';

            if (trim(strip_tags($renderedHtml)) === '' && $result['text'] !== '') {
                $renderedHtml = $this->buildFallbackHtml($result['text']);
            }

            $result['html'] = $renderedHtml;
            $result['metadata'] = $this->extractLegalMetadata($result['text']);
        } catch (\Throwable $e) {
            Log::warning('UYAP UDF ayrıştırma uyarısı: ' . $e->getMessage(), ['file' => $filePath]);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($prevUseErrors);
        }

        return $result;
    }

    /**
     * .udf belgesini tarayıcıda önizlemek veya PDF olarak indirmek için temiz A4 PDF binary'sine dönüştürür.
     */
    public function renderAsPdf(string $filePath, ?Document $document = null): string
    {
        $parsed = $this->parse($filePath);
        $bodyHtml = $parsed['html'] !== ''
            ? $parsed['html']
            : '<p style="color:#64748b; font-style:italic;">Bu UYAP (.udf) belgesinden okunabilir metin içeriği çıkarılamadı.</p>';

        $signedBadge = $parsed['is_signed']
            ? '<span style="display:inline-block; background:#dcfce7; color:#166534; border:1px solid #86efac; padding:2px 8px; border-radius:4px; font-size:8pt; font-weight:bold;">e-İmzalı UYAP Belgesi</span>'
            : '<span style="display:inline-block; background:#eff6ff; color:#1e40af; border:1px solid #bfdbfe; padding:2px 8px; border-radius:4px; font-size:8pt; font-weight:bold;">UYAP Belgesi (.udf)</span>';

        $metaLines = [];
        if (!empty($parsed['metadata']['mahkeme'])) {
            $metaLines[] = '<strong>Birim/Mahkeme:</strong> ' . htmlspecialchars($parsed['metadata']['mahkeme'], ENT_QUOTES, 'UTF-8');
        }
        if (!empty($parsed['metadata']['esas_no'])) {
            $metaLines[] = '<strong>Esas No:</strong> ' . htmlspecialchars($parsed['metadata']['esas_no'], ENT_QUOTES, 'UTF-8');
        }
        if (!empty($parsed['metadata']['karar_no'])) {
            $metaLines[] = '<strong>Karar No:</strong> ' . htmlspecialchars($parsed['metadata']['karar_no'], ENT_QUOTES, 'UTF-8');
        }

        $metaBarHtml = '';
        if (!empty($metaLines) || $parsed['is_signed']) {
            $metaJoined = implode(' &nbsp;|&nbsp; ', $metaLines);
            $metaBarHtml = "<div class='udf-meta-bar'>{$signedBadge}" . ($metaJoined !== '' ? " &nbsp;&nbsp; {$metaJoined}" : '') . "</div>";
        }

        $docTitle = $document ? htmlspecialchars((string) $document->title, ENT_QUOTES, 'UTF-8') : 'UYAP Belgesi';

        $fullHtml = <<<HTML
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <title>{$docTitle}</title>
    <style>
        @page {
            size: A4;
            margin: 18mm 18mm 18mm 18mm;
        }
        body {
            font-family: 'DejaVu Sans', sans-serif;
            font-size: 9.5pt;
            line-height: 1.5;
            color: #111827;
            margin: 0;
            padding: 0;
        }
        .udf-meta-bar {
            background: #f8fafc;
            border: 1px solid #cbd5e1;
            border-radius: 4px;
            padding: 7px 10px;
            margin-bottom: 14px;
            font-size: 8pt;
            color: #334155;
        }
        .udf-body p {
            margin: 0 0 6px 0;
            word-wrap: break-word;
        }
        .udf-body table {
            width: 100%;
            border-collapse: collapse;
            margin: 10px 0;
            font-size: 8.5pt;
        }
        .udf-body td, .udf-body th {
            border: 1px solid #94a3b8;
            padding: 5px 7px;
            vertical-align: top;
        }
        .udf-footer {
            margin-top: 20px;
            padding-top: 8px;
            border-top: 1px solid #e2e8f0;
            font-size: 7.5pt;
            color: #64748b;
            text-align: center;
        }
    </style>
</head>
<body>
    {$metaBarHtml}
    <div class="udf-body">
        {$bodyHtml}
    </div>
    <div class="udf-footer">
        Bu önizleme KÖKSAN DMS UYAP (.udf) dönüştürücüsü tarafından orijinal içerik korunarak üretilmiştir.
    </div>
</body>
</html>
HTML;

        $options = new Options();
        $options->set('isHtml5ParserEnabled', true);
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($fullHtml, 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        return $dompdf->output();
    }

    /**
     * Düz metin içinden Türk yargı/UYAP belgelerine özgü üst verileri (Mahkeme, Esas No, Karar No) çıkarır.
     *
     * @return array<string, string>
     */
    public function extractLegalMetadata(string $text): array
    {
        if (trim($text) === '') {
            return [];
        }

        $meta = [];

        // 1. Mahkeme / İcra Müdürlüğü / Başsavcılık adı
        if (preg_match('/((?:T\.?\s*C\.?\s*)?[A-ZÇĞİÖŞÜ0-9\.\s\-]{3,90}?(?:MAHKEMESİ|İCRA\s+MÜDÜRLÜĞÜ|İCRA\s+DAİRESİ|CUMHURİYET\s+BAŞSAVCILIĞI|BÖLGE\s+ADLİYE\s+MAHKEMESİ))/u', $text, $m)) {
            $court = preg_replace('/\s+/', ' ', trim($m[1]));
            if (mb_strlen($court, 'UTF-8') >= 8 && mb_strlen($court, 'UTF-8') <= 140) {
                $meta['mahkeme'] = $court;
            }
        }

        // 2. Esas No (Örn: "Esas No : 2026/123", "2026/123 E.")
        if (preg_match('/ESAS\s*(?:NO|NUMARASI)?\s*[:\.\-]?\s*(\d{4}\s*\/\s*\d+)/iu', $text, $m)) {
            $meta['esas_no'] = preg_replace('/\s+/', '', $m[1]);
        } elseif (preg_match('/\b(\d{4}\s*\/\s*\d+)\s*E\.?\b/u', $text, $m)) {
            $meta['esas_no'] = preg_replace('/\s+/', '', $m[1]);
        }

        // 3. Karar No (Örn: "Karar No : 2026/456", "2026/456 K.")
        if (preg_match('/KARAR\s*(?:NO|NUMARASI)?\s*[:\.\-]?\s*(\d{4}\s*\/\s*\d+)/iu', $text, $m)) {
            $meta['karar_no'] = preg_replace('/\s+/', '', $m[1]);
        } elseif (preg_match('/\b(\d{4}\s*\/\s*\d+)\s*K\.?\b/u', $text, $m)) {
            $meta['karar_no'] = preg_replace('/\s+/', '', $m[1]);
        }

        // 4. Belge/Karar Tarihi
        if (preg_match('/(?:KARAR\s+TARİHİ|TARİH)\s*[:\.\-]?\s*(\d{2}[\.\/]\d{2}[\.\/]\d{4})/iu', $text, $m)) {
            $meta['belge_tarihi'] = str_replace('/', '.', $m[1]);
        }

        return $meta;
    }

    /**
     * .udf ZIP arşivinden (veya doğrudan XML dosyası ise) content.xml içeriğini okur.
     */
    private function readContentXml(string $filePath, bool &$isSigned = false): ?string
    {
        $isSigned = false;

        if (class_exists(ZipArchive::class)) {
            $zip = new ZipArchive();
            if ($zip->open($filePath) === true) {
                try {
                    // e-İmza dosyası var mı kontrol et (UYAP standart olarak sign.sgn ekler)
                    for ($i = 0; $i < $zip->numFiles; $i++) {
                        $entryName = strtolower((string) $zip->getNameIndex($i));
                        if (
                            $entryName === 'sign.sgn' ||
                            str_ends_with($entryName, '.sgn') ||
                            str_ends_with($entryName, '.p7s')
                        ) {
                            $isSigned = true;
                        }
                    }

                    $xml = $zip->getFromName('content.xml');
                    if ($xml === false) {
                        // Büyük/küçük harf farkı varsa ara
                        for ($i = 0; $i < $zip->numFiles; $i++) {
                            $name = (string) $zip->getNameIndex($i);
                            if (strtolower(basename($name)) === 'content.xml') {
                                $xml = $zip->getFromIndex($i);
                                break;
                            }
                        }
                    }

                    if (is_string($xml) && str_contains($xml, '<template')) {
                        return $xml;
                    }
                } finally {
                    $zip->close();
                }
            }
        }

        // Bazı eski veya imzasız dışa aktarmalarda dosya doğrudan düz XML olabilir
        $head = @file_get_contents($filePath, false, null, 0, 512);
        if (is_string($head) && str_contains($head, '<template')) {
            $full = @file_get_contents($filePath);
            if (is_string($full) && str_contains($full, '<content')) {
                return $full;
            }
        }

        return null;
    }

    /**
     * UYAP <elements> ağacından (paragraph, content, table, row, cell) XSS-güvenli HTML oluşturur.
     */
    private function buildHtmlFromElements(\DOMNode $elementsNode, string $rawText): string
    {
        $html = '';
        $textLen = mb_strlen($rawText, 'UTF-8');

        foreach ($elementsNode->childNodes as $child) {
            if (!$child instanceof \DOMElement) {
                continue;
            }

            $tag = strtolower($child->tagName);
            if ($tag === 'paragraph') {
                $html .= $this->renderParagraphNode($child, $rawText, $textLen);
            } elseif ($tag === 'table') {
                $html .= $this->renderTableNode($child, $rawText, $textLen);
            }
        }

        return $html;
    }

    private function renderParagraphNode(\DOMElement $pNode, string $rawText, int $textLen): string
    {
        $alignment = $pNode->getAttribute('Alignment');
        $alignCss = match ($alignment) {
            '1' => 'center',
            '2' => 'right',
            '3' => 'justify',
            default => 'left',
        };

        $inner = '';
        foreach ($pNode->childNodes as $child) {
            if (!$child instanceof \DOMElement) {
                continue;
            }
            $tag = strtolower($child->tagName);
            if ($tag === 'content' || $tag === 'field') {
                $start = (int) $child->getAttribute('startOffset');
                $length = (int) $child->getAttribute('length');
                if ($length <= 0 || $start < 0 || $start >= $textLen) {
                    continue;
                }

                $segment = mb_substr($rawText, $start, $length, 'UTF-8');
                $segment = str_replace("\t", '    ', $segment);
                $escaped = nl2br(htmlspecialchars($segment, ENT_QUOTES, 'UTF-8'));

                $isBold = strtolower($child->getAttribute('bold')) === 'true';
                $isItalic = strtolower($child->getAttribute('italic')) === 'true';
                $isUnderline = strtolower($child->getAttribute('underline')) === 'true';

                if ($isBold) {
                    $escaped = "<strong>{$escaped}</strong>";
                }
                if ($isItalic) {
                    $escaped = "<em>{$escaped}</em>";
                }
                if ($isUnderline) {
                    $escaped = "<u>{$escaped}</u>";
                }

                $inner .= $escaped;
            } elseif ($tag === 'space') {
                $inner .= '&nbsp;';
            }
        }

        if (trim(strip_tags($inner)) === '') {
            return '<p style="height: 6px;">&nbsp;</p>';
        }

        return "<p style=\"text-align: {$alignCss};\">{$inner}</p>\n";
    }

    private function renderTableNode(\DOMElement $tableNode, string $rawText, int $textLen): string
    {
        $rowsHtml = '';
        foreach ($tableNode->childNodes as $rowNode) {
            if (!$rowNode instanceof \DOMElement || strtolower($rowNode->tagName) !== 'row') {
                continue;
            }

            $cellsHtml = '';
            foreach ($rowNode->childNodes as $cellNode) {
                if (!$cellNode instanceof \DOMElement || strtolower($cellNode->tagName) !== 'cell') {
                    continue;
                }

                $cellInner = '';
                foreach ($cellNode->childNodes as $cellChild) {
                    if ($cellChild instanceof \DOMElement && strtolower($cellChild->tagName) === 'paragraph') {
                        $cellInner .= $this->renderParagraphNode($cellChild, $rawText, $textLen);
                    }
                }
                $cellsHtml .= "<td>{$cellInner}</td>";
            }

            if ($cellsHtml !== '') {
                $rowsHtml .= "<tr>{$cellsHtml}</tr>\n";
            }
        }

        if ($rowsHtml === '') {
            return '';
        }

        return "<table><tbody>{$rowsHtml}</tbody></table>\n";
    }

    private function buildFallbackHtml(string $plainText): string
    {
        $lines = explode("\n", $plainText);
        $html = '';
        foreach ($lines as $line) {
            $trimmed = rtrim($line);
            if ($trimmed === '') {
                $html .= '<p style="height:6px;">&nbsp;</p>';
            } else {
                $html .= '<p>' . htmlspecialchars($trimmed, ENT_QUOTES, 'UTF-8') . '</p>';
            }
        }
        return $html;
    }

    private function ensureUtf8(string $content): string
    {
        if (mb_check_encoding($content, 'UTF-8')) {
            return $content;
        }

        $converted = @mb_convert_encoding($content, 'UTF-8', 'ISO-8859-9, Windows-1254');
        return is_string($converted) ? $converted : $content;
    }
}
