<?php

namespace App\Console\Commands;

use App\Models\Document;
use App\Services\SecureStorageService;
use Illuminate\Console\Command;

class DecryptFileCommand extends Command
{
    protected $signature = 'dms:decrypt-file
                            {path? : Depo içindeki göreceli dosya yolu (örn: secure_documents/2026/12/uuid.pdf)}
                            {--doc= : Yol yerine belge numarası (örn: IKP-001) veya belge ID ile bul}
                            {--ver= : --doc ile birlikte belirli bir versiyon numarası (boşsa aktif sürüm)}
                            {--out= : Çözülen kopyanın yazılacağı hedef dosya yolu (örn: /tmp/acil.pdf)}';

    protected $description = 'Acil durumlarda tek bir şifreli belgeyi orijinaline dokunmadan okunabilir kopya olarak dışa çıkarır.';

    public function handle(SecureStorageService $secureStorage): int
    {
        $relativePath = trim((string) ($this->argument('path') ?? ''));
        $docLookup = trim((string) ($this->option('doc') ?? ''));
        $verLookup = trim((string) ($this->option('ver') ?? ''));
        $suggestedName = null;

        if ($relativePath === '' && $docLookup === '') {
            $this->error('Lütfen bir dosya yolu veya --doc=<belge_no_veya_id> parametresi verin.');
            $this->line('Örnek 1: php artisan dms:decrypt-file secure_documents/2026/12/ornek.pdf --out=/tmp/acil.pdf');
            $this->line('Örnek 2: php artisan dms:decrypt-file --doc=IKP-001 --out=/tmp/acil.pdf');
            return self::FAILURE;
        }

        if ($relativePath === '' && $docLookup !== '') {
            $query = Document::withTrashed()->with(['currentVersion', 'versions' => fn ($q) => $q->withTrashed()]);
            $document = ctype_digit($docLookup)
                ? (clone $query)->where('id', (int) $docLookup)->first() ?? (clone $query)->where('document_number', $docLookup)->first()
                : $query->where('document_number', $docLookup)->first();

            if (!$document) {
                $this->error("Belge bulunamadı: {$docLookup}");
                return self::FAILURE;
            }

            if ($verLookup !== '') {
                $cleanVer = ltrim($verLookup, 'vV');
                $version = $document->versions->first(fn ($v) => ltrim((string) $v->version_number, 'vV') === $cleanVer);
            } else {
                $version = $document->currentVersion ?? $document->versions->sortByDesc('id')->first();
            }

            if (!$version || empty($version->file_path)) {
                $this->error("Belgeye ait indirilebilir sürüm dosyası bulunamadı (Belge: {$document->document_number}).");
                return self::FAILURE;
            }

            $relativePath = (string) $version->file_path;
            $suggestedName = $version->original_file_name ?: basename($relativePath);
            $this->line("Belge eşleşti: [{$document->document_number}] {$document->title} (v{$version->version_number})");
        }

        if (!$secureStorage->exists($relativePath)) {
            $this->error("Dosya depoda bulunamadı: {$relativePath}");
            return self::FAILURE;
        }

        $outOption = trim((string) ($this->option('out') ?? ''));
        if ($outOption === '') {
            $safeBase = preg_replace('/[^a-zA-Z0-9._-]+/', '_', $suggestedName ?: basename($relativePath)) ?: 'recovered.bin';
            $outPath = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'dms_recovered_' . date('Ymd_His') . '_' . $safeBase;
        } else {
            $outPath = $outOption;
        }

        // Güvenlik Kalkanı: Çözülmüş dosyanın yanlışlıkla public/ web dizinine yazılmasını engelle
        $publicRoot = realpath(public_path());
        $outDirReal = realpath(dirname($outPath));
        if ($publicRoot && $outDirReal && str_starts_with(strtolower($outDirReal), strtolower($publicRoot))) {
            $this->error('Güvenlik kuralı: Çözülmüş dosya herkese açık public/ dizini içine yazılamaz! Lütfen /tmp/ gibi özel bir yol seçin.');
            return self::FAILURE;
        }

        try {
            $summary = $secureStorage->getEncryptionSummary($relativePath);
            $secureStorage->decryptToPath($relativePath, $outPath);

            if (PHP_OS_FAMILY !== 'Windows' && is_file($outPath)) {
                @chmod($outPath, 0600);
            }

            $sha256 = @hash_file('sha256', $outPath) ?: '-';
            $size = is_file($outPath) ? (int) filesize($outPath) : 0;

            $this->info('Dosya başarıyla çözümlenerek dışa aktarıldı (sunucudaki orijinal dosya değiştirilmedi).');
            $this->table(['Alan', 'Değer'], [
                ['Kaynak Yol', $relativePath],
                ['Kaynak Durumu', $summary['encrypted'] ? ("Şifreli (Key ID: {$summary['key_id']})") : 'Şifresiz (Legacy)'],
                ['Çıktı Dosyası', $outPath],
                ['Boyut', number_format($size, 0, ',', '.') . ' bayt'],
                ['SHA-256', $sha256],
            ]);
            $this->warn("İndirdikten sonra bu geçici dosyayı silmeyi unutmayın: rm \"{$outPath}\"");

            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error('Dosya çözümlenemedi: ' . $e->getMessage());
            return self::FAILURE;
        }
    }
}
