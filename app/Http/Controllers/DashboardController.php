<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\DashboardService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class DashboardController extends Controller
{
    /**
     * @var DashboardService
     */
    protected DashboardService $dashboardService;

    /**
     * Bağımlılık Enjeksiyonu (Dependency Injection)
     */
    public function __construct(DashboardService $dashboardService)
    {
        $this->dashboardService = $dashboardService;
    }

    /**
     * Dashboard ana sayfasını yükler
     */
    public function index(Request $request)
    {
        /** @var User $user */
        $user = Auth::user();

        // 1. KYS/SSO VIP INTERCEPTOR (Yönetim Kurulu Yönlendirmesi)
        if ($user->hasRole('Yönetim Kurulu')) {
            return redirect()->route('executive.cockpit');
        }

        // 2. STANDART GÜVENLİK KALKANI
        if (!$user->hasRole('Super Admin') && !$user->can('menu.dashboard')) {
            abort(403, 'Ana sayfayı görüntüleme yetkiniz bulunmuyor.');
        }

        // Favori arama (AJAX kontrolünü en başta yaparak gereksiz DB sorgularından kaçınıyoruz)
        $keyword = $request->input('fav_search');

        if ($request->ajax()) {
            $favoriteDocuments = $this->dashboardService->getFavoriteDocuments($user, $keyword);
            return view('dashboard.partials.favorites-list', compact('favoriteDocuments', 'keyword'))->render();
        }

        // Vekalet verilen kullanıcıların ID'lerini topla
        $proxyForIds = $user->getActiveDelegatorIds() ?? [];
        $allIdsToCheck = array_merge([$user->id], $proxyForIds);

        // Servisten verileri çekiyoruz (Tüm belge sorguları authorizedForUser kapsamındadır)
        $pendingApprovals = $this->dashboardService->getPendingApprovals($allIdsToCheck, $user);
        $pendingPhysicalReceipts = $this->dashboardService->getPendingPhysicalReceipts($user->id);
        $pendingAcknowledgments = $this->dashboardService->getPendingAcknowledgments($user->id, 8);
        $totalPendingAcknowledgments = $this->dashboardService->getPendingAcknowledgmentsCount($user->id);
        $lockedDocuments = $this->dashboardService->getLockedDocuments($user->id);
        $authorizedLockedDocuments = $this->dashboardService->getAuthorizedLockedDocuments($user);
        $recentUploads = $this->dashboardService->getRecentUploads($user->id);
        $recentPublishedOrRevised = $this->dashboardService->getRecentPublishedOrRevisedDocuments($user);
        $expiringDocuments = $this->dashboardService->getExpiringDocuments($user);
        $reviewDueDocuments = $this->dashboardService->getReviewDueDocuments($user);
        $departmentDistribution = $this->dashboardService->getDepartmentDistribution($user);
        $stats = $this->dashboardService->getQuickStats($user);
        $favoriteDocuments = $this->dashboardService->getFavoriteDocuments($user, $keyword);

        // Ana View'ı döndür
        return view('dashboard', [
            // Görevler
            'displayPendingApprovals' => $pendingApprovals->take(6),
            'displayPhysicalReceipts' => $pendingPhysicalReceipts->take(5),
            'totalApprovalPhysicalTasks' => $pendingApprovals->count() + $pendingPhysicalReceipts->count(),
            'pendingAcknowledgments' => $pendingAcknowledgments,
            'totalPendingAcknowledgments' => $totalPendingAcknowledgments,
            'totalPendingTasks' => $pendingApprovals->count() + $pendingPhysicalReceipts->count() + $totalPendingAcknowledgments,

            // Listeler (Faz 4 Kurumsal Yönetim Widget'ları)
            'myLockedDocuments' => $lockedDocuments->take(5),
            'totalLockedCount' => $lockedDocuments->count(),
            'authorizedLockedDocuments' => $authorizedLockedDocuments,
            'myRecentUploads' => $recentUploads,
            'recentPublishedOrRevised' => $recentPublishedOrRevised,
            'expiringDocuments' => $expiringDocuments,
            'reviewDueDocuments' => $reviewDueDocuments,
            'departmentDistribution' => $departmentDistribution,

            // İstatistikler
            'totalAccessible' => $stats['accessible'],
            'totalArchived' => $stats['archived'],
            'myDrafts' => $stats['drafts'],

            // Diğer
            'currentDate' => Carbon::now()->translatedFormat('d F Y, l'),
            'favoriteDocuments' => $favoriteDocuments,
            'keyword' => $keyword,
        ]);
    }
}
