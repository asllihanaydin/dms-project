<?php

namespace Tests\Feature;

use App\Services\Document\TextExtractorService;
use App\Services\SecureStorageService;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class SecureStorageServiceTest extends TestCase
{
    private SecureStorageService $storage;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        config()->set('dms.encryption.enabled', true);
        config()->set('dms.encryption.disk', 'local');
        config()->set('dms.encryption.key_id', 1);
        config()->set('dms.encryption.key', 'base64:' . base64_encode(str_repeat('A', 32)));
        config()->set('dms.encryption.previous_keys', '');
        config()->set('dms.encryption.chunk_size', 4096); // Küçük parça boyutuyla çok parçalı testler

        $this->storage = app(SecureStorageService::class);
    }

    public function test_uploaded_file_is_encrypted_at_rest_and_transparently_decrypted(): void
    {
        $secretPayload = "KOKSAN-GIZLI-SOZLESME-2026\n" . str_repeat("Finansal veri satiri 1234567890.\n", 300);
        $uploaded = UploadedFile::fake()->createWithContent('gizli_sozlesme.txt', $secretPayload);

        $relativePath = $this->storage->storeUploadedFile($uploaded, 'secure_documents/2026/12', 'test-doc.txt');

        $this->assertTrue($this->storage->exists($relativePath));
        $this->assertTrue($this->storage->isEncrypted($relativePath));
        $this->assertSame(strlen($secretPayload), $this->storage->plainSize($relativePath));

        // Disk üzerindeki ham içerik KDMSENC1 ile başlamalı ve düz metin ASLA görünmemeli
        $rawDiskBytes = file_get_contents($this->storage->absolutePath($relativePath));
        $this->assertStringStartsWith(SecureStorageService::MAGIC, $rawDiskBytes);
        $this->assertStringNotContainsString('KOKSAN-GIZLI-SOZLESME-2026', $rawDiskBytes);
        $this->assertStringNotContainsString('Finansal veri satiri', $rawDiskBytes);

        // Çözüldüğünde birebir orijinal içerik ve SHA-256 özeti dönmeli
        $this->assertSame($secretPayload, $this->storage->getContents($relativePath));
        $this->assertSame(hash('sha256', $secretPayload), $this->storage->computePlainHash($relativePath));

        // TextExtractorService şifreli dosyadan metni sorunsuz çıkarabilmeli
        $extracted = app(TextExtractorService::class)->extract($relativePath, 'text/plain');
        $this->assertSame($secretPayload, $extracted);
    }

    public function test_chunk_boundaries_and_empty_file_roundtrip(): void
    {
        $sizes = [0, 1, 17, 4095, 4096, 4097, 8192, 19500];

        foreach ($sizes as $size) {
            $payload = $size === 0 ? '' : random_bytes($size);
            $path = "secure_documents/boundary_{$size}.bin";

            $this->storage->putContents($path, $payload);

            $this->assertTrue($this->storage->isEncrypted($path), "Size {$size} should be encrypted");
            $this->assertSame($size, $this->storage->plainSize($path), "Plain size mismatch for {$size}");
            $this->assertSame($payload, $this->storage->getContents($path), "Content mismatch for {$size}");
            $this->assertSame(hash('sha256', $payload), $this->storage->computePlainHash($path), "Hash mismatch for {$size}");
        }
    }

    public function test_http_200_and_206_range_streaming_across_multiple_chunks(): void
    {
        // 25.000 bayt -> 4096 baytlık 7 parça
        $payload = '';
        for ($i = 0; $i < 2500; $i++) {
            $payload .= sprintf('%09d-', $i);
        }
        $this->assertSame(25000, strlen($payload));

        $path = 'secure_documents/video_sample.mp4';
        $this->storage->putContents($path, $payload);

        // 1. Tam akış (200 OK)
        $reqFull = Request::create('/preview', 'GET');
        $resFull = $this->storage->streamResponse($path, $reqFull, ['Content-Type' => 'video/mp4'], false, 'örnek_video.mp4');
        $this->assertSame(200, $resFull->getStatusCode());
        $this->assertSame('25000', $resFull->headers->get('Content-Length'));
        $this->assertStringContainsString("filename*=UTF-8''", (string) $resFull->headers->get('Content-Disposition'));
        $this->assertSame($payload, $this->captureStreamedResponse($resFull));

        // 2. Parçalar arası kesen orta aralık (bytes=3500-9200) -> 206 Partial Content
        $reqMid = Request::create('/preview', 'GET', [], [], [], ['HTTP_RANGE' => 'bytes=3500-9200']);
        $resMid = $this->storage->streamResponse($path, $reqMid, ['Content-Type' => 'video/mp4'], false, 'video.mp4');
        $this->assertSame(206, $resMid->getStatusCode());
        $this->assertSame('bytes 3500-9200/25000', $resMid->headers->get('Content-Range'));
        $this->assertSame((string) (9200 - 3500 + 1), $resMid->headers->get('Content-Length'));
        $this->assertSame(substr($payload, 3500, 9200 - 3500 + 1), $this->captureStreamedResponse($resMid));

        // 3. Açık uçlu aralık (bytes=24000-)
        $reqTail = Request::create('/preview', 'GET', [], [], [], ['HTTP_RANGE' => 'bytes=24000-']);
        $resTail = $this->storage->streamResponse($path, $reqTail, ['Content-Type' => 'video/mp4']);
        $this->assertSame(206, $resTail->getStatusCode());
        $this->assertSame('bytes 24000-24999/25000', $resTail->headers->get('Content-Range'));
        $this->assertSame(substr($payload, 24000), $this->captureStreamedResponse($resTail));

        // 4. Suffix aralık (bytes=-500)
        $reqSuffix = Request::create('/preview', 'GET', [], [], [], ['HTTP_RANGE' => 'bytes=-500']);
        $resSuffix = $this->storage->streamResponse($path, $reqSuffix, ['Content-Type' => 'video/mp4']);
        $this->assertSame(206, $resSuffix->getStatusCode());
        $this->assertSame('bytes 24500-24999/25000', $resSuffix->headers->get('Content-Range'));
        $this->assertSame(substr($payload, -500), $this->captureStreamedResponse($resSuffix));

        // 5. Geçersiz aralık -> 416 Range Not Satisfiable
        $reqInvalid = Request::create('/preview', 'GET', [], [], [], ['HTTP_RANGE' => 'bytes=99999-100000']);
        $resInvalid = $this->storage->streamResponse($path, $reqInvalid, ['Content-Type' => 'video/mp4']);
        $this->assertSame(416, $resInvalid->getStatusCode());
        $this->assertSame('bytes */25000', $resInvalid->headers->get('Content-Range'));
    }

    public function test_tampering_with_encrypted_bytes_fails_gcm_authentication(): void
    {
        $path = 'secure_documents/tamper_test.pdf';
        $this->storage->putContents($path, '%PDF-1.4 ' . str_repeat('sensitive content ', 500));

        $absPath = $this->storage->absolutePath($path);
        $raw = file_get_contents($absPath);
        // Gövdedeki tek bir baytı boz
        $raw[100] = chr(ord($raw[100]) ^ 0xFF);
        file_put_contents($absPath, $raw);

        $this->expectException(RuntimeException::class);
        $this->storage->getContents($path);
    }

    public function test_legacy_unencrypted_files_remain_fully_readable_and_can_migrate_in_place(): void
    {
        $legacyContent = "Eski şifresiz belge içeriği — 2025 arşivi.\n" . str_repeat('ABC', 2000);
        $path = 'secure_documents/legacy_2025.txt';
        Storage::disk('local')->put($path, $legacyContent);

        $this->assertFalse($this->storage->isEncrypted($path));
        $this->assertSame($legacyContent, $this->storage->getContents($path));
        $this->assertSame(hash('sha256', $legacyContent), $this->storage->computePlainHash($path));

        // Legacy dosyada withDecryptedTempFile kopya silmeden mevcut yolu kullanmalı
        $seenPath = null;
        $readViaWrapper = $this->storage->withDecryptedTempFile($path, function (string $p) use (&$seenPath) {
            $seenPath = $p;
            return file_get_contents($p);
        });
        $this->assertSame($legacyContent, $readViaWrapper);
        $this->assertSame($this->storage->absolutePath($path), $seenPath);
        $this->assertTrue($this->storage->exists($path));

        // Kopyalama sırasında şifreleme aktifse hedef dosya otomatik şifreli oluşmalı
        $this->assertTrue($this->storage->copy($path, 'secure_documents/copied_encrypted.txt'));
        $this->assertTrue($this->storage->isEncrypted('secure_documents/copied_encrypted.txt'));
        $this->assertSame($legacyContent, $this->storage->getContents('secure_documents/copied_encrypted.txt'));

        // Yerinde atomik migrasyon (idempotent)
        $this->assertSame('encrypted', $this->storage->encryptExistingFile($path));
        $this->assertTrue($this->storage->isEncrypted($path));
        $this->assertSame('skipped', $this->storage->encryptExistingFile($path));
        $this->assertSame($legacyContent, $this->storage->getContents($path));

        // Acil durum çözümleme (decryptExistingFile)
        $this->assertSame('decrypted', $this->storage->decryptExistingFile($path));
        $this->assertFalse($this->storage->isEncrypted($path));
        $this->assertSame($legacyContent, file_get_contents($this->storage->absolutePath($path)));
    }

    public function test_with_decrypted_temp_file_preserves_extension_and_cleans_up_even_on_exception(): void
    {
        $path = 'secure_documents/rapor.pdf';
        $this->storage->putContents($path, '%PDF-1.7 test content');

        $capturedTempPath = null;
        try {
            $this->storage->withDecryptedTempFile($path, function (string $tempPath) use (&$capturedTempPath): void {
                $capturedTempPath = $tempPath;
                $this->assertFileExists($tempPath);
                $this->assertSame('pdf', strtolower(pathinfo($tempPath, PATHINFO_EXTENSION)));
                $this->assertSame('%PDF-1.7 test content', file_get_contents($tempPath));
                throw new RuntimeException('Simulated parser failure');
            });
            $this->fail('Beklenen istisna fırlatılmadı.');
        } catch (RuntimeException $e) {
            $this->assertSame('Simulated parser failure', $e->getMessage());
        }

        $this->assertNotNull($capturedTempPath);
        $this->assertFileDoesNotExist($capturedTempPath);
    }

    public function test_key_rotation_and_rekey_flow(): void
    {
        $key1 = 'base64:' . base64_encode(str_repeat('1', 32));
        $key2 = 'base64:' . base64_encode(str_repeat('2', 32));
        $payload = 'Anahtar rotasyonu testi — ' . str_repeat('KÖKSAN ', 800);
        $path = 'secure_documents/rotation.txt';

        // 1. Key ID 1 ile şifrele
        config()->set('dms.encryption.key_id', 1);
        config()->set('dms.encryption.key', $key1);
        config()->set('dms.encryption.previous_keys', '');
        $this->storage->putContents($path, $payload);
        $this->assertSame(1, $this->storage->getEncryptionSummary($path)['key_id']);

        // 2. Key ID 2'ye geç, Key 1'i previous_keys içine koy -> eski dosya hala okunabilmeli
        config()->set('dms.encryption.key_id', 2);
        config()->set('dms.encryption.key', $key2);
        config()->set('dms.encryption.previous_keys', "1:{$key1}");
        $this->assertSame($payload, $this->storage->getContents($path));

        // 3. Rekey ile dosyayı yeni anahtara (Key ID 2) geçir
        $this->assertSame('rekeyed', $this->storage->encryptExistingFile($path, true));
        $this->assertSame(2, $this->storage->getEncryptionSummary($path)['key_id']);

        // 4. Eski anahtar (Key 1) kaldırıldığında bile dosya Key 2 ile sorunsuz okunmalı
        config()->set('dms.encryption.previous_keys', '');
        $this->assertSame($payload, $this->storage->getContents($path));
    }

    public function test_generate_encryption_key_artisan_command(): void
    {
        $exitCode = Artisan::call('dms:generate-encryption-key');
        $output = Artisan::output();

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('DMS_FILE_ENCRYPTION_KEY=base64:', $output);
    }

    public function test_resolve_mime_type_works_for_encrypted_files(): void
    {
        $path = 'secure_documents/ornek.pdf';
        $this->storage->putContents($path, "%PDF-1.4\n1 0 obj\n<<>>\nendobj\n");

        // Veritabanında MIME varsa doğrudan onu döner
        $this->assertSame('application/pdf', $this->storage->resolveMimeType($path, 'application/pdf', 'ornek.pdf'));

        // Veritabanında MIME eksikse uzantı / içerikten çözer (asla şifreli baytlardan application/octet-stream dönmez)
        $this->assertSame('application/pdf', $this->storage->resolveMimeType($path, null, 'ornek.pdf'));
    }

    public function test_with_decrypted_temp_files_handles_mixed_encrypted_and_legacy_files(): void
    {
        $encPath = 'secure_documents/v2.txt';
        $legacyPath = 'secure_documents/v1.txt';

        $this->storage->putContents($encPath, "Versiyon 2 icerik");
        Storage::disk('local')->put($legacyPath, "Versiyon 1 eski icerik");

        $capturedEncTemp = null;
        $result = $this->storage->withDecryptedTempFiles([
            'old' => $legacyPath,
            'new' => $encPath,
        ], function (array $paths) use (&$capturedEncTemp): array {
            $capturedEncTemp = $paths['new'];
            return [
                'old' => file_get_contents($paths['old']),
                'new' => file_get_contents($paths['new']),
            ];
        });

        $this->assertSame('Versiyon 1 eski icerik', $result['old']);
        $this->assertSame('Versiyon 2 icerik', $result['new']);
        $this->assertFileDoesNotExist($capturedEncTemp);
        $this->assertTrue($this->storage->exists($legacyPath));
    }

    public function test_encrypt_files_artisan_command_migrates_and_verifies_legacy_files(): void
    {
        // SQLite :memory: içinde komutun taradığı 4 tabloyu oluştur
        \Illuminate\Support\Facades\Schema::dropAllTables();
        \Illuminate\Support\Facades\Schema::create('document_versions', function (\Illuminate\Database\Schema\Blueprint $t) {
            $t->id();
            $t->string('file_path')->nullable();
            $t->softDeletes();
            $t->timestamps();
        });
        \Illuminate\Support\Facades\Schema::create('document_attachment_versions', function (\Illuminate\Database\Schema\Blueprint $t) {
            $t->id();
            $t->string('file_path')->nullable();
            $t->softDeletes();
            $t->timestamps();
        });
        \Illuminate\Support\Facades\Schema::create('task_attachments', function (\Illuminate\Database\Schema\Blueprint $t) {
            $t->id();
            $t->string('file_path')->nullable();
            $t->timestamps();
        });
        \Illuminate\Support\Facades\Schema::create('tasks', function (\Illuminate\Database\Schema\Blueprint $t) {
            $t->id();
            $t->string('closure_document_path')->nullable();
            $t->timestamps();
        });

        $plain1 = 'Legacy ana belge icerigi ' . str_repeat('X', 5000);
        $plain2 = 'Legacy ek belge icerigi ' . str_repeat('Y', 3000);
        $plain3 = 'Legacy gorev eki icerigi';

        Storage::disk('local')->put('secure_documents/legacy_doc.txt', $plain1);
        Storage::disk('local')->put('secure_documents/attachments/legacy_att.txt', $plain2);
        Storage::disk('local')->put('documents/tasks/legacy_closure.txt', $plain3);

        \Illuminate\Support\Facades\DB::table('document_versions')->insert(['file_path' => 'secure_documents/legacy_doc.txt']);
        \Illuminate\Support\Facades\DB::table('document_attachment_versions')->insert(['file_path' => 'secure_documents/attachments/legacy_att.txt']);
        \Illuminate\Support\Facades\DB::table('tasks')->insert(['closure_document_path' => 'documents/tasks/legacy_closure.txt']);

        // 1. Dry-run hiçbir dosyayı değiştirmemeli
        $this->assertSame(0, Artisan::call('dms:encrypt-files', ['--dry-run' => true]));
        $this->assertFalse($this->storage->isEncrypted('secure_documents/legacy_doc.txt'));

        // 2. Gerçek şifreleme + SHA-256 doğrulama
        $this->assertSame(0, Artisan::call('dms:encrypt-files', ['--verify' => true]));
        $this->assertTrue($this->storage->isEncrypted('secure_documents/legacy_doc.txt'));
        $this->assertTrue($this->storage->isEncrypted('secure_documents/attachments/legacy_att.txt'));
        $this->assertTrue($this->storage->isEncrypted('documents/tasks/legacy_closure.txt'));

        // İçerik doğrulama
        $this->assertSame($plain1, $this->storage->getContents('secure_documents/legacy_doc.txt'));
        $this->assertSame($plain2, $this->storage->getContents('secure_documents/attachments/legacy_att.txt'));
        $this->assertSame($plain3, $this->storage->getContents('documents/tasks/legacy_closure.txt'));
    }

    public function test_decrypt_file_artisan_command_exports_copy_without_touching_original(): void
    {
        $payload = "ACIL-KURTARMA-BELGESI-2026\n" . str_repeat('Gizli icerik ', 400);
        $path = 'secure_documents/2026/12/acil_test.txt';
        $this->storage->putContents($path, $payload);

        $outFile = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'dms_test_out_' . bin2hex(random_bytes(6)) . '.txt';

        try {
            $exitCode = Artisan::call('dms:decrypt-file', [
                'path' => $path,
                '--out' => $outFile,
            ]);

            $this->assertSame(0, $exitCode);
            $this->assertFileExists($outFile);
            $this->assertSame($payload, file_get_contents($outFile));
            // Orijinal dosya depoda hala şifreli kalmalı
            $this->assertTrue($this->storage->isEncrypted($path));

            // public/ dizinine yazım güvenlik gereği reddedilmeli
            $badExit = Artisan::call('dms:decrypt-file', [
                'path' => $path,
                '--out' => public_path('forbidden_export.txt'),
            ]);
            $this->assertSame(1, $badExit);
            $this->assertFileDoesNotExist(public_path('forbidden_export.txt'));
        } finally {
            if (is_file($outFile)) {
                @unlink($outFile);
            }
        }
    }

    private function captureStreamedResponse(\Symfony\Component\HttpFoundation\StreamedResponse $response): string
    {
        ob_start();
        $response->sendContent();
        return (string) ob_get_clean();
    }
}
