<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Document;
use App\Notifications\DocumentRetentionNotification;

class CheckDocumentRetention extends Command
{
    protected $signature = 'dms:check-retention';
    protected $description = 'Dinamik saklama sürelerini kontrol eder ve süresi dolan/yaklaşan belgeler için uyarır.';

    public function handle()
    {
        $this->info('Dinamik saklama süresi kontrolleri başlatılıyor...');

        Document::whereNotIn('status', ['archived', 'destroyed', 'rejected'])
            ->chunk(100, function ($documents) {
                foreach ($documents as $document) {

                    $totalYears = ($document->department_retention_years ?? 0) + ($document->archive_retention_years ?? 0);

                    if ($totalYears === 0) {
                        continue;
                    }

                    $expirationDate = $document->created_at->copy()->addYears($totalYears);
                    $daysLeft = now()->startOfDay()->diffInDays($expirationDate->startOfDay(), false);

                    // 1. DURUM: Sürenin dolmasına tam 30 gün kaldıysa (YAKLAŞIYOR)
                    if ($daysLeft === 30) {
                        $this->info("⏳ Süre Yaklaşıyor (30 Gün): {$document->document_number}");
                        $this->notifyStakeholders($document, $daysLeft);
                    }
                    // 2. DURUM: Süre tamamen dolduysa (BİTTİ)
                    elseif ($daysLeft === 0) {
                        $this->info("❌ Evrak Süresi Doldu: {$document->document_number}");
                        $this->notifyStakeholders($document, 0);
                    }
                }
            });

        $this->info('Kontroller başarıyla tamamlandı.');
    }

    /**
     * Belge Sahibine ve (varsa) Departman Müdürüne bildirimi ateşler
     */
    private function notifyStakeholders($document, $daysLeft)
    {
        $owner = $document->currentVersion?->createdBy;
        $departmentManagers = collect();

        if (!empty($document->related_department_id)) {
            $departmentManagers = \App\Models\User::where('department_id', $document->related_department_id)
                ->where('is_active', true)
                ->whereHas('roles', function ($q) {
                    $q->whereIn('name', ['Direktör', 'Müdür', 'Yönetici', 'Admin', 'Super Admin'])
                      ->orWhere('hierarchy_level', '>=', 50);
                })
                ->get();
        }

        // 1. Belge Sahibine Gönder
        if ($owner) {
            $owner->notify(new DocumentRetentionNotification($document, $daysLeft));
            $this->line("-> Uyarı gönderildi: {$owner->name}");
        }

        // 2. Departman Yöneticilerine Gönder (Belge sahibi ile aynı kişi değilse)
        foreach ($departmentManagers as $departmentManager) {
            if ($departmentManager->id !== $owner?->id) {
                $departmentManager->notify(new DocumentRetentionNotification($document, $daysLeft));
                $this->line("-> Uyarı gönderildi (Yönetici): {$departmentManager->name}");
            }
        }
    }
}
