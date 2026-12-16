<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Services\DepartmentSyncService;
use App\Services\UserSyncService;

class SyncMysData extends Command
{
    // Terminalden çalıştırılacak komutun adı
    protected $signature = 'mys:sync';
    protected $description = 'MYS üzerinden departmanları ve kullanıcıları senkronize eder.';

    public function handle(DepartmentSyncService $deptSync, UserSyncService $userSync)
    {
        $this->info('MYS Senkronizasyonu başlatılıyor...');

        try {
            $deptCount = $deptSync->sync();
            $this->info("{$deptCount} departman senkronize edildi.");

            $userCount = $userSync->sync();
            $stats = $userSync->getLastSyncStats();
            $this->info("{$userCount} personel senkronize edildi.");

            if (($stats['skipped_customers'] ?? 0) > 0) {
                $this->line("{$stats['skipped_customers']} müşteri hesabı (is_customer=true) DMS dışında bırakıldı.");
            }
            if (($stats['deactivated_customers'] ?? 0) > 0) {
                $this->warn("Daha önce aktarılmış {$stats['deactivated_customers']} müşteri hesabı pasife alınıp arşivlendi.");
            }
            if ($userCount > 0 && empty($stats['has_customer_field'])) {
                $this->warn('UYARI: MYS /api/internal/users-all yanıtında is_customer kolonu bulunamadı! Müşteri hesaplarının filtrelenmesi için MYS API çıktısına is_customer alanını ekleyin.');
            }

            $this->info('Senkronizasyon başarıyla tamamlandı!');
        } catch (\Exception $e) {
            $this->error('Hata: ' . $e->getMessage());
        }
    }
}
