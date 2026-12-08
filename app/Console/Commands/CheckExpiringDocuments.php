<?php

namespace App\Console\Commands;

use App\Models\Document;
use App\Models\SystemSetting;
use App\Notifications\DocumentExpiringNotification;
use App\Notifications\ExternalDocumentExpiringNotification;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

class CheckExpiringDocuments extends Command
{
    protected $signature = 'dms:check-expiring-documents';

    protected $description = 'Süresi dolmaya yaklaşan sözleşmeleri tespit eder ve dinamik ayarlara göre iç/aktif dış paydaşlara uyarı gönderir.';

    public function handle(): int
    {
        $this->info('Süresi dolan belgeler kontrol ediliyor...');

        $warningDays = SystemSetting::getByKey('expiration_warning_days', [30, 15, 7]);
        if (!is_array($warningDays) || empty($warningDays)) {
            $warningDays = [30, 15, 7];
        }

        $documentsFound = 0;
        $externalSharesNotified = 0;

        foreach ($warningDays as $days) {
            $daysInt = (int) $days;
            if ($daysInt < 0) {
                continue;
            }

            $targetDate = Carbon::today()->addDays($daysInt)->toDateString();

            Document::with(['externalShares', 'currentVersion.createdBy'])
                ->whereIn('status', ['published', 'approved'])
                ->whereDate('expire_at', $targetDate)
                ->chunkById(100, function ($expiringDocs) use ($daysInt, &$documentsFound, &$externalSharesNotified) {
                    /** @var Document $document */
                    foreach ($expiringDocs as $document) {
                        // --- A) İÇ PAYDAŞ (BELGE SAHİBİ) BİLDİRİMİ ---
                        $owner = $document->currentVersion?->createdBy;

                        if ($owner && $owner->is_active) {
                            $owner->notify(new DocumentExpiringNotification($document, $daysInt));
                            Log::channel('daily')->info("İÇ BİLDİRİM GÖNDERİLDİ: {$owner->email} adresine {$document->document_number} için {$daysInt} gün uyarısı iletildi.");
                        }

                        // --- B) DIŞ PAYDAŞ (YALNIZCA AKTİF PAYLAŞIMLAR) BİLDİRİMİ ---
                        if ($document->externalShares->isNotEmpty()) {
                            foreach ($document->externalShares as $share) {
                                // İptal edilmiş (revoked), süresi dolmuş veya görüntüleme limiti dolmuş paylaşımlara mail atılmaz
                                if ($share->isActive()) {
                                    Notification::route('mail', $share->email)
                                        ->notify(new ExternalDocumentExpiringNotification($document, $daysInt, $share));

                                    $externalSharesNotified++;
                                    Log::channel('daily')->info("DIŞ BİLDİRİM GÖNDERİLDİ: {$share->email} adresine {$document->document_number} için {$daysInt} gün uyarısı iletildi.");
                                }
                            }
                        }

                        $documentsFound++;
                    }
                });
        }

        $this->info("Kontrol tamamlandı. Toplam {$documentsFound} belge için uyarı tetiklendi. {$externalSharesNotified} aktif dış paydaşa uyarı iletildi.");
        return self::SUCCESS;
    }
}
