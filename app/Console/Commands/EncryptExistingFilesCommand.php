<?php

namespace App\Console\Commands;

use App\Models\DocumentAttachmentVersion;
use App\Models\DocumentVersion;
use App\Models\Task;
use App\Models\TaskAttachment;
use App\Services\SecureStorageService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class EncryptExistingFilesCommand extends Command
{
    protected $signature = 'dms:encrypt-files
                            {--dry-run : Hiçbir dosyayı değiştirmeden şifreli / şifresiz / eksik durum raporunu çıkarır}
                            {--rekey : Eski bir key_id ile şifrelenmiş dosyaları aktif anahtarla yeniden şifreler}
                            {--scan-disk : Veritabanı kayıtlarına ek olarak depodaki tüm alt dizinleri de tarar}
                            {--verify : Her şifreleme sonrası çözülmüş SHA-256 özeti ile bütünlük doğrulaması yapar}
                            {--limit=0 : Tek çalıştırmada işlenecek maksimum dosya sayısı (0 = sınırsız)}';

    protected $description = 'Mevcut şifresiz (legacy) tüm doküman, ek belge ve görev eklerini yerinde atomik olarak AES-256-GCM ile şifreler.';

    public function handle(SecureStorageService $secureStorage): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $rekey = (bool) $this->option('rekey');
        $scanDisk = (bool) $this->option('scan-disk');
        $verify = (bool) $this->option('verify');
        $limit = max(0, (int) $this->option('limit'));

        $this->info('KÖKSAN DMS — Diskte Şifreleme (AES-256-GCM) Tarama & Migrasyon Aracı');
        $this->line('Disk: ' . $secureStorage->diskName()
            . ' | Aktif Key ID: ' . $secureStorage->activeKeyId()
            . ' | Geçici Dizin: ' . $secureStorage->resolveTempDirectory()
            . ($dryRun ? ' | MOD: DRY-RUN (Salt Okunur)' : ''));

        if (!$dryRun) {
            // İşleme başlamadan önce aktif anahtarın geçerli olduğunu doğrula
            try {
                if (!$secureStorage->isEnabled()) {
                    $this->error('DMS_FILE_ENCRYPTION_ENABLED=false olarak görünüyor. Şifreleme için .env içinde true yapın.');
                    return self::FAILURE;
                }
                // Anahtar kontrolü (geçersiz veya eksikse hemen net hata verir)
                $keyRaw = config('dms.encryption.key');
                if (!is_string($keyRaw) || trim($keyRaw) === '') {
                    $this->error('DMS_FILE_ENCRYPTION_KEY tanımlı değil! Önce "php artisan dms:generate-encryption-key --write" çalıştırın.');
                    return self::FAILURE;
                }
            } catch (\Throwable $e) {
                $this->error('Şifreleme konfigürasyonu doğrulanamadı: ' . $e->getMessage());
                return self::FAILURE;
            }
        }

        $paths = $this->collectTargetPaths($secureStorage, $scanDisk);
        $totalPaths = count($paths);

        if ($totalPaths === 0) {
            $this->info('İşlenecek kayıtlı dosya bulunamadı.');
            return self::SUCCESS;
        }

        $stats = [
            'encrypted' => 0,
            'rekeyed' => 0,
            'already_ok' => 0,
            'needs_encrypt' => 0,
            'needs_rekey' => 0,
            'missing' => 0,
            'failed' => 0,
        ];

        $processedCount = 0;
        $activeKeyId = $secureStorage->activeKeyId();

        $bar = $this->output->createProgressBar($totalPaths);
        $bar->start();

        foreach ($paths as $relativePath) {
            $bar->advance();

            if (!$secureStorage->exists($relativePath)) {
                $stats['missing']++;
                continue;
            }

            $summary = $secureStorage->getEncryptionSummary($relativePath);

            if ($dryRun) {
                if (!$summary['encrypted']) {
                    $stats['needs_encrypt']++;
                } elseif ($rekey && $summary['key_id'] !== $activeKeyId) {
                    $stats['needs_rekey']++;
                } else {
                    $stats['already_ok']++;
                }
                continue;
            }

            if ($summary['encrypted'] && (!$rekey || $summary['key_id'] === $activeKeyId)) {
                $stats['already_ok']++;
                continue;
            }

            if ($limit > 0 && $processedCount >= $limit) {
                continue;
            }

            try {
                $preHash = $verify ? $secureStorage->computePlainHash($relativePath) : null;
                $result = $secureStorage->encryptExistingFile($relativePath, $rekey);

                if ($verify && in_array($result, ['encrypted', 'rekeyed'], true)) {
                    $postHash = $secureStorage->computePlainHash($relativePath);
                    if ($preHash === null || $postHash !== $preHash) {
                        throw new \RuntimeException('Şifreleme sonrası SHA-256 doğrulama eşleşmedi!');
                    }
                }

                if ($result === 'encrypted') {
                    $stats['encrypted']++;
                    $processedCount++;
                } elseif ($result === 'rekeyed') {
                    $stats['rekeyed']++;
                    $processedCount++;
                } elseif ($result === 'skipped') {
                    $stats['already_ok']++;
                } else {
                    $stats['missing']++;
                }
            } catch (\Throwable $e) {
                $stats['failed']++;
                $this->newLine();
                $this->error("Hata [{$relativePath}]: " . $e->getMessage());
            }
        }

        $bar->finish();
        $this->newLine(2);

        $rows = [
            ['Toplam Benzersiz Yol', $totalPaths],
            ['Zaten Güncel Şifreli', $stats['already_ok']],
        ];

        if ($dryRun) {
            $rows[] = ['Şifrelenmeyi Bekleyen (Legacy)', $stats['needs_encrypt']];
            if ($rekey) {
                $rows[] = ['Anahtar Rotasyonu Bekleyen', $stats['needs_rekey']];
            }
        } else {
            $rows[] = ['Yeni Şifrelenen', $stats['encrypted']];
            if ($rekey) {
                $rows[] = ['Yeni Anahtara Geçirilen (Rekey)', $stats['rekeyed']];
            }
        }

        $rows[] = ['Diskte Bulunamayan (Eksik)', $stats['missing']];
        $rows[] = ['Hatalı', $stats['failed']];

        $this->table(['Metrik', 'Adet'], $rows);

        return $stats['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @return string[]
     */
    private function collectTargetPaths(SecureStorageService $secureStorage, bool $scanDisk): array
    {
        $unique = [];
        $push = static function (?string $path) use (&$unique): void {
            $clean = ltrim(str_replace('\\', '/', trim((string) $path)), '/');
            if ($clean !== '') {
                $unique[$clean] = true;
            }
        };

        // 1. Ana Doküman Versiyonları (Çöp kutusu / soft-deleted dahil)
        DocumentVersion::withTrashed()
            ->whereNotNull('file_path')
            ->select('id', 'file_path')
            ->chunkById(500, function ($rows) use ($push): void {
                foreach ($rows as $row) {
                    $push($row->file_path);
                }
            });

        // 2. Ek Belge Versiyonları (soft-deleted dahil)
        DocumentAttachmentVersion::withTrashed()
            ->whereNotNull('file_path')
            ->select('id', 'file_path')
            ->chunkById(500, function ($rows) use ($push): void {
                foreach ($rows as $row) {
                    $push($row->file_path);
                }
            });

        // 3. Süreç / Görev Ekleri
        TaskAttachment::whereNotNull('file_path')
            ->select('id', 'file_path')
            ->chunkById(500, function ($rows) use ($push): void {
                foreach ($rows as $row) {
                    $push($row->file_path);
                }
            });

        // 4. Görev Kapanış Kanıt Belgeleri
        Task::whereNotNull('closure_document_path')
            ->select('id', 'closure_document_path')
            ->chunkById(500, function ($rows) use ($push): void {
                foreach ($rows as $row) {
                    $push($row->closure_document_path);
                }
            });

        // 5. İsteğe bağlı fiziksel dizin taraması
        if ($scanDisk) {
            $disk = Storage::disk($secureStorage->diskName());
            foreach (['secure_documents', 'documents/tasks', 'tasks/attachments'] as $dir) {
                if ($disk->exists($dir)) {
                    foreach ($disk->allFiles($dir) as $file) {
                        $push($file);
                    }
                }
            }
        }

        return array_keys($unique);
    }
}
