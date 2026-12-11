<?php

namespace App\Console\Commands;

use App\Models\Document;
use App\Models\SystemSetting;
use App\Notifications\DocumentExpiringNotification;
use App\Notifications\DocumentReviewDueNotification;
use App\Notifications\ExternalDocumentExpiringNotification;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

class CheckExpiringDocuments extends Command
{
    protected $signature = 'dms:check-expiring-documents';

    protected $description = 'Süresi dolmaya yaklaşan belgeleri ve ISO 10013 periyodik gözden geçirme (review_at) tarihlerini tespit eder, iç ve aktif dış paydaşlara uyarı gönderir.';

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

        // =========================================================================
        // ISO 10013 Md. 4.3.4 — PERİYODİK GÖZDEN GEÇİRME (review_at) HATIRLATMASI
        // =========================================================================
        $reviewNotified = 0;

        // 1) Yaklaşan gözden geçirme tarihleri (30, 15, 7 gün kala)
        foreach ($warningDays as $days) {
            $daysInt = (int) $days;
            if ($daysInt < 0) {
                continue;
            }
            $targetReviewDate = Carbon::today()->addDays($daysInt)->toDateString();

            Document::with(['currentVersion.createdBy'])
                ->whereIn('status', ['published', 'approved'])
                ->whereDate('review_at', $targetReviewDate)
                ->chunkById(100, function ($reviewDocs) use ($daysInt, &$reviewNotified) {
                    /** @var Document $document */
                    foreach ($reviewDocs as $document) {
                        $owner = $document->currentVersion?->createdBy;
                        if ($owner && $owner->is_active) {
                            $owner->notify(new DocumentReviewDueNotification($document, $daysInt));
                            $reviewNotified++;
                            Log::channel('daily')->info("ISO GÖZDEN GEÇİRME UYARISI: {$owner->email} -> {$document->document_number} ({$daysInt} gün kaldı)");
                        }
                    }
                });
        }

        // 2) Gözden geçirme tarihi GEÇMİŞ belgeler (1. gün ve sonrasında her 14 günde bir)
        Document::with(['currentVersion.createdBy'])
            ->whereIn('status', ['published', 'approved'])
            ->whereNotNull('review_at')
            ->whereDate('review_at', '<', Carbon::today())
            ->chunkById(100, function ($overdueDocs) use (&$reviewNotified) {
                /** @var Document $document */
                foreach ($overdueDocs as $document) {
                    $overdueDays = (int) Carbon::parse($document->review_at)->startOfDay()->diffInDays(Carbon::today());
                    if ($overdueDays === 1 || ($overdueDays > 1 && $overdueDays % 14 === 0)) {
                        $owner = $document->currentVersion?->createdBy;
                        if ($owner && $owner->is_active) {
                            $owner->notify(new DocumentReviewDueNotification($document, -$overdueDays));
                            $reviewNotified++;
                            Log::channel('daily')->info("ISO GÖZDEN GEÇİRME GECİKMESİ: {$owner->email} -> {$document->document_number} ({$overdueDays} gün gecikme)");
                        }
                    }
                }
            });

        $this->info("Kontrol tamamlandı. Süre sonu: {$documentsFound} belge ({$externalSharesNotified} aktif dış paydaş). ISO Gözden Geçirme: {$reviewNotified} hatırlatma.");
        return self::SUCCESS;
    }
}
