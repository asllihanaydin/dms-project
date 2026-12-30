<?php
/*/*
 * Bu job, bir belgenin içeriğini OCR (Optical Character Recognition) ile tarar ve
 * elde edilen metni veritabanına kaydeder. Tesseract OCR kütüphanesini kullanır.
 * 
 * Desteklenen dosya türleri: JPEG, PNG, PDF
 * 
 * Notlar:
 * - PDF dosyaları doğrudan Tesseract'a verilemez; önce Imagick ile sayfa sayfa görsellere çevrilir.
 * - OCR işlemi uzun sürebilir, bu nedenle timeout süresi 5 dakika olarak ayarlanmıştır.
 */
namespace App\Jobs;

use App\Models\Document;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;
use thiagoalessio\TesseractOCR\TesseractOCR;
use Smalot\PdfParser\Parser as PdfParser;
use Exception;

class ProcessDocumentOcr implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $timeout = 300;
    protected Document $document;

    public function __construct(Document $document)
    {
        $this->document = $document;
    }

    public function handle(): void
    {
        $version = $this->document->currentVersion;

        if (!$version) return;

        $mimeType = (string) ($version->mime_type ?? '');
        $ext = strtolower(pathinfo((string) ($version->original_file_name ?: $version->file_path), PATHINFO_EXTENSION));
        $udfParser = app(\App\Services\UdfParserService::class);
        $isUdf = $udfParser->isUdfFile($version->file_path, $version->original_file_name, $mimeType);
        $isDocx = in_array($ext, ['docx', 'docm', 'dotx'], true) || str_contains($mimeType, 'wordprocessingml');
        $isOdt = $ext === 'odt' || $mimeType === 'application/vnd.oasis.opendocument.text';
        $isRtf = $ext === 'rtf' || in_array($mimeType, ['application/rtf', 'text/rtf'], true);
        $isTxt = in_array($ext, ['txt', 'csv'], true) || $mimeType === 'text/plain';
        $isXml = $ext === 'xml' || in_array($mimeType, ['application/xml', 'text/xml'], true);
        $isEml = $ext === 'eml' || $mimeType === 'message/rfc822';
        $supportedMimes = ['image/jpeg', 'image/png', 'application/pdf'];

        if (!$isUdf && !$isDocx && !$isOdt && !$isRtf && !$isTxt && !$isXml && !$isEml && !in_array($mimeType, $supportedMimes, true)) {
            return;
        }

        $secureStorage = app(\App\Services\SecureStorageService::class);
        if (!$secureStorage->exists($version->file_path)) {
            Log::warning("OCR İşlemi Başarısız: Dosya diskte bulunamadı. Belge ID: {$this->document->id}");
            return;
        }

        try {
            $extractedText = $secureStorage->withDecryptedTempFile(
                $version->file_path,
                function (string $physicalPath) use ($isUdf, $udfParser, $isDocx, $isOdt, $isRtf, $isXml, $isEml, $isTxt, $mimeType): string {
                    if ($isUdf) {
                        $parsedUdf = $udfParser->parse($physicalPath);
                        $extractedText = $parsedUdf['text'] ?? '';

                        // Tespit edilen UYAP hukuki üst verilerini (mahkeme, esas_no, karar_no) mevcut metadata'yı ezmeden kaydet
                        $existingMeta = is_array($this->document->metadata) ? $this->document->metadata : [];
                        $udfMeta = $parsedUdf['metadata'] ?? [];
                        if (!empty($parsedUdf['is_signed'])) {
                            $udfMeta['uyap_e_imza'] = 'e-İmzalı UYAP Belgesi';
                        }

                        if (!empty($udfMeta)) {
                            $mergedMeta = $existingMeta;
                            foreach ($udfMeta as $k => $v) {
                                if (!isset($mergedMeta[$k]) || $mergedMeta[$k] === '' || $mergedMeta[$k] === null) {
                                    $mergedMeta[$k] = $v;
                                }
                            }
                            $this->document->updateQuietly(['metadata' => $mergedMeta]);
                        }

                        return (string) $extractedText;
                    }

                    if ($isDocx) {
                        return $this->extractTextFromDocx($physicalPath);
                    }
                    if ($isOdt) {
                        return $this->extractTextFromOdt($physicalPath);
                    }
                    if ($isRtf) {
                        return $this->extractTextFromRtf($physicalPath);
                    }
                    if ($isXml) {
                        return $this->extractTextFromXml($physicalPath);
                    }
                    if ($isEml) {
                        return $this->extractTextFromEml($physicalPath);
                    }
                    if ($isTxt) {
                        return (string) @file_get_contents($physicalPath);
                    }
                    if ($mimeType === 'application/pdf') {
                        // ADIM 1: Önce İşletim Sistemi Bağımsız "Pure PHP" ile metni çıkarmayı dene
                        $pdfParser = new PdfParser();
                        $pdf = $pdfParser->parseFile($physicalPath);
                        $extractedText = $pdf->getText();

                        // ADIM 2: Eğer metin 50 karakterden kısaysa (muhtemelen taranmış/fotoğraf PDF'dir), OCR motorunu devreye sok
                        if (strlen(trim($extractedText)) < 50) {
                            // Ortam Farkındalığı (Environment Aware): Imagick kurulu mu? (Canlı sunucu vs Lokal PC)
                            if (class_exists('Imagick')) {
                                $extractedText = $this->extractTextFromScannedPdf($physicalPath);
                            } else {
                                Log::info("Bilgi: Taranmış PDF tespit edildi ancak lokalde 'Imagick' eklentisi bulunmadığı için OCR es geçildi. (Belge ID: {$this->document->id})");
                            }
                        }

                        return (string) $extractedText;
                    }

                    // JPG ve PNG dosyaları direkt Tesseract'a verilir
                    return (string) (new TesseractOCR($physicalPath))
                        ->lang('tur', 'eng')
                        ->run();
                },
                $ext
            );

            // Metni temizle ve veritabanına yaz
            if (!empty(trim($extractedText))) {
                $cleanText = preg_replace('/\s+/', ' ', $extractedText);

                $this->document->updateQuietly([
                    'ocr_text' => trim($cleanText)
                ]);
            }

        } catch (\Throwable $e) {
            if (str_contains($e->getMessage(), 'tesseract') && app()->isLocal()) {
                Log::info("OCR Bilgi (Lokal Ortam): Tesseract OCR kurulu olmadığı için görsel OCR taraması atlandı (Belge ID: {$this->document->id}).");
            } else {
                Log::warning("Document Metin Çıkarma Uyarısı (Belge ID: {$this->document->id}): " . $e->getMessage());
            }
        }
    }

    /**
     * Taranmış (Scanned) PDF'leri sayfa sayfa görsele çevirip OCR'dan geçirir.
     * SADECE Imagick kurulu olan ortamlarda (Canlı Sunucu) tetiklenir.
     */
    private function extractTextFromScannedPdf(string $pdfPath): string
    {
        $text = '';
        
        // Hata almamak için dinamik olarak sınıfı çağırıyoruz
        $imagickClass = '\Imagick';
        $imagick = new $imagickClass();
        
        $imagick->setResolution(300, 300);
        $imagick->readImage($pdfPath);

        $pages = $imagick->getNumberImages();

        for ($i = 0; $i < $pages; $i++) {
            $imagick->setIteratorIndex($i);
            $imagick->setImageFormat('tiff');
            
            $tmpPath = sys_get_temp_dir() . '/ocr_page_' . uniqid() . '.tiff';
            $imagick->writeImage($tmpPath);

            $pageText = (new TesseractOCR($tmpPath))
                ->lang('tur', 'eng')
                ->run();

            $text .= $pageText . ' ';

            @unlink($tmpPath);
        }

        $imagick->clear();
        
        return $text;
    }

    /**
     * Word (.docx) belgelerinin XML gövdesinden harici paket gerektirmeden temiz metin çıkarır.
     */
    private function extractTextFromDocx(string $docxPath): string
    {
        if (!class_exists(\ZipArchive::class)) {
            return '';
        }

        $zip = new \ZipArchive();
        if ($zip->open($docxPath) !== true) {
            return '';
        }

        $xml = $zip->getFromName('word/document.xml');
        $zip->close();

        if (!is_string($xml) || $xml === '') {
            return '';
        }

        // Paragraf sonlarını boşluğa çevirip XML etiketlerini güvenle temizle
        $xml = str_replace(['</w:p>', '</w:tr>', '<w:tab/>', '<w:br/>'], [' ', ' ', ' ', ' '], $xml);
        $plain = strip_tags($xml);
        return html_entity_decode($plain, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    /**
     * OpenDocument (.odt) belgelerinin content.xml gövdesinden temiz metin çıkarır.
     */
    private function extractTextFromOdt(string $odtPath): string
    {
        if (!class_exists(\ZipArchive::class)) {
            return '';
        }

        $zip = new \ZipArchive();
        if ($zip->open($odtPath) !== true) {
            return '';
        }

        $xml = $zip->getFromName('content.xml');
        $zip->close();

        if (!is_string($xml) || $xml === '') {
            return '';
        }

        $xml = str_replace(['</text:p>', '</text:h>', '<text:tab/>', '<text:line-break/>'], [' ', ' ', ' ', ' '], $xml);
        return html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    /**
     * Zengin Metin (.rtf) dosyalarından RTF kontrol kodlarını temizleyip metin çıkarır.
     */
    private function extractTextFromRtf(string $rtfPath): string
    {
        $raw = (string) @file_get_contents($rtfPath);
        if ($raw === '') {
            return '';
        }

        // Üst bilgi / font / renk tablolarını ve kontrol sözcüklerini temizle
        $clean = preg_replace('/\{\\\\(?:\*\\\\)?(?:fonttbl|colortbl|stylesheet|info|pict|object)[^}]*\}/is', ' ', $raw) ?? $raw;
        $clean = preg_replace_callback('/\\\\u(-?\d+)\??/', function (array $m): string {
            $code = (int) $m[1];
            if ($code < 0) {
                $code += 65536;
            }
            return mb_chr($code, 'UTF-8') ?: '';
        }, $clean) ?? $clean;
        $clean = preg_replace('/\\\\[a-z]+\d*\s?/i', ' ', $clean) ?? $clean;
        $clean = str_replace(['{', '}', "\\\n", "\\\r"], ' ', $clean);

        return trim((string) preg_replace('/\s+/u', ' ', $clean));
    }

    /**
     * UBL-TR e-Fatura / e-İrsaliye ve genel XML dosyalarından XXE korumalı aranabilir metin çıkarır.
     */
    private function extractTextFromXml(string $xmlPath): string
    {
        $raw = (string) @file_get_contents($xmlPath);
        if (trim($raw) === '') {
            return '';
        }

        // Base64 gömülü büyük XSLT/PDF bloklarını metin aramasını kirletmemesi için atla
        $cleanedXml = preg_replace('/<cbc:EmbeddedDocumentBinaryObject\b[^>]*>.*?<\/cbc:EmbeddedDocumentBinaryObject>/is', ' ', $raw) ?? $raw;

        $prevErrors = libxml_use_internal_errors(true);
        $dom = new \DOMDocument();
        $loaded = $dom->loadXML($cleanedXml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($prevErrors);

        if (!$loaded) {
            return trim((string) preg_replace('/\s+/u', ' ', strip_tags($cleanedXml)));
        }

        $parts = [];
        $xpath = new \DOMXPath($dom);
        foreach ($xpath->query('//text()') ?: [] as $node) {
            $txt = trim((string) $node->nodeValue);
            if ($txt !== '' && mb_strlen($txt, 'UTF-8') <= 500) {
                $parts[] = $txt;
            }
        }

        return trim((string) preg_replace('/\s+/u', ' ', implode(' ', $parts)));
    }

    /**
     * E-posta (.eml / RFC 822) dosyalarından Konu, Gönderen, Alıcı, Tarih ve gövde metnini çıkarır.
     */
    private function extractTextFromEml(string $emlPath): string
    {
        $raw = (string) @file_get_contents($emlPath);
        if (trim($raw) === '') {
            return '';
        }

        $headerBlock = '';
        $bodyBlock = $raw;
        if (preg_match("/\r?\n\r?\n/", $raw, $m, PREG_OFFSET_CAPTURE)) {
            $pos = $m[0][1];
            $headerBlock = substr($raw, 0, $pos);
            $bodyBlock = substr($raw, $pos + strlen($m[0][0]));
        }

        $extracted = [];
        foreach (['Subject', 'From', 'To', 'Cc', 'Date'] as $hdr) {
            if (preg_match('/^' . $hdr . ':\s*(.+?)(?=\r?\n[^\s]|$)/ims', $headerBlock, $hm)) {
                $val = preg_replace('/\r?\n\s+/', ' ', trim($hm[1])) ?? '';
                if (function_exists('iconv_mime_decode')) {
                    $decoded = @iconv_mime_decode($val, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8');
                    if (is_string($decoded) && $decoded !== '') {
                        $val = $decoded;
                    }
                }
                $extracted[] = "{$hdr}: {$val}";
            }
        }

        // Metin gövdesinden HTML etiketlerini ve uzun base64 ek bloklarını temizle
        $bodyClean = preg_replace('/^[A-Za-z0-9+\/=]{60,}$/m', '', $bodyBlock) ?? $bodyBlock;
        $bodyClean = quoted_printable_decode($bodyClean);
        $bodyClean = html_entity_decode(strip_tags($bodyClean), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $bodyClean = mb_substr(trim((string) preg_replace('/\s+/u', ' ', $bodyClean)), 0, 20000, 'UTF-8');

        if ($bodyClean !== '') {
            $extracted[] = $bodyClean;
        }

        return trim(implode(' | ', $extracted));
    }
}