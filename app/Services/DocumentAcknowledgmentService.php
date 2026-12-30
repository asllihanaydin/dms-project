<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Document;
use App\Models\DocumentAcknowledgment;
use App\Models\DocumentAcknowledgmentCampaign;
use App\Models\DocumentReadLog;
use App\Models\User;
use App\Models\UserGroup;
use App\Notifications\DocumentAcknowledgmentEscalationNotification;
use App\Notifications\DocumentAcknowledgeReminderNotification;
use Carbon\Carbon;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class DocumentAcknowledgmentService
{
    /**
     * Hedef kitle yapılandırmasından tekilleştirilmiş aktif kullanıcı ID listesini çözer.
     *
     * @param array<string, mixed> $targetConfig
     * @return array<int, int>
     */
    public function resolveTargetUserIds(array $targetConfig): array
    {
        if (!empty($targetConfig['all_company'])) {
            return User::where('is_active', true)->pluck('id')->map(fn ($id) => (int) $id)->all();
        }

        $ids = [];

        $deptIds = array_values(array_unique(array_filter(array_map('intval', (array) ($targetConfig['department_ids'] ?? [])))));
        if (!empty($deptIds)) {
            $deptUsers = User::where('is_active', true)
                ->whereIn('department_id', $deptIds)
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();
            $ids = array_merge($ids, $deptUsers);
        }

        $groupIds = array_values(array_unique(array_filter(array_map('intval', (array) ($targetConfig['group_ids'] ?? [])))));
        if (!empty($groupIds)) {
            $groupUsers = User::where('is_active', true)
                ->whereIn('id', function ($sub) use ($groupIds) {
                    $sub->select('user_id')
                        ->from('user_group_members')
                        ->whereIn('user_group_id', $groupIds);
                })
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();
            $ids = array_merge($ids, $groupUsers);
        }

        $explicitUserIds = array_values(array_unique(array_filter(array_map('intval', (array) ($targetConfig['user_ids'] ?? [])))));
        if (!empty($explicitUserIds)) {
            $activeExplicit = User::where('is_active', true)
                ->whereIn('id', $explicitUserIds)
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();
            $ids = array_merge($ids, $activeExplicit);
        }

        return array_values(array_unique($ids));
    }

    /**
     * Belgenin güncel sürümü için çoklu hedef kitleli Tebliğ / Okudum-Anladım kampanyası oluşturur veya günceller.
     *
     * @param array<string, mixed> $payload
     * @return array{campaign: DocumentAcknowledgmentCampaign, total_targets: int, newly_assigned: int, notified_count: int}
     */
    public function saveCampaign(
        Document $document,
        array $payload,
        User $actor,
        string $ip,
        ?string $userAgent
    ): array {
        $currentVer = $document->currentVersion;
        if (!$currentVer) {
            throw new \RuntimeException('Bu belge için aktif bir sürüm bulunamadı.');
        }

        $allCompany = !empty($payload['all_company']);
        $deptIds = array_values(array_unique(array_filter(array_map('intval', (array) ($payload['department_ids'] ?? [])))));
        $groupIds = array_values(array_unique(array_filter(array_map('intval', (array) ($payload['group_ids'] ?? [])))));
        $userIds = array_values(array_unique(array_filter(array_map('intval', (array) ($payload['user_ids'] ?? [])))));

        $targetConfig = [
            'all_company'    => $allCompany,
            'department_ids' => $allCompany ? [] : $deptIds,
            'group_ids'      => $allCompany ? [] : $groupIds,
            'user_ids'       => $allCompany ? [] : $userIds,
        ];

        $resolvedIds = $this->resolveTargetUserIds($targetConfig);
        if (empty($resolvedIds)) {
            throw new \RuntimeException('Seçtiğiniz kriterlere uyan aktif bir personel bulunamadı. Lütfen en az bir hedef seçin.');
        }

        $targetType = 'mixed';
        if ($allCompany) {
            $targetType = 'all_company';
        } elseif (!empty($deptIds) && empty($groupIds) && empty($userIds)) {
            $targetType = 'departments';
        } elseif (!empty($groupIds) && empty($deptIds) && empty($userIds)) {
            $targetType = 'groups';
        } elseif (!empty($userIds) && empty($deptIds) && empty($groupIds)) {
            $targetType = 'users';
        }

        $dueDate = !empty($payload['due_date']) ? Carbon::parse($payload['due_date'])->toDateString() : null;
        $autoRemindDays = isset($payload['auto_remind_days']) && $payload['auto_remind_days'] !== ''
            ? max(0, min(60, (int) $payload['auto_remind_days']))
            : null;
        if ($autoRemindDays === 0) {
            $autoRemindDays = null;
        }
        $escalateToManager = !empty($payload['escalate_to_manager']);
        $title = trim((string) ($payload['title'] ?? '')) ?: null;
        $note = trim((string) ($payload['note'] ?? '')) ?: null;
        $sendNotification = !empty($payload['send_notification']);

        /** @var DocumentAcknowledgmentCampaign|null $campaign */
        $campaign = null;
        $newlyAssignedIds = [];

        DB::transaction(function () use (
            $document,
            $currentVer,
            $actor,
            $title,
            $targetType,
            $targetConfig,
            $note,
            $dueDate,
            $autoRemindDays,
            $escalateToManager,
            $resolvedIds,
            $ip,
            $userAgent,
            &$campaign,
            &$newlyAssignedIds
        ) {
            // Aynı sürümdeki eski aktif kampanyaları pasife çek
            DocumentAcknowledgmentCampaign::where('document_id', $document->id)
                ->where('document_version_id', $currentVer->id)
                ->where('is_active', true)
                ->update(['is_active' => false]);

            $campaign = DocumentAcknowledgmentCampaign::create([
                'document_id'         => $document->id,
                'document_version_id' => $currentVer->id,
                'title'               => $title,
                'target_type'         => $targetType,
                'target_config'       => $targetConfig,
                'note'                => $note,
                'due_date'            => $dueDate,
                'auto_remind_days'    => $autoRemindDays,
                'escalate_to_manager' => $escalateToManager,
                'created_by'          => $actor->id,
                'is_active'           => true,
            ]);

            // Daha önce AuditLog ile onay vermiş personelleri otomatik eşitle
            $legacyAckByUser = AuditLog::where('event', 'document_acknowledged')
                ->where('auditable_type', Document::class)
                ->where('auditable_id', $document->id)
                ->orderByDesc('created_at')
                ->get()
                ->filter(static fn ($log) => (int) ($log->new_values['version_id'] ?? 0) === (int) $currentVer->id)
                ->keyBy('user_id');

            $existingAcks = DocumentAcknowledgment::where('document_id', $document->id)
                ->where('document_version_id', $currentVer->id)
                ->get()
                ->keyBy('user_id');

            // Artık hedef listede olmayan ve henüz onaylamamış eski bekleyen kayıtları temizle
            $existingPendingToRemove = $existingAcks
                ->filter(fn (DocumentAcknowledgment $a) => $a->status === 'pending' && !in_array((int) $a->user_id, $resolvedIds, true))
                ->pluck('id')
                ->all();
            if (!empty($existingPendingToRemove)) {
                DocumentAcknowledgment::whereIn('id', $existingPendingToRemove)->delete();
            }

            $now = now();
            foreach ($resolvedIds as $uid) {
                /** @var DocumentAcknowledgment|null $existing */
                $existing = $existingAcks->get($uid);
                if ($existing) {
                    $updates = [
                        'campaign_id' => $campaign->id,
                        'due_date'    => $dueDate,
                    ];
                    if ($existing->status === 'pending') {
                        $updates['assigned_by'] = $actor->id;
                        $updates['assigned_at'] = $existing->assigned_at ?? $now;
                        $newlyAssignedIds[] = $uid;
                    }
                    $existing->update($updates);
                    continue;
                }

                $legacyLog = $legacyAckByUser->get($uid);
                if ($legacyLog) {
                    DocumentAcknowledgment::create([
                        'campaign_id'               => $campaign->id,
                        'document_id'               => $document->id,
                        'document_version_id'       => $currentVer->id,
                        'user_id'                   => $uid,
                        'status'                    => 'acknowledged',
                        'due_date'                  => $dueDate,
                        'assigned_by'               => $actor->id,
                        'assigned_at'               => $legacyLog->created_at ?? $now,
                        'acknowledged_at'           => $legacyLog->created_at ?? $now,
                        'acknowledgment_ip'         => $legacyLog->ip_address,
                        'acknowledgment_user_agent' => Str::limit((string) $legacyLog->user_agent, 490, ''),
                    ]);
                } else {
                    DocumentAcknowledgment::create([
                        'campaign_id'         => $campaign->id,
                        'document_id'         => $document->id,
                        'document_version_id' => $currentVer->id,
                        'user_id'             => $uid,
                        'status'              => 'pending',
                        'due_date'            => $dueDate,
                        'assigned_by'         => $actor->id,
                        'assigned_at'         => $now,
                    ]);
                    $newlyAssignedIds[] = $uid;
                }
            }

            AuditLog::create([
                'user_id'        => $actor->id,
                'event'          => 'acknowledgment_campaign_saved',
                'auditable_type' => Document::class,
                'auditable_id'   => $document->id,
                'new_values'     => [
                    'campaign_id'         => $campaign->id,
                    'version'             => 'v' . $currentVer->version_number,
                    'target_type'         => $targetType,
                    'scope_summary'       => $campaign->scope_summary,
                    'total_targets'       => count($resolvedIds),
                    'due_date'            => $dueDate,
                    'auto_remind_days'    => $autoRemindDays,
                    'escalate_to_manager' => $escalateToManager,
                ],
                'ip_address'     => $ip,
                'user_agent'     => $userAgent,
            ]);
        });

        $notifiedCount = 0;
        if ($sendNotification && !empty($newlyAssignedIds)) {
            $dueFormatted = $dueDate ? Carbon::parse($dueDate)->format('d.m.Y') : null;
            $verNo = (string) $currentVer->version_number;
            $usersToNotify = User::whereIn('id', array_unique($newlyAssignedIds))
                ->where('is_active', true)
                ->get();

            foreach ($usersToNotify as $u) {
                try {
                    $u->notify(new DocumentAcknowledgeReminderNotification(
                        $document,
                        $verNo,
                        $actor->name,
                        $dueFormatted,
                        $note,
                        true
                    ));
                    $notifiedCount++;
                } catch (\Throwable $e) {
                    Log::warning('Tebliğ bildirimi gönderilemedi: ' . $e->getMessage(), ['user_id' => $u->id, 'document_id' => $document->id]);
                }
            }
        }

        return [
            'campaign'       => $campaign,
            'total_targets'  => count($resolvedIds),
            'newly_assigned' => count($newlyAssignedIds),
            'notified_count' => $notifiedCount,
        ];
    }

    /**
     * Kullanıcının güncel sürümü "Okudum, Anladım ve Kabul Ediyorum" olarak onaylamasını kaydeder.
     */
    public function acknowledge(
        Document $document,
        User $user,
        ?string $note,
        string $ip,
        ?string $userAgent
    ): DocumentAcknowledgment {
        $currentVer = $document->currentVersion;
        if (!$currentVer) {
            throw new \RuntimeException('Bu belge için aktif bir sürüm bulunamadı.');
        }

        $cleanNote = trim((string) ($note ?? '')) !== '' ? Str::limit(trim((string) $note), 490, '') : null;

        return DB::transaction(function () use ($document, $currentVer, $user, $cleanNote, $ip, $userAgent) {
            $activeCampaign = DocumentAcknowledgmentCampaign::where('document_id', $document->id)
                ->where('document_version_id', $currentVer->id)
                ->where('is_active', true)
                ->latest('id')
                ->first();

            /** @var DocumentAcknowledgment|null $record */
            $record = DocumentAcknowledgment::where('document_id', $document->id)
                ->where('document_version_id', $currentVer->id)
                ->where('user_id', $user->id)
                ->first();

            $alreadyAcknowledged = $record && $record->status === 'acknowledged';

            if ($record) {
                if (!$alreadyAcknowledged) {
                    $record->update([
                        'campaign_id'               => $record->campaign_id ?? $activeCampaign?->id,
                        'status'                    => 'acknowledged',
                        'acknowledged_at'           => now(),
                        'acknowledgment_ip'         => $ip,
                        'acknowledgment_user_agent' => Str::limit((string) $userAgent, 490, ''),
                        'acknowledgment_note'       => $cleanNote,
                    ]);
                }
            } else {
                $record = DocumentAcknowledgment::create([
                    'campaign_id'               => $activeCampaign?->id,
                    'document_id'               => $document->id,
                    'document_version_id'       => $currentVer->id,
                    'user_id'                   => $user->id,
                    'status'                    => 'acknowledged',
                    'due_date'                  => $activeCampaign?->due_date,
                    'assigned_at'               => now(),
                    'acknowledged_at'           => now(),
                    'acknowledgment_ip'         => $ip,
                    'acknowledgment_user_agent' => Str::limit((string) $userAgent, 490, ''),
                    'acknowledgment_note'       => $cleanNote,
                ]);
            }

            if (!$alreadyAcknowledged) {
                AuditLog::create([
                    'user_id'        => $user->id,
                    'event'          => 'document_acknowledged',
                    'auditable_type' => Document::class,
                    'auditable_id'   => $document->id,
                    'new_values'     => array_filter([
                        'version_id'      => $currentVer->id,
                        'version_number'  => $currentVer->version_number,
                        'acknowledged_at' => now()->format('d.m.Y H:i:s'),
                        'note'            => $cleanNote,
                    ], static fn ($v) => $v !== null && $v !== ''),
                    'ip_address'     => $ip,
                    'user_agent'     => $userAgent,
                ]);

                DocumentReadLog::firstOrCreate(
                    ['document_id' => $document->id, 'user_id' => $user->id],
                    ['duration_seconds' => 1, 'ip_address' => $ip]
                );
            }

            return $record;
        });
    }

    /**
     * Bir belgenin aktif sürümü için kapsamlı Okudum/Anladım & Tebliğ özetini hesaplar.
     * Aktif kampanya varsa kampanya hedeflerini; yoksa geriye uyumlu olarak departman personelini baz alır.
     *
     * @return array<string, mixed>
     */
    public function buildSummary(Document $document, User $currentUser): array
    {
        $currentVer = $document->currentVersion;
        if (!$currentVer) {
            return [
                'version_number'           => '1.0',
                'has_campaign'             => false,
                'campaign'                 => null,
                'scope_label'              => 'Departman Hedefi',
                'user_is_assigned'         => false,
                'user_assignment'          => null,
                'user_acknowledged'        => false,
                'user_acknowledged_at'     => null,
                'user_acknowledgment_note' => null,
                'acknowledged_entries'     => collect(),
                'unacknowledged_users'     => collect(),
                'target_total'             => 0,
                'acknowledged_count'       => 0,
                'dept_acknowledged'        => 0,
                'overdue_count'            => 0,
                'rate'                     => 0,
            ];
        }

        $activeCampaign = DocumentAcknowledgmentCampaign::with('creator:id,name')
            ->where('document_id', $document->id)
            ->where('document_version_id', $currentVer->id)
            ->where('is_active', true)
            ->latest('id')
            ->first();

        $dbRecords = DocumentAcknowledgment::with(['user.department:id,name'])
            ->where('document_id', $document->id)
            ->where('document_version_id', $currentVer->id)
            ->orderByDesc('acknowledged_at')
            ->get()
            ->keyBy('user_id');

        // Eski AuditLog kayıtlarını da (henüz tabloya taşınmamış olanlar) birleştir
        $legacyLogs = AuditLog::with(['user.department:id,name'])
            ->where('event', 'document_acknowledged')
            ->where('auditable_type', Document::class)
            ->where('auditable_id', $document->id)
            ->orderByDesc('created_at')
            ->get()
            ->filter(static fn ($log) => (int) ($log->new_values['version_id'] ?? 0) === (int) $currentVer->id)
            ->unique('user_id');

        $acknowledgedEntries = collect();
        $ackUserIdSet = [];

        foreach ($dbRecords as $rec) {
            if ($rec->status === 'acknowledged') {
                $ackUserIdSet[(int) $rec->user_id] = true;
                $acknowledgedEntries->push((object) [
                    'user_id'          => (int) $rec->user_id,
                    'user'             => $rec->user,
                    'created_at'       => $rec->acknowledged_at ?? $rec->updated_at,
                    'ip_address'       => $rec->acknowledgment_ip,
                    'note'             => $rec->acknowledgment_note,
                    'is_campaign_item' => $rec->campaign_id !== null,
                ]);
            }
        }

        foreach ($legacyLogs as $log) {
            $uid = (int) $log->user_id;
            if (!isset($ackUserIdSet[$uid])) {
                $ackUserIdSet[$uid] = true;
                $acknowledgedEntries->push((object) [
                    'user_id'          => $uid,
                    'user'             => $log->user,
                    'created_at'       => $log->created_at,
                    'ip_address'       => $log->ip_address,
                    'note'             => $log->new_values['note'] ?? null,
                    'is_campaign_item' => false,
                ]);
            }
        }

        $acknowledgedEntries = $acknowledgedEntries
            ->sortByDesc(fn ($e) => $e->created_at?->timestamp ?? 0)
            ->values();

        $myRecord = $dbRecords->get($currentUser->id);
        $myEntry = $acknowledgedEntries->firstWhere('user_id', (int) $currentUser->id);

        $unacknowledgedUsers = collect();
        $targetTotal = 0;
        $targetAckCount = 0;
        $overdueCount = 0;
        $scopeLabel = 'Departman Hedefi';

        if ($activeCampaign) {
            $scopeLabel = $activeCampaign->scope_summary;
            $campaignRecords = $dbRecords->filter(fn (DocumentAcknowledgment $r) => (int) $r->campaign_id === (int) $activeCampaign->id);
            $targetTotal = $campaignRecords->count();

            foreach ($campaignRecords as $rec) {
                if ($rec->status === 'acknowledged') {
                    $targetAckCount++;
                } elseif ($rec->user && $rec->user->is_active) {
                    $isOverdue = $rec->isOverdue();
                    if ($isOverdue) {
                        $overdueCount++;
                    }
                    $unacknowledgedUsers->push((object) [
                        'id'               => $rec->user->id,
                        'name'             => $rec->user->name,
                        'email'            => $rec->user->email,
                        'registration_no'  => $rec->user->registration_no,
                        'department_name'  => $rec->user->department?->name,
                        'due_date'         => $rec->due_date,
                        'is_overdue'       => $isOverdue,
                        'reminder_count'   => (int) $rec->reminder_count,
                        'last_reminded_at' => $rec->last_reminded_at,
                        'escalated_at'     => $rec->escalated_at,
                        'assigned_at'      => $rec->assigned_at ?? $rec->created_at,
                    ]);
                }
            }
            $unacknowledgedUsers = $unacknowledgedUsers->sortBy('name')->values();
        } elseif ($document->related_department_id) {
            $scopeLabel = ($document->relatedDepartment?->name ?? 'Departman') . ' (Otomatik)';
            $deptUsers = User::with('department:id,name')
                ->where('department_id', $document->related_department_id)
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name', 'email', 'registration_no', 'department_id']);

            $targetTotal = $deptUsers->count();
            foreach ($deptUsers as $du) {
                if (isset($ackUserIdSet[(int) $du->id])) {
                    $targetAckCount++;
                } else {
                    $unacknowledgedUsers->push((object) [
                        'id'               => $du->id,
                        'name'             => $du->name,
                        'email'            => $du->email,
                        'registration_no'  => $du->registration_no,
                        'department_name'  => $du->department?->name,
                        'due_date'         => null,
                        'is_overdue'       => false,
                        'reminder_count'   => 0,
                        'last_reminded_at' => null,
                        'escalated_at'     => null,
                        'assigned_at'      => null,
                    ]);
                }
            }
        }

        $rate = $targetTotal > 0
            ? (int) round(($targetAckCount / $targetTotal) * 100)
            : ($acknowledgedEntries->isNotEmpty() ? 100 : 0);

        return [
            'version_number'           => (string) $currentVer->version_number,
            'has_campaign'             => $activeCampaign !== null,
            'campaign'                 => $activeCampaign,
            'scope_label'              => $scopeLabel,
            'user_is_assigned'         => $myRecord !== null && $myRecord->campaign_id !== null,
            'user_assignment'          => $myRecord,
            'user_acknowledged'        => $myEntry !== null,
            'user_acknowledged_at'     => $myEntry?->created_at?->format('d.m.Y H:i'),
            'user_acknowledgment_note' => $myEntry?->note,
            'acknowledged_entries'     => $acknowledgedEntries,
            'unacknowledged_users'     => $unacknowledgedUsers,
            'target_total'             => $targetTotal,
            'acknowledged_count'       => $acknowledgedEntries->count(),
            'dept_acknowledged'        => $targetAckCount,
            'overdue_count'            => $overdueCount,
            'rate'                     => $rate,
        ];
    }

    /**
     * Henüz onaylamayan hedef personele toplu hatırlatma bildirimi gönderir.
     */
    public function remindPending(Document $document, User $sender, string $ip, ?string $userAgent): int
    {
        $summary = $this->buildSummary($document, $sender);
        /** @var Collection $unreadUsers */
        $unreadUsers = $summary['unacknowledged_users'];
        if ($unreadUsers->isEmpty()) {
            return 0;
        }

        $currentVer = $document->currentVersion;
        $verNo = (string) ($currentVer?->version_number ?? '1.0');
        /** @var DocumentAcknowledgmentCampaign|null $campaign */
        $campaign = $summary['campaign'];
        $dueFormatted = $campaign?->due_date?->format('d.m.Y');
        $note = $campaign?->note;

        $targetIds = $unreadUsers->pluck('id')->map(fn ($id) => (int) $id)->all();
        $users = User::whereIn('id', $targetIds)->where('is_active', true)->get();

        $sentCount = 0;
        foreach ($users as $targetUser) {
            $targetUser->notify(new DocumentAcknowledgeReminderNotification(
                $document,
                $verNo,
                $sender->name,
                $dueFormatted,
                $note,
                false
            ));
            $sentCount++;
        }

        if ($currentVer && !empty($targetIds)) {
            DocumentAcknowledgment::where('document_id', $document->id)
                ->where('document_version_id', $currentVer->id)
                ->whereIn('user_id', $targetIds)
                ->where('status', 'pending')
                ->update([
                    'reminder_count'   => DB::raw('reminder_count + 1'),
                    'last_reminded_at' => now(),
                ]);
        }

        AuditLog::create([
            'user_id'        => $sender->id,
            'event'          => 'acknowledgment_reminder_sent',
            'auditable_type' => Document::class,
            'auditable_id'   => $document->id,
            'new_values'     => [
                'version'         => 'v' . $verNo,
                'recipient_count' => $sentCount,
                'campaign_id'     => $campaign?->id,
            ],
            'ip_address'     => $ip,
            'user_agent'     => $userAgent,
        ]);

        return $sentCount;
    }

    /**
     * Kullanıcının Dashboard'unda gösterilecek "Onay / Tebliğ Bekleyen Belgelerim" listesi.
     */
    public function getPendingForUser(int $userId, int $limit = 10): Collection
    {
        return DocumentAcknowledgment::with([
            'document.documentType:id,name',
            'document.currentVersion:id,document_id,version_number,is_current',
            'campaign:id,title,note,due_date',
            'assignedBy:id,name',
        ])
            ->where('user_id', $userId)
            ->where('status', 'pending')
            ->whereHas('document', function ($q) {
                $q->whereIn('status', ['published', 'approved']);
            })
            ->whereHas('documentVersion', function ($q) {
                $q->where('is_current', true);
            })
            ->orderByRaw('due_date IS NULL ASC, due_date ASC')
            ->orderByDesc('assigned_at')
            ->limit($limit)
            ->get();
    }

    public function getPendingCountForUser(int $userId): int
    {
        return DocumentAcknowledgment::where('user_id', $userId)
            ->where('status', 'pending')
            ->whereHas('document', fn ($q) => $q->whereIn('status', ['published', 'approved']))
            ->whereHas('documentVersion', fn ($q) => $q->where('is_current', true))
            ->count();
    }

    /**
     * Günlük zamanlanmış komut (dms:process-acknowledgments) tarafından çalıştırılır:
     * 1) Otomatik periyodik hatırlatmaları gönderir (auto_remind_days).
     * 2) Son tarihi geçmiş kampanyalarda birim yöneticisine ve kampanya sahibine eskalasyon gönderir.
     *
     * @return array{reminders_sent: int, escalations_sent: int, escalated_records: int}
     */
    public function processScheduledRemindersAndEscalations(): array
    {
        $remindersSent = 0;
        $escalationsSent = 0;
        $escalatedRecords = 0;
        $today = Carbon::today();
        $now = now();

        $campaigns = DocumentAcknowledgmentCampaign::with([
            'document',
            'documentVersion',
            'creator',
        ])
            ->where('is_active', true)
            ->where(function ($q) {
                $q->where('auto_remind_days', '>', 0)
                    ->orWhere('escalate_to_manager', true);
            })
            ->whereHas('document', fn ($q) => $q->whereIn('status', ['published', 'approved']))
            ->whereHas('documentVersion', fn ($q) => $q->where('is_current', true))
            ->get();

        foreach ($campaigns as $campaign) {
            $document = $campaign->document;
            $version = $campaign->documentVersion;
            if (!$document || !$version) {
                continue;
            }
            $verNo = (string) $version->version_number;
            $dueFormatted = $campaign->due_date?->format('d.m.Y');
            $senderName = $campaign->creator?->name ?? 'KÖKSAN DMS';

            // 1. OTOMATİK HATIRLATMA
            if ($campaign->auto_remind_days && $campaign->auto_remind_days > 0) {
                $pendingAcks = DocumentAcknowledgment::with('user')
                    ->where('campaign_id', $campaign->id)
                    ->where('status', 'pending')
                    ->where('reminder_count', '<', 5)
                    ->get();

                foreach ($pendingAcks as $ack) {
                    if (!$ack->user || !$ack->user->is_active) {
                        continue;
                    }
                    $referenceTime = $ack->last_reminded_at ?? $ack->assigned_at ?? $ack->created_at;
                    if (!$referenceTime || $referenceTime->diffInDays($now) < $campaign->auto_remind_days) {
                        continue;
                    }

                    try {
                        $ack->user->notify(new DocumentAcknowledgeReminderNotification(
                            $document,
                            $verNo,
                            $senderName,
                            $dueFormatted,
                            $campaign->note,
                            false
                        ));
                        $ack->update([
                            'reminder_count'   => $ack->reminder_count + 1,
                            'last_reminded_at' => $now,
                        ]);
                        $remindersSent++;
                    } catch (\Throwable $e) {
                        Log::warning('Otomatik tebliğ hatırlatması gönderilemedi: ' . $e->getMessage(), ['ack_id' => $ack->id]);
                    }
                }
            }

            // 2. SON TARİHİ GEÇENLER İÇİN YÖNETİCİ ESKALASYONU
            if ($campaign->escalate_to_manager && $campaign->due_date && $campaign->due_date->lt($today)) {
                $overdueAcks = DocumentAcknowledgment::with('user')
                    ->where('campaign_id', $campaign->id)
                    ->where('status', 'pending')
                    ->whereNull('escalated_at')
                    ->get()
                    ->filter(fn (DocumentAcknowledgment $a) => $a->user && $a->user->is_active);

                if ($overdueAcks->isEmpty()) {
                    continue;
                }

                // Departman bazında grupla ve ilgili departman yöneticilerine bildir
                $byDept = $overdueAcks->groupBy(fn (DocumentAcknowledgment $a) => (int) ($a->user->department_id ?? 0));
                $notifiedManagerIds = [];

                foreach ($byDept as $deptId => $groupAcks) {
                    $empNames = $groupAcks->map(fn ($a) => $a->user->display_label)->values()->all();
                    $managers = collect();
                    if ($deptId > 0) {
                        $managers = User::where('department_id', $deptId)
                            ->where('is_active', true)
                            ->whereHas('roles', function ($q) {
                                $q->whereIn('name', ['Direktör', 'Müdür', 'Yönetici'])
                                    ->orWhere('hierarchy_level', '>=', 50);
                            })
                            ->get();
                    }

                    foreach ($managers as $mgr) {
                        try {
                            $mgr->notify(new DocumentAcknowledgmentEscalationNotification(
                                $document,
                                $verNo,
                                $empNames,
                                $dueFormatted ?: '-'
                            ));
                            $escalationsSent++;
                            $notifiedManagerIds[$mgr->id] = true;
                        } catch (\Throwable $e) {
                            Log::warning('Tebliğ eskalasyon bildirimi gönderilemedi: ' . $e->getMessage(), ['manager_id' => $mgr->id]);
                        }
                    }
                }

                // Kampanyayı oluşturan yetkiliye de (henüz gönderilmediyse) özet eskalasyon gönder
                if ($campaign->creator && $campaign->creator->is_active && !isset($notifiedManagerIds[$campaign->creator->id])) {
                    $allOverdueNames = $overdueAcks->map(fn ($a) => $a->user->display_label)->values()->all();
                    try {
                        $campaign->creator->notify(new DocumentAcknowledgmentEscalationNotification(
                            $document,
                            $verNo,
                            $allOverdueNames,
                            $dueFormatted ?: '-'
                        ));
                        $escalationsSent++;
                    } catch (\Throwable $e) {
                        Log::warning('Kampanya sahibi eskalasyon bildirimi gönderilemedi: ' . $e->getMessage());
                    }
                }

                $overdueIds = $overdueAcks->pluck('id')->all();
                DocumentAcknowledgment::whereIn('id', $overdueIds)->update(['escalated_at' => $now]);
                $escalatedRecords += count($overdueIds);
            }
        }

        return [
            'reminders_sent'    => $remindersSent,
            'escalations_sent'  => $escalationsSent,
            'escalated_records' => $escalatedRecords,
        ];
    }

    /**
     * Resmi Tebliğ–Tebellüğ / Okudum-Anladım Kanıt Raporunu PDF binary olarak üretir.
     */
    public function buildProofPdfBinary(Document $document, User $generator): string
    {
        $document->loadMissing(['currentVersion.createdBy', 'documentType', 'relatedDepartment', 'subjectUser', 'folder']);
        $summary = $this->buildSummary($document, $generator);
        $campaign = $summary['campaign'];
        $generatedAt = now()->format('d.m.Y H:i:s');

        $ackRowsHtml = '';
        foreach ($summary['acknowledged_entries'] as $i => $entry) {
            $u = $entry->user;
            $ackRowsHtml .= '<tr>'
                . '<td style="text-align:center;">' . ($i + 1) . '</td>'
                . '<td><strong>' . e($u?->name ?? 'Kullanıcı #' . $entry->user_id) . '</strong></td>'
                . '<td>' . e($u?->registration_no ?? '-') . '</td>'
                . '<td>' . e($u?->department?->name ?? '-') . '</td>'
                . '<td style="white-space:nowrap;">' . e($entry->created_at?->format('d.m.Y H:i:s') ?? '-') . '</td>'
                . '<td>' . e($entry->ip_address ?? '-') . '</td>'
                . '<td>' . e($entry->note ?: 'Okudum, anladım ve kabul ediyorum.') . '</td>'
                . '</tr>';
        }
        if ($ackRowsHtml === '') {
            $ackRowsHtml = '<tr><td colspan="7" style="text-align:center; color:#64748b;">Bu sürüm için henüz onay kaydı bulunmuyor.</td></tr>';
        }

        $pendingRowsHtml = '';
        foreach ($summary['unacknowledged_users'] as $i => $pu) {
            $statusBadge = !empty($pu->is_overdue) ? 'GECİKTİ' : 'BEKLİYOR';
            $statusClr = !empty($pu->is_overdue) ? '#991b1b' : '#92400e';
            $pendingRowsHtml .= '<tr>'
                . '<td style="text-align:center;">' . ($i + 1) . '</td>'
                . '<td><strong>' . e($pu->name) . '</strong></td>'
                . '<td>' . e($pu->registration_no ?? '-') . '</td>'
                . '<td>' . e($pu->department_name ?? '-') . '</td>'
                . '<td>' . e($pu->assigned_at ? Carbon::parse($pu->assigned_at)->format('d.m.Y H:i') : '-') . '</td>'
                . '<td style="text-align:center;">' . (int) ($pu->reminder_count ?? 0) . '</td>'
                . '<td style="font-weight:bold; color:' . $statusClr . ';">' . $statusBadge . '</td>'
                . '</tr>';
        }
        if ($pendingRowsHtml === '') {
            $pendingRowsHtml = '<tr><td colspan="7" style="text-align:center; color:#166534;">Hedef kitlede bekleyen personel bulunmuyor.</td></tr>';
        }

        $digestPayload = json_encode([
            'doc_id' => $document->id,
            'doc_no' => $document->document_number,
            'ver'    => $summary['version_number'],
            'ack'    => $summary['acknowledged_entries']->pluck('user_id')->values()->all(),
            'at'     => $generatedAt,
        ]);
        $integrityHash = strtoupper(substr(hash('sha256', (string) $digestPayload), 0, 20));

        $dueText = $campaign?->due_date ? $campaign->due_date->format('d.m.Y') : 'Belirtilmedi';
        $campaignTitle = $campaign?->title ?: 'Kurumsal Doküman Dağıtım ve Tebliğ Takibi';

        $html = '<!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="UTF-8">
<style>
    body { font-family: "DejaVu Sans", sans-serif; font-size: 8.5px; color: #1e293b; margin: 18px; }
    .hdr { border-bottom: 2px solid #1e3a8a; padding-bottom: 8px; margin-bottom: 12px; }
    .hdr h1 { margin: 0 0 4px 0; font-size: 13px; color: #1e3a8a; }
    .kpi-box { background: #f8fafc; border: 1px solid #cbd5e1; border-left: 4px solid #1e3a8a; border-radius: 5px; padding: 8px 12px; margin-bottom: 12px; }
    .sec { font-size: 10px; font-weight: bold; color: #1e3a8a; margin: 12px 0 6px 0; border-bottom: 1px solid #cbd5e1; padding-bottom: 3px; }
    table { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
    th { background: #1e3a8a; color: #fff; text-align: left; padding: 5px; font-size: 8px; border: 1px solid #1e3a8a; }
    td { padding: 4px 5px; border: 1px solid #cbd5e1; vertical-align: top; }
    .meta td { background: #f8fafc; }
    .ml { font-weight: bold; color: #475569; width: 110px; }
    .ftr { margin-top: 14px; border-top: 1px solid #cbd5e1; padding-top: 6px; font-size: 7.5px; color: #64748b; text-align: center; }
</style>
</head>
<body>
    <div class="hdr">
        <h1>KÖKSAN DMS — RESMİ TEBLİĞ–TEBELLÜĞ VE OKUDUM/ANLADIM KANIT RAPORU</h1>
        <div style="color:#475569;">' . e($campaignTitle) . ' | Rapor Tarihi: <strong>' . e($generatedAt) . '</strong> | Üreten: <strong>' . e($generator->name) . '</strong></div>
    </div>

    <table class="meta">
        <tr>
            <td class="ml">Doküman Kodu</td><td><strong>' . e($document->document_number) . '</strong></td>
            <td class="ml">Aktif Sürüm</td><td><strong>v' . e($summary['version_number']) . '</strong></td>
        </tr>
        <tr>
            <td class="ml">Doküman Başlığı</td><td colspan="3"><strong>' . e($document->title) . '</strong></td>
        </tr>
        <tr>
            <td class="ml">Hedef Kapsam</td><td>' . e($summary['scope_label']) . '</td>
            <td class="ml">Son Onay Tarihi</td><td>' . e($dueText) . '</td>
        </tr>
        <tr>
            <td class="ml">İlgili Departman</td><td>' . e($document->relatedDepartment?->name ?? 'Genel') . '</td>
            <td class="ml">İlgili Personel</td><td>' . e($document->subjectUser?->display_label ?? '-') . '</td>
        </tr>
    </table>

    <div class="kpi-box">
        <strong>Özet:</strong>
        Hedef Personel: <strong>' . (int) $summary['target_total'] . '</strong> |
        Onaylayan (Hedef): <strong>' . (int) $summary['dept_acknowledged'] . '</strong> |
        Toplam Onaylayan: <strong>' . (int) $summary['acknowledged_count'] . '</strong> |
        Bekleyen: <strong>' . $summary['unacknowledged_users']->count() . '</strong> |
        Tamamlanma Oranı: <strong>%' . (int) $summary['rate'] . '</strong>
    </div>

    <div class="sec">1) Tebellüğ / Okudum-Anladım Onayı Veren Personeller (' . $summary['acknowledged_entries']->count() . ')</div>
    <table>
        <thead><tr><th style="width:24px;">#</th><th>Ad Soyad</th><th style="width:65px;">Sicil No</th><th>Departman</th><th style="width:92px;">Onay Tarih/Saat</th><th style="width:72px;">IP Adresi</th><th>Beyan / Not</th></tr></thead>
        <tbody>' . $ackRowsHtml . '</tbody>
    </table>

    <div class="sec">2) Henüz Onaylamayan Hedef Personeller (' . $summary['unacknowledged_users']->count() . ')</div>
    <table>
        <thead><tr><th style="width:24px;">#</th><th>Ad Soyad</th><th style="width:65px;">Sicil No</th><th>Departman</th><th style="width:85px;">Atama Tarihi</th><th style="width:55px;">Hatırlatma</th><th style="width:65px;">Durum</th></tr></thead>
        <tbody>' . $pendingRowsHtml . '</tbody>
    </table>

    <div class="ftr">
        Bu rapor KÖKSAN DMS denetim kayıtları (AuditLog &amp; Tebliğ Kayıtları) esas alınarak üretilmiştir. Bütünlük Özeti (SHA-256): <strong>' . e($integrityHash) . '</strong>
    </div>
</body>
</html>';

        $options = new Options();
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('isRemoteEnabled', false);

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        return $dompdf->output();
    }
}
