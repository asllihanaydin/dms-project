<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Document;
use App\Models\DocumentApproval;
use App\Models\User;
use App\Models\UserDelegation;
use App\Notifications\WorkflowActionRequired;
use App\Services\DocumentApprovalService;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

class ApprovalCenterController extends Controller
{
    public function __construct(
        protected DocumentApprovalService $approvalService
    ) {}

    /**
     * Merkezi Onay Kutusu (/approvals)
     * 3 Sekme: Benden Onay Bekleyenler | Başlattığım Onaylar | Onay Geçmişim
     */
    public function index(Request $request): View
    {
        /** @var User $user */
        $user = Auth::user();
        $tab = in_array($request->query('tab'), ['pending', 'initiated', 'history'], true)
            ? (string) $request->query('tab')
            : 'pending';
        $q = trim((string) $request->query('q', ''));
        $isAdmin = $user->hasAnyRole(['Super Admin', 'Admin']);
        $scopeAll = $isAdmin && $request->boolean('all');

        // 1. BENDEN ONAY BEKLEYENLER (Vekaletler Dahil, Kasa Kapsamı Sıkı Filtreli)
        $proxyForIds = $user->getActiveDelegatorIds() ?? [];
        $vaultProxyForIds = $user->getActiveVaultDelegatorIds();
        $allIdsToCheck = array_values(array_unique(array_merge([$user->id], $proxyForIds)));

        $rawPending = DocumentApproval::with([
            'document.folder:id,name',
            'document.documentType:id,name',
            'document.relatedDepartment:id,name',
            'document.currentVersion.createdBy' => fn ($u) => $u->withTrashed()->select('id', 'name'),
            'document.approvals.user'           => fn ($u) => $u->withTrashed()->select('id', 'name'),
            'user'                              => fn ($u) => $u->withTrashed()->select('id', 'name'),
        ])
            ->whereIn('user_id', $allIdsToCheck)
            ->where('status', 'pending')
            ->whereHas('document', function ($query) {
                $query->whereNotIn('status', ['archived', 'rejected']);
            })
            ->get();

        // Yalnızca sırası gerçekten bu adıma gelmiş VE vekalet kapsamı uygun (Kasa kalkanlı) olanlar
        $actionableAll = $rawPending->filter(function (DocumentApproval $approval) use ($user, $vaultProxyForIds) {
            if (!$approval->document) {
                return false;
            }
            if (
                (int) $approval->user_id !== (int) $user->id
                && $approval->document->requires_vault
                && !in_array((int) $approval->user_id, $vaultProxyForIds, true)
            ) {
                return false;
            }
            return $approval->document->approvals
                ->where('step_order', '<', $approval->step_order)
                ->where('status', '!=', 'approved')
                ->isEmpty();
        })->map(function (DocumentApproval $approval) use ($user) {
            $doc = $approval->document;
            $allSteps = $doc->approvals->pluck('step_order')->unique()->sort()->values();
            $stepIndex = max(1, (int) $allSteps->search($approval->step_order) + 1);
            $totalSteps = max(1, $allSteps->count());

            // Bu adıma ne zaman ulaştı? (Önceki adımın son onay tarihi, yoksa akış başlangıç tarihi)
            $prevMaxDate = $doc->approvals
                ->where('step_order', '<', $approval->step_order)
                ->whereNotNull('action_date')
                ->max('action_date');

            $waitingSince = $prevMaxDate ? Carbon::parse($prevMaxDate) : ($approval->created_at ?? now());
            $waitingHours = max(0, (int) $waitingSince->diffInHours(now()));
            $waitingDays = (int) floor($waitingHours / 24);

            $slaLevel = $waitingDays >= 3 ? 'urgent' : ($waitingDays >= 1 ? 'warning' : 'normal');

            $approval->setAttribute('waiting_since', $waitingSince);
            $approval->setAttribute('waiting_hours', $waitingHours);
            $approval->setAttribute('waiting_days', $waitingDays);
            $approval->setAttribute('waiting_label', $this->formatWaitingDuration($waitingHours));
            $approval->setAttribute('sla_level', $slaLevel);
            $approval->setAttribute('step_index', $stepIndex);
            $approval->setAttribute('total_steps', $totalSteps);
            $approval->setAttribute('is_delegated', (int) $approval->user_id !== (int) $user->id);

            return $approval;
        })->sortBy('waiting_since')->values();

        $pendingCount = $actionableAll->count();
        $overdueCount = $actionableAll->where('waiting_days', '>=', 3)->count();

        // Arama filtresi (Sekme 1)
        $pendingItems = $actionableAll;
        if ($q !== '' && $tab === 'pending') {
            $qLower = mb_strtolower($q, 'UTF-8');
            $pendingItems = $actionableAll->filter(function (DocumentApproval $a) use ($qLower) {
                $haystack = mb_strtolower(
                    ($a->document->document_number ?? '') . ' ' .
                    ($a->document->title ?? '') . ' ' .
                    ($a->document->folder?->name ?? '') . ' ' .
                    ($a->user?->name ?? ''),
                    'UTF-8'
                );
                return str_contains($haystack, $qLower);
            })->values();
        }

        // 2. BAŞLATTIĞIM / TAKİP ETTİĞİM ONAYLAR (Vekalet Kapsamı ve Kasa Kalkanı Dahil)
        $ownStartedDocIds = AuditLog::where('user_id', $user->id)
            ->where('event', 'workflow_started')
            ->where('auditable_type', Document::class)
            ->pluck('auditable_id')
            ->unique()
            ->all();

        $nonVaultProxyStartedDocIds = !empty($proxyForIds)
            ? AuditLog::whereIn('user_id', $proxyForIds)
                ->where('event', 'workflow_started')
                ->where('auditable_type', Document::class)
                ->pluck('auditable_id')
                ->unique()
                ->all()
            : [];

        $vaultProxyStartedDocIds = !empty($vaultProxyForIds)
            ? AuditLog::whereIn('user_id', $vaultProxyForIds)
                ->where('event', 'workflow_started')
                ->where('auditable_type', Document::class)
                ->pluck('auditable_id')
                ->unique()
                ->all()
            : [];

        $baseInitiatedQuery = Document::query()->whereHas('approvals');
        if (!$scopeAll) {
            $vaultLevels = Document::VAULT_PRIVACY_LEVELS;
            $baseInitiatedQuery->where(function ($sub) use (
                $user,
                $proxyForIds,
                $vaultProxyForIds,
                $ownStartedDocIds,
                $nonVaultProxyStartedDocIds,
                $vaultProxyStartedDocIds,
                $vaultLevels
            ) {
                // Kullanıcının kendi yüklediği / başlattığı tüm belgeler
                $sub->whereHas('versions', fn ($v) => $v->where('created_by', $user->id));
                if (!empty($ownStartedDocIds)) {
                    $sub->orWhereIn('id', $ownStartedDocIds);
                }

                // Standart vekalet verenlerin kasa-dışı belgeleri
                if (!empty($proxyForIds)) {
                    $sub->orWhere(function ($nvQ) use ($proxyForIds, $nonVaultProxyStartedDocIds, $vaultLevels) {
                        $nvQ->whereNotIn('privacy_level', $vaultLevels)
                            ->where(function ($inner) use ($proxyForIds, $nonVaultProxyStartedDocIds) {
                                $inner->whereHas('versions', fn ($v) => $v->whereIn('created_by', $proxyForIds));
                                if (!empty($nonVaultProxyStartedDocIds)) {
                                    $inner->orWhereIn('id', $nonVaultProxyStartedDocIds);
                                }
                            });
                    });
                }

                // Kasa dahil vekalet verenlerin Çok Gizli belgeleri
                if (!empty($vaultProxyForIds)) {
                    $sub->orWhere(function ($vQ) use ($vaultProxyForIds, $vaultProxyStartedDocIds, $vaultLevels) {
                        $vQ->whereIn('privacy_level', $vaultLevels)
                            ->where(function ($inner) use ($vaultProxyForIds, $vaultProxyStartedDocIds) {
                                $inner->whereHas('versions', fn ($v) => $v->whereIn('created_by', $vaultProxyForIds));
                                if (!empty($vaultProxyStartedDocIds)) {
                                    $inner->orWhereIn('id', $vaultProxyStartedDocIds);
                                }
                            });
                    });
                }
            });
        }

        $initiatedActiveCount = (clone $baseInitiatedQuery)->where('status', 'pending_approval')->count();

        $statusFilter = in_array($request->query('status'), ['all', 'pending_approval', 'rejected', 'approved', 'published'], true)
            ? (string) $request->query('status')
            : 'pending_approval';

        $initiatedDocs = null;
        if ($tab === 'initiated') {
            $initQuery = (clone $baseInitiatedQuery)
                ->with([
                    'folder:id,name',
                    'documentType:id,name',
                    'currentVersion.createdBy' => fn ($u) => $u->withTrashed()->select('id', 'name'),
                    'approvals' => fn ($a) => $a->orderBy('step_order')->orderBy('id'),
                    'approvals.user' => fn ($u) => $u->withTrashed()->select('id', 'name'),
                ]);

            if ($statusFilter !== 'all') {
                $initQuery->where('status', $statusFilter);
            }
            if ($q !== '') {
                $initQuery->where(function ($sub) use ($q) {
                    $sub->where('title', 'like', "%{$q}%")
                        ->orWhere('document_number', 'like', "%{$q}%");
                });
            }

            $initiatedDocs = $initQuery->latest('updated_at')->paginate(15)->withQueryString();

            $initiatedDocs->getCollection()->transform(function (Document $doc) use ($user) {
                $stepsGrouped = $doc->approvals->groupBy('step_order')->sortKeys();
                $activeStep = null;
                $blockingNames = [];
                $waitingSince = null;

                if ($doc->status === 'pending_approval') {
                    foreach ($stepsGrouped as $order => $stepRows) {
                        $pendingInStep = $stepRows->where('status', 'pending');
                        if ($pendingInStep->isNotEmpty()) {
                            $activeStep = (int) $order;
                            $blockingNames = $pendingInStep->map(fn ($r) => $r->user?->name ?? 'Bilinmiyor')->values()->all();

                            $prevMax = $doc->approvals
                                ->where('step_order', '<', $order)
                                ->whereNotNull('action_date')
                                ->max('action_date');
                            $waitingSince = $prevMax ? Carbon::parse($prevMax) : ($pendingInStep->min('created_at') ?? $doc->updated_at);
                            break;
                        }
                    }
                }

                $waitingHours = $waitingSince ? max(0, (int) Carbon::parse($waitingSince)->diffInHours(now())) : 0;
                $cooldownTs = Cache::get($this->remindCacheKey($doc->id, $user->id));

                $doc->setAttribute('steps_grouped', $stepsGrouped);
                $doc->setAttribute('active_step_order', $activeStep);
                $doc->setAttribute('blocking_names', $blockingNames);
                $doc->setAttribute('waiting_hours', $waitingHours);
                $doc->setAttribute('waiting_label', $waitingSince ? $this->formatWaitingDuration($waitingHours) : null);
                $doc->setAttribute('remind_cooldown_until', $cooldownTs ? Carbon::createFromTimestamp((int) $cooldownTs) : null);

                return $doc;
            });
        }

        // 3. ONAY GEÇMİŞİM (Kendi kararlarım + vekaleten verdiklerim)
        $actedDocIds = AuditLog::where('user_id', $user->id)
            ->whereIn('event', ['document_approved', 'document_rejected'])
            ->where('auditable_type', Document::class)
            ->pluck('auditable_id')
            ->unique()
            ->all();

        $baseHistoryQuery = DocumentApproval::whereIn('status', ['approved', 'rejected'])
            ->whereHas('document')
            ->where(function ($sub) use ($user, $actedDocIds) {
                $sub->where('user_id', $user->id);
                if (!empty($actedDocIds)) {
                    $sub->orWhere(function ($proxySub) use ($actedDocIds, $user) {
                        $proxySub->whereIn('document_id', $actedDocIds)
                            ->where('comment', 'like', '%[VEKALETEN%')
                            ->where('comment', 'like', '%' . $user->name . '%');
                    });
                }
            });

        $monthlyDecisionsCount = (clone $baseHistoryQuery)
            ->where('action_date', '>=', now()->startOfMonth())
            ->count();

        $decisionFilter = in_array($request->query('decision'), ['all', 'approved', 'rejected'], true)
            ? (string) $request->query('decision')
            : 'all';

        $historyItems = null;
        if ($tab === 'history') {
            $histQuery = (clone $baseHistoryQuery)
                ->with([
                    'document.folder:id,name',
                    'document.documentType:id,name',
                    'user' => fn ($u) => $u->withTrashed()->select('id', 'name'),
                ]);

            if ($decisionFilter !== 'all') {
                $histQuery->where('status', $decisionFilter);
            }
            if ($q !== '') {
                $histQuery->whereHas('document', function ($docQ) use ($q) {
                    $docQ->where('title', 'like', "%{$q}%")
                        ->orWhere('document_number', 'like', "%{$q}%");
                });
            }

            $historyItems = $histQuery->orderByDesc('action_date')->orderByDesc('id')->paginate(20)->withQueryString();
        }

        $kpis = [
            'pending_count'           => $pendingCount,
            'overdue_count'           => $overdueCount,
            'initiated_active_count'  => $initiatedActiveCount,
            'monthly_decisions_count' => $monthlyDecisionsCount,
        ];

        return view('approvals.index', compact(
            'tab',
            'q',
            'isAdmin',
            'scopeAll',
            'statusFilter',
            'decisionFilter',
            'kpis',
            'pendingItems',
            'initiatedDocs',
            'historyItems'
        ));
    }

    /**
     * Seçili bekleyen belgeleri tek seferde toplu onaylar.
     */
    public function bulkApprove(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'document_ids'   => ['required', 'array', 'min:1', 'max:50'],
            'document_ids.*' => ['integer', 'exists:documents,id'],
        ], [
            'document_ids.required' => 'Lütfen onaylamak için en az 1 belge seçin.',
        ]);

        $userId = (int) Auth::id();
        $ip = $request->ip() ?? '0.0.0.0';
        $ua = $request->userAgent() ?? 'Unknown';
        $vaultUnlocked = app(\App\Services\VaultService::class)->isVaultUnlocked();

        $successCount = 0;
        $errors = [];

        $documents = Document::whereIn('id', $validated['document_ids'])->get();
        foreach ($documents as $doc) {
            if ($doc->requires_vault && !$vaultUnlocked) {
                $errors[] = "{$doc->document_number}: Çok Gizli belge — toplu onay için önce Kasa şifrenizi doğrulamanız gerekir.";
                continue;
            }
            try {
                $this->approvalService->approveDocument($doc, $userId, $ip, $ua);
                $successCount++;
            } catch (Exception $e) {
                $errors[] = "{$doc->document_number}: {$e->getMessage()}";
            }
        }

        if ($successCount > 0 && empty($errors)) {
            return redirect()->route('approvals.index', ['tab' => 'pending'])
                ->with('success', "{$successCount} belge başarıyla onaylandı.");
        }

        if ($successCount > 0) {
            return redirect()->route('approvals.index', ['tab' => 'pending'])
                ->with('warning', "{$successCount} belge onaylandı; " . count($errors) . ' belge atlandı: ' . implode(' | ', array_slice($errors, 0, 2)));
        }

        return redirect()->route('approvals.index', ['tab' => 'pending'])
            ->with('error', 'Seçili belgeler onaylanamadı: ' . implode(' | ', array_slice($errors, 0, 2)));
    }

    /**
     * Aktif sıradaki onaycılara (ve varsa aktif vekillerine) hatırlatma gönderir (2 saat soğuma korumalı).
     */
    public function remind(Request $request, Document $document): RedirectResponse
    {
        /** @var User $sender */
        $sender = Auth::user();

        if ($document->status !== 'pending_approval') {
            return back()->with('warning', 'Bu belge şu anda onay bekleyen durumda değil.');
        }

        // Yetki kontrolü: belgeyi yükleyen, akışı başlatan (veya bu belge kapsamındaki aktif vekilleri) ya da Admin/Super Admin
        $remindActorIds = array_merge([$sender->id], $sender->getActiveDelegatorIdsForDocument($document));
        $isUploader = $document->versions()->whereIn('created_by', $remindActorIds)->exists();
        $isStarter = AuditLog::whereIn('user_id', $remindActorIds)
            ->where('event', 'workflow_started')
            ->where('auditable_type', Document::class)
            ->where('auditable_id', $document->id)
            ->exists();
        $isAdmin = $sender->hasAnyRole(['Super Admin', 'Admin']);

        if (!$isUploader && !$isStarter && !$isAdmin) {
            abort(403, 'Bu belge için onay hatırlatması gönderme yetkiniz bulunmuyor.');
        }

        $cacheKey = $this->remindCacheKey($document->id, $sender->id);
        $cooldownTs = Cache::get($cacheKey);
        if ($cooldownTs && (int) $cooldownTs > now()->timestamp) {
            $minsLeft = max(1, (int) ceil(((int) $cooldownTs - now()->timestamp) / 60));
            return back()->with('warning', "Bu belge için yakın zamanda hatırlatma gönderildi. Tekrar gönderebilmek için {$minsLeft} dakika bekleyin.");
        }

        $minPendingStep = DocumentApproval::where('document_id', $document->id)
            ->where('status', 'pending')
            ->min('step_order');

        if ($minPendingStep === null) {
            return back()->with('info', 'Bu belgede bekleyen onay adımı bulunmuyor.');
        }

        $pendingApprovals = DocumentApproval::with('user')
            ->where('document_id', $document->id)
            ->where('step_order', $minPendingStep)
            ->where('status', 'pending')
            ->get();

        $recipients = collect();
        foreach ($pendingApprovals as $app) {
            if ($app->user && $app->user->is_active) {
                $recipients->push($app->user);
            }
            // Asıl onaycının aktif vekili varsa (Kasa belgesi ise yalnızca include_strictly_confidential=true olanlara) hatırlatma ilet
            $activeProxies = UserDelegation::with('proxy')
                ->where('delegator_id', $app->user_id)
                ->where('is_active', true)
                ->when($document->requires_vault, fn ($q) => $q->where('include_strictly_confidential', true))
                ->where('start_date', '<=', now())
                ->where('end_date', '>=', now())
                ->get();

            foreach ($activeProxies as $del) {
                if ($del->proxy && $del->proxy->is_active) {
                    $recipients->push($del->proxy);
                }
            }
        }

        $recipients = $recipients->unique('id')->values();
        if ($recipients->isEmpty()) {
            return back()->with('error', 'Hatırlatma gönderilebilecek aktif onaycı bulunamadı.');
        }

        $reminderNote = "{$sender->name}, bu belgenin onayınızı beklediğini hatırlattı.";
        $sentNames = [];
        foreach ($recipients as $recipient) {
            try {
                $recipient->notify(new WorkflowActionRequired($document, 'reminder', $reminderNote));
                $sentNames[] = $recipient->name;
            } catch (Exception $e) {
                Log::warning('Onay hatırlatma bildirimi gönderilemedi: ' . $e->getMessage(), [
                    'document_id' => $document->id,
                    'recipient_id' => $recipient->id,
                ]);
            }
        }

        // 2 saatlik soğuma süresi kaydet
        Cache::put($cacheKey, now()->addHours(2)->timestamp, now()->addHours(2));

        AuditLog::create([
            'user_id'        => $sender->id,
            'event'          => 'approval_reminder_sent',
            'auditable_type' => Document::class,
            'auditable_id'   => $document->id,
            'new_values'     => [
                'step_order' => (int) $minPendingStep,
                'recipients' => $sentNames,
            ],
            'ip_address'     => $request->ip(),
            'user_agent'     => $request->userAgent(),
        ]);

        return back()->with('success', 'Onay hatırlatması gönderildi: ' . implode(', ', $sentNames));
    }

    protected function remindCacheKey(int $documentId, int $userId): string
    {
        return "dms_approval_remind_{$documentId}_{$userId}";
    }

    protected function formatWaitingDuration(int $hours): string
    {
        if ($hours < 1) {
            return 'Az önce geldi';
        }
        if ($hours < 24) {
            return "{$hours} saattir bekliyor";
        }
        $days = (int) floor($hours / 24);
        return "{$days} gündür bekliyor";
    }
}
