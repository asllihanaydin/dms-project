<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;

/**
 * Kurumsal DMS Dosya Yükleme Format & MIME Güvenlik Merkezi (Single Source of Truth).
 *
 * Tüm Blade <input type="file" accept="..."> nitelikleri, JS istemci doğrulaması ve
 * Laravel backend FormRequest/Controller/Service doğrulamaları bu sınıftan beslenir.
 */
class UploadFileSecurityService
{
    /**
     * Uzantı bazlı izin verilen gerçek MIME tipleri.
     * Windows / LibreOffice / Microsoft Office sürümlerinde PHP fileinfo'nun ürettiği
     * tüm meşru MIME varyantlarını (ör. OOXML/ODF için application/zip, eski OLE2 için CDFV2,
     * RTF için text/rtf & text/plain) güvenli biçimde tanır; zararlı betik/çalıştırılabilir dosyaları reddeder.
     *
     * @var array<string, array<int, string>>
     */
    private const EXTENSION_MIME_MAP = [
        // PDF
        'pdf' => [
            'application/pdf',
            'application/x-pdf',
            'application/acrobat',
            'application/octet-stream',
        ],
        // Microsoft Word & Zengin Metin & OpenDocument Metin
        'doc' => [
            'application/msword',
            'application/vnd.ms-word',
            'application/x-msword',
            'application/cdfv2',
            'application/x-ole-storage',
            'application/vnd.ms-office',
            'application/rtf',
            'text/rtf',
            'text/html',
            'text/xml',
            'application/xml',
            'message/rfc822',
            'application/octet-stream',
        ],
        'docx' => [
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/zip',
            'application/x-zip-compressed',
            'application/octet-stream',
        ],
        'docm' => [
            'application/vnd.ms-word.document.macroenabled.12',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/zip',
            'application/x-zip-compressed',
            'application/octet-stream',
        ],
        'dot' => [
            'application/msword',
            'application/msword-template',
            'application/vnd.ms-word',
            'application/cdfv2',
            'application/x-ole-storage',
            'application/vnd.ms-office',
            'application/octet-stream',
        ],
        'dotx' => [
            'application/vnd.openxmlformats-officedocument.wordprocessingml.template',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/zip',
            'application/x-zip-compressed',
            'application/octet-stream',
        ],
        'rtf' => [
            'application/rtf',
            'text/rtf',
            'text/plain',
            'application/msword',
            'application/octet-stream',
        ],
        'odt' => [
            'application/vnd.oasis.opendocument.text',
            'application/zip',
            'application/x-zip-compressed',
            'application/octet-stream',
        ],
        'txt' => [
            'text/plain',
            'application/octet-stream',
        ],
        // Microsoft Excel & Hesap Tablosu
        'xls' => [
            'application/vnd.ms-excel',
            'application/msexcel',
            'application/x-msexcel',
            'application/cdfv2',
            'application/x-ole-storage',
            'application/vnd.ms-office',
            'text/html',
            'text/xml',
            'application/xml',
            'message/rfc822',
            'application/octet-stream',
        ],
        'xlsx' => [
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'application/zip',
            'application/x-zip-compressed',
            'application/octet-stream',
        ],
        'xlsm' => [
            'application/vnd.ms-excel.sheet.macroenabled.12',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'application/zip',
            'application/x-zip-compressed',
            'application/octet-stream',
        ],
        'ods' => [
            'application/vnd.oasis.opendocument.spreadsheet',
            'application/zip',
            'application/x-zip-compressed',
            'application/octet-stream',
        ],
        'csv' => [
            'text/csv',
            'application/csv',
            'text/plain',
            'application/vnd.ms-excel',
            'text/x-comma-separated-values',
            'text/x-csv',
        ],
        // PowerPoint & Sunum
        'ppt' => [
            'application/vnd.ms-powerpoint',
            'application/mspowerpoint',
            'application/powerpoint',
            'application/x-mspowerpoint',
            'application/cdfv2',
            'application/x-ole-storage',
            'application/vnd.ms-office',
            'application/octet-stream',
        ],
        'pptx' => [
            'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            'application/zip',
            'application/x-zip-compressed',
            'application/octet-stream',
        ],
        'odp' => [
            'application/vnd.oasis.opendocument.presentation',
            'application/zip',
            'application/x-zip-compressed',
            'application/octet-stream',
        ],
        // Görseller
        'png' => ['image/png', 'image/apng'],
        'jpg' => ['image/jpeg', 'image/pjpeg'],
        'jpeg' => ['image/jpeg', 'image/pjpeg'],
        'webp' => ['image/webp'],
        'tif' => ['image/tiff', 'image/x-tiff'],
        'tiff' => ['image/tiff', 'image/x-tiff'],
        // Arşiv
        'zip' => ['application/zip', 'application/x-zip-compressed', 'application/x-zip', 'multipart/x-zip'],
        'rar' => ['application/x-rar-compressed', 'application/vnd.rar', 'application/x-rar', 'application/octet-stream'],
        '7z' => ['application/x-7z-compressed', 'application/octet-stream'],
        // HTML
        'html' => ['text/html', 'application/xhtml+xml', 'text/plain'],
        // Finansal / e-Belge / E-Posta Arşivi (e-Fatura UBL-TR XML, Outlook EML & MSG)
        'xml' => [
            'application/xml',
            'text/xml',
            'text/plain',
            'application/octet-stream',
        ],
        'eml' => [
            'message/rfc822',
            'text/plain',
            'text/html',
            'application/octet-stream',
        ],
        'msg' => [
            'application/vnd.ms-outlook',
            'application/cdfv2',
            'application/x-ole-storage',
            'application/vnd.ms-office',
            'application/octet-stream',
        ],
    ];

    /**
     * Kesinlikle engellenen zararlı MIME tipleri (uzantısı değiştirilerek sızdırılmaya çalışılsa bile reddedilir).
     */
    private const BLOCKED_MIMES = [
        'application/x-php',
        'text/x-php',
        'application/x-httpd-php',
        'application/x-dosexec',
        'application/x-executable',
        'application/x-msdownload',
        'application/x-sh',
        'text/x-shellscript',
        'application/javascript',
        'text/javascript',
        'image/svg+xml',
    ];

    /**
     * Sistemin izin verdiği tüm dosya uzantılarını (küçük harf, benzersiz) döndürür.
     *
     * @return array<int, string>
     */
    public function allowedExtensions(): array
    {
        $configured = (array) config('dms.uploads.allowed_extensions', array_keys(self::EXTENSION_MIME_MAP));
        $normalized = [];

        foreach ($configured as $ext) {
            $clean = strtolower(ltrim(trim((string) $ext), '.'));
            if ($clean !== '') {
                $normalized[] = $clean;
            }
        }

        foreach (['html', 'udf'] as $required) {
            if (!in_array($required, $normalized, true)) {
                $normalized[] = $required;
            }
        }

        return array_values(array_unique($normalized));
    }

    /**
     * HTML <input type="file" accept="..."> niteliği için nokta önekli tam uzantı listesini döndürür.
     */
    public function acceptAttribute(?array $customExtensions = null): string
    {
        $exts = $customExtensions ?? $this->allowedExtensions();
        return implode(',', array_map(fn($e) => '.' . strtolower(ltrim((string) $e, '.')), $exts));
    }

    /**
     * Yüklenen dosyanın uzantısını ve gerçek MIME/içerik güvenliğini doğrular.
     * Geçerliyse null, geçersizse kullanıcıya gösterilecek Türkçe hata mesajını döndürür.
     */
    public function validateUploadedFile(UploadedFile $file, ?array $customAllowedExts = null): ?string
    {
        $allowedExts = $customAllowedExts !== null
            ? array_values(array_unique(array_map(fn($e) => strtolower(ltrim((string) $e, '.')), $customAllowedExts)))
            : $this->allowedExtensions();

        $ext = strtolower($file->getClientOriginalExtension());
        if ($ext === '' || !in_array($ext, $allowedExts, true)) {
            return "Bu dosya uzantısına (.{$ext}) sistem güvenlik kuralları gereği izin verilmiyor.";
        }

        if ($ext === 'udf') {
            if (!app(UdfParserService::class)->validateUdfUpload($file)) {
                return 'Geçersiz UYAP (.udf) dosyası. Dosya bozuk olabilir veya geçerli bir UYAP içeriği barındırmıyor.';
            }
            return null;
        }

        $detectedMime = strtolower((string) ($file->getMimeType() ?? ''));

        if ($detectedMime !== '' && in_array($detectedMime, self::BLOCKED_MIMES, true)) {
            return 'Dosya içeriği güvenlik doğrulamasından geçemedi (zararlı veya çalıştırılabilir dosya tespit edildi).';
        }

        // PHP etiketi içeren metin/belge maskeleme saldırılarını engelle (HTML/TXT/RTF/CSV/XML/EML vb.)
        if (in_array($ext, ['txt', 'csv', 'rtf', 'html', 'xml', 'eml'], true)) {
            $head = (string) @file_get_contents($file->getRealPath(), false, null, 0, 2048);
            if (preg_match('/<\?(php|=)/i', $head)) {
                return 'Dosya içeriği güvenlik doğrulamasından geçemedi.';
            }
            if ($ext === 'xml' && preg_match('/<!ENTITY\b/i', $head)) {
                return 'XML dosyasında güvensiz varlık (XXE/ENTITY) tanımı tespit edildi ve engellendi.';
            }
        }

        // OOXML / ODF (ZIP tabanlı) formatlar için gerçek ZIP imzası (PK) kontrolü
        if (in_array($ext, ['docx', 'docm', 'dotx', 'odt', 'xlsx', 'xlsm', 'ods', 'pptx', 'odp', 'zip'], true)) {
            $magic = (string) @file_get_contents($file->getRealPath(), false, null, 0, 4);
            if (!str_starts_with($magic, "PK\x03\x04") && !str_starts_with($magic, "PK\x05\x06")) {
                return "Yüklenen .{$ext} dosyası geçerli bir belge yapısında değil veya bozuk.";
            }
        }

        // PDF magic byte kontrolü (uzantı değiştirilerek yüklenen zararlı dosyaları engelle)
        if ($ext === 'pdf') {
            $magic = (string) @file_get_contents($file->getRealPath(), false, null, 0, 8);
            if (!str_contains($magic, '%PDF-')) {
                return 'Yüklenen dosya geçerli bir PDF belgesi değil veya bozuk.';
            }
        }

        $allowedMimesForExt = self::EXTENSION_MIME_MAP[$ext] ?? null;
        if ($allowedMimesForExt !== null && $detectedMime !== '') {
            if (!in_array($detectedMime, $allowedMimesForExt, true)) {
                return "Bu dosya formatı (.{$ext}) güvenlik doğrulamasından geçemedi (algılanan tür: {$detectedMime}).";
            }
        }

        return null;
    }

    /**
     * Doğrulanmış dosya için diskte saklanacak güvenli uzantı ve MIME çiftini döndürür.
     * PHP fileinfo'nun .docx/.docm/.odt/.dotx/.udf dosyalarını yanlışlıkla .zip olarak yeniden adlandırmasını engeller.
     *
     * @return array{0: string, 1: string}
     */
    public function resolveStoredExtensionAndMime(UploadedFile $file): array
    {
        $clientExt = strtolower($file->getClientOriginalExtension());
        if ($clientExt === 'udf') {
            return ['udf', UdfParserService::MIME_TYPE];
        }

        $detectedMime = strtolower((string) ($file->getMimeType() ?: ($file->getClientMimeType() ?: 'application/octet-stream')));

        // Doğrulanmış Office / belge uzantılarında daima orijinal güvenli uzantıyı koru (.docx -> .zip olmasın!)
        $preserveClientExts = [
            'doc', 'docx', 'docm', 'dot', 'dotx', 'rtf', 'odt', 'txt',
            'xls', 'xlsx', 'xlsm', 'ods', 'csv',
            'ppt', 'pptx', 'odp',
            'pdf', 'html', 'xml', 'eml', 'msg', 'zip', 'rar', '7z',
            'png', 'jpg', 'jpeg', 'webp', 'tif', 'tiff',
        ];

        $ext = in_array($clientExt, $preserveClientExts, true)
            ? $clientExt
            : ($file->extension() ?: $clientExt);

        return [$ext, $detectedMime];
    }
}
