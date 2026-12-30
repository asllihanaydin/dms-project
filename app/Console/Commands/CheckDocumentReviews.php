<?php

namespace App\Console\Commands;

use App\Models\Document;
use App\Models\User;
use App\Models\UserDelegation;
use App\Notifications\DocumentReviewDueNotification;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class CheckDocumentReviews extends Command
{
    protected $signature = 'dms:check-review-dates';

    protected $description = 'ISO 9001 periyodik gözden geçirme tarihi (review_at) yaklaşan veya geçen belgeler için spam korumalı hatırlatma gönderir.';

    public function handle(): void
    {
        $this->info('Periyodik gözden geçirme tarihleri (review_at) kontrol ediliyor...');

        $today = Carbon::today();
        $thresholdDate = Carbon::today()->addDays(30);
        $remindedCount = 0;

        Document::with(['currentVersion.createdBy', 'notifiedUsers', 'documentType.expiryNotifyGroup.members'])
            ->whereIn('status', ['published', 'approved'])
            ->whereNotNull('review_at')
            ->whereDate('review_at', '<=', $thresholdDate)
            ->chunkById(100, function ($documents) use ($today, &$remindedCount) {
                /** @var Document $document */
                foreach ($documents as $document) {
                    $reviewDate = Carbon::parse($document->review_at)->startOfDay();
                    $daysLeft = (int) $today->diffInDays($reviewDate, false);

                    // Spam Koruması: Son 7 gün içinde hatırlatma gönderildiyse ve bugün tam 7/0 eşiği değilse atla
                    if ($document->last_review_reminded_at) {
                        $lastReminded = Carbon::parse($document->last_review_reminded_at);
                        if ($lastReminded->isToday()) {
                            continue;
                        }
                        if (!in_array($daysLeft, [30, 14, 7, 0], true) && $lastReminded->greaterThan(now()->subDays(7))) {
                            continue;
                        }
                    }

                    $this->notifyStakeholders($document, $daysLeft);
                    $document->updateQuietly(['last_review_reminded_at' => now()]);
                    $remindedCount++;
                }
            });

        $this->info("Periyodik gözden geçirme kontrolü tamamlandı. {$remindedCount} belge için hatırlatma gönderildi.");
    }

    protected function notifyStakeholders(Document $document, int $daysLeft): void
    {
        $recipients = collect();

        $owner = $document->currentVersion?->createdBy;
        if ($owner && $owner->is_active) {
            $recipients->push($owner);
        }

        if ($document->relationLoaded('notifiedUsers') && $document->notifiedUsers->isNotEmpty()) {
            foreach ($document->notifiedUsers as $notifiedUser) {
                if ($notifiedUser && $notifiedUser->is_active) {
                    $recipients->push($notifiedUser);
                }
            }
        }

        $notifyGroup = $document->documentType?->expiryNotifyGroup;
        if ($notifyGroup && $notifyGroup->is_active && $notifyGroup->members->isNotEmpty()) {
            foreach ($notifyGroup->members as $member) {
                if ($member && $member->is_active) {
                    $recipients->push($member);
                }
            }
        }

        if (!empty($document->related_department_id)) {
            $managers = User::where('department_id', $document->related_department_id)
                ->where('is_active', true)
                ->whereHas('roles', function ($q) {
                    $q->whereIn('name', ['Direktör', 'Müdür', 'Yönetici', 'Admin', 'Super Admin'])
                        ->orWhere('hierarchy_level', '>=', 50);
                })
                ->get();

            foreach ($managers as $manager) {
                $recipients->push($manager);
            }
        }

        $recipients = $recipients->unique('id')->values();

        if ($recipients->isNotEmpty()) {
            $activeDelegations = UserDelegation::with('proxy')
                ->whereIn('delegator_id', $recipients->pluck('id')->all())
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

        foreach ($recipients->unique('id') as $recipient) {
            $recipient->notify(new DocumentReviewDueNotification($document, $daysLeft));
        }
    }
}
