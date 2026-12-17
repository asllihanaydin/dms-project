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

        DocumentVersion::whereNull('file_hash')
            ->chunkById(200, function ($versions) use (&$updated, &$missing) {
                foreach ($versions as $version) {
                    if (empty($version->file_path) || !Storage::disk('local')->exists($version->file_path)) {
                        $missing++;
                        continue;
                    }

                    $fullPath = Storage::disk('local')->path($version->file_path);
                    $hash = @hash_file('sha256', $fullPath);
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
