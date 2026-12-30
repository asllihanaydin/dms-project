<?php

namespace App\Console\Commands;

use App\Services\SecureStorageService;
use Illuminate\Console\Command;

class GenerateEncryptionKeyCommand extends Command
{
    protected $signature = 'dms:generate-encryption-key
                            {--write : Üretilen anahtarı doğrudan .env dosyasına yazar}
                            {--force : .env içinde zaten dolu bir anahtar varsa üzerine yazar (DİKKAT: eski anahtarı kaybetmeyin!)}';

    protected $description = 'Diskte dosya şifreleme (AES-256-GCM) için 256-bit yeni bir DMS_FILE_ENCRYPTION_KEY üretir.';

    public function handle(SecureStorageService $secureStorage): int
    {
        $key = $secureStorage->generateKeyString();

        if (!$this->option('write')) {
            $this->info('Yeni 256-bit AES-256-GCM dosya şifreleme anahtarı üretildi:');
            $this->newLine();
            $this->line("DMS_FILE_ENCRYPTION_ENABLED=true");
            $this->line("DMS_FILE_ENCRYPTION_KEY_ID=1");
            $this->line("DMS_FILE_ENCRYPTION_KEY={$key}");
            $this->newLine();
            $this->warn('ÖNEMLİ: Bu anahtarın çevrimdışı bir kopyasını mutlaka KÖKSAN IT kasasında (yedeklerden ayrı) saklayın!');
            $this->comment('Anahtarı doğrudan .env dosyasına yazmak için: php artisan dms:generate-encryption-key --write');

            return self::SUCCESS;
        }

        $envPath = base_path('.env');
        if (!is_file($envPath) || !is_writable($envPath)) {
            $this->error('.env dosyası bulunamadı veya yazılabilir değil: ' . $envPath);
            return self::FAILURE;
        }

        $envContent = (string) file_get_contents($envPath);

        if (
            preg_match('/^DMS_FILE_ENCRYPTION_KEY=(.+)$/m', $envContent, $match)
            && trim((string) $match[1]) !== ''
            && !$this->option('force')
        ) {
            $this->error('Mevcut .env dosyasında zaten dolu bir DMS_FILE_ENCRYPTION_KEY tanımlı!');
            $this->warn('Anahtarı ezmek mevcut şifreli dosyaların okunamamasına yol açabilir.');
            $this->comment('Anahtar rotasyonu yapacaksanız eski anahtarı DMS_FILE_ENCRYPTION_PREVIOUS_KEYS içine alıp DMS_FILE_ENCRYPTION_KEY_ID değerini artırın.');

            return self::FAILURE;
        }

        $envContent = $this->upsertEnvLine($envContent, 'DMS_FILE_ENCRYPTION_ENABLED', 'true');
        if (!preg_match('/^DMS_FILE_ENCRYPTION_KEY_ID=/m', $envContent)) {
            $envContent = $this->upsertEnvLine($envContent, 'DMS_FILE_ENCRYPTION_KEY_ID', '1');
        }
        $envContent = $this->upsertEnvLine($envContent, 'DMS_FILE_ENCRYPTION_KEY', $key);

        if (@file_put_contents($envPath, $envContent) === false) {
            $this->error('.env dosyası güncellenemedi.');
            return self::FAILURE;
        }

        $this->info('DMS_FILE_ENCRYPTION_KEY başarıyla .env dosyasına yazıldı.');
        $this->warn('KRİTİK GÜVENLİK NOTU: Üretilen anahtarın çevrimdışı yedeğini mutlaka KÖKSAN IT kasasına kaydedin:');
        $this->line($key);
        $this->comment('Config cache kullanıyorsanız ardından "php artisan config:cache" çalıştırmayı unutmayın.');

        return self::SUCCESS;
    }

    private function upsertEnvLine(string $content, string $key, string $value): string
    {
        $pattern = '/^' . preg_quote($key, '/') . '=.*$/m';
        $replacement = "{$key}={$value}";

        if (preg_match($pattern, $content)) {
            return (string) preg_replace($pattern, $replacement, $content, 1);
        }

        $separator = str_ends_with($content, "\n") || $content === '' ? '' : PHP_EOL;

        return $content . $separator . $replacement . PHP_EOL;
    }
}
