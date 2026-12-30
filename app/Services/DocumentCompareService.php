<?php

namespace App\Services;

use App\Models\Document;
use App\Models\DocumentVersion;
use DOMDocument;
use DOMXPath;
use Exception;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Jfcherng\Diff\Differ;
use Jfcherng\Diff\DiffHelper;
use Jfcherng\Diff\Renderer\RendererConstant;
use PhpOffice\PhpWord\Element\AbstractContainer;
use PhpOffice\PhpWord\Element\Table;
use PhpOffice\PhpWord\IOFactory as PhpWordIOFactory;
use Smalot\PdfParser\Parser as PdfParser;
use ZipArchive;

class DocumentCompareService
{
    private const IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'bmp'];
    private const TABULAR_EXTENSIONS = ['xlsx', 'csv'];

    /**
     * İki versiyonu karşılaştırır; hem metin diff (değişiklik odaklı & tam metin),
     * hem istatistik, hem sürüm meta verisi, hem de görsel diff verilerini döner.
     *
     * @throws Exception
     */
    public function compare(Document $document, DocumentVersion $oldVersion, DocumentVersion $newVersion): array
    {
        $oldVersion->loadMissing('createdBy');
        $newVersion->loadMissing('createdBy');

        // 1. Fiziksel dosya varlığını doğrula ve şifreliyse geçici çözülmüş yollarla kıyasla
        $secureStorage = app(SecureStorageService::class);
        if (!$secureStorage->exists($oldVersion->file_path) || !$secureStorage->exists($newVersion->file_path)) {
            throw new Exception('Karşılaştırılacak fiziksel dosyalardan biri veya ikisi bulunamadı.');
        }

        return $secureStorage->withDecryptedTempFiles([
            'old' => $oldVersion->file_path,
            'new' => $newVersion->file_path,
        ], function (array $paths) use ($document, $oldVersion, $newVersion): array {
            $oldFilePath = $paths['old'];
            $newFilePath = $paths['new'];

            // 2. Dosya uzantılarını tespit et (Farklı formatlar arasında da metin diff desteklenir: örn. DOCX ↔ PDF)
            $oldExt = $this->resolveExtension($oldFilePath, $oldVersion);
            $newExt = $this->resolveExtension($newFilePath, $newVersion);
            $isCrossFormat = $oldExt !== $newExt;

            // 3. Metinleri çıkar (PDF, DOCX/Tablo, XLSX, CSV, UYAP UDF, TXT, HTML vb.)
            $oldRawText = $this->extractText($oldFilePath, $oldExt);
            $newRawText = $this->extractText($newFilePath, $newExt);

            // 4. Metinleri karşılaştırma için akıllı şekilde normalize et
            $oldText = $this->normalizeExtractedText($oldRawText, $oldExt);
            $newText = $this->normalizeExtractedText($newRawText, $newExt);

            $oldTextExtracted = trim($oldText) !== '';
            $newTextExtracted = trim($newText) !== '';
            $isTextIdentical = ($oldText === $newText) && ($oldTextExtracted || $newTextExtracted);

            // 5. Hem "Sadece Değişiklikler (3 satır bağlam)" hem "Tüm Metin" Unified Diff üret
            $oldLabel = $this->buildDiffLabel($oldVersion, 'Eski_Versiyon');
            $newLabel = $this->buildDiffLabel($newVersion, 'Guncel_Versiyon');

            $changesDiff = '';
            $allDiff = '';

            if (($oldTextExtracted || $newTextExtracted) && !$isTextIdentical) {
                $changesDiff = $this->generateUnifiedDiff($oldText, $newText, 3, $oldLabel, $newLabel);
                $allDiff = $this->generateUnifiedDiff($oldText, $newText, Differ::CONTEXT_ALL, $oldLabel, $newLabel);
            }

            // 6. İstatistikleri hesapla
            $stats = $this->computeStats($oldText, $newText, $changesDiff, $oldTextExtracted, $newTextExtracted, $isTextIdentical, $isCrossFormat);

            // 7. Görsel Mod uygunluk ve URL bilgileri
            $visualDiff = $this->buildVisualDiffPayload($document, $oldVersion, $newVersion, $oldExt, $newExt);

            return [
                'success' => true,
                'extension' => $oldExt,
                'old_extension' => $oldExt,
                'new_extension' => $newExt,
                'is_cross_format' => $isCrossFormat,
                'text_diff' => $changesDiff !== '' ? $changesDiff : $allDiff,
                'text_diff_changes' => $changesDiff,
                'text_diff_all' => $allDiff,
                'stats' => $stats,
                'versions' => [
                    'old' => $this->formatVersionMeta($oldVersion, $oldExt),
                    'new' => $this->formatVersionMeta($newVersion, $newExt),
                ],
                'visual_diff' => $visualDiff,
            ];
        });
    }

    /**
     * Dosya uzantısını fiziksel yol, orijinal dosya adı ve MIME tipine göre çözer.
     */
    private function resolveExtension(string $filePath, DocumentVersion $version): string
    {
        $udfParser = app(UdfParserService::class);
        if ($udfParser->isUdfFile($version->file_path, $version->original_file_name, $version->mime_type)) {
            return 'udf';
        }

        $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
        if ($ext === '' && !empty($version->original_file_name)) {
            $ext = strtolower(pathinfo($version->original_file_name, PATHINFO_EXTENSION));
        }

        return $ext;
    }

    /**
     * Dosyadan yerel olarak ham metni çıkarır (dış API / AI kullanmaz).
     */
    private function extractText(string $filePath, string $extension): string
    {
        try {
            if ($extension === 'pdf') {
                $parser = new PdfParser();
                $pdf = $parser->parseFile($filePath);
                return $this->ensureUtf8((string) $pdf->getText());
            }

            if (in_array($extension, ['doc', 'docx'], true)) {
                return $this->extractWordText($filePath, $extension);
            }

            if ($extension === 'xlsx') {
                return $this->extractXlsxText($filePath);
            }

            if ($extension === 'csv') {
                return $this->extractCsvText($filePath);
            }

            if ($extension === 'udf') {
                $parsed = app(UdfParserService::class)->parse($filePath);
                return $this->ensureUtf8((string) ($parsed['text'] ?? ''));
            }

            if (in_array($extension, ['html', 'htm'], true)) {
                $raw = $this->ensureUtf8((string) file_get_contents($filePath));
                $raw = preg_replace('/<(script|style)\b[^>]*>.*?<\/\1>/is', '', $raw) ?? $raw;
                $raw = preg_replace('/<\/(p|div|li|tr|h[1-6]|br)>/i', "\n", $raw) ?? $raw;
                return html_entity_decode(strip_tags($raw), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }

            if (in_array($extension, ['txt', 'md', 'json', 'xml', 'log'], true)) {
                return $this->ensureUtf8((string) file_get_contents($filePath));
            }

            // Resimler veya desteklenmeyen binary formatlar için boş metin (Görsel mod çalışmaya devam eder)
            return '';
        } catch (\Throwable $e) {
            Log::error("Metin çıkarma hatası ({$extension}): " . $e->getMessage());
            return '';
        }
    }

    /**
     * Word (.docx/.doc) dosyalarından paragraf, liste, üst/alt bilgi VE TABLOLARI eksiksiz çıkarır.
     * PhpWord'ün açamadığı karmaşık Office 365 .docx dosyalarında doğrudan ZIP/XML yedek okuyucusuna düşer.
     */
    private function extractWordText(string $filePath, string $extension): string
    {
        $text = '';

        try {
            $phpWord = PhpWordIOFactory::load($filePath);
            $lines = [];

            foreach ($phpWord->getSections() as $section) {
                if (method_exists($section, 'getHeaders')) {
                    foreach ($section->getHeaders() as $header) {
                        $this->collectWordElements($header->getElements(), $lines);
                    }
                }

                $this->collectWordElements($section->getElements(), $lines);

                if (method_exists($section, 'getFooters')) {
                    foreach ($section->getFooters() as $footer) {
                        $this->collectWordElements($footer->getElements(), $lines);
                    }
                }
            }

            $text = implode("\n", array_filter($lines, static fn($line) => trim($line) !== ''));
        } catch (\Throwable $e) {
            Log::warning("PhpWord ayrıştırma uyarısı ({$extension}), XML yedeğine geçiliyor: " . $e->getMessage());
        }

        // .docx için PhpWord başarısız olduysa veya metin boş döndüyse doğrudan word/document.xml oku
        if (trim($text) === '' && $extension === 'docx') {
            $text = $this->extractDocxXmlFallback($filePath);
        }

        return $this->ensureUtf8($text);
    }

    /**
     * PhpWord elemanlarını (Table, TextRun, ListItem, Title, Text) özyinelemeli olarak satırlara dönüştürür.
     *
     * @param array<int, mixed> $elements
     * @param array<int, string> $lines
     */
    private function collectWordElements(array $elements, array &$lines): void
    {
        foreach ($elements as $element) {
            if ($element instanceof Table) {
                foreach ($element->getRows() as $row) {
                    $cellTexts = [];
                    foreach ($row->getCells() as $cell) {
                        $cellLines = [];
                        $this->collectWordElements($cell->getElements(), $cellLines);
                        $cellText = trim(preg_replace('/\s+/u', ' ', implode(' ', $cellLines)) ?? '');
                        $cellTexts[] = $cellText;
                    }
                    $joined = trim(implode(' | ', $cellTexts));
                    if ($joined !== '' && trim(str_replace('|', '', $joined)) !== '') {
                        $lines[] = $joined;
                    }
                }
                continue;
            }

            if ($element instanceof AbstractContainer || method_exists($element, 'getElements')) {
                $inlineBuffer = [];
                foreach ($element->getElements() as $subElement) {
                    if ($subElement instanceof Table) {
                        if (!empty($inlineBuffer)) {
                            $lines[] = trim(implode('', $inlineBuffer));
                            $inlineBuffer = [];
                        }
                        $this->collectWordElements([$subElement], $lines);
                    } elseif (method_exists($subElement, 'getText')) {
                        $subText = $subElement->getText();
                        if (is_string($subText)) {
                            $inlineBuffer[] = $subText;
                        } elseif (is_object($subText) && method_exists($subText, 'getElements')) {
                            $nested = [];
                            $this->collectWordElements($subText->getElements(), $nested);
                            $inlineBuffer[] = implode(' ', $nested);
                        }
                    } elseif (method_exists($subElement, 'getElements')) {
                        $nested = [];
                        $this->collectWordElements($subElement->getElements(), $nested);
                        $inlineBuffer[] = implode(' ', $nested);
                    }
                }
                $line = trim(implode('', $inlineBuffer));
                if ($line !== '') {
                    $lines[] = $line;
                }
                continue;
            }

            if (method_exists($element, 'getText')) {
                $rawText = $element->getText();
                if (is_string($rawText)) {
                    $trimmed = trim($rawText);
                    if ($trimmed !== '') {
                        $lines[] = $trimmed;
                    }
                } elseif (is_object($rawText) && method_exists($rawText, 'getElements')) {
                    $nested = [];
                    $this->collectWordElements($rawText->getElements(), $nested);
                    if (!empty($nested)) {
                        $lines[] = trim(implode(' ', $nested));
                    }
                }
            }
        }
    }

    /**
     * .docx içindeki word/document.xml'den doğrudan paragraf ve tablo satırlarını okur (XXE korumalı).
     */
    private function extractDocxXmlFallback(string $filePath): string
    {
        $zip = new ZipArchive();
        if ($zip->open($filePath) !== true) {
            return '';
        }

        try {
            $xml = $zip->getFromName('word/document.xml');
            if ($xml === false || trim($xml) === '') {
                return '';
            }

            $prevErrors = libxml_use_internal_errors(true);
            $dom = new DOMDocument();
            $loaded = $dom->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_COMPACT);
            libxml_clear_errors();
            libxml_use_internal_errors($prevErrors);

            if (!$loaded) {
                return '';
            }

            $xpath = new DOMXPath($dom);
            $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');

            $lines = [];
            $bodyNodes = $xpath->query('//w:body/*');
            if ($bodyNodes) {
                foreach ($bodyNodes as $node) {
                    if ($node->localName === 'tbl') {
                        $rows = $xpath->query('.//w:tr', $node);
                        if ($rows) {
                            foreach ($rows as $row) {
                                $cells = [];
                                $tcNodes = $xpath->query('./w:tc', $row);
                                if ($tcNodes) {
                                    foreach ($tcNodes as $tc) {
                                        $cellText = $this->extractWordXmlNodeText($xpath, $tc);
                                        $cells[] = trim(preg_replace('/\s+/u', ' ', $cellText) ?? '');
                                    }
                                }
                                $joined = trim(implode(' | ', $cells));
                                if ($joined !== '' && trim(str_replace('|', '', $joined)) !== '') {
                                    $lines[] = $joined;
                                }
                            }
                        }
                    } elseif ($node->localName === 'p') {
                        $pText = trim($this->extractWordXmlNodeText($xpath, $node));
                        if ($pText !== '') {
                            $lines[] = $pText;
                        }
                    }
                }
            }

            return implode("\n", $lines);
        } finally {
            $zip->close();
        }
    }

    private function extractWordXmlNodeText(DOMXPath $xpath, \DOMNode $node): string
    {
        $parts = [];
        $textNodes = $xpath->query('.//w:t', $node);
        if ($textNodes) {
            foreach ($textNodes as $t) {
                $parts[] = $t->textContent;
            }
        }
        return implode('', $parts);
    }

    /**
     * Excel (.xlsx) dosyasındaki tüm çalışma sayfalarını satır/sütun yapısıyla okur (ek paket gerektirmez, XXE korumalı).
     */
    private function extractXlsxText(string $filePath): string
    {
        $zip = new ZipArchive();
        if ($zip->open($filePath) !== true) {
            return '';
        }

        try {
            $prevErrors = libxml_use_internal_errors(true);

            // 1. Shared Strings tablosunu oku
            $sharedStrings = [];
            $ssXml = $zip->getFromName('xl/sharedStrings.xml');
            if ($ssXml !== false) {
                $dom = new DOMDocument();
                if ($dom->loadXML($ssXml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_COMPACT)) {
                    $xpath = new DOMXPath($dom);
                    foreach ($xpath->query('//*[local-name()="si"]') ?: [] as $si) {
                        $buf = '';
                        foreach ($xpath->query('.//*[local-name()="t"]', $si) ?: [] as $t) {
                            $buf .= $t->textContent;
                        }
                        $sharedStrings[] = $buf;
                    }
                }
            }

            // 2. Sayfa isimleri ve worksheet dosya yollarını eşle
            $sheets = $this->resolveXlsxSheets($zip);

            // 3. Her sayfayı satır satır çıkar (maksimum 5.000 satır güvenlik limiti)
            $outputLines = [];
            $maxTotalRows = 5000;
            $rowCounter = 0;

            foreach ($sheets as $sheet) {
                $sheetXml = $zip->getFromName($sheet['path']);
                if ($sheetXml === false) {
                    continue;
                }

                $dom = new DOMDocument();
                if (!$dom->loadXML($sheetXml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_COMPACT)) {
                    continue;
                }

                $outputLines[] = '=== Sayfa: ' . $sheet['name'] . ' ===';
                $xpath = new DOMXPath($dom);

                foreach ($xpath->query('//*[local-name()="sheetData"]/*[local-name()="row"]') ?: [] as $rowNode) {
                    if ($rowCounter >= $maxTotalRows) {
                        $outputLines[] = '... (Toplam 5.000 satır sınırı aşıldı, kalan satırlar kısaltıldı) ...';
                        break 2;
                    }

                    $cells = [];
                    $maxColIdx = -1;

                    foreach ($xpath->query('./*[local-name()="c"]', $rowNode) ?: [] as $cellNode) {
                        /** @var \DOMElement $cellNode */
                        $ref = $cellNode->getAttribute('r');
                        $colIdx = $this->excelRefToColumnIndex($ref);
                        $type = $cellNode->getAttribute('t');
                        $val = '';

                        if ($type === 's') {
                            $vNode = $xpath->query('./*[local-name()="v"]', $cellNode)->item(0);
                            $idx = $vNode ? (int) $vNode->textContent : -1;
                            $val = $sharedStrings[$idx] ?? '';
                        } elseif ($type === 'inlineStr') {
                            foreach ($xpath->query('.//*[local-name()="t"]', $cellNode) ?: [] as $tNode) {
                                $val .= $tNode->textContent;
                            }
                        } elseif ($type === 'b') {
                            $vNode = $xpath->query('./*[local-name()="v"]', $cellNode)->item(0);
                            $val = ($vNode && $vNode->textContent === '1') ? 'DOĞRU' : 'YANLIŞ';
                        } else {
                            $vNode = $xpath->query('./*[local-name()="v"]', $cellNode)->item(0);
                            $val = $vNode ? $vNode->textContent : '';
                        }

                        $val = trim(preg_replace('/\s+/u', ' ', $val) ?? '');
                        if ($colIdx >= 0) {
                            $cells[$colIdx] = $val;
                            if ($val !== '' && $colIdx > $maxColIdx) {
                                $maxColIdx = $colIdx;
                            }
                        }
                    }

                    if ($maxColIdx >= 0) {
                        $ordered = [];
                        for ($i = 0; $i <= $maxColIdx; $i++) {
                            $ordered[] = $cells[$i] ?? '';
                        }
                        $outputLines[] = implode(' | ', $ordered);
                        $rowCounter++;
                    }
                }
            }

            libxml_clear_errors();
            libxml_use_internal_errors($prevErrors);

            return $this->ensureUtf8(implode("\n", $outputLines));
        } finally {
            $zip->close();
        }
    }

    /**
     * @return array<int, array{name: string, path: string}>
     */
    private function resolveXlsxSheets(ZipArchive $zip): array
    {
        $relsMap = [];
        $relsXml = $zip->getFromName('xl/_rels/workbook.xml.rels');
        if ($relsXml !== false) {
            $dom = new DOMDocument();
            if ($dom->loadXML($relsXml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_COMPACT)) {
                $xpath = new DOMXPath($dom);
                foreach ($xpath->query('//*[local-name()="Relationship"]') ?: [] as $rel) {
                    /** @var \DOMElement $rel */
                    $id = $rel->getAttribute('Id');
                    $target = ltrim($rel->getAttribute('Target'), '/');
                    if (!str_starts_with($target, 'xl/')) {
                        $target = 'xl/' . $target;
                    }
                    $relsMap[$id] = $target;
                }
            }
        }

        $sheets = [];
        $wbXml = $zip->getFromName('xl/workbook.xml');
        if ($wbXml !== false) {
            $dom = new DOMDocument();
            if ($dom->loadXML($wbXml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_COMPACT)) {
                $xpath = new DOMXPath($dom);
                foreach ($xpath->query('//*[local-name()="sheet"]') ?: [] as $sheetNode) {
                    /** @var \DOMElement $sheetNode */
                    $name = $sheetNode->getAttribute('name') ?: 'Sayfa';
                    $relId = $sheetNode->getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'id')
                        ?: $sheetNode->getAttribute('r:id');
                    if (!empty($relId) && isset($relsMap[$relId])) {
                        $sheets[] = ['name' => $name, 'path' => $relsMap[$relId]];
                    }
                }
            }
        }

        // Yedek: workbook.xml eşleşmezse sheet1.xml, sheet2.xml... tara
        if (empty($sheets)) {
            for ($i = 1; $i <= 50; $i++) {
                $candidate = "xl/worksheets/sheet{$i}.xml";
                if ($zip->locateName($candidate) !== false) {
                    $sheets[] = ['name' => "Sayfa {$i}", 'path' => $candidate];
                }
            }
        }

        return $sheets;
    }

    private function excelRefToColumnIndex(string $ref): int
    {
        if (!preg_match('/^([A-Z]+)/i', $ref, $m)) {
            return -1;
        }
        $letters = strtoupper($m[1]);
        $index = 0;
        $len = strlen($letters);
        for ($i = 0; $i < $len; $i++) {
            $index = $index * 26 + (ord($letters[$i]) - ord('A') + 1);
        }
        return $index - 1;
    }

    /**
     * CSV dosyasını UTF-8 uyumlu satır/sütun metnine dönüştürür.
     */
    private function extractCsvText(string $filePath): string
    {
        $raw = $this->ensureUtf8((string) file_get_contents($filePath));
        $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw) ?? $raw;
        $lines = preg_split("/\r\n|\n|\r/", $raw) ?: [];

        $firstLine = $lines[0] ?? '';
        $delimiter = substr_count($firstLine, ';') >= substr_count($firstLine, ',') ? ';' : ',';

        $out = [];
        $limit = min(count($lines), 5000);
        for ($i = 0; $i < $limit; $i++) {
            if (trim($lines[$i]) === '') {
                continue;
            }
            $cols = str_getcsv($lines[$i], $delimiter);
            $out[] = implode(' | ', array_map(static fn($c) => trim((string) $c), $cols));
        }

        return implode("\n", $out);
    }

    /**
     * Çıkarılan metni satır sonları ve cümle bölünmeleri açısından temizler.
     */
    private function normalizeExtractedText(string $text, string $extension): string
    {
        if (trim($text) === '') {
            return '';
        }

        $text = str_replace(["\r\n", "\r"], "\n", $text);

        // Tablo tabanlı (Excel/CSV) dosyalarda nokta sonrası bölme yapılmaz;
        // düz metin/PDF/Word/UDF belgelerde uzun tek-satır paragrafları cümle sonlarından böl
        if (!in_array($extension, self::TABULAR_EXTENSIONS, true)) {
            $text = preg_replace('/(?<!\d)\.\s+(?=[A-ZÇĞİÖŞÜ])/u', ".\n", $text) ?? $text;
        }

        $lines = array_map(static fn($line) => rtrim($line), explode("\n", $text));
        $normalized = implode("\n", $lines);
        $normalized = preg_replace("/\n{3,}/", "\n\n", $normalized) ?? $normalized;

        return trim($normalized);
    }

    /**
     * jfcherng/php-diff kütüphanesini kullanarak Unified Diff oluşturur.
     */
    private function generateUnifiedDiff(
        string $oldText,
        string $newText,
        int $context,
        string $oldLabel,
        string $newLabel
    ): string {
        $oldLines = $oldText === '' ? [] : explode("\n", $oldText);
        $newLines = $newText === '' ? [] : explode("\n", $newText);

        $diffOptions = [
            'context' => $context,
            'ignoreCase' => false,
            'ignoreWhitespace' => false,
        ];

        $rendererOptions = [
            'detailLevel' => 'word',
            'language' => 'eng',
            'cliColorization' => RendererConstant::CLI_COLOR_DISABLE,
        ];

        $result = DiffHelper::calculate($oldLines, $newLines, 'Unified', $diffOptions, $rendererOptions);

        if (!empty($result)) {
            $result = "--- a/{$oldLabel}\n+++ b/{$newLabel}\n" . $result;
        }

        return $result;
    }

    /**
     * Diff istatistiklerini (+eklenen, -silinen, değişiklik bloğu, benzerlik yüzdesi) hesaplar.
     */
    private function computeStats(
        string $oldText,
        string $newText,
        string $changesDiff,
        bool $oldExtracted,
        bool $newExtracted,
        bool $isIdentical,
        bool $isCrossFormat
    ): array {
        $added = 0;
        $removed = 0;
        $blocks = 0;

        if ($changesDiff !== '') {
            foreach (explode("\n", $changesDiff) as $line) {
                if (str_starts_with($line, '@@ ')) {
                    $blocks++;
                } elseif (str_starts_with($line, '+') && !str_starts_with($line, '+++ ')) {
                    $added++;
                } elseif (str_starts_with($line, '-') && !str_starts_with($line, '--- ')) {
                    $removed++;
                }
            }
        }

        $oldLineCount = $oldExtracted ? count(explode("\n", $oldText)) : 0;
        $newLineCount = $newExtracted ? count(explode("\n", $newText)) : 0;

        if ($isIdentical) {
            $similarity = 100.0;
        } elseif (!$oldExtracted && !$newExtracted) {
            $similarity = null;
        } else {
            $maxLines = max($oldLineCount, $newLineCount, 1);
            $unchanged = max(0, $oldLineCount - $removed);
            $similarity = round(min(100, max(0, ($unchanged / $maxLines) * 100)), 1);
        }

        return [
            'added_lines' => $added,
            'removed_lines' => $removed,
            'changed_blocks' => $blocks,
            'old_line_count' => $oldLineCount,
            'new_line_count' => $newLineCount,
            'similarity_percent' => $similarity,
            'is_identical' => $isIdentical,
            'old_text_extracted' => $oldExtracted,
            'new_text_extracted' => $newExtracted,
            'is_cross_format' => $isCrossFormat,
        ];
    }

    /**
     * Görsel Karşılaştırma (PDF çok sayfalı veya Resim yan yana) bilgilerini hazırlar.
     */
    private function buildVisualDiffPayload(
        Document $document,
        DocumentVersion $oldVersion,
        DocumentVersion $newVersion,
        string $oldExt,
        string $newExt
    ): array {
        $oldFileUrl = route('documents.download', ['document' => $document->id, 'v' => $oldVersion->id]);
        $newFileUrl = route('documents.download', ['document' => $document->id, 'v' => $newVersion->id]);

        $bothPdf = $oldExt === 'pdf' && $newExt === 'pdf';
        $bothImages = in_array($oldExt, self::IMAGE_EXTENSIONS, true) && in_array($newExt, self::IMAGE_EXTENSIONS, true);

        if ($bothPdf) {
            return [
                'supported' => true,
                'mode' => 'pdf',
                'unsupported_reason' => null,
                'old_file_url' => $oldFileUrl,
                'new_file_url' => $newFileUrl,
            ];
        }

        if ($bothImages) {
            return [
                'supported' => true,
                'mode' => 'image',
                'unsupported_reason' => null,
                'old_file_url' => $oldFileUrl,
                'new_file_url' => $newFileUrl,
            ];
        }

        $reason = $oldExt !== $newExt
            ? sprintf(
                'Görsel karşılaştırma için iki sürümün de PDF veya görsel formatında olması gerekir (Seçilen sürümler: %s ↔ %s). Metin Modu üzerinden içerik farklarını inceleyebilirsiniz.',
                strtoupper($oldExt ?: 'Bilinmiyor'),
                strtoupper($newExt ?: 'Bilinmiyor')
            )
            : sprintf(
                'Görsel karşılaştırma yalnızca PDF ve görsel (PNG/JPG/WEBP) dosyalarında desteklenir (%s dosyaları için Metin Modunu kullanabilirsiniz).',
                strtoupper($oldExt ?: 'Bilinmiyor')
            );

        return [
            'supported' => false,
            'mode' => 'none',
            'unsupported_reason' => $reason,
            'old_file_url' => $oldFileUrl,
            'new_file_url' => $newFileUrl,
        ];
    }

    private function formatVersionMeta(DocumentVersion $version, string $ext): array
    {
        return [
            'id' => $version->id,
            'version_number' => (string) $version->version_number,
            'file_name' => $version->original_file_name ?: basename((string) $version->file_path),
            'extension' => strtoupper($ext),
            'file_size_human' => $this->formatBytes((int) ($version->file_size ?? 0)),
            'created_at' => $version->created_at ? $version->created_at->format('d.m.Y H:i') : '-',
            'uploader_name' => $version->createdBy?->name ?? 'Sistem',
            'revision_reason' => $version->revision_reason ?: null,
            'is_current' => (bool) $version->is_current,
        ];
    }

    private function buildDiffLabel(DocumentVersion $version, string $fallback): string
    {
        $name = $version->original_file_name ?: $fallback;
        $safeName = preg_replace('/[\r\n\t]+/', ' ', $name) ?? $fallback;
        return "v{$version->version_number} - {$safeName}";
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes <= 0) {
            return '-';
        }
        $units = ['B', 'KB', 'MB', 'GB'];
        $power = (int) min(floor(log($bytes, 1024)), count($units) - 1);
        return round($bytes / (1024 ** $power), 1) . ' ' . $units[$power];
    }

    private function ensureUtf8(string $text): string
    {
        if ($text === '' || mb_check_encoding($text, 'UTF-8')) {
            return $text;
        }

        $converted = @mb_convert_encoding($text, 'UTF-8', 'Windows-1254, ISO-8859-9, ISO-8859-1');
        return is_string($converted) ? $converted : $text;
    }
}
