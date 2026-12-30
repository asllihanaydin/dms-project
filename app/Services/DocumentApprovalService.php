<?php

namespace App\Services;

use App\Models\Document;
use App\Models\DocumentApproval;
use App\Models\AuditLog;
use App\Models\User;
use App\Models\UserDelegation;
use App\Notifications\WorkflowActionRequired; // Bildirim sınıfımızı import ettik
use Illuminate\Support\Facades\DB;
use Exception;

class DocumentApprovalService
{
    /**
     * Asıl onaycılara VE onların aktif (belge kasa kapsamına uygun) vekillerine tekilleştirilmiş bildirim gönderir.
     *
     * @param iterable<int, User> $approvers
     */
    public function notifyApproversWithActiveProxies(Document $document, iterable $approvers, string $type = 'pending_your_approval'): void
    {
        $recipients = collect();

        foreach ($approvers as $approver) {
            if ($approver instanceof User && $approver->is_active) {
                $recipients->push($approver);
            }
        }

        if ($recipients->isEmpty()) {
            return;
        }

        $delegatorIds = $recipients->pluck('id')->unique()->values()->all();

        $activeDelegations = UserDelegation::with('proxy')
            ->whereIn('delegator_id', $delegatorIds)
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

        foreach ($recipients->unique('id') as $recipient) {
            /** @var User $recipient */
            $recipient->notify(new WorkflowActionRequired($document, $type));
        }
    }
    /**
     * 1. AKIŞI BAŞLAT: Belge için sıralı ve paralel onaycıları (Kontrol Eden / Onaylayan) atar.
     */
    public function startWorkflow(Document $document, array $approvers, int $userId, string $ip, string $userAgent, bool $autoPublish = true): void
    {
        // Bildirim atılacak ilk adım kullanıcılarını transaction dışında toplamak için değişken:
        $firstStepUsers = [];

        DB::transaction(function () use ($document, $approvers, $userId, $ip, $userAgent, $autoPublish, &$firstStepUsers) {
            $document->approvals()->delete();

            foreach ($approvers as $approver) {
                $roleType = in_array(($approver['role_type'] ?? 'approver'), ['reviewer', 'approver'], true)
                    ? $approver['role_type']
                    : 'approver';

                DocumentApproval::create([
                    'document_id' => $document->id,
                    'user_id' => $approver['user_id'],
                    'step_order' => $approver['step_order'],
                    'role_type' => $roleType,
                    'status' => 'pending'
                ]);
            }

            $document->updateQuietly([
                'status' => 'pending_approval',
                'auto_publish_on_approval' => $autoPublish,
            ]);

            AuditLog::create([
                'user_id' => $userId,
                'event' => 'workflow_started',
                'auditable_type' => Document::class,
                'auditable_id' => $document->id,
                'new_values' => [
                    'approvers_count' => count($approvers),
                    'auto_publish' => $autoPublish,
                ],
                'ip_address' => $ip,
                'user_agent' => $userAgent,
            ]);

            $minStep = collect($approvers)->min('step_order');
            $firstStepUserIds = collect($approvers)->where('step_order', $minStep)->pluck('user_id');
            $firstStepUsers = User::whereIn('id', $firstStepUserIds)->get();
        });

        // TRANSACTION BİTTİKTEN SONRA BİLDİRİM FIRLAT (Asıl onaycılar + aktif vekilleri):
        $this->notifyApproversWithActiveProxies($document, $firstStepUsers, 'pending_your_approval');
    }

    /**
     * 2. ONAYLAMA İŞLEMİ: Kademeli yetki kontrolü ile belgeyi onaylar.
     */
    public function approveDocument(Document $document, int $userId, string $ip, string $userAgent): void
    {
        // Bildirim senaryolarını transaction sonrasında çalıştırabilmek için bayraklar (flags)
        $isFullyApproved = false;
        $nextStepUsers = [];

        DB::transaction(function () use ($document, $userId, $ip, $userAgent, &$isFullyApproved, &$nextStepUsers) {
            // --- VEKALET ZIRHI BAŞLANGICI (Kasa Korumalı Belgelerde Yalnızca Vault-Yetkili Vekalet) ---
            $user = User::find($userId);
            $proxyForIds = $user->getActiveDelegatorIdsForDocument($document);
            $allIdsToCheck = array_merge([$userId], $proxyForIds); // Kendi ID'm + Bu belgede yetkili vekaletlerim

            // En küçük step_order'dan başla; aynı adımda hem kendi hem vekalet varsa önce kendi onayını işle
            $approval = DocumentApproval::where('document_id', $document->id)
                ->whereIn('user_id', $allIdsToCheck)
                ->where('status', 'pending')
                ->orderBy('step_order', 'asc')
                ->orderByRaw('CASE WHEN user_id = ? THEN 0 ELSE 1 END', [$userId])
                ->orderBy('id', 'asc')
                ->first();

            if (!$approval) {
                throw new Exception("Bu belge için bekleyen bir onay göreviniz (veya vekaletiniz) bulunmamaktadır.");
            }

            $unapprovedPreviousSteps = DocumentApproval::where('document_id', $document->id)
                ->where('step_order', '<', $approval->step_order)
                ->where('status', '!=', 'approved')
                ->exists();

            if ($unapprovedPreviousSteps) {
                throw new Exception("Önceki onay adımları tamamlanmadan bu belgeyi onaylayamazsınız.");
            }

            $comment = null;
            $isDelegated = (int) $approval->user_id !== (int) $userId;
            $delegator = null;
            if ($isDelegated) {
                // Eğer onayı bekleyen asıl kişi ben değilsem, demek ki vekilim!
                $delegator = User::withTrashed()->find($approval->user_id);
                $delegatorName = $delegator?->name ?? ('Kullanıcı #' . $approval->user_id);
                $comment = "[VEKALETEN ONAY] {$user->name}, bu işlemi izinde olan {$delegatorName} adına gerçekleştirmiştir.";
            }

            $approval->update([
                'status' => 'approved',
                'comment' => $comment, // Otomatik vekalet notu buraya yazılır
                'action_date' => now()
            ]);

            $auditPayload = [
                'step' => $approval->step_order,
                'is_delegated' => $isDelegated,
            ];
            if ($isDelegated) {
                $auditPayload['delegated_for_user_id'] = (int) $approval->user_id;
                $auditPayload['delegated_for_user_name'] = $delegator?->name;
            }

            AuditLog::create([
                'user_id' => $userId,
                'event' => 'document_approved',
                'auditable_type' => Document::class,
                'auditable_id' => $document->id,
                'new_values' => $auditPayload,
                'ip_address' => $ip,
                'user_agent' => $userAgent,
            ]);

            $pendingApprovalsExist = DocumentApproval::where('document_id', $document->id)
                ->where('status', '!=', 'approved')
                ->exists();

            if (!$pendingApprovalsExist) {
                $autoPublish = (bool) ($document->auto_publish_on_approval ?? true);
                $finalStatus = $autoPublish ? 'published' : 'approved';

                $document->updateQuietly([
                    'status' => $finalStatus,
                    'is_locked' => false,
                    'locked_by' => null,
                    'locked_at' => null,
                ]);

                /** @var \App\Models\DocumentVersion|null $latestVersion */
                $latestVersion = $document->versions()->orderBy('id', 'desc')->first();
                if ($latestVersion && !$latestVersion->is_current) {
                    $document->versions()->update(['is_current' => false]);
                    $latestVersion->updateQuietly(['is_current' => true]);
                }

                if ($autoPublish) {
                    $publishPayload = [
                        'version' => $latestVersion?->version_number ?? '1.0',
                        'is_delegated' => $isDelegated,
                    ];
                    if ($isDelegated) {
                        $publishPayload['delegated_for_user_id'] = (int) $approval->user_id;
                        $publishPayload['delegated_for_user_name'] = $delegator?->name;
                    }
                    AuditLog::create([
                        'user_id' => $userId,
                        'event' => 'document_published',
                        'auditable_type' => Document::class,
                        'auditable_id' => $document->id,
                        'new_values' => $publishPayload,
                        'ip_address' => $ip,
                        'user_agent' => $userAgent,
                    ]);
                }

                $isFullyApproved = true;
            } else {
                $currentStepPending = DocumentApproval::where('document_id', $document->id)
                    ->where('step_order', $approval->step_order)
                    ->where('status', '!=', 'approved')
                    ->exists();

                if (!$currentStepPending) {
                    $nextStep = DocumentApproval::where('document_id', $document->id)
                        ->where('step_order', '>', $approval->step_order)
                        ->min('step_order');

                    if ($nextStep) {
                        $nextApprovers = DocumentApproval::with('user')
                            ->where('document_id', $document->id)
                            ->where('step_order', $nextStep)
                            ->get();

                        foreach ($nextApprovers as $nextApproval) {
                            if ($nextApproval->user) {
                                $nextStepUsers[] = $nextApproval->user; // Bildirim atılacakları topla
                            }
                        }
                    }
                }
            }
        });

        // TRANSACTION BİTTİKTEN SONRA BİLDİRİMLERİ FIRLAT:
        if ($isFullyApproved) {
            $owner = $document->currentVersion?->createdBy;
            if ($owner) {
                $owner->notify(new WorkflowActionRequired($document, 'approved'));
            }
            // Belge tamamen onaylandı ve 'published' statüsüne geçti.
            // Artık yapay zeka bu belgeyi okuyup "kurumsal hafızasına" alabilir.
            if ($document->currentVersion) {
                \Illuminate\Support\Facades\Log::emergency("TETİKLEYİCİ KONTROLÜ: Belge onaylandı, Job şimdi kuyruğa gönderilecek. Document ID: " . $document->id);
                \App\Jobs\ProcessDocumentForRAGJob::dispatch($document->currentVersion);
            }
        } elseif (count($nextStepUsers) > 0) {
            $this->notifyApproversWithActiveProxies($document, $nextStepUsers, 'pending_your_approval');
        }
    }

    /**
     * 3. REDDETME İŞLEMİ: Akışı durdurur ve belgeyi taslağa geri gönderir.
     */
    public function rejectDocument(Document $document, int $userId, string $comment, string $ip, string $userAgent): void
    {
        $owner = null;

        DB::transaction(function () use ($document, $userId, $comment, $ip, $userAgent, &$owner) {
            $user = User::find($userId);
            $proxyForIds = $user->getActiveDelegatorIdsForDocument($document);
            $allIdsToCheck = array_merge([$userId], $proxyForIds);

            $approval = DocumentApproval::where('document_id', $document->id)
                ->whereIn('user_id', $allIdsToCheck)
                ->where('status', 'pending')
                ->orderBy('step_order', 'asc')
                ->orderByRaw('CASE WHEN user_id = ? THEN 0 ELSE 1 END', [$userId])
                ->orderBy('id', 'asc')
                ->firstOrFail();

            // --- VEKALET NOTUNU YORUMA VE AUDIT LOG'A EKLE ---
            $isDelegated = (int) $approval->user_id !== (int) $userId;
            $delegator = null;
            if ($isDelegated) {
                $delegator = User::withTrashed()->find($approval->user_id);
                $delegatorName = $delegator?->name ?? ('Kullanıcı #' . $approval->user_id);
                $comment = "[VEKALETEN RED] {$user->name}, bu işlemi {$delegatorName} adına reddetti.\nSebep: " . $comment;
            }

            $approval->update([
                'status' => 'rejected',
                'comment' => $comment,
                'action_date' => now()
            ]);

            $document->updateQuietly(['status' => 'rejected']);

            $rejectAuditPayload = [
                'step' => $approval->step_order,
                'comment' => $comment,
                'is_delegated' => $isDelegated,
            ];
            if ($isDelegated) {
                $rejectAuditPayload['delegated_for_user_id'] = (int) $approval->user_id;
                $rejectAuditPayload['delegated_for_user_name'] = $delegator?->name;
            }

            AuditLog::create([
                'user_id' => $userId,
                'event' => 'document_rejected',
                'auditable_type' => Document::class,
                'auditable_id' => $document->id,
                'new_values' => $rejectAuditPayload,
                'ip_address' => $ip,
                'user_agent' => $userAgent,
            ]);

            $owner = $document->currentVersion?->createdBy;
        });

        // TRANSACTION BİTTİKTEN SONRA BİLDİRİM FIRLAT:
        if ($owner) {
            $owner->notify(new WorkflowActionRequired($document, 'rejected', $comment));
        }
    }

    /**
     * 4. ONAYLANMIŞ BELGEYİ YAYINLA (Approved / Draft -> Published)
     */
    public function publishDocument(Document $document, int $userId, string $ip, string $userAgent): void
    {
        if (!in_array($document->status, ['approved', 'draft'], true)) {
            throw new Exception('Yalnızca onaylanmış veya taslak durumundaki belgeler yayınlanabilir.');
        }

        DB::transaction(function () use ($document, $userId, $ip, $userAgent) {
            $oldStatus = $document->status;
            $latestVersion = $document->versions()->orderBy('id', 'desc')->first();
            if ($latestVersion && !$latestVersion->is_current) {
                $document->versions()->update(['is_current' => false]);
                $latestVersion->updateQuietly(['is_current' => true]);
            }

            $document->updateQuietly([
                'status' => 'published',
                'is_locked' => false,
                'locked_by' => null,
                'locked_at' => null,
            ]);

            AuditLog::create([
                'user_id' => $userId,
                'event' => 'document_published',
                'auditable_type' => Document::class,
                'auditable_id' => $document->id,
                'old_values' => ['status' => $oldStatus],
                'new_values' => [
                    'status' => 'published',
                    'version' => $latestVersion?->version_number ?? '1.0',
                ],
                'ip_address' => $ip,
                'user_agent' => $userAgent,
            ]);

            if ($latestVersion) {
                \App\Jobs\ProcessDocumentForRAGJob::dispatch($latestVersion)->afterCommit();
            }
        });
    }

    /**
     * 5. BELGEYİ İPTAL / ARŞİVE AL (Obsolete / Archived)
     */
    public function archiveDocument(Document $document, string $reason, int $userId, string $ip, string $userAgent): void
    {
        if ($document->status === 'archived') {
            throw new Exception('Bu belge zaten arşivlenmiş durumda.');
        }

        DB::transaction(function () use ($document, $reason, $userId, $ip, $userAgent) {
            $oldStatus = $document->status;

            $document->updateQuietly([
                'status' => 'archived',
                'is_locked' => false,
                'locked_by' => null,
                'locked_at' => null,
            ]);

            AuditLog::create([
                'user_id' => $userId,
                'event' => 'document_archived',
                'auditable_type' => Document::class,
                'auditable_id' => $document->id,
                'old_values' => ['status' => $oldStatus],
                'new_values' => [
                    'status' => 'archived',
                    'reason' => $reason,
                ],
                'ip_address' => $ip,
                'user_agent' => $userAgent,
            ]);
        });
    }
}
