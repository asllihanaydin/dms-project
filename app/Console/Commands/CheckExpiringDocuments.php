<?php

namespace App\Console\Commands;

use App\Models\Document;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\UserDelegation;
use App\Notifications\DocumentExpiringNotification;
use App\Notifications\DocumentReviewDueNotification;
use App\Notifications\ExternalDocumentExpiringNotification;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

class CheckExpiringDocuments extends Command
{
    protected $signature = 'dms:check-expiring-documents';

    protected $description = 'Süresi dolmaya yaklaşan belgeleri ve ISO 10013 periyodik gözden geçirme (review_at) tarihlerini tespit eder; belge sahibi, departman yöneticileri, tanımlı bildirim grubu, vekiller ve aktif dış paydaşlara uyarı gönderir.';

    /** @var array<int, Collection<int, User>> */
    protected array $departmentManagersCache = [];

    public function handle(): int
    {
        $this->info('Süresi dolan belgeler kontrol ediliyor...');

        $warningDays = SystemSetting::getByKey('expiration_warning_days', [30, 15, 7]);
        if (!is_array($warningDays) || empty($warningDays)) {
            $warningDays = [30, 15, 7];
        }

        $documentsFound = 0;
        $internalUsersNotified = 0;
        $externalSharesNotified = 0;

        foreach ($warningDays as $days) {
            $daysInt = (int) $days;
            if ($daysInt < 0) {
                continue;
            }

            $targetDate = Carbon::today()->addDays($daysInt)->toDateString();

            Document::with([
                'externalShares',
                'currentVersion.createdBy',
                'notifiedUsers',
                'documentType.expiryNotifyGroup.members',
            ])
                ->whereIn('status', ['published', 'approved'])
                ->whereDate('expire_at', $targetDate)
                ->chunkById(100, function ($expiringDocs) use ($daysInt, &$documentsFound, &$internalUsersNotified, &$externalSharesNotified) {
                    /** @var Document $document */
                    foreach ($expiringDocs as $document) {
                        // --- A) İÇ PAYDAŞLAR (Sahip + Bilgilendirilenler + Bildirim Grubu + Departman Yöneticileri + Aktif Vekiller) ---
                        $recipients = $this->resolveInternalRecipients($document);
                        foreach ($recipients as $recipient) {
                            $recipient->notify(new DocumentExpiringNotification($document, $daysInt));
                            $internalUsersNotified++;
                            Log::channel('daily')->info("İÇ BİLDİRİM GÖNDERİLDİ: {$recipient->email} adresine {$document->document_number} için {$daysInt} gün uyarısı iletildi.");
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

            Document::with([
                'currentVersion.createdBy',
                'notifiedUsers',
                'documentType.expiryNotifyGroup.members',
            ])
                ->whereIn('status', ['published', 'approved'])
                ->whereDate('review_at', $targetReviewDate)
                ->chunkById(100, function ($reviewDocs) use ($daysInt, &$reviewNotified) {
                    /** @var Document $document */
                    foreach ($reviewDocs as $document) {
                        $recipients = $this->resolveInternalRecipients($document);
                        foreach ($recipients as $recipient) {
                            $recipient->notify(new DocumentReviewDueNotification($document, $daysInt));
                            $reviewNotified++;
                            Log::channel('daily')->info("ISO GÖZDEN GEÇİRME UYARISI: {$recipient->email} -> {$document->document_number} ({$daysInt} gün kaldı)");
                        }
                    }
                });
        }

        // 2) Gözden geçirme tarihi GEÇMİŞ belgeler (1. gün ve sonrasında her 14 günde bir)
        Document::with([
            'currentVersion.createdBy',
            'notifiedUsers',
            'documentType.expiryNotifyGroup.members',
        ])
            ->whereIn('status', ['published', 'approved'])
            ->whereNotNull('review_at')
            ->whereDate('review_at', '<', Carbon::today())
            ->chunkById(100, function ($overdueDocs) use (&$reviewNotified) {
                /** @var Document $document */
                foreach ($overdueDocs as $document) {
                    $overdueDays = (int) Carbon::parse($document->review_at)->startOfDay()->diffInDays(Carbon::today());
                    if ($overdueDays === 1 || ($overdueDays > 1 && $overdueDays % 14 === 0)) {
                        $recipients = $this->resolveInternalRecipients($document);
                        foreach ($recipients as $recipient) {
                            $recipient->notify(new DocumentReviewDueNotification($document, -$overdueDays));
                            $reviewNotified++;
                            Log::channel('daily')->info("ISO GÖZDEN GEÇİRME GECİKMESİ: {$recipient->email} -> {$document->document_number} ({$overdueDays} gün gecikme)");
                        }
                    }
                }
            });

        $this->info("Kontrol tamamlandı. Süre sonu: {$documentsFound} belge ({$internalUsersNotified} iç kullanıcı, {$externalSharesNotified} aktif dış paydaş). ISO Gözden Geçirme: {$reviewNotified} hatırlatma.");
        return self::SUCCESS;
    }

    /**
     * Bir belgenin vade / gözden geçirme uyarısını alması gereken tüm aktif iç paydaşları
     * tekilleştirilmiş olarak toplar:
     * 1. Belge sahibi (yükleyen)
     * 2. Belgeye özel bilgilendirilen kullanıcılar (notifiedUsers)
     * 3. Doküman tipine bağlı Vade/Süre Sonu Ek Bildirim Grubu üyeleri (UserGroup)
     * 4. İlgili departmanın yöneticileri (Müdür/Direktör/hierarchy_level >= 50)
     * 5. Yukarıdaki kişilerin aktif vekilleri (UserDelegation)
     *
     * @return Collection<int, User>
     */
    protected function resolveInternalRecipients(Document $document): Collection
    {
        $recipients = collect();

        // 1. Belge Sahibi
        $owner = $document->currentVersion?->createdBy;
        if ($owner && $owner->is_active) {
            $recipients->push($owner);
        }

        // 2. Belgeye Özel Bilgilendirilen Kullanıcılar
        if ($document->relationLoaded('notifiedUsers') && $document->notifiedUsers->isNotEmpty()) {
            foreach ($document->notifiedUsers as $notifiedUser) {
                if ($notifiedUser && $notifiedUser->is_active) {
                    $recipients->push($notifiedUser);
                }
            }
        }

        // 3. Doküman Tipine Tanımlı Bildirim Grubu (Örn: Finans Hazine Grubu)
        $notifyGroup = $document->documentType?->expiryNotifyGroup;
        if ($notifyGroup && $notifyGroup->is_active && $notifyGroup->members->isNotEmpty()) {
            foreach ($notifyGroup->members as $member) {
                if ($member && $member->is_active) {
                    $recipients->push($member);
                }
            }
        }

        // 4. İlgili Departmanın Yöneticileri (Yükleyen işten ayrıldıysa veya izindeyse boşluk kalmasın)
        if (!empty($document->related_department_id)) {
            $deptId = (int) $document->related_department_id;
            if (!isset($this->departmentManagersCache[$deptId])) {
                $this->departmentManagersCache[$deptId] = User::where('department_id', $deptId)
                    ->where('is_active', true)
                    ->whereHas('roles', function ($q) {
                        $q->whereIn('name', ['Direktör', 'Müdür', 'Yönetici', 'Admin', 'Super Admin'])
                            ->orWhere('hierarchy_level', '>=', 50);
                    })
                    ->get();
            }

            foreach ($this->departmentManagersCache[$deptId] as $manager) {
                $recipients->push($manager);
            }
        }

        $recipients = $recipients->unique('id')->values();

        // 5. Aktif Vekiller (İzin / Seyahat dönemlerinde vekile de uyarı ilet)
        if ($recipients->isNotEmpty()) {
            $baseIds = $recipients->pluck('id')->all();
            $activeDelegations = UserDelegation::with('proxy')
                ->whereIn('delegator_id', $baseIds)
                ->where('is_active', true)
                ->when($document->requires_vault, fn ($q) => $q->where('include_strictly_confidential', true))
                ->where('start_date', '<=', now())
                ->where('end_date', '>=', now())
                ->get();

            foreach ($activeDelegations as $delegation) {
                if ($delegation->proxy && $delegation->proxy->is_active) {
                    $recipients->push($delegation->proxy);
                }
            }
        }

        return $recipients->unique('id')->values();
    }
}
