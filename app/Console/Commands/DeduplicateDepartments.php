<?php

namespace App\Console\Commands;

use App\Services\DepartmentDeduplicationService;
use Illuminate\Console\Command;

class DeduplicateDepartments extends Command
{
    protected $signature = 'dms:deduplicate-departments
        {--apply : Mükerrer departmanları kanonik kayıtta birleştirip temizler (verilmezse salt-okunur önizleme yapar)}';

    protected $description = 'Mükerrer departman kayıtlarını (ör. birden fazla KAPAK) tespit eder; kullanıcı, belge ve klasör bağlantılarını kaybetmeden tek kayıtta birleştirir.';

    public function handle(DepartmentDeduplicationService $dedup): int
    {
        $apply = (bool) $this->option('apply');

        $this->info($apply
            ? '=== KÖKSAN DMS MÜKERRER DEPARTMAN TEMİZLEME (UYGULAMA MODU) ==='
            : '=== KÖKSAN DMS MÜKERRER DEPARTMAN DENETİMİ (SALT-OKUNUR ÖNİZLEME / DRY-RUN) ===');

        $result = $dedup->deduplicateAll([], !$apply);
        $groups = $result['groups'];

        if (empty($groups)) {
            $this->info("\n[OK] Sistemde mükerrer departman kaydı bulunamadı.");
            return self::SUCCESS;
        }

        $totalDuplicates = array_sum(array_map(fn($g) => count($g['duplicate_ids']), $groups));
        $this->warn("\n[!] " . count($groups) . " departman grubunda toplam {$totalDuplicates} adet mükerrer kayıt tespit edildi:");

        $rows = [];
        foreach ($groups as $g) {
            $dupPreview = count($g['duplicate_ids']) > 8
                ? implode(', ', array_slice($g['duplicate_ids'], 0, 6)) . ' ... (+' . (count($g['duplicate_ids']) - 6) . ' adet)'
                : implode(', ', $g['duplicate_ids']);

            $rows[] = [
                $g['name'] . ($g['unit'] ? " ({$g['unit']})" : ''),
                '#' . $g['canonical_id'],
                count($g['duplicate_ids']) . " adet ({$dupPreview})",
                $g['users_affected'],
                $g['documents_affected'],
                $g['folders_affected'],
            ];
        }

        $this->table(
            ['Departman', 'Korunacak ID', 'Birleştirilecek Mükerrer ID\'ler', 'Etkilenen Kullanıcı', 'Etkilenen Belge', 'Etkilenen Klasör'],
            $rows
        );

        if ($apply) {
            $this->info(sprintf(
                "\nTamamlandı! %d mükerrer departman kaydı temizlendi (%d kullanıcı, %d belge, %d klasör bağı kanonik departmana aktarıldı).",
                $result['merged_duplicates'],
                $result['users_reassigned'],
                $result['documents_reassigned'],
                $result['folders_reassigned']
            ));
        } else {
            $this->comment("\nBu bir SALT-OKUNUR önizlemedir (hiçbir kayıt değiştirilmedi).");
            $this->comment('Mükerrer kayıtları veri kayıpsız birleştirmek için: php artisan dms:deduplicate-departments --apply');
        }

        return self::SUCCESS;
    }
}
