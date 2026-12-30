<?php

namespace App\Console\Commands;

use App\Models\DocumentVersion;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class BackfillDocumentFileHashes extends Command
{
    protected $signature = 'dms:backfill-file-hashes';

    protected $description = 'Mevcut doküman versiyonları için eksik SHA-256 içerik özetlerini (file_hash) hesaplayıp kaydeder.';

    public function handle(): int
    {
        $updated = 0;
        $missing = 0;

        $secureStorage = app(\App\Services\SecureStorageService::class);

        DocumentVersion::whereNull('file_hash')
            ->chunkById(200, function ($versions) use (&$updated, &$missing, $secureStorage) {
                foreach ($versions as $version) {
                    if (empty($version->file_path) || !$secureStorage->exists($version->file_path)) {
                        $missing++;
                        continue;
                    }

                    $hash = $secureStorage->computePlainHash($version->file_path);
                    if (is_string($hash) && strlen($hash) === 64) {
                        $version->updateQuietly(['file_hash' => strtolower($hash)]);
                        $updated++;
                    }
                }
            });

        $this->info("Tamamlandı. {$updated} versiyonun SHA-256 özeti kaydedildi" . ($missing > 0 ? " ({$missing} fiziksel dosya bulunamadı)." : '.'));

        return self::SUCCESS;
    }
}
