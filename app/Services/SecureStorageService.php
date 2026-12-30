<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Mime\MimeTypes;

/**
 * Kurumsal Diskte Şifreleme (Encryption at Rest) & Güvenli Depolama Servisi.
 *
 * Dosya Zarf Formatı (KDMSENC1):
 *   - Header (30 byte):
 *       [0..7]   Magic ASCII: "KDMSENC1"
 *       [8..9]   Key ID: uint16 big-endian (1..65535)
 *       [10..13] Chunk Size: uint32 big-endian (varsayılan 1 MiB)
 *       [14..21] Base Nonce: 8 byte kriptografik rastgele değer
 *       [22..29] Plaintext Size: uint64 big-endian
 *   - Gövde (Sıralı Parçalar):
 *       Her parça i (0..totalChunks-1) için:
 *         IV  = BaseNonce (8B) || uint32_be(i) (4B) => 12-byte GCM nonce
 *         AAD = "KDMSENC1" || uint16_be(keyId) || uint32_be(chunkSize)
 *               || uint64_be(plainSize) || uint32_be(i) || uint8(isLast)
 *         Diskte saklanan blok = Ciphertext (<= chunkSize B) || GCM Auth Tag (16 B)
 *
 * Avantajlar:
 *   - 200 MB videolarda bile ~3-5 MB RAM ile akış (streaming) şifreleme/çözme.
 *   - Sabit parça ofseti sayesinde anlık HTTP 206 Partial Content (video sarma) desteği.
 *   - Magic header + boyut formülü ile mevcut şifresiz (legacy) dosyalarda sıfır kesinti.
 *   - Linux sunucularda geçici çözülmüş dosyalar için /dev/shm (RAM-disk) kullanımı.
 */
class SecureStorageService
{
    public const MAGIC = 'KDMSENC1';
    public const HEADER_SIZE = 30;
    public const TAG_SIZE = 16;
    public const CIPHER = 'aes-256-gcm';
    public const MIN_CHUNK_SIZE = 4096;
    public const MAX_CHUNK_SIZE = 16 * 1024 * 1024;

    public function isEnabled(): bool
    {
        return (bool) config('dms.encryption.enabled', true);
    }

    public function diskName(): string
    {
        return (string) config('dms.encryption.disk', 'local');
    }

    public function activeKeyId(): int
    {
        return max(1, min(65535, (int) config('dms.encryption.key_id', 1)));
    }

    public function chunkSize(): int
    {
        $configured = (int) config('dms.encryption.chunk_size', 1024 * 1024);

        return max(self::MIN_CHUNK_SIZE, min(self::MAX_CHUNK_SIZE, $configured));
    }

    /**
     * 256-bit (32 bayt) yeni şifreleme anahtarı üretir ("base64:..." formatında).
     */
    public function generateKeyString(): string
    {
        return 'base64:' . base64_encode(random_bytes(32));
    }

    public function exists(string $relativePath): bool
    {
        $relativePath = $this->normalizeRelativePath($relativePath);
        if ($relativePath === '') {
            return false;
        }

        return Storage::disk($this->diskName())->exists($relativePath);
    }

    public function absolutePath(string $relativePath): string
    {
        return Storage::disk($this->diskName())->path($this->normalizeRelativePath($relativePath));
    }

    /**
     * Verilen göreceli yolun diskte KDMSENC1 formatında şifreli olup olmadığını döner.
     */
    public function isEncrypted(string $relativePath): bool
    {
        if (!$this->exists($relativePath)) {
            return false;
        }

        return $this->inspectEncryptedHeader($this->absolutePath($relativePath)) !== null;
    }

    /**
     * Şifreli dosyanın 30 baytlık üst bilgisini okuyup doğrular.
     * Dosya şifresiz (legacy) ise null döner.
     *
     * @return array{key_id: int, chunk_size: int, base_nonce: string, plain_size: int, total_chunks: int}|null
     */
    public function inspectEncryptedHeader(string $absolutePath): ?array
    {
        if (!is_file($absolutePath) || !is_readable($absolutePath)) {
            return null;
        }

        clearstatcache(true, $absolutePath);
        $fileSize = @filesize($absolutePath);
        if ($fileSize === false || $fileSize < self::HEADER_SIZE + self::TAG_SIZE) {
            return null;
        }

        $fp = @fopen($absolutePath, 'rb');
        if (!$fp) {
            return null;
        }

        try {
            $header = $this->readExact($fp, self::HEADER_SIZE);
        } finally {
            fclose($fp);
        }

        if (strlen($header) !== self::HEADER_SIZE || substr($header, 0, 8) !== self::MAGIC) {
            return null;
        }

        $unpacked = unpack('nkey_id/Nchunk_size/a8base_nonce/Jplain_size', substr($header, 8));
        if (!is_array($unpacked)) {
            return null;
        }

        $keyId = (int) $unpacked['key_id'];
        $chunkSize = (int) $unpacked['chunk_size'];
        $baseNonce = (string) $unpacked['base_nonce'];
        $plainSize = (int) $unpacked['plain_size'];

        if (
            $keyId < 1
            || $chunkSize < self::MIN_CHUNK_SIZE
            || $chunkSize > self::MAX_CHUNK_SIZE
            || strlen($baseNonce) !== 8
            || $plainSize < 0
        ) {
            return null;
        }

        $totalChunks = $plainSize === 0 ? 1 : (int) ceil($plainSize / $chunkSize);
        $expectedDiskSize = self::HEADER_SIZE + $plainSize + ($totalChunks * self::TAG_SIZE);

        if ($fileSize !== $expectedDiskSize) {
            return null;
        }

        return [
            'key_id' => $keyId,
            'chunk_size' => $chunkSize,
            'base_nonce' => $baseNonce,
            'plain_size' => $plainSize,
            'total_chunks' => $totalChunks,
        ];
    }

    /**
     * Dosyanın orijinal (şifresiz) bayt boyutunu döner.
     */
    public function plainSize(string $relativePath): int
    {
        $absPath = $this->absolutePath($relativePath);
        if (!is_file($absPath)) {
            return 0;
        }

        $header = $this->inspectEncryptedHeader($absPath);
        if ($header !== null) {
            return $header['plain_size'];
        }

        clearstatcache(true, $absPath);
        return max(0, (int) (@filesize($absPath) ?: 0));
    }

    /**
     * Yüklenen bir dosyayı güvenli şekilde (şifreleme aktifse AES-256-GCM ile) diske kaydeder.
     * Dönen değer Laravel Storage ile birebir uyumlu göreceli dosya yoludur.
     */
    public function storeUploadedFile(UploadedFile $file, string $directory, ?string $fileName = null): string
    {
        $directory = trim($this->normalizeRelativePath($directory), '/');
        if ($fileName === null || trim($fileName) === '') {
            $ext = strtolower($file->extension() ?: $file->getClientOriginalExtension());
            $fileName = Str::uuid() . ($ext !== '' ? ('.' . $ext) : '');
        }
        $fileName = ltrim($this->normalizeRelativePath($fileName), '/');
        $relativePath = $directory !== '' ? ($directory . '/' . $fileName) : $fileName;

        $sourcePath = $file->getRealPath();
        if (!$sourcePath || !is_file($sourcePath)) {
            throw new RuntimeException('Yüklenen geçici dosya okunamadı.');
        }

        if (!$this->isEnabled()) {
            $stored = $file->storeAs($directory, $fileName, $this->diskName());
            if (!$stored) {
                throw new RuntimeException('Dosya diske yazılırken hata oluştu.');
            }

            return $stored;
        }

        $destAbsPath = $this->absolutePath($relativePath);
        $this->encryptFileToDestination($sourcePath, $destAbsPath);

        return $relativePath;
    }

    /**
     * Ham bellek içeriğini güvenli (şifreli veya konfigürasyona göre düz) şekilde diske yazar.
     */
    public function putContents(string $relativePath, string $contents): string
    {
        $relativePath = $this->normalizeRelativePath($relativePath);

        if (!$this->isEnabled()) {
            $ok = Storage::disk($this->diskName())->put($relativePath, $contents);
            if (!$ok) {
                throw new RuntimeException("Dosya diske yazılamadı: {$relativePath}");
            }

            return $relativePath;
        }

        $tmpPlain = $this->createTempPath('raw');
        try {
            if (@file_put_contents($tmpPlain, $contents) === false) {
                throw new RuntimeException('Geçici yazma tamponu oluşturulamadı.');
            }
            $this->encryptFileToDestination($tmpPlain, $this->absolutePath($relativePath));
        } finally {
            if (is_file($tmpPlain)) {
                @unlink($tmpPlain);
            }
        }

        return $relativePath;
    }

    /**
     * Küçük/orta boyutlu dosyaların çözülmüş içeriğini bellek içi string olarak döner.
     */
    public function getContents(string $relativePath): string
    {
        $absPath = $this->requireAbsolutePath($relativePath);
        $header = $this->inspectEncryptedHeader($absPath);

        if ($header === null) {
            $data = @file_get_contents($absPath);
            if ($data === false) {
                throw new RuntimeException('Dosya içeriği okunamadı.');
            }

            return $data;
        }

        $out = '';
        $this->streamDecryptedRange($absPath, $header, 0, max(0, $header['plain_size'] - 1), function (string $chunk) use (&$out): void {
            $out .= $chunk;
        });

        return $out;
    }

    /**
     * Dosyanın çözülmüş (orijinal) içeriğinin SHA-256 özetini geçici dosya oluşturmadan akış halinde hesaplar.
     */
    public function computePlainHash(string $relativePath): ?string
    {
        if (!$this->exists($relativePath)) {
            return null;
        }

        $absPath = $this->absolutePath($relativePath);
        $header = $this->inspectEncryptedHeader($absPath);

        if ($header === null) {
            $hash = @hash_file('sha256', $absPath);
            return is_string($hash) && strlen($hash) === 64 ? strtolower($hash) : null;
        }

        $ctx = hash_init('sha256');
        $this->streamDecryptedRange($absPath, $header, 0, max(0, $header['plain_size'] - 1), function (string $chunk) use ($ctx): void {
            hash_update($ctx, $chunk);
        });

        return strtolower(hash_final($ctx));
    }

    /**
     * Depodaki dosyayı başka bir yola kopyalar.
     * Şifreleme aktifse ve kaynak dosya eski (şifresiz) formatta ise hedef dosya şifreli olarak üretilir.
     */
    public function copy(string $sourceRelativePath, string $targetRelativePath): bool
    {
        if (!$this->exists($sourceRelativePath)) {
            return false;
        }

        $srcAbs = $this->absolutePath($sourceRelativePath);
        $dstAbs = $this->absolutePath($targetRelativePath);
        $srcHeader = $this->inspectEncryptedHeader($srcAbs);

        if ($this->isEnabled() && $srcHeader === null) {
            $this->encryptFileToDestination($srcAbs, $dstAbs);
            return true;
        }

        $this->ensureDirectoryExists(dirname($dstAbs));
        $tmpCopy = $dstAbs . '.cp_tmp_' . bin2hex(random_bytes(6));
        try {
            if (!@copy($srcAbs, $tmpCopy)) {
                return false;
            }
            $this->atomicReplaceFile($tmpCopy, $dstAbs);
            return true;
        } catch (\Throwable $e) {
            if (is_file($tmpCopy)) {
                @unlink($tmpCopy);
            }
            throw $e;
        }
    }

    public function delete(string $relativePath): bool
    {
        if (!$this->exists($relativePath)) {
            return false;
        }

        return Storage::disk($this->diskName())->delete($this->normalizeRelativePath($relativePath));
    }

    /**
     * MIME tipini güvenilir biçimde çözer (şifreli dosyalarda diskteki rastgele baytlar
     * yerine veritabanındaki kayıtlı MIME, dosya uzantısı veya çözülen ilk baytlar kullanılır).
     */
    public function resolveMimeType(
        string $relativePath,
        ?string $storedMimeType = null,
        ?string $originalFileName = null
    ): string {
        $stored = trim((string) ($storedMimeType ?? ''));
        if ($stored !== '' && strtolower($stored) !== 'application/octet-stream') {
            return $stored;
        }

        if ($this->exists($relativePath)) {
            $absPath = $this->absolutePath($relativePath);
            $header = $this->inspectEncryptedHeader($absPath);

            if ($header === null) {
                $detected = Storage::disk($this->diskName())->mimeType($this->normalizeRelativePath($relativePath));
                if (is_string($detected) && $detected !== '') {
                    return $detected;
                }
            } else {
                // Önce orijinal dosya adından / uzantıdan hızlı MIME tespiti
                $ext = strtolower(pathinfo((string) ($originalFileName ?: $relativePath), PATHINFO_EXTENSION));
                if ($ext === 'udf') {
                    return UdfParserService::MIME_TYPE;
                }
                if ($ext !== '' && class_exists(MimeTypes::class)) {
                    $candidates = MimeTypes::getDefault()->getMimeTypes($ext);
                    if (!empty($candidates[0])) {
                        return (string) $candidates[0];
                    }
                }

                // Uzantıdan bulunamazsa ilk çözülen parçadan finfo ile MIME tespit et
                if ($header['plain_size'] > 0 && class_exists(\finfo::class)) {
                    try {
                        $sample = '';
                        $sampleEnd = min($header['plain_size'] - 1, 8191);
                        $this->streamDecryptedRange($absPath, $header, 0, $sampleEnd, function (string $chunk) use (&$sample): void {
                            $sample .= $chunk;
                        });
                        if ($sample !== '') {
                            $finfo = new \finfo(FILEINFO_MIME_TYPE);
                            $detected = $finfo->buffer($sample);
                            if (is_string($detected) && $detected !== '') {
                                return $detected;
                            }
                        }
                    } catch (\Throwable) {
                        // Fallback aşağıda
                    }
                }
            }
        }

        return $stored !== '' ? $stored : 'application/octet-stream';
    }

    /**
     * Fiziksel dosya yolu isteyen harici kütüphaneler (FPDI, mPDF, Tesseract OCR, PhpWord,
     * UdfParser, ZipArchive) için güvenli geçici dosya sarmalayıcısı.
     *
     * - Dosya legacy (şifresiz) ise kopyalama yapmadan mevcut yolu verir ve silmez.
     * - Dosya şifreli ise Linux'ta RAM-disk (/dev/shm) altında uzantısı korunmuş geçici dosya
     *   oluşturur, callback bitiminde (hata olsa dahi) dosyayı garantili olarak siler.
     *
     * @template T
     * @param callable(string): T $callback
     * @return T
     */
    public function withDecryptedTempFile(
        string $relativePath,
        callable $callback,
        ?string $preferredExtension = null
    ): mixed {
        $absPath = $this->requireAbsolutePath($relativePath);
        $header = $this->inspectEncryptedHeader($absPath);

        if ($header === null) {
            return $callback($absPath);
        }

        $ext = $this->sanitizeExtension($preferredExtension ?: pathinfo($relativePath, PATHINFO_EXTENSION));
        $tempPath = $this->createTempPath($ext);

        try {
            $this->decryptAbsoluteToDestination($absPath, $header, $tempPath);
            return $callback($tempPath);
        } finally {
            if (is_file($tempPath)) {
                @unlink($tempPath);
            }
        }
    }

    /**
     * Birden fazla dosyayı aynı anda çözülmüş geçici yollarla işler (örn. DocumentCompareService).
     *
     * @template T
     * @param array<int|string, string> $relativePaths
     * @param callable(array<int|string, string>): T $callback
     * @return T
     */
    public function withDecryptedTempFiles(array $relativePaths, callable $callback): mixed
    {
        $resolvedPaths = [];
        $tempFilesToClean = [];

        try {
            foreach ($relativePaths as $key => $relativePath) {
                $absPath = $this->requireAbsolutePath($relativePath);
                $header = $this->inspectEncryptedHeader($absPath);

                if ($header === null) {
                    $resolvedPaths[$key] = $absPath;
                } else {
                    $ext = $this->sanitizeExtension(pathinfo($relativePath, PATHINFO_EXTENSION));
                    $tempPath = $this->createTempPath($ext);
                    $tempFilesToClean[] = $tempPath;
                    $this->decryptAbsoluteToDestination($absPath, $header, $tempPath);
                    $resolvedPaths[$key] = $tempPath;
                }
            }

            return $callback($resolvedPaths);
        } finally {
            foreach ($tempFilesToClean as $tmp) {
                if (is_file($tmp)) {
                    @unlink($tmp);
                }
            }
        }
    }

    /**
     * Şifreli veya legacy dosyayı verilen hedef yola çözülmüş olarak yazar.
     */
    public function decryptToPath(string $relativePath, string $destinationAbsolutePath): void
    {
        $absPath = $this->requireAbsolutePath($relativePath);
        $header = $this->inspectEncryptedHeader($absPath);

        if ($header === null) {
            $this->ensureDirectoryExists(dirname($destinationAbsolutePath));
            if (!@copy($absPath, $destinationAbsolutePath)) {
                throw new RuntimeException('Dosya geçici hedefe kopyalanamadı.');
            }
            return;
        }

        $this->decryptAbsoluteToDestination($absPath, $header, $destinationAbsolutePath);
    }

    /**
     * İndirme (attachment) yanıtı döner (akış tabanlı, düşük bellek tüketimli).
     *
     * @param array<string, string> $headers
     */
    public function downloadResponse(
        string $relativePath,
        string $downloadName,
        array $headers = [],
        ?Request $request = null
    ): StreamedResponse {
        return $this->streamResponse(
            $relativePath,
            $request ?? request(),
            $headers,
            true,
            $downloadName
        );
    }

    /**
     * Inline önizleme veya indirme için HTTP 200 / HTTP 206 Partial Content destekli akış yanıtı üretir.
     *
     * @param array<string, string> $headers
     */
    public function streamResponse(
        string $relativePath,
        Request $request,
        array $headers = [],
        bool $download = false,
        ?string $downloadName = null
    ): StreamedResponse {
        $absPath = $this->requireAbsolutePath($relativePath);
        $header = $this->inspectEncryptedHeader($absPath);
        $totalSize = $header !== null ? $header['plain_size'] : max(0, (int) (@filesize($absPath) ?: 0));

        $filename = $downloadName ?: basename($relativePath);
        $dispositionType = $download ? 'attachment' : 'inline';

        $responseHeaders = array_merge([
            'Accept-Ranges' => 'bytes',
            'X-Content-Type-Options' => 'nosniff',
        ], $headers);

        if (!isset($responseHeaders['Content-Disposition'])) {
            $responseHeaders['Content-Disposition'] = $this->buildContentDisposition($dispositionType, $filename);
        }

        $statusCode = 200;
        $start = 0;
        $end = $totalSize > 0 ? ($totalSize - 1) : 0;
        $rangeHeader = $request->headers->get('Range');

        if ($totalSize > 0 && is_string($rangeHeader) && str_starts_with(trim($rangeHeader), 'bytes=')) {
            $parsedRange = $this->parseRangeHeader($rangeHeader, $totalSize);

            if ($parsedRange === false) {
                return new StreamedResponse(static function (): void {
                    // 416 gövdesiz yanıt
                }, 416, array_merge($responseHeaders, [
                    'Content-Range' => "bytes */{$totalSize}",
                    'Content-Length' => '0',
                ]));
            }

            if (is_array($parsedRange)) {
                [$start, $end] = $parsedRange;
                $statusCode = 206;
                $responseHeaders['Content-Range'] = "bytes {$start}-{$end}/{$totalSize}";
            }
        }

        $contentLength = $totalSize === 0 ? 0 : ($end - $start + 1);
        $responseHeaders['Content-Length'] = (string) $contentLength;

        $isTesting = app()->runningUnitTests();

        return new StreamedResponse(function () use ($absPath, $header, $totalSize, $start, $end, $isTesting): void {
            if ($totalSize === 0) {
                if ($header !== null) {
                    // 0 baytlık şifreli dosyada bile GCM bütünlük doğrulamasını çalıştır
                    $this->streamDecryptedRange($absPath, $header, 0, 0, static function (): void {
                    });
                }
                return;
            }

            if ($header !== null) {
                $this->streamDecryptedRange($absPath, $header, $start, $end, function (string $chunk) use ($isTesting): void {
                    echo $chunk;
                    if (!$isTesting) {
                        @flush();
                    }
                });
                return;
            }

            $this->streamLegacyRange($absPath, $start, $end, function (string $chunk) use ($isTesting): void {
                echo $chunk;
                if (!$isTesting) {
                    @flush();
                }
            });
        }, $statusCode, $responseHeaders);
    }

    /**
     * Mevcut şifresiz (legacy) bir dosyayı yerinde ve atomik olarak şifreler.
     * $rekeyIfOldKey=true ise eski bir key_id ile şifrelenmiş dosyaları yeni anahtarla yeniden şifreler.
     *
     * @return 'encrypted'|'rekeyed'|'skipped'|'missing'
     */
    public function encryptExistingFile(string $relativePath, bool $rekeyIfOldKey = false): string
    {
        if (!$this->exists($relativePath)) {
            return 'missing';
        }

        $absPath = $this->absolutePath($relativePath);
        $header = $this->inspectEncryptedHeader($absPath);

        if ($header !== null) {
            if (!$rekeyIfOldKey || $header['key_id'] === $this->activeKeyId()) {
                return 'skipped';
            }

            // Eski anahtarla şifreli dosyayı yeni aktif anahtara geçir (Rekey)
            $tmpPlain = $this->createTempPath('rekey');
            try {
                $this->decryptAbsoluteToDestination($absPath, $header, $tmpPlain);
                $this->encryptFileToDestination($tmpPlain, $absPath);
                return 'rekeyed';
            } finally {
                if (is_file($tmpPlain)) {
                    @unlink($tmpPlain);
                }
            }
        }

        $this->encryptFileToDestination($absPath, $absPath);

        return 'encrypted';
    }

    /**
     * Şifreli bir dosyayı yerinde şifresiz hale getirir (yalnızca acil/çıkış kurtarma amaçlı).
     *
     * @return 'decrypted'|'skipped'|'missing'
     */
    public function decryptExistingFile(string $relativePath): string
    {
        if (!$this->exists($relativePath)) {
            return 'missing';
        }

        $absPath = $this->absolutePath($relativePath);
        $header = $this->inspectEncryptedHeader($absPath);
        if ($header === null) {
            return 'skipped';
        }

        $tmpOut = $absPath . '.dec_tmp_' . bin2hex(random_bytes(6));
        try {
            $this->decryptAbsoluteToDestination($absPath, $header, $tmpOut);
            $this->atomicReplaceFile($tmpOut, $absPath);
            return 'decrypted';
        } catch (\Throwable $e) {
            if (is_file($tmpOut)) {
                @unlink($tmpOut);
            }
            throw $e;
        }
    }

    /**
     * Dosyanın şifreleme durumu hakkında özet teşhis bilgisi döner.
     *
     * @return array{exists: bool, encrypted: bool, key_id: ?int, plain_size: int, disk_size: int}
     */
    public function getEncryptionSummary(string $relativePath): array
    {
        if (!$this->exists($relativePath)) {
            return [
                'exists' => false,
                'encrypted' => false,
                'key_id' => null,
                'plain_size' => 0,
                'disk_size' => 0,
            ];
        }

        $absPath = $this->absolutePath($relativePath);
        clearstatcache(true, $absPath);
        $diskSize = max(0, (int) (@filesize($absPath) ?: 0));
        $header = $this->inspectEncryptedHeader($absPath);

        return [
            'exists' => true,
            'encrypted' => $header !== null,
            'key_id' => $header['key_id'] ?? null,
            'plain_size' => $header !== null ? $header['plain_size'] : $diskSize,
            'disk_size' => $diskSize,
        ];
    }

    /**
     * Kullanılacak geçici çözümleme dizinini belirler.
     * Linux ortamında mümkünse RAM-disk (/dev/shm) tercih edilir.
     */
    public function resolveTempDirectory(): string
    {
        $configured = trim((string) (config('dms.encryption.temp_dir') ?? ''));
        if ($configured !== '') {
            $this->ensureDirectoryExists($configured, 0700);
            return rtrim($configured, '/\\');
        }

        if (PHP_OS_FAMILY === 'Linux' && is_dir('/dev/shm') && is_writable('/dev/shm')) {
            $ramDir = '/dev/shm/koksan_dms_tmp';
            $this->ensureDirectoryExists($ramDir, 0700);
            if (is_dir($ramDir) && is_writable($ramDir)) {
                return $ramDir;
            }
        }

        $fallback = storage_path('app/private/.tmp_decrypt');
        $this->ensureDirectoryExists($fallback, 0700);

        return $fallback;
    }

    // =========================================================================
    // İÇ KRİPTOGRAFİK İŞLEMLER
    // =========================================================================

    private function encryptFileToDestination(string $sourceAbsPath, string $destAbsPath): void
    {
        $keyId = $this->activeKeyId();
        $key = $this->resolveKeyById($keyId);
        $chunkSize = $this->chunkSize();

        clearstatcache(true, $sourceAbsPath);
        $plainSize = @filesize($sourceAbsPath);
        if ($plainSize === false || $plainSize < 0) {
            throw new RuntimeException('Kaynak dosya boyutu okunamadı.');
        }

        $baseNonce = random_bytes(8);
        $totalChunks = $plainSize === 0 ? 1 : (int) ceil($plainSize / $chunkSize);

        $this->ensureDirectoryExists(dirname($destAbsPath));
        $tmpDest = $destAbsPath . '.enc_tmp_' . bin2hex(random_bytes(6));

        $in = @fopen($sourceAbsPath, 'rb');
        if (!$in) {
            throw new RuntimeException('Şifrelenecek kaynak dosya açılamadı.');
        }

        $out = @fopen($tmpDest, 'wb');
        if (!$out) {
            fclose($in);
            throw new RuntimeException('Şifreli hedef dosya oluşturulamadı.');
        }

        try {
            // 1. 30 baytlık KDMSENC1 üst bilgisini yaz
            $headerBytes = self::MAGIC . pack('nNa8J', $keyId, $chunkSize, $baseNonce, $plainSize);
            $this->writeAll($out, $headerBytes);

            // 2. Parça parça AES-256-GCM şifrele
            for ($chunkIndex = 0; $chunkIndex < $totalChunks; $chunkIndex++) {
                $isLast = ($chunkIndex === $totalChunks - 1);
                $expectedLen = $plainSize === 0
                    ? 0
                    : ($isLast ? ($plainSize - ($chunkIndex * $chunkSize)) : $chunkSize);

                $plainChunk = $expectedLen > 0 ? $this->readExact($in, $expectedLen) : '';
                if (strlen($plainChunk) !== $expectedLen) {
                    throw new RuntimeException('Kaynak dosya şifrelenirken beklenmeyen erken sonlanma (EOF) oluştu.');
                }

                $iv = $this->buildChunkNonce($baseNonce, $chunkIndex);
                $aad = $this->buildChunkAad($keyId, $chunkSize, $plainSize, $chunkIndex, $isLast);
                $tag = '';

                $cipherChunk = openssl_encrypt(
                    $plainChunk,
                    self::CIPHER,
                    $key,
                    OPENSSL_RAW_DATA,
                    $iv,
                    $tag,
                    $aad,
                    self::TAG_SIZE
                );

                if ($cipherChunk === false || strlen($tag) !== self::TAG_SIZE) {
                    throw new RuntimeException('AES-256-GCM şifreleme işlemi başarısız oldu.');
                }

                $this->writeAll($out, $cipherChunk . $tag);
            }

            fflush($out);
        } catch (\Throwable $e) {
            fclose($out);
            fclose($in);
            if (is_file($tmpDest)) {
                @unlink($tmpDest);
            }
            throw $e;
        }

        fclose($out);
        fclose($in);

        // Yazılan şifreli dosyanın üst bilgi + boyut tutarlılığını yer değiştirmeden önce doğrula
        if ($this->inspectEncryptedHeader($tmpDest) === null) {
            @unlink($tmpDest);
            throw new RuntimeException('Şifreli dosya doğrulama kontrolünden geçemedi.');
        }

        $this->atomicReplaceFile($tmpDest, $destAbsPath);
    }

    /**
     * @param array{key_id: int, chunk_size: int, base_nonce: string, plain_size: int, total_chunks: int} $header
     */
    private function decryptAbsoluteToDestination(string $absPath, array $header, string $destPath): void
    {
        $this->ensureDirectoryExists(dirname($destPath), 0700);
        $out = @fopen($destPath, 'wb');
        if (!$out) {
            throw new RuntimeException('Geçici çözümleme dosyası oluşturulamadı.');
        }

        try {
            if ($header['plain_size'] === 0) {
                $this->streamDecryptedRange($absPath, $header, 0, 0, static function (): void {
                });
            } else {
                $this->streamDecryptedRange($absPath, $header, 0, $header['plain_size'] - 1, function (string $chunk) use ($out): void {
                    $this->writeAll($out, $chunk);
                });
            }
            fflush($out);
        } catch (\Throwable $e) {
            fclose($out);
            if (is_file($destPath)) {
                @unlink($destPath);
            }
            throw $e;
        }

        fclose($out);

        if (PHP_OS_FAMILY !== 'Windows') {
            @chmod($destPath, 0600);
        }
    }

    /**
     * Şifreli dosyanın [$startByte, $endByte] (dahil) düz bayt aralığını parça parça çözüp callback'e aktarır.
     *
     * @param array{key_id: int, chunk_size: int, base_nonce: string, plain_size: int, total_chunks: int} $header
     * @param callable(string): void $sink
     */
    private function streamDecryptedRange(
        string $absPath,
        array $header,
        int $startByte,
        int $endByte,
        callable $sink
    ): void {
        $keyId = $header['key_id'];
        $chunkSize = $header['chunk_size'];
        $baseNonce = $header['base_nonce'];
        $plainSize = $header['plain_size'];
        $totalChunks = $header['total_chunks'];

        $key = $this->resolveKeyById($keyId);

        $fp = @fopen($absPath, 'rb');
        if (!$fp) {
            throw new RuntimeException('Şifreli dosya okuma için açılamadı.');
        }

        try {
            if ($plainSize === 0) {
                $firstChunk = 0;
                $lastChunk = 0;
            } else {
                $startByte = max(0, min($startByte, $plainSize - 1));
                $endByte = max($startByte, min($endByte, $plainSize - 1));
                $firstChunk = intdiv($startByte, $chunkSize);
                $lastChunk = intdiv($endByte, $chunkSize);
            }

            $seekOffset = self::HEADER_SIZE + ($firstChunk * ($chunkSize + self::TAG_SIZE));
            if (fseek($fp, $seekOffset, SEEK_SET) !== 0) {
                throw new RuntimeException('Şifreli dosya konumlandırması (seek) başarısız oldu.');
            }

            for ($chunkIndex = $firstChunk; $chunkIndex <= $lastChunk; $chunkIndex++) {
                $isLast = ($chunkIndex === $totalChunks - 1);
                $expectedPlainLen = $plainSize === 0
                    ? 0
                    : ($isLast ? ($plainSize - ($chunkIndex * $chunkSize)) : $chunkSize);

                $storedChunkLen = $expectedPlainLen + self::TAG_SIZE;
                $rawBlock = $this->readExact($fp, $storedChunkLen);
                if (strlen($rawBlock) !== $storedChunkLen) {
                    throw new RuntimeException('Şifreli dosya bozuk veya eksik (beklenmeyen parça uzunluğu).');
                }

                $cipherChunk = $expectedPlainLen > 0 ? substr($rawBlock, 0, $expectedPlainLen) : '';
                $tag = substr($rawBlock, $expectedPlainLen, self::TAG_SIZE);

                $iv = $this->buildChunkNonce($baseNonce, $chunkIndex);
                $aad = $this->buildChunkAad($keyId, $chunkSize, $plainSize, $chunkIndex, $isLast);

                $plainChunk = openssl_decrypt(
                    $cipherChunk,
                    self::CIPHER,
                    $key,
                    OPENSSL_RAW_DATA,
                    $iv,
                    $tag,
                    $aad
                );

                if ($plainChunk === false) {
                    throw new RuntimeException('Şifreli dosya bütünlük doğrulaması başarısız oldu (yanlış anahtar veya bozulmuş veri).');
                }

                if ($plainSize === 0) {
                    continue;
                }

                $chunkPlainStart = $chunkIndex * $chunkSize;
                $sliceStart = max(0, $startByte - $chunkPlainStart);
                $sliceEnd = min($expectedPlainLen - 1, $endByte - $chunkPlainStart);
                $sliceLen = $sliceEnd - $sliceStart + 1;

                if ($sliceLen > 0) {
                    $output = ($sliceStart === 0 && $sliceLen === $expectedPlainLen)
                        ? $plainChunk
                        : substr($plainChunk, $sliceStart, $sliceLen);
                    $sink($output);
                }
            }
        } finally {
            fclose($fp);
        }
    }

    /**
     * Şifresiz (legacy) dosyalar için aralık destekli akış okuyucu.
     *
     * @param callable(string): void $sink
     */
    private function streamLegacyRange(string $absPath, int $startByte, int $endByte, callable $sink): void
    {
        $fp = @fopen($absPath, 'rb');
        if (!$fp) {
            throw new RuntimeException('Dosya okuma için açılamadı.');
        }

        try {
            if ($startByte > 0 && fseek($fp, $startByte, SEEK_SET) !== 0) {
                throw new RuntimeException('Dosya konumlandırması başarısız oldu.');
            }

            $remaining = $endByte - $startByte + 1;
            $bufferSize = 65536;

            while ($remaining > 0 && !feof($fp)) {
                $readLen = min($bufferSize, $remaining);
                $buf = fread($fp, $readLen);
                if ($buf === false || $buf === '') {
                    break;
                }
                $remaining -= strlen($buf);
                $sink($buf);
            }
        } finally {
            fclose($fp);
        }
    }

    // =========================================================================
    // ANAHTAR ÇÖZÜMLEME & YARDIMCI METOTLAR
    // =========================================================================

    private function resolveKeyById(int $keyId): string
    {
        $keys = $this->loadKeyRing();

        if (!isset($keys[$keyId])) {
            if ($keyId === $this->activeKeyId()) {
                throw new RuntimeException(
                    'DMS_FILE_ENCRYPTION_KEY tanımlı veya geçerli değil. Lütfen "php artisan dms:generate-encryption-key" komutu ile 256-bit anahtar üretip .env dosyasına ekleyin.'
                );
            }

            throw new RuntimeException(
                "Dosya key_id={$keyId} ile şifrelenmiş ancak bu anahtar DMS_FILE_ENCRYPTION_PREVIOUS_KEYS içinde bulunamadı."
            );
        }

        return $keys[$keyId];
    }

    /**
     * @return array<int, string>
     */
    private function loadKeyRing(): array
    {
        $keys = [];

        $activeRaw = config('dms.encryption.key');
        if (is_string($activeRaw) && trim($activeRaw) !== '') {
            $keys[$this->activeKeyId()] = $this->decodeKeyMaterial($activeRaw, 'DMS_FILE_ENCRYPTION_KEY');
        }

        $previousRaw = config('dms.encryption.previous_keys');
        if (is_array($previousRaw)) {
            foreach ($previousRaw as $id => $val) {
                if (is_string($val) && trim($val) !== '') {
                    $keys[(int) $id] = $this->decodeKeyMaterial($val, "DMS_FILE_ENCRYPTION_PREVIOUS_KEYS[{$id}]");
                }
            }
        } elseif (is_string($previousRaw) && trim($previousRaw) !== '') {
            $trimmed = trim($previousRaw);
            if (str_starts_with($trimmed, '{')) {
                $decoded = json_decode($trimmed, true);
                if (is_array($decoded)) {
                    foreach ($decoded as $id => $val) {
                        if (is_string($val) && trim($val) !== '') {
                            $keys[(int) $id] = $this->decodeKeyMaterial($val, "DMS_FILE_ENCRYPTION_PREVIOUS_KEYS[{$id}]");
                        }
                    }
                }
            } else {
                foreach (explode(',', $trimmed) as $pair) {
                    $pair = trim($pair);
                    if ($pair === '' || !str_contains($pair, ':')) {
                        continue;
                    }
                    [$idStr, $keyVal] = explode(':', $pair, 2);
                    $id = (int) trim($idStr);
                    if ($id > 0 && trim($keyVal) !== '') {
                        $keys[$id] = $this->decodeKeyMaterial($keyVal, "DMS_FILE_ENCRYPTION_PREVIOUS_KEYS[{$id}]");
                    }
                }
            }
        }

        return $keys;
    }

    private function decodeKeyMaterial(string $value, string $label): string
    {
        $value = trim($value);

        if (str_starts_with($value, 'base64:')) {
            $decoded = base64_decode(substr($value, 7), true);
            if ($decoded === false || strlen($decoded) !== 32) {
                throw new RuntimeException("{$label} geçerli bir 32 baytlık (256-bit) base64 anahtar değil.");
            }
            return $decoded;
        }

        if (strlen($value) === 64 && ctype_xdigit($value)) {
            $decoded = hex2bin($value);
            if ($decoded !== false && strlen($decoded) === 32) {
                return $decoded;
            }
        }

        if (strlen($value) === 32) {
            return $value;
        }

        throw new RuntimeException("{$label} geçerli bir 256-bit şifreleme anahtarı değil (base64:... formatında olmalıdır).");
    }

    private function buildChunkNonce(string $baseNonce, int $chunkIndex): string
    {
        return $baseNonce . pack('N', $chunkIndex);
    }

    private function buildChunkAad(int $keyId, int $chunkSize, int $plainSize, int $chunkIndex, bool $isLast): string
    {
        return self::MAGIC . pack('nNJNC', $keyId, $chunkSize, $plainSize, $chunkIndex, $isLast ? 1 : 0);
    }

    private function requireAbsolutePath(string $relativePath): string
    {
        if (!$this->exists($relativePath)) {
            throw new RuntimeException('Fiziksel dosya sunucuda bulunamadı veya taşınmış.');
        }

        return $this->absolutePath($relativePath);
    }

    private function normalizeRelativePath(string $path): string
    {
        return ltrim(str_replace('\\', '/', trim($path)), '/');
    }

    private function sanitizeExtension(?string $ext): string
    {
        $clean = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', (string) $ext) ?? '');

        return substr($clean, 0, 12);
    }

    private function createTempPath(string $ext = ''): string
    {
        $dir = $this->resolveTempDirectory();
        $suffix = $ext !== '' ? ('.' . $ext) : '.tmp';

        return $dir . DIRECTORY_SEPARATOR . 'dms_dec_' . bin2hex(random_bytes(12)) . $suffix;
    }

    private function ensureDirectoryExists(string $dir, int $mode = 0755): void
    {
        if (!is_dir($dir)) {
            @mkdir($dir, $mode, true);
        }
    }

    private function atomicReplaceFile(string $tempPath, string $destPath): void
    {
        if (@rename($tempPath, $destPath)) {
            return;
        }

        // Windows/NTFS üzerinde mevcut hedef dosya varsa güvenli swap uygula
        if (is_file($destPath)) {
            $backupPath = $destPath . '.swap_' . bin2hex(random_bytes(4));
            if (!@rename($destPath, $backupPath)) {
                @unlink($tempPath);
                throw new RuntimeException('Hedef dosya atomik olarak değiştirilemedi.');
            }

            if (!@rename($tempPath, $destPath)) {
                @rename($backupPath, $destPath);
                @unlink($tempPath);
                throw new RuntimeException('Yeni şifreli dosya hedefe taşınamadı.');
            }

            @unlink($backupPath);
            return;
        }

        @unlink($tempPath);
        throw new RuntimeException('Şifreli dosya hedef konuma taşınamadı.');
    }

    /**
     * @param resource $fp
     */
    private function readExact($fp, int $length): string
    {
        if ($length <= 0) {
            return '';
        }

        $data = '';
        $remaining = $length;

        while ($remaining > 0 && !feof($fp)) {
            $chunk = fread($fp, $remaining);
            if ($chunk === false || $chunk === '') {
                break;
            }
            $data .= $chunk;
            $remaining -= strlen($chunk);
        }

        return $data;
    }

    /**
     * @param resource $fp
     */
    private function writeAll($fp, string $data): void
    {
        $total = strlen($data);
        $written = 0;

        while ($written < $total) {
            $n = fwrite($fp, $written === 0 ? $data : substr($data, $written));
            if ($n === false || $n === 0) {
                throw new RuntimeException('Diske yazma işlemi tamamlanamadı.');
            }
            $written += $n;
        }
    }

    /**
     * @return array{0: int, 1: int}|false|null
     */
    private function parseRangeHeader(string $rangeHeader, int $totalSize): array|false|null
    {
        $spec = trim(substr(trim($rangeHeader), 6));
        if ($spec === '' || str_contains($spec, ',')) {
            // Çoklu aralık isteklerinde standart 200 OK tam akışa düş
            return null;
        }

        if (!preg_match('/^(\d*)-(\d*)$/', $spec, $m)) {
            return false;
        }

        $startStr = $m[1];
        $endStr = $m[2];

        if ($startStr === '' && $endStr === '') {
            return false;
        }

        if ($startStr === '') {
            // Suffix byte range: bytes=-500
            $suffixLen = (int) $endStr;
            if ($suffixLen <= 0) {
                return false;
            }
            $start = max(0, $totalSize - $suffixLen);
            $end = $totalSize - 1;
        } else {
            $start = (int) $startStr;
            $end = $endStr === '' ? ($totalSize - 1) : min((int) $endStr, $totalSize - 1);
        }

        if ($start >= $totalSize || $start > $end) {
            return false;
        }

        return [$start, $end];
    }

    private function buildContentDisposition(string $dispositionType, string $filename): string
    {
        $clean = str_replace(["\r", "\n", '"', '\\'], '_', $filename);
        $asciiFallback = preg_replace('/[^\x20-\x7E]/', '_', $clean) ?: 'document';
        $encodedUtf8 = rawurlencode($clean);

        return sprintf('%s; filename="%s"; filename*=UTF-8\'\'%s', $dispositionType, $asciiFallback, $encodedUtf8);
    }
}
