<?php

namespace App\Services\Document;

use Exception;
use Smalot\PdfParser\Parser as PdfParser;
use PhpOffice\PhpWord\IOFactory;
use Illuminate\Support\Facades\Storage;
/**
 * Bu servis, Single Responsibility (Tek Sorumluluk) prensibi gereği sadece fiziksel dosyalardan
 * saf (plain) metni çıkarmakla ilgilenir. Mime türüne göre doğru ayrıştırıcıyı (parser) devreye alır.
 */
class TextExtractorService
{
    /**
     * Verilen MIME türünün doğrudan metin çıkarımı (RAG) için desteklenip desteklenmediğini döner.
     */
    public function supportsMimeType(string $mimeType): bool
    {
        return in_array($mimeType, [
            'application/pdf',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/msword',
            'text/plain',
            'text/html',
        ], true);
    }

    /**
     * Verilen dosya yolundan MIME türüne göre metni okur ve çıkartır.
     *
     * @param string $filePath Storage içindeki dosya yolu
     * @param string $mimeType Dosyanın MIME türü
     * @return string Çıkartılan saf metin
     * @throws Exception Desteklenmeyen format veya okuma hatası
     */
    public function extract(string $filePath, string $mimeType): string
    {
        // Kurumsal Güvenlik: Dosyalar public klasörde değil, şifreli özel depoda korunuyor.
        $secureStorage = app(\App\Services\SecureStorageService::class);
        if (!$secureStorage->exists($filePath)) {
            throw new Exception("Dosya bulunamadı: {$filePath}");
        }

        return $secureStorage->withDecryptedTempFile($filePath, function (string $absolutePath) use ($mimeType): string {
            return match ($mimeType) {
                'application/pdf' => $this->extractFromPdf($absolutePath),
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document', // .docx
                'application/msword' => $this->extractFromWord($absolutePath),
                'text/plain' => (string) file_get_contents($absolutePath),
                'text/html' => strip_tags((string) file_get_contents($absolutePath)),
                default => '',
            };
        });
    }

    /**
     * Saf PHP tabanlı parser ile PDF içeriğini okur.
     */
    protected function extractFromPdf(string $path): string
    {
        $parser = new PdfParser();
        $pdf = $parser->parseFile($path);
        
        return $pdf->getText();
    }

    /**
     * PHPWord kütüphanesi ile Word dokümanlarının içeriğini okur.
     */
    protected function extractFromWord(string $path): string
    {
        $phpWord = IOFactory::load($path);
        $text = '';
        
        foreach ($phpWord->getSections() as $section) {
            foreach ($section->getElements() as $element) {
                if (method_exists($element, 'getText')) {
                    $text .= $element->getText() . " ";
                }
            }
        }
        
        return $text;
    }
}