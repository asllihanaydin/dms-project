<?php

namespace App\Services;

use App\Models\Department;
use App\Models\Document;
use App\Models\DocumentApproval;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class DashboardService
{
    /**
     * Kullanıcının ve vekalet ettiklerinin bekleyen onay/kontrol işlemlerini getirir (N+1 Sorgusuz)
     */
    public function getPendingApprovals(array $userIds, ?User $actingUser = null): Collection
    {
        $vaultDelegatorIds = $actingUser ? $actingUser->getActiveVaultDelegatorIds() : [];

        $allPending = DocumentApproval::with(['document.currentVersion.createdBy', 'document.approvals', 'user'])
            ->whereIn('user_id', $userIds)
            ->where('status', 'pending')
            ->whereHas('document', function ($query) {
                $query->whereNotIn('status', ['archived', 'rejected']);
            })
            ->get();

        // Sadece sırası gelmiş ve vekalet kasa kapsamına uygun olanları bellek içi filtrele
        return $allPending->filter(function ($approval) use ($actingUser, $vaultDelegatorIds) {
            if (!$approval->document) {
                return false;
            }
            if (
                $actingUser !== null
                && (int) $approval->user_id !== (int) $actingUser->id
                && $approval->document->requires_vault
                && !in_array((int) $approval->user_id, $vaultDelegatorIds, true)
            ) {
                return false;
            }
            return $approval->document->approvals
                ->where('step_order', '<', $approval->step_order)
                ->where('status', '!=', 'approved')
                ->isEmpty();
        });
    }

    /**
     * Yan menü rozeti için hafifletilmiş bekleyen onay (vekaletler dahil, kasa kalkanlı) sayacı.
     */
    public function getActionablePendingApprovalCount(User $user): int
    {
        $userIds = array_values(array_unique(array_merge([$user->id], $user->getActiveDelegatorIds() ?? [])));
        $vaultDelegatorIds = $user->getActiveVaultDelegatorIds();

        $pending = DocumentApproval::select(['id', 'document_id', 'user_id', 'step_order'])
            ->with(['document' => fn ($q) => $q->select(['id', 'status', 'privacy_level'])->with('approvals:id,document_id,step_order,status')])
            ->whereIn('user_id', $userIds)
            ->where('status', 'pending')
            ->whereHas('document', fn ($q) => $q->whereNotIn('status', ['archived', 'rejected']))
            ->get();

        return $pending->filter(function (DocumentApproval $approval) use ($user, $vaultDelegatorIds) {
            if (!$approval->document) {
                return false;
            }
            if (
                (int) $approval->user_id !== (int) $user->id
                && $approval->document->requires_vault
                && !in_array((int) $approval->user_id, $vaultDelegatorIds, true)
            ) {
                return false;
            }
            return $approval->document->approvals
                ->where('step_order', '<', $approval->step_order)
                ->where('status', '!=', 'approved')
                ->isEmpty();
        })->count();
    }

    /**
     * Kullanıcıya teslim edilecek ıslak imzalı belgeleri getirir
     */
    public function getPendingPhysicalReceipts(int $userId): Collection
    {
        return Document::with('currentVersion')
            ->where('delivered_to_user_id', $userId)
            ->where('physical_receipt_status', 'pending')
            ->get();
    }

    /**
     * Kullanıcının "Okudum, Anladım" onayı bekleyen Tebliğ / Politika belgelerini getirir.
     */
    public function getPendingAcknowledgments(int $userId, int $limit = 8): Collection
    {
        return app(DocumentAcknowledgmentService::class)->getPendingForUser($userId, $limit);
    }

    public function getPendingAcknowledgmentsCount(int $userId): int
    {
        return app(DocumentAcknowledgmentService::class)->getPendingCountForUser($userId);
    }

    /**
     * Kullanıcı tarafından kilitlenmiş (Checkout) belgeleri getirir
     */
    public function getLockedDocuments(int $userId): Collection
    {
        return Document::with(['currentVersion', 'lockedBy'])
            ->where('is_locked', true)
            ->where('locked_by', $userId)
            ->orderByDesc('locked_at')
            ->get();
    }

    /**
     * Kullanıcının yetki kapsamındaki (authorizedForUser) şu an kilitli olan tüm belgeleri getirir
     */
    public function getAuthorizedLockedDocuments(User $user): Collection
    {
        return Document::authorizedForUser($user)
            ->with(['currentVersion', 'lockedBy', 'documentType'])
            ->where('is_locked', true)
            ->orderByDesc('locked_at')
            ->take(8)
            ->get();
    }

    /**
     * Kullanıcının sisteme yüklediği son 5 belgeyi getirir (yetki kapsamıyla korunmuş)
     */
    public function getRecentUploads(int $userId): Collection
    {
        return Document::with(['currentVersion', 'documentType'])
            ->whereHas('versions', function ($q) use ($userId) {
                $q->where('created_by', $userId);
            })
            ->orderBy('created_at', 'desc')
            ->take(5)
            ->get();
    }

    /**
     * Kullanıcının yetki kapsamındaki son yayınlanan veya revize edilen belgeleri getirir
     */
    public function getRecentPublishedOrRevisedDocuments(User $user): Collection
    {
        return Document::authorizedForUser($user)
            ->with(['currentVersion.createdBy', 'documentType', 'relatedDepartment'])
            ->orderByDesc('updated_at')
            ->take(6)
            ->get();
    }

    /**
     * Geçerlilik süresi (expire_at) yaklaşan belgeleri yetkiye göre (authorizedForUser) filtreleyip getirir
     */
    public function getExpiringDocuments(User $user): Collection
    {
        $today = Carbon::today();
        $thirtyDaysLater = Carbon::today()->addDays(30);

        return Document::authorizedForUser($user)
            ->with(['currentVersion', 'documentType'])
            ->whereNotNull('expire_at')
            ->whereDate('expire_at', '>=', $today)
            ->whereDate('expire_at', '<=', $thirtyDaysLater)
            ->whereNotIn('status', ['archived', 'rejected'])
            ->orderBy('expire_at', 'asc')
            ->take(7)
            ->get();
    }

    /**
     * Periyodik gözden geçirme tarihi (review_at) yaklaşan veya geçmiş belgeleri yetkiye göre getirir
     */
    public function getReviewDueDocuments(User $user): Collection
    {
        $thresholdDate = Carbon::today()->addDays(30);

        return Document::authorizedForUser($user)
            ->with(['currentVersion.createdBy', 'documentType', 'relatedDepartment'])
            ->whereNotNull('review_at')
            ->whereDate('review_at', '<=', $thresholdDate)
            ->whereNotIn('status', ['archived', 'rejected'])
            ->orderBy('review_at', 'asc')
            ->take(8)
            ->get();
    }

    /**
     * Kullanıcının yetki kapsamındaki belgelerin departman bazlı dağılım özetini getirir
     */
    public function getDepartmentDistribution(User $user): Collection
    {
        $rows = Document::authorizedForUser($user)
            ->select('related_department_id', DB::raw('COUNT(*) as total'))
            ->groupBy('related_department_id')
            ->orderByDesc('total')
            ->get();

        $deptIds = $rows->pluck('related_department_id')->filter()->unique()->values()->all();
        $deptNames = Department::whereIn('id', $deptIds)->pluck('name', 'id');

        $totalDocs = max(1, (int) $rows->sum('total'));

        return $rows->map(function ($row) use ($deptNames, $totalDocs) {
            $deptId = $row->related_department_id;
            $name = $deptId ? ($deptNames[$deptId] ?? 'Diğer Departman') : 'Genel (Tüm Şirket)';
            $count = (int) $row->total;

            return (object) [
                'department_id' => $deptId,
                'name' => $name,
                'count' => $count,
                'percentage' => round(($count / $totalDocs) * 100, 1),
            ];
        });
    }

    /**
     * Dashboard üstündeki özet sayıları (Card) tekil/optimize sorgularla hesaplar
     */
    public function getQuickStats(User $user): array
    {
        $counts = Document::authorizedForUser($user)
            ->selectRaw("COUNT(*) as total_accessible, SUM(CASE WHEN status = 'archived' THEN 1 ELSE 0 END) as total_archived")
            ->first();

        return [
            'accessible' => (int) ($counts->total_accessible ?? 0),
            'archived' => (int) ($counts->total_archived ?? 0),
            'drafts' => Document::authorizedForUser($user)
                ->whereHas('versions', function ($q) use ($user) {
                    $q->where('created_by', $user->id);
                })
                ->whereIn('status', ['draft', 'rejected'])
                ->count(),
        ];
    }

    /**
     * Kullanıcının favorilerini (arama filtresiyle birlikte) SQL seviyesinde yetki kontrolünden geçirerek getirir
     */
    public function getFavoriteDocuments(User $user, ?string $keyword): Collection
    {
        return $user->favorites()
            ->with(['documentType', 'currentVersion.createdBy', 'folder'])
            ->authorizedForUser($user)
            ->searchInFavorites($keyword)
            ->latest('document_user_favorites.created_at')
            ->get();
    }
}
