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
    public const VIDEO_EXTENSIONS = ['mp4', 'webm', 'mov', 'm4v', 'avi', 'mkv'];

    private const VIDEO_CANONICAL_MIMES = [
        'mp4'  => 'video/mp4',
        'webm' => 'video/webm',
        'mov'  => 'video/quicktime',
        'm4v'  => 'video/x-m4v',
        'avi'  => 'video/x-msvideo',
        'mkv'  => 'video/x-matroska',
    ];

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
        // Video (Eğitim, Oryantasyon, İSG ve Kurumsal Medya)
        'mp4' => ['video/mp4', 'application/mp4', 'video/quicktime', 'application/octet-stream'],
        'm4v' => ['video/x-m4v', 'video/mp4', 'application/octet-stream'],
        'mov' => ['video/quicktime', 'video/mp4', 'application/octet-stream'],
        'webm' => ['video/webm', 'audio/webm', 'video/x-matroska', 'application/octet-stream'],
        'avi' => ['video/x-msvideo', 'video/avi', 'video/msvideo', 'application/octet-stream'],
        'mkv' => ['video/x-matroska', 'video/webm', 'application/octet-stream'],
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
        'application/x-msdos-program',
        'application/x-msi',
        'application/x-bat',
        'application/x-elf',
        'application/x-sharedlib',
        'application/x-mach-binary',
        'application/x-sh',
        'application/x-csh',
        'text/x-shellscript',
        'application/x-python-code',
        'text/x-python',
        'application/x-perl',
        'application/java-archive',
        'application/x-shockwave-flash',
        'application/javascript',
        'text/javascript',
        'image/svg+xml',
    ];

    /**
     * Çift uzantı (double-extension) saldırılarına karşı dosya adında yasaklı çalıştırılabilir/betik ara uzantılar
     * (Örn: "egitim.php.mp4", "fatura.exe.pdf", "script.js.mp4").
     */
    private const DANGEROUS_DOUBLE_EXTENSIONS = [
        'php', 'phtml', 'phar', 'php3', 'php4', 'php5', 'php7', 'php8', 'pht', 'shtml',
        'exe', 'dll', 'com', 'bat', 'cmd', 'msi', 'msp', 'scr', 'pif', 'cpl',
        'ps1', 'psm1', 'vbs', 'vbe', 'js', 'jse', 'wsf', 'wsh', 'hta',
        'sh', 'bash', 'zsh', 'csh', 'ksh', 'pl', 'py', 'rb', 'jar',
        'asp', 'aspx', 'ashx', 'asmx', 'jsp', 'jspx', 'cgi', 'svg', 'swf',
    ];

    /**
     * ISOBMFF (MP4/MOV) kutusunda reddedilecek görüntü-özel major brand'leri (HEIC/AVIF dosyası .mp4 diye yüklenemesin).
     */
    private const NON_VIDEO_ISOBMFF_BRANDS = [
        'heic', 'heix', 'hevc', 'hevx', 'heim', 'heis', 'hevm', 'hevs',
        'avif', 'avis', 'mif1', 'msf1',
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
     * Video dosya uzantısı mı?
     */
    public function isVideoExtension(string $ext): bool
    {
        return in_array(strtolower(ltrim(trim($ext), '.')), self::VIDEO_EXTENSIONS, true);
    }

    /**
     * @return array<int, string>
     */
    public function videoExtensions(): array
    {
        return self::VIDEO_EXTENSIONS;
    }

    /**
     * Uzantıya göre maksimum dosya boyutunu (MB) döndürür (videolar için ayrı yüksek limit).
     */
    public function maxFileSizeMbForExtension(string $ext): int
    {
        if ($this->isVideoExtension($ext)) {
            return max(20, (int) config('dms.uploads.max_video_file_size', 200));
        }

        return max(1, (int) config('dms.uploads.max_single_file_size', 20));
    }

    /**
     * Laravel static `max:` doğrulama tavanı (KB). Asıl uzantı bazlı sınır `validateUploadedFile` içinde zorlanır.
     */
    public function maxUploadCeilingKb(): int
    {
        $maxMb = max(
            (int) config('dms.uploads.max_single_file_size', 20),
            (int) config('dms.uploads.max_video_file_size', 200)
        );
        return $maxMb * 1024;
    }

    /**
     * HTML5 <video> oynatıcısının sorunsuz çalışması için video MIME tipini uzantıdan garanti altına alır.
     */
    public function resolveCanonicalVideoMime(string $ext, string $fallbackMime = 'application/octet-stream'): string
    {
        $clean = strtolower(ltrim(trim($ext), '.'));
        if (isset(self::VIDEO_CANONICAL_MIMES[$clean])) {
            return self::VIDEO_CANONICAL_MIMES[$clean];
        }
        return $fallbackMime;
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
     *
     * @param array<int, string>|null $customAllowedExts
     * @param int|null $videoMaxMbOverride Dış portal vb. bağlamlarda video üst sınırını daraltmak için (0 = video yasak)
     */
    public function validateUploadedFile(UploadedFile $file, ?array $customAllowedExts = null, ?int $videoMaxMbOverride = null): ?string
    {
        $allowedExts = $customAllowedExts !== null
            ? array_values(array_unique(array_map(fn($e) => strtolower(ltrim((string) $e, '.')), $customAllowedExts)))
            : $this->allowedExtensions();

        $originalName = (string) $file->getClientOriginalName();
        if ($originalName === '' || preg_match('/[\x00-\x1F\x7F]/', $originalName)) {
            return 'Dosya adı geçersiz veya güvensiz kontrol karakterleri içeriyor.';
        }

        // Çift uzantı (double-extension) saldırılarını engelle (Örn: "egitim.php.mp4", "dosya.exe.mp4")
        $baseWithoutFinalExt = (string) pathinfo($originalName, PATHINFO_FILENAME);
        if (str_contains($baseWithoutFinalExt, '.')) {
            $segments = array_slice(explode('.', strtolower($baseWithoutFinalExt)), 1);
            foreach ($segments as $seg) {
                if (in_array(trim($seg), self::DANGEROUS_DOUBLE_EXTENSIONS, true)) {
                    return 'Dosya adında güvensiz çalıştırılabilir/betik ara uzantısı tespit edildi ve yükleme engellendi.';
                }
            }
        }

        $ext = strtolower($file->getClientOriginalExtension());
        if ($ext === '' || !in_array($ext, $allowedExts, true)) {
            return "Bu dosya uzantısına (.{$ext}) sistem güvenlik kuralları gereği izin verilmiyor.";
        }

        // Uzantıya özel dosya boyutu sınırı (Standart belgeler 20 MB, videolar 200 MB veya bağlama özel sınır)
        $isVideo = $this->isVideoExtension($ext);
        if ($isVideo && $videoMaxMbOverride !== null && $videoMaxMbOverride <= 0) {
            return 'Bu yükleme kanalında video dosyası yüklenmesine güvenlik politikası gereği izin verilmiyor.';
        }

        $maxAllowedMb = ($isVideo && $videoMaxMbOverride !== null)
            ? $videoMaxMbOverride
            : $this->maxFileSizeMbForExtension($ext);
        $fileSize = (int) ($file->getSize() ?: 0);
        if ($fileSize <= 0) {
            return 'Boş (0 Byte) dosya sisteme yüklenemez.';
        }
        if ($fileSize > $maxAllowedMb * 1024 * 1024) {
            return $isVideo
                ? "Video dosyası boyutu maksimum {$maxAllowedMb} MB sınırını aşamaz."
                : "Yükleyeceğiniz dosya boyutu maksimum {$maxAllowedMb} MB sınırını aşamaz.";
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

        // Video yapısal (container) & polyglot güvenlik doğrulaması
        // (MP4/MOV/M4V = ISOBMFF atom boyutu + brand, WEBM/MKV = EBML başlık, AVI = RIFF/AVI + boyut)
        if ($isVideo) {
            $videoErr = $this->validateVideoBinaryIntegrity($file->getRealPath(), $ext, $fileSize);
            if ($videoErr !== null) {
                return $videoErr;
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

        // Doğrulanmış Office / belge / video uzantılarında daima orijinal güvenli uzantıyı koru (.docx -> .zip olmasın!)
        $preserveClientExts = [
            'doc', 'docx', 'docm', 'dot', 'dotx', 'rtf', 'odt', 'txt',
            'xls', 'xlsx', 'xlsm', 'ods', 'csv',
            'ppt', 'pptx', 'odp',
            'pdf', 'html', 'xml', 'eml', 'msg', 'zip', 'rar', '7z',
            'png', 'jpg', 'jpeg', 'webp', 'tif', 'tiff',
            'mp4', 'webm', 'mov', 'm4v', 'avi', 'mkv',
        ];

        $ext = in_array($clientExt, $preserveClientExts, true)
            ? $clientExt
            : ($file->extension() ?: $clientExt);

        if ($this->isVideoExtension($ext) && (!str_starts_with($detectedMime, 'video/') || $detectedMime === 'application/octet-stream')) {
            $detectedMime = $this->resolveCanonicalVideoMime($ext, $detectedMime);
        }

        return [$ext, $detectedMime];
    }

    /**
     * Video dosyaları için derin ikili (binary) başlık, konteyner boyutu ve polyglot betik taraması.
     * Sunucu tarafında FFmpeg gibi yerel C kütüphaneleri çalıştırılmadığı için SSRF/RCE riski yoktur;
     * buna ek olarak sahte başlık, PHP/HTML/SVG/M3U8 polyglot ve gömülü çalıştırılabilir sızıntılarını keser.
     */
    private function validateVideoBinaryIntegrity(string|false $realPath, string $ext, int $fileSize): ?string
    {
        if (!$realPath || !is_file($realPath) || $fileSize < 16) {
            return "Yüklenen .{$ext} dosyası geçerli bir video dosyası yapısında değil veya bozuk.";
        }

        $head = (string) @file_get_contents($realPath, false, null, 0, 16384);
        if (strlen($head) < 16) {
            return "Yüklenen .{$ext} dosyası geçerli bir video dosyası yapısında değil veya bozuk.";
        }

        // Çalıştırılabilir (PE/ELF/Mach-O) veya ZIP arşivlerinin video diye maskelenmesini kesin reddet
        if (
            str_starts_with($head, 'MZ')
            || str_starts_with($head, "\x7FELF")
            || str_starts_with($head, "PK\x03\x04")
            || str_starts_with($head, '%PDF-')
        ) {
            return 'Dosya içeriği güvenlik doğrulamasından geçemedi (video formatı dışında içerik tespit edildi).';
        }

        // Konteyner bazlı yapısal doğrulama
        $validContainer = false;
        if (in_array($ext, ['mp4', 'mov', 'm4v'], true)) {
            $boxSizeUnpacked = unpack('Nsize', substr($head, 0, 4));
            $boxSize = (int) ($boxSizeUnpacked['size'] ?? 0);
            $boxType = substr($head, 4, 4);

            if ($boxType === 'ftyp') {
                $majorBrand = strtolower(substr($head, 8, 4));
                $sizeOk = ($boxSize === 1) || ($boxSize >= 16 && $boxSize <= min($fileSize, 4096));
                $brandOk = (bool) preg_match('/^[a-z0-9 _\-\.]{4}$/', $majorBrand)
                    && !in_array($majorBrand, self::NON_VIDEO_ISOBMFF_BRANDS, true);
                $validContainer = $sizeOk && $brandOk;
            } elseif (in_array($boxType, ['moov', 'mdat', 'wide', 'free', 'skip'], true)) {
                // Eski QuickTime (.mov) dosyaları `wide`/`free`/`mdat` atomuyla başlayabilir; 32-bit kutu boyutu gerçek dosya boyutunu aşamaz
                $validContainer = ($boxSize === 1) || ($boxSize >= 8 && $boxSize <= $fileSize);
            }
        } elseif (in_array($ext, ['webm', 'mkv'], true)) {
            $ebmlMagicOk = str_starts_with($head, "\x1A\x45\xDF\xA3");
            $vintSizeByte = ord($head[4] ?? "\x00");
            $docTypeWindow = strtolower(substr($head, 0, 128));
            if ($ext === 'webm') {
                $validContainer = $ebmlMagicOk && $vintSizeByte !== 0 && str_contains($docTypeWindow, 'webm');
            } else {
                $validContainer = $ebmlMagicOk && $vintSizeByte !== 0
                    && (str_contains($docTypeWindow, 'matroska') || str_contains($docTypeWindow, 'webm') || str_contains($docTypeWindow, "\x42\x86"));
            }
        } elseif ($ext === 'avi') {
            $riffSizeUnpacked = unpack('Vsize', substr($head, 4, 4));
            $riffSize = (int) ($riffSizeUnpacked['size'] ?? 0);
            $validContainer = substr($head, 0, 4) === 'RIFF'
                && substr($head, 8, 4) === 'AVI '
                && $riffSize >= 12
                && $riffSize <= ($fileSize + 1024);
        }

        if (!$validContainer) {
            return "Yüklenen .{$ext} dosyası geçerli bir video dosyası yapısında değil veya bozuk.";
        }

        // Baş (16 KB) ve son (4 KB) bölgelerinde PHP / HTML / SVG / XSS / HLS (#EXTM3U) polyglot saldırısı taraması
        $tail = '';
        if ($fileSize > 16384) {
            $fh = @fopen($realPath, 'rb');
            if ($fh !== false) {
                @fseek($fh, max(0, $fileSize - 4096));
                $tail = (string) @fread($fh, 4096);
                @fclose($fh);
            }
        }

        $polyglotPattern = '/(<\?(php|=)|<script\b|<svg\b|<!doctype\s+html|<html\b|<iframe\b|#EXTM3U\b)/i';
        if (preg_match($polyglotPattern, $head) || ($tail !== '' && preg_match($polyglotPattern, $tail))) {
            return 'Video dosyası içinde güvensiz betik veya HTML/polyglot imzası tespit edildi ve yükleme engellendi.';
        }

        return null;
    }
}
