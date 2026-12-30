<?php

namespace App\Console\Commands;

use App\Services\DocumentAcknowledgmentService;
use Illuminate\Console\Command;

class ProcessDocumentAcknowledgments extends Command
{
    protected $signature = 'dms:process-acknowledgments';

    protected $description = 'Aktif Tebliğ / Okudum-Anladım kampanyaları için otomatik periyodik hatırlatmaları ve son tarihi geçenlerde yönetici eskalasyonlarını çalıştırır.';

    public function handle(DocumentAcknowledgmentService $ackService): int
    {
        $this->info('Tebliğ / Okudum-Anladım otomatik hatırlatma ve eskalasyon motoru çalışıyor...');

        $stats = $ackService->processScheduledRemindersAndEscalations();

        $this->info(sprintf(
            'Tamamlandı. Hatırlatma: %d, Yönetici Eskalasyonu: %d bildirim (%d geciken kayıt).',
            $stats['reminders_sent'],
            $stats['escalations_sent'],
            $stats['escalated_records']
        ));

        return self::SUCCESS;
    }
}
