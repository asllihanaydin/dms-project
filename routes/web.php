<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Auth;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FolderController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\DocumentApprovalController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PermissionSettingsController;
use App\Http\Controllers\SystemSettingsController;
use App\Http\Controllers\MailSettingsController;
use App\Http\Controllers\LanguageController;
use App\Http\Controllers\FavoriteController;
use App\Http\Controllers\FolderPermissionController;
use App\Http\Controllers\SudoController;
use App\Http\Controllers\DocumentPermissionController;
use App\Http\Controllers\DelegationController;
use App\Http\Controllers\ReportEngineController;
use App\Http\Controllers\Auth\PasswordResetController;
use Illuminate\Support\Facades\Http;
use App\Http\Controllers\SsoController;
use App\Http\Controllers\UserSyncController;

// Sadece Super Adminlerin erişebileceği Kara Kutu Rotası
Route::middleware(['auth', 'role:Super Admin'])->group(function () {
    if (app()->isLocal()) {
        Route::get('/debug-google-models', function () {
            $apiKey = config('ai.providers.google.api_key');

            $response = Illuminate\Support\Facades\Http::withOptions([
                'verify' => !app()->isLocal()
            ])->get("https://generativelanguage.googleapis.com/v1/models?key={$apiKey}");

            return $response->json();
        });
    }

    Route::get('/system-logs', [\App\Http\Controllers\SystemLogController::class, 'index'])->name('system.logs.index');
    Route::get('/system-logs/export', [\App\Http\Controllers\SystemLogController::class, 'export'])->name('system.logs.export');
    // Ana Ekran Rotası
    Route::get('/settings/user-permissions-explorer', [\App\Http\Controllers\Settings\UserPermissionExplorerController::class, 'index'])
        ->name('settings.permissions.explorer');

    // AJAX Veri Çekme Rotası
    Route::get('/settings/users/{user}/permission-details', [\App\Http\Controllers\Settings\UserPermissionExplorerController::class, 'getUserDetails'])
        ->name('settings.users.permission_details');

    // MYS Senkronizasyon Rotası
    Route::post('/users/sync-from-mys', [UserSyncController::class, 'syncFromMys'])->name('users.sync_mys');
    Route::post('/settings/permissions/sync-departments', [UserSyncController::class, 'syncDepartmentsOnly'])->name('settings.departments.sync');
});

// ==========================================================================
// 1. ZİYARETÇİ & SİSTEM GİRİŞ ROTALARI (GUEST)
// ==========================================================================

// KYS'nin atacağı her türlü (GET/POST/OPTIONS) isteği yakalayan "Sünger" Rota
Route::any('/', function (\Illuminate\Http\Request $request) {
    if (Auth::check()) {
        if (Auth::user()->hasRole('Yönetim Kurulu')) {
            return redirect()->route('executive.cockpit');
        }
        return redirect()->route('dashboard');
    }

    // KYS ekibi buraya POST ile token/veri gönderiyorsa, 
    // bu verileri alıp sso.login rotasına GET parametresi olarak fırlatıyoruz!
    if ($request->isMethod('post') || $request->all()) {
        return redirect()->route('sso.login', $request->all());
    }

    // Normal gelenleri login'e yolla
    return redirect()->route('login');
});

Route::get('/language/{locale}', [LanguageController::class, 'switch'])->name('language.switch');

if (app()->environment('local')) {
    // LOKAL ORTAM
    Route::get('/login', [AuthController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.post')->middleware('throttle:10,1');

    Route::get('forgot-password', [PasswordResetController::class, 'showLinkRequestForm'])->name('password.request');
    Route::post('forgot-password', [PasswordResetController::class, 'sendResetLinkEmail'])->name('password.email');
    Route::get('reset-password/{token}', [PasswordResetController::class, 'showResetForm'])->name('password.reset');
    Route::post('reset-password', [PasswordResetController::class, 'reset'])->name('password.update');
} else {
    // CANLI ORTAM (Production)
    Route::any('/login', function (\Illuminate\Http\Request $request) {
        if (Auth::check()) {
            return redirect()->route('dashboard');
        }

        // KYS /login adresine POST atarsa, yine veriyi alıp SSO'ya yönlendir
        if ($request->isMethod('post')) {
            return redirect()->route('sso.login', $request->all());
        }

        return redirect('https://kys.koksan.com/merkezi_yonetim_sistemi');
    })->name('login');
}

// DMS SSO İÇİN YENİ ROTALAR (Dokunmadık)
Route::controller(\App\Http\Controllers\Auth\SsoController::class)->prefix('sso')->name('sso.')->group(function () {
    Route::get('/login', 'login')->name('login');
    Route::get('/basvuru', 'basvuruFormu')->name('basvuru_formu');
    Route::post('/basvuru', 'basvuruKaydet')->name('basvuru_kaydet');
    Route::get('/onay-bekliyor', 'onayBekliyor')->name('onay_bekliyor');
});
// ==========================================================================


// ==========================================================================
// 2. OTURUM AÇMIŞ KULLANICI ROTALARI (AUTH)
// ==========================================================================
Route::middleware(['auth'])->group(function () {

    // Güvenli Belge İndirme Rotası
    Route::get('/tasks/attachments/{attachment}/download', [\App\Http\Controllers\TaskController::class, 'downloadAttachment'])
        ->name('tasks.attachments.download')
        ->middleware('auth');

    Route::get('/notifications/{id}/read', [App\Http\Controllers\ProfileController::class, 'readAndRedirect'])->name('notifications.read');

    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    // YENİ: Dashboard'a Menü Kalkanı eklendi
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::post('/assistant/chat', [\App\Http\Controllers\AssistantController::class, 'chat'])->name('assistant.chat');

    // --- AKILLI ASİSTAN (BOT) YÖNETİMİ ---
    Route::middleware(['role:Super Admin|Admin', 'can:menu.settings'])->prefix('settings')->name('settings.')->group(function () {
        Route::get('/intents', [\App\Http\Controllers\BotIntentController::class, 'index'])->name('intents.index');
        Route::post('/intents', [\App\Http\Controllers\BotIntentController::class, 'store'])->name('intents.store');
        Route::delete('/intents/{intent}', [\App\Http\Controllers\BotIntentController::class, 'destroy'])->name('intents.destroy');
    });

    // YENİ: Analitik sayfasına Menü Kalkanı eklendi
    Route::get('/analytics', [\App\Http\Controllers\AnalyticsController::class, 'index'])->name('analytics.index')->middleware('can:menu.analytics');
    Route::post('/analytics/generate', [\App\Http\Controllers\AnalyticsController::class, 'getChartData'])->name('analytics.generate')->middleware('can:menu.analytics');

    // --- KULLANICI & PROFİL YÖNETİMİ ---
    Route::prefix('profile')->name('profile.')->group(function () {
        Route::get('/', function () {
            // redirect()->away() dış linklere güvenli ve hızlı yönlendirme (302) yapar
            return redirect()->away('https://kys.koksan.com/merkezi_yonetim_sistemi/profile');
        })->name('edit');
        Route::post('/', [ProfileController::class, 'update'])->name('update');
        Route::get('/show/{id?}', [ProfileController::class, 'show'])->name('show');
        Route::get('/vault-security', [ProfileController::class, 'edit'])->name('vault.security');
        Route::put('/vault-password', [ProfileController::class, 'updateVaultPassword'])->name('vault-password.update');
        Route::post('/vault-password/send-code', [ProfileController::class, 'sendVaultResetCode'])
            ->name('vault-password.send-code')
            ->middleware('throttle:3,5');
        Route::post('/vault-password/reset-with-code', [ProfileController::class, 'resetVaultPasswordWithCode'])
            ->name('vault-password.reset-with-code')
            ->middleware('throttle:10,5');
        Route::delete('/vault-password', [ProfileController::class, 'resetVaultPassword'])->name('vault-password.destroy');

        Route::get('/notifications', [ProfileController::class, 'notificationSettings'])->name('notifications');
        Route::post('/notifications', [ProfileController::class, 'updateNotificationSettings'])->name('notifications.update');

        Route::get('/delegations', [DelegationController::class, 'index'])->name('delegations');
        Route::post('/delegations', [DelegationController::class, 'store'])->name('delegations.store');
        Route::delete('/delegations/{delegation}', [DelegationController::class, 'destroy'])->name('delegations.destroy');
    });

    // --- BİLDİRİMLER ---
    Route::prefix('notifications')->name('notifications.')->group(function () {
        Route::post('/mark-all-read', [ProfileController::class, 'markAllNotificationsRead'])->name('mark-all-read');
        Route::post('/clear-all', [ProfileController::class, 'clearAllNotifications'])->name('clear-all');
        Route::delete('/{id}/delete', [ProfileController::class, 'deleteNotification'])->name('destroy');
        Route::get('/history', [ProfileController::class, 'notificationsHistory'])->name('history');
        Route::get('/check', [ProfileController::class, 'checkUnreadNotifications'])->name('check');
    });

    // --- KLASÖRLER (FOLDERS) ---
    // YENİ: Folders resource rotasına Menü Kalkanı eklendi
    Route::resource('folders', FolderController::class)->except(['create'])->middleware('can:menu.folders');
    // Klasör Dış Paylaşım (Bilgilendirmede Bulun — Klasör ve Tüm Alt Ağacı)
    Route::post('/folders/{folder}/share', [FolderController::class, 'shareExternal'])->name('folders.share');
    // Klasör İçi Özel ACL (Normal Kullanıcılar için, Policy ile korunur)
    Route::post('/folders/{folder}/permissions', [FolderPermissionController::class, 'store'])->name('folders.permissions.store');
    Route::delete('/folders/{folder}/permissions/{user}', [FolderPermissionController::class, 'destroy'])->name('folders.permissions.destroy');

    // --- KİŞİSEL ÇALIŞMA MASASI (SABİTLENEN KLASÖRLER & SON BAKTIKLARIM) ---
    Route::post('/workspace/folders/{folder}/pin', [\App\Http\Controllers\UserWorkspaceController::class, 'togglePinFolder'])->name('workspace.folders.pin');
    Route::delete('/workspace/recent', [\App\Http\Controllers\UserWorkspaceController::class, 'clearRecent'])->name('workspace.recent.clear');

    // --- FAVORİLER ---
    Route::get('/favorites/sidebar', [FavoriteController::class, 'sidebar'])->name('favorites.sidebar');

    // --- FAZ 4: KAYITLI FİLTRELER (SAVED FILTERS) ---
    Route::post('/saved-filters', [\App\Http\Controllers\SavedFilterController::class, 'store'])->name('saved-filters.store');
    Route::delete('/saved-filters/{savedFilter}', [\App\Http\Controllers\SavedFilterController::class, 'destroy'])->name('saved-filters.destroy');

    // --- FAZ 4: ÇÖP KUTUSU (RECYCLE BIN / TRASH) ---
    Route::get('/trash', [\App\Http\Controllers\TrashController::class, 'index'])->name('trash.index');
    Route::post('/trash/bulk/restore', [\App\Http\Controllers\TrashController::class, 'bulkRestore'])->name('trash.bulk.restore');
    Route::delete('/trash/bulk/force', [\App\Http\Controllers\TrashController::class, 'bulkForceDelete'])->name('trash.bulk.force-delete');
    Route::post('/trash/{type}/{id}/restore', [\App\Http\Controllers\TrashController::class, 'restore'])->name('trash.restore');
    Route::delete('/trash/{type}/{id}/force', [\App\Http\Controllers\TrashController::class, 'forceDelete'])->name('trash.force-delete');

    // --- API DİNAMİK FORM ALANLARI, PERSONEL ARAMA & GLOBAL HIZLI ARAMA (CTRL+K) ---
    Route::get('/api/document-types/{id}/fields', [DocumentController::class, 'getCustomFields'])->name('api.document-types.fields');
    Route::get('/api/employees/search', [DocumentController::class, 'searchEmployees'])->name('api.employees.search')->middleware('throttle:60,1');
    Route::get('/api/quick-search', [\App\Http\Controllers\QuickSearchController::class, 'search'])->name('api.quick-search');

    // --- RAPORLAR ---
    // YENİ: Raporlar sayfasına Menü Kalkanı eklendi
    Route::get('/reports', [ReportEngineController::class, 'index'])->name('reports.index')->middleware('can:menu.reports');
    Route::post('/reports/store', [ReportEngineController::class, 'store'])->name('reports.store');
    Route::patch('/reports/{report}/toggle', [ReportEngineController::class, 'toggle'])->name('reports.toggle');
    Route::post('/reports/{report}/run-now', [ReportEngineController::class, 'runNow'])->name('reports.run-now');
    Route::get('/reports/{report}/download', [ReportEngineController::class, 'download'])->name('reports.download');
    Route::delete('/reports/{report}', [ReportEngineController::class, 'destroy'])->name('reports.destroy');

    // ---  FİZİKSEL EVRAK YÖNETİMİ ---
    Route::post('/documents/{document}/physical', [\App\Http\Controllers\DocumentPhysicalController::class, 'store'])->name('physical.store');
    Route::put('/physical-movements/{movement}', [\App\Http\Controllers\DocumentPhysicalController::class, 'update'])->name('physical.update');

    // --- DIŞ PAYLAŞIM KONTROL MERKEZİ ---
    Route::prefix('external-shares')->name('external-shares.')->group(function () {
        Route::get('/', [\App\Http\Controllers\ExternalShareController::class, 'index'])->name('index')->middleware('can:menu.documents');
        Route::post('/{share}/revoke', [\App\Http\Controllers\ExternalShareController::class, 'revoke'])->name('revoke');
        Route::post('/{share}/reactivate', [\App\Http\Controllers\ExternalShareController::class, 'reactivate'])->name('reactivate');
        Route::post('/{share}/reveal-pin', [\App\Http\Controllers\ExternalShareController::class, 'revealPin'])->name('reveal-pin');
        Route::post('/{share}/regenerate-pin', [\App\Http\Controllers\ExternalShareController::class, 'regeneratePin'])->name('regenerate-pin');
        Route::patch('/{share}', [\App\Http\Controllers\ExternalShareController::class, 'update'])->name('update');
    });

    // --- DIŞ PAYDAŞTAN BELGE TALEP MERKEZİ (INBOUND UPLOAD REQUESTS) ---
    Route::prefix('external-requests')->name('external-requests.')->middleware('can:menu.documents')->group(function () {
        Route::get('/', [\App\Http\Controllers\ExternalDocumentRequestController::class, 'index'])->name('index');
        Route::post('/', [\App\Http\Controllers\ExternalDocumentRequestController::class, 'store'])->name('store');
        Route::post('/{externalRequest}/revoke', [\App\Http\Controllers\ExternalDocumentRequestController::class, 'revoke'])->name('revoke');
        Route::post('/{externalRequest}/reactivate', [\App\Http\Controllers\ExternalDocumentRequestController::class, 'reactivate'])->name('reactivate');
        Route::post('/{externalRequest}/reveal-pin', [\App\Http\Controllers\ExternalDocumentRequestController::class, 'revealPin'])->name('reveal-pin');
        Route::post('/{externalRequest}/regenerate-pin', [\App\Http\Controllers\ExternalDocumentRequestController::class, 'regeneratePin'])->name('regenerate-pin');
    });

    // --- MERKEZİ ONAY KUTUSU (APPROVAL CENTER) ---
    Route::prefix('approvals')->name('approvals.')->group(function () {
        Route::get('/', [\App\Http\Controllers\ApprovalCenterController::class, 'index'])->name('index');
        Route::post('/bulk-approve', [\App\Http\Controllers\ApprovalCenterController::class, 'bulkApprove'])->name('bulk-approve');
        Route::post('/{document}/remind', [\App\Http\Controllers\ApprovalCenterController::class, 'remind'])->name('remind');
    });

    // --- DOKÜMAN YÖNETİMİ ---
    Route::prefix('documents')->name('documents.')->group(function () {
        // YENİ: Sadece documents.index sayfasına Menü Kalkanı eklendi (Direkt link erişimlerini bozmamak için)
        Route::get('/', [DocumentController::class, 'index'])->name('index')->middleware('can:menu.documents');
        Route::get('/create', [DocumentController::class, 'create'])->name('create');
        Route::post('/', [DocumentController::class, 'store'])->name('store');

        // --- FAZ 2: iLovePDF Tarzı Toplu Yükleme ve Akıllı Revizyon Merkezi Rotaları ---
        Route::get('/batch', [DocumentController::class, 'create'])->name('batch.index');
        Route::post('/batch/analyze', [\App\Http\Controllers\DocumentBatchController::class, 'analyze'])->name('batch.analyze');
        Route::post('/batch/check-duplicates', [\App\Http\Controllers\DocumentBatchController::class, 'checkDuplicates'])->name('batch.check-duplicates');
        Route::get('/batch/search-targets', [\App\Http\Controllers\DocumentBatchController::class, 'searchTargets'])->name('batch.search-targets');
        Route::post('/batch/upload-item', [\App\Http\Controllers\DocumentBatchController::class, 'uploadItem'])->name('batch.upload-item');

        // --- TOPLU SEÇİM İŞLEMLERİ (ZIP İNDİRME, TEK PDF BİRLEŞTİRME, TAŞIMA, ETİKET, ARŞİV, SİL) ---
        Route::get('/bulk/download-zip', fn () => redirect()->route('documents.index')->with('info', 'Toplu ZIP indirme işlemi için Tüm Belgeler veya Klasör ekranından kutucuklarla belge seçip "ZIP İndir" butonuna tıklayın.'));
        Route::post('/bulk/download-zip', [\App\Http\Controllers\DocumentBulkActionController::class, 'downloadZip'])->name('bulk.download-zip');
        Route::get('/bulk/merge-pdf', fn () => redirect()->route('documents.index')->with('info', 'Tek PDF birleştirme işlemi için Tüm Belgeler veya Klasör ekranından kutucuklarla belge seçip "Tek PDF Birleştir" butonuna tıklayın.'));
        Route::post('/bulk/merge-pdf', [\App\Http\Controllers\DocumentBulkActionController::class, 'mergePdf'])->name('bulk.merge-pdf');
        Route::post('/bulk/move', [\App\Http\Controllers\DocumentBulkActionController::class, 'move'])->name('bulk.move');
        Route::post('/bulk/tags', [\App\Http\Controllers\DocumentBulkActionController::class, 'addTags'])->name('bulk.tags');
        Route::post('/bulk/archive', [\App\Http\Controllers\DocumentBulkActionController::class, 'archive'])->name('bulk.archive');
        Route::post('/bulk/delete', [\App\Http\Controllers\DocumentBulkActionController::class, 'destroy'])->name('bulk.delete');

        // --- KURUMSAL BELGE VE SÖZLEŞME TAKVİMİ ---
        Route::get('/calendar', [\App\Http\Controllers\DocumentCalendarController::class, 'index'])
            ->name('calendar')
            ->middleware('can:menu.documents');
        Route::get('/calendar/export-ics', [\App\Http\Controllers\DocumentCalendarController::class, 'exportIcs'])
            ->name('calendar.export-ics')
            ->middleware('can:menu.documents');

        // --- FİLTRELENMİŞ BELGE LİSTESİ EXCEL/CSV AKTARIMI ---
        Route::get('/export-csv', [DocumentController::class, 'exportCsv'])
            ->name('export-csv')
            ->middleware('can:menu.documents');

        // --- ISO 10013:2021 DOKÜMAN ANA LİSTESİ (MASTER DOCUMENT LIST) & DENETİM PAKETİ ---
        Route::get('/master-list', [\App\Http\Controllers\Iso10013Controller::class, 'masterList'])
            ->name('master-list')
            ->middleware('can:menu.documents');
        Route::get('/master-list/export', [\App\Http\Controllers\Iso10013Controller::class, 'exportMasterList'])
            ->name('master-list.export')
            ->middleware('can:menu.documents');
        Route::get('/master-list/audit-pack', [\App\Http\Controllers\Iso10013Controller::class, 'downloadAuditPack'])
            ->name('master-list.audit-pack')
            ->middleware('can:menu.documents');

        Route::get('/{document}/edit', [DocumentController::class, 'edit'])->name('edit');
        Route::put('/{document}', [DocumentController::class, 'update'])->name('update');
        Route::delete('/{document}', [DocumentController::class, 'destroy'])->name('destroy');
        Route::patch('/{document}/move', [DocumentController::class, 'move'])->name('move');
        Route::get('/{document}/compare/{version}', [DocumentController::class, 'compareVersions'])->name('compare')->middleware('sensitive');
        Route::post('/{document}/iso10013-check', [\App\Http\Controllers\Iso10013Controller::class, 'checkDocument'])->name('iso10013.check')->middleware('sensitive');
        Route::get('/{document}/iso10013-report', [\App\Http\Controllers\Iso10013Controller::class, 'downloadDocumentReport'])->name('iso10013.report')->middleware('sensitive');
        Route::post('/{document}/iso10013-review-confirm', [\App\Http\Controllers\Iso10013Controller::class, 'confirmReviewedNoChange'])->name('iso10013.review-confirm')->middleware('sensitive');
        Route::post('/{document}/acknowledge', [\App\Http\Controllers\Iso10013Controller::class, 'acknowledgeDocument'])->name('acknowledge')->middleware('sensitive');
        Route::post('/{document}/acknowledge-remind', [\App\Http\Controllers\Iso10013Controller::class, 'remindUnacknowledged'])->name('acknowledge.remind')->middleware('sensitive');
        Route::post('/{document}/acknowledgment-campaign', [\App\Http\Controllers\Iso10013Controller::class, 'saveAcknowledgmentCampaign'])->name('acknowledge.campaign')->middleware('sensitive');
        Route::get('/{document}/acknowledgment-report', [\App\Http\Controllers\Iso10013Controller::class, 'exportAcknowledgmentReport'])->name('acknowledge.report')->middleware('sensitive');

        // Versiyon Yönetimi (Update / Delete / ISO 9001 Rollback)
        Route::put('/{document}/versions/{version}', [DocumentController::class, 'updateVersion'])->name('versions.update');
        Route::delete('/{document}/versions/{version}', [DocumentController::class, 'destroyVersion'])->name('versions.destroy');
        Route::post('/{document}/versions/{version}/rollback', [DocumentController::class, 'rollbackVersion'])->name('versions.rollback');

        // --- EK BELGELER (ATTACHMENTS) VE VERSİYON YÖNETİMİ ---
        Route::post('/{document}/attachments', [\App\Http\Controllers\DocumentAttachmentController::class, 'store'])->name('document-attachments.store');
        Route::put('/document-attachments/{attachment}', [\App\Http\Controllers\DocumentAttachmentController::class, 'update'])->name('document-attachments.update');
        Route::delete('/document-attachments/{attachment}', [\App\Http\Controllers\DocumentAttachmentController::class, 'destroy'])->name('document-attachments.destroy');
        Route::post('/document-attachments/{attachment}/checkin', [\App\Http\Controllers\DocumentAttachmentController::class, 'checkin'])->name('document-attachments.checkin');
        Route::get('/document-attachments/{attachment}/download', [\App\Http\Controllers\DocumentAttachmentController::class, 'download'])->name('document-attachments.download')->middleware('sensitive');
        Route::put('/document-attachments/versions/{version}', [\App\Http\Controllers\DocumentAttachmentController::class, 'updateVersion'])->name('document-attachments.versions.update');
        Route::delete('/document-attachments/versions/{version}', [\App\Http\Controllers\DocumentAttachmentController::class, 'destroyVersion'])->name('document-attachments.versions.destroy');

        // Çok Gizli Kasa (Vault)
        Route::get('/{document}/vault', [SudoController::class, 'showVault'])->name('vault');
        Route::post('/{document}/vault', [SudoController::class, 'unlockVault'])->name('vault.unlock')->middleware('throttle:5,1');

        // Versiyonlama ve Kilitleme
        Route::post('/{document}/checkout', [DocumentController::class, 'checkout'])->name('checkout');
        Route::post('/{document}/checkin', [DocumentController::class, 'checkin'])->name('checkin');
        Route::post('/{document}/force-unlock', [DocumentController::class, 'forceUnlock'])->name('force-unlock');

        // İş Akışı, Onay, Yayınlama ve Arşivleme (Obsolete)
        Route::post('/{document}/start-workflow', [DocumentApprovalController::class, 'start'])->name('workflow.start');
        Route::post('/{document}/approve', [DocumentApprovalController::class, 'approve'])->name('approve');
        Route::post('/{document}/reject', [DocumentApprovalController::class, 'reject'])->name('reject');
        Route::post('/{document}/publish', [DocumentApprovalController::class, 'publish'])->name('publish');
        Route::post('/{document}/archive', [DocumentApprovalController::class, 'archive'])->name('archive');

        // Fiziksel Arşiv
        Route::post('/{document}/assign-physical', [DocumentController::class, 'assignPhysicalCopy'])->name('assign-physical');
        Route::post('/{document}/confirm-physical', [DocumentController::class, 'confirmPhysicalReceipt'])->name('confirm-physical');

        // Belge Özel Yetkileri
        Route::post('/{document}/permissions', [DocumentPermissionController::class, 'store'])->name('permissions.store');
        Route::delete('/{document}/permissions/{user}', [DocumentPermissionController::class, 'destroy'])->name('permissions.destroy');

        // --- FAZ 4: DOKÜMAN İLİŞKİLERİ (DOCUMENT RELATIONS) ---
        Route::get('/{document}/relations/search', [\App\Http\Controllers\DocumentRelationController::class, 'search'])->name('relations.search');
        Route::post('/{document}/relations', [\App\Http\Controllers\DocumentRelationController::class, 'store'])->name('relations.store');
        Route::delete('/{document}/relations/{relation}', [\App\Http\Controllers\DocumentRelationController::class, 'destroy'])->name('relations.destroy');

        // Favori ve Log
        Route::post('/{document}/favorite', [FavoriteController::class, 'toggle'])->name('favorite');
        Route::post('/{document}/favorite-note', [FavoriteController::class, 'updateNote'])->name('favorite.note');
        Route::post('/{document}/log-time', [DocumentController::class, 'logTime'])->name('log-time');

        // Hassas Görüntüleme (Middleware Korumalı)
        Route::middleware(['sensitive'])->group(function () {
            Route::get('/{document}/quick-preview', [\App\Http\Controllers\QuickSearchController::class, 'quickPreview'])->name('quick-preview');
            Route::get('/{document}/calendar.ics', [\App\Http\Controllers\DocumentCalendarController::class, 'exportDocumentIcs'])->name('calendar.ics');
            Route::get('/{document}', [DocumentController::class, 'show'])->name('show');
            Route::get('/download/{document}', [DocumentController::class, 'download'])->name('download');
        });
        // Dış Paydaş Paylaşım Rotası
        Route::post('/{document}/share', [DocumentController::class, 'shareExternal'])->name('share');

        //Doküman Yapay Zeka Chat Rotası 
        Route::post('/chat', [\App\Http\Controllers\AI\DocumentChatController::class, 'chat'])->name('chat')->middleware('sensitive');
    });

    // ==========================================================================
    // 3. SİSTEM YÖNETİCİSİ & KULLANICI ROTALARI
    // ==========================================================================

    // YENİ: Kullanıcılar menüsü kalkanı ('can:menu.users') eklendi. (user.manage yetkisine ek olarak)
    Route::get('/users/onay-bekleyenler', [UserController::class, 'onayBekleyenler'])
        ->name('users.onay_bekleyenler')
        ->middleware(['can:user.manage', 'can:menu.users']);

    Route::post('/users/{id}/onayla', [UserController::class, 'basvuruOnayla'])
        ->name('r_yonetim_basvuru_onayla')
        ->middleware(['can:user.manage', 'can:menu.users']);
    Route::delete('/users/{id}/reddet', [UserController::class, 'basvuruReddet'])
        ->name('r_yonetim_basvuru_reddet')
        ->middleware(['can:user.manage', 'can:menu.users']);
    Route::delete('/users/{user}/vault-password', [UserController::class, 'resetVaultPassword'])
        ->name('users.vault-password.reset')
        ->middleware(['role:Super Admin|Admin', 'can:user.manage', 'can:menu.users']);
    Route::resource('users', UserController::class)->middleware(['can:user.manage', 'can:menu.users']);

    // ==========================================================================
    // --- KÖKSAN BPM: SÜREÇ TASARIM MERKEZİ ---
    // ==========================================================================
    Route::middleware(['can:menu.process_templates'])->group(function () {
        Route::resource('process-templates', \App\Http\Controllers\ProcessTemplateController::class)->except(['show']);
        Route::post('process-templates/{template}/stages', [\App\Http\Controllers\ProcessStageController::class, 'store'])->name('process-stages.store');
        Route::patch('process-templates/{template}/stages/reorder', [\App\Http\Controllers\ProcessStageController::class, 'updateOrder'])->name('process-stages.reorder');
        Route::delete('process-stages/{stage}', [\App\Http\Controllers\ProcessStageController::class, 'destroy'])->name('process-stages.destroy');
    });

    // ==========================================================================
    // --- KÖKSAN BPM: GÖREV (TASK) YÖNETİMİ VE AD-HOC EKİPLER (STANDART PERSONEL) ---
    // ==========================================================================
    Route::middleware(['can:menu.tasks'])->group(function () {
        Route::get('/api/users/search', [\App\Http\Controllers\TaskController::class, 'searchUsers'])->name('api.users.search');
        Route::get('/api/process-templates/{id}/fields', [\App\Http\Controllers\TaskController::class, 'getTemplateFields'])->name('api.process-templates.fields');
        Route::patch('tasks/{task}/stage', [\App\Http\Controllers\TaskController::class, 'updateStage'])->name('tasks.updateStage');
        Route::post('tasks/{task}/request-closure', [\App\Http\Controllers\TaskClosureController::class, 'requestClosure'])->name('tasks.request-closure');
        Route::post('tasks/{task}/approve-closure', [\App\Http\Controllers\TaskClosureController::class, 'approveClosure'])->name('tasks.approve-closure');
        Route::post('tasks/{task}/reject-closure', [\App\Http\Controllers\TaskClosureController::class, 'rejectClosure'])->name('tasks.reject-closure');
        Route::get('tasks/{task}/closure-document', [\App\Http\Controllers\TaskClosureController::class, 'downloadDocument'])->name('tasks.closure-document');
        Route::resource('tasks', \App\Http\Controllers\TaskController::class)->except(['destroy']);
        Route::post('tasks/{task}/reopen', [\App\Http\Controllers\TaskClosureController::class, 'reopenTask'])
            ->name('tasks.reopen')
            ->middleware('can:menu.tasks');
    });

    // İŞ ARŞİVİ ROTASI
    Route::get('tasks/archive/completed', [\App\Http\Controllers\TaskController::class, 'archive'])
        ->name('tasks.archive')
        ->middleware('can:menu.tasks_archive');

    // ==========================================================================
    // --- ESKİ SİSTEM AYARLARI ROTALARI (SİLİNMEYECEK, BİR SÜRE YAN YANA ÇALIŞACAK) ---
    // ==========================================================================
    Route::middleware(['role:Super Admin|Admin', 'can:menu.settings'])->prefix('settings')->name('settings.')->group(function () {

        // İzinler, Roller ve Gizlilik
        Route::get('/permissions', [PermissionSettingsController::class, 'index'])->name('permissions');
        Route::post('/permissions', [PermissionSettingsController::class, 'update'])->name('permissions.update');
        Route::post('/roles', [PermissionSettingsController::class, 'storeRole'])->name('roles.store');
        Route::put('/roles/{role}', [PermissionSettingsController::class, 'updateRole'])->name('roles.update');
        Route::delete('/roles/{role}', [PermissionSettingsController::class, 'destroyRole'])->name('roles.destroy');
        Route::post('/privacy-levels', [PermissionSettingsController::class, 'storePrivacyLevel'])->name('privacy-levels.store');
        Route::delete('/privacy-levels/{key}', [PermissionSettingsController::class, 'destroyPrivacyLevel'])->name('privacy-levels.destroy');

        // Klasör AJAX Matrisi 
        Route::get('/folders/{folder}/permissions', [FolderPermissionController::class, 'getPermissions'])->name('folders.permissions.get');
        Route::post('/folders/{folder}/permissions', [FolderPermissionController::class, 'sync'])->name('folders.permissions.sync');

        // Departmanlar
        Route::post('/departments', [PermissionSettingsController::class, 'storeDepartment'])->name('departments.store');
        Route::put('/departments/{department}', [PermissionSettingsController::class, 'updateDepartment'])->name('departments.update');
        Route::delete('/departments/{department}', [PermissionSettingsController::class, 'destroyDepartment'])->name('departments.destroy');
        Route::patch('/departments/{department}/toggle-approval', [PermissionSettingsController::class, 'toggleDepartmentApproval'])->name('departments.toggle-approval');

        // Doküman Tipleri
        Route::post('/document-types', [PermissionSettingsController::class, 'storeDocumentType'])->name('document-types.store');
        Route::put('/document-types/{documentType}', [PermissionSettingsController::class, 'updateDocumentType'])->name('document-types.update');
        Route::delete('/document-types/{documentType}', [PermissionSettingsController::class, 'destroyDocumentType'])->name('document-types.destroy');

        // Sistem Ayarları
        Route::get('/notifications', [SystemSettingsController::class, 'notificationSettings'])->name('notifications');
        Route::post('/notifications', [SystemSettingsController::class, 'updateNotificationSettings'])->name('notifications.update');
        Route::get('/mail', [MailSettingsController::class, 'index'])->name('mail');
        Route::match(['post', 'put'], '/mail', [MailSettingsController::class, 'update'])->name('mail.update');
        Route::post('/mail/test', [MailSettingsController::class, 'sendTestMail'])->name('mail.test');

        // ZORUNLU KULLANICI GRUPLARI
        Route::resource('user-groups', \App\Http\Controllers\UserGroupController::class)->except(['create', 'show', 'edit'])->middleware('can:menu.user_groups');
        Route::post('user-groups/{userGroup}/sync', [\App\Http\Controllers\UserGroupController::class, 'syncMembers'])->name('user-groups.sync')->middleware('can:menu.user_groups');
    });

    // ==========================================================================
    // YENİ MODÜLER ADMİN MİMARİSİ
    // ==========================================================================
    Route::middleware(['role:Super Admin|Admin', 'can:menu.settings'])->prefix('admin')->name('admin.')->group(function () {

        // 1. Genel Ayarlar (Logo, Gizlilik Seviyeleri vb.) (Gelecek Adımlarda Doldurulacak)
        Route::get('/settings', [\App\Http\Controllers\Admin\SettingController::class, 'index'])->name('settings.index');
        Route::post('/settings/privacy-levels', [\App\Http\Controllers\Admin\SettingController::class, 'storePrivacyLevel'])->name('privacy-levels.store');
        Route::delete('/settings/privacy-levels/{key}', [\App\Http\Controllers\Admin\SettingController::class, 'destroyPrivacyLevel'])->name('privacy-levels.destroy');

        // 2. Departman Yönetimi (ŞU AN TEST ETTİĞİMİZ KISIM)
        Route::resource('departments', \App\Http\Controllers\Admin\DepartmentController::class)->except(['create', 'show', 'edit']);
        Route::patch('/departments/{department}/toggle-approval', [\App\Http\Controllers\Admin\DepartmentController::class, 'toggleApproval'])->name('departments.toggle-approval');

        // 3. Doküman Tipleri ve Dinamik Formlar
        Route::resource('document-types', \App\Http\Controllers\Admin\DocumentTypeController::class)->except(['create', 'show', 'edit']);

        // 4. Roller ve Yetki Matrisleri Yönetimi
        Route::resource('roles', \App\Http\Controllers\Admin\RoleController::class)->except(['create', 'show']);

        // 5. Dinamik ISO Standartları ve Kural Motoru Yönetimi
        Route::get('/iso-standards', [\App\Http\Controllers\Admin\IsoStandardController::class, 'index'])->name('iso-standards.index');
        Route::post('/iso-standards', [\App\Http\Controllers\Admin\IsoStandardController::class, 'store'])->name('iso-standards.store');
        Route::put('/iso-standards/{standardId}', [\App\Http\Controllers\Admin\IsoStandardController::class, 'update'])->name('iso-standards.update');
        Route::patch('/iso-standards/{standardId}/toggle', [\App\Http\Controllers\Admin\IsoStandardController::class, 'toggle'])->name('iso-standards.toggle');
        Route::delete('/iso-standards/{standardId}', [\App\Http\Controllers\Admin\IsoStandardController::class, 'destroy'])->name('iso-standards.destroy');
        Route::post('/iso-standards/reset-defaults', [\App\Http\Controllers\Admin\IsoStandardController::class, 'resetDefaults'])->name('iso-standards.reset');

        // 5.5 Dinamik Sürüm Duyuruları ("Neler Yeni?") Yönetimi
        Route::get('/release-notes', [\App\Http\Controllers\Admin\ReleaseNoteController::class, 'index'])->name('release-notes.index');
        Route::post('/release-notes', [\App\Http\Controllers\Admin\ReleaseNoteController::class, 'store'])->name('release-notes.store');
        Route::put('/release-notes/{noteId}', [\App\Http\Controllers\Admin\ReleaseNoteController::class, 'update'])->name('release-notes.update');
        Route::patch('/release-notes/{noteId}/toggle', [\App\Http\Controllers\Admin\ReleaseNoteController::class, 'toggle'])->name('release-notes.toggle');
        Route::delete('/release-notes/{noteId}', [\App\Http\Controllers\Admin\ReleaseNoteController::class, 'destroy'])->name('release-notes.destroy');

        // Rolün detayına (edit) girildiğinde 4 sekmeli UI açılacak. 
        Route::put('/roles/{role}/matrix/global', [\App\Http\Controllers\Admin\RoleMatrixController::class, 'updateGlobal'])->name('roles.matrix.global');
        Route::put('/roles/{role}/matrix/folder', [\App\Http\Controllers\Admin\RoleMatrixController::class, 'updateFolder'])->name('roles.matrix.folder');
        Route::put('/roles/{role}/matrix/document-type', [\App\Http\Controllers\Admin\RoleMatrixController::class, 'updateDocumentType'])->name('roles.matrix.document-type');
        Route::put('/roles/{role}/matrix/menu', [\App\Http\Controllers\Admin\RoleMatrixController::class, 'updateMenu'])->name('roles.matrix.menu');
    });

    // 6. Dinamik Hazır Onay Akışı Şablonları Yönetimi (Roller ve Yetkiler -> menu.approval_templates ile kontrollü)
    Route::middleware(['can:menu.approval_templates'])->prefix('admin')->name('admin.')->group(function () {
        Route::get('/approval-templates', [\App\Http\Controllers\Admin\ApprovalWorkflowTemplateController::class, 'index'])->name('approval-templates.index');
        Route::post('/approval-templates', [\App\Http\Controllers\Admin\ApprovalWorkflowTemplateController::class, 'store'])->name('approval-templates.store');
        Route::put('/approval-templates/{templateId}', [\App\Http\Controllers\Admin\ApprovalWorkflowTemplateController::class, 'update'])->name('approval-templates.update');
        Route::patch('/approval-templates/{templateId}/toggle', [\App\Http\Controllers\Admin\ApprovalWorkflowTemplateController::class, 'toggle'])->name('approval-templates.toggle');
        Route::delete('/approval-templates/{templateId}', [\App\Http\Controllers\Admin\ApprovalWorkflowTemplateController::class, 'destroy'])->name('approval-templates.destroy');
    });
});

// Middleware ile hem giriş yapılmış olması hem de yetki kontrolü sağlanır.
Route::middleware(['auth', 'can:menu.executive_cockpit'])->group(function () {
    Route::get('/executive-cockpit', [\App\Http\Controllers\ExecutiveCockpitController::class, 'index'])->name('executive.cockpit');
});
// ==========================================================================
// ISO 10013 BASILI KOPYA QR SÜRÜM DOĞRULAMA (KAMU ERİŞİMLİ, HMAC İMZALI)
// ==========================================================================
Route::get('/verify-document/{document}/{version}/{sig}', [\App\Http\Controllers\Iso10013Controller::class, 'verifyCopy'])
    ->name('documents.verify-copy')
    ->middleware('throttle:30,1');

// ==========================================================================
// KÖKSAN SECURE GUEST TOKEN - DIŞ PAYLAŞIM ROTALARI
// ==========================================================================
Route::get('/shared-document/{token}', [\App\Http\Controllers\SharedDocumentController::class, 'show'])
    ->name('shared.document.show');
Route::post('/shared-document/{token}/verify-pin', [\App\Http\Controllers\SharedDocumentController::class, 'verifyPin'])
    ->name('shared.document.verify-pin')
    ->middleware('throttle:10,1');
// YENİ EKLENEN: Sadece token ile çalışan dış indirme tüneli
Route::get('/shared-document/{token}/download', [\App\Http\Controllers\SharedDocumentController::class, 'download'])
    ->name('shared.document.download');
Route::get('/shared-document/{token}/attachment/{attachment}/download', [\App\Http\Controllers\SharedDocumentController::class, 'downloadAttachment'])
    ->name('shared.document.download-attachment');

// KLASÖR VE ALT KLASÖR AĞACI DIŞ PAYLAŞIM ROTALARI
Route::get('/shared-folder/{token}', [\App\Http\Controllers\SharedFolderController::class, 'show'])
    ->name('shared.folder.show');
Route::post('/shared-folder/{token}/verify-pin', [\App\Http\Controllers\SharedFolderController::class, 'verifyPin'])
    ->name('shared.folder.verify-pin')
    ->middleware('throttle:10,1');
Route::get('/shared-folder/{token}/document/{document}/stream', [\App\Http\Controllers\SharedFolderController::class, 'documentStream'])
    ->name('shared.folder.document.stream');
Route::get('/shared-folder/{token}/document/{document}/attachment/{attachment}/download', [\App\Http\Controllers\SharedFolderController::class, 'downloadAttachment'])
    ->name('shared.folder.attachment.download');
Route::get('/shared-folder/{token}/download-zip', [\App\Http\Controllers\SharedFolderController::class, 'downloadZip'])
    ->name('shared.folder.download-zip');

// ==========================================================================
// KÖKSAN SECURE GUEST UPLOAD - DIŞ PAYDAŞTAN BELGE TALEP PORTALI (INBOUND)
// ==========================================================================
Route::get('/upload-request/{token}', [\App\Http\Controllers\GuestDocumentRequestController::class, 'show'])
    ->name('external-upload.show');
Route::post('/upload-request/{token}/verify-pin', [\App\Http\Controllers\GuestDocumentRequestController::class, 'verifyPin'])
    ->name('external-upload.verify-pin')
    ->middleware('throttle:10,1');
Route::post('/upload-request/{token}/upload', [\App\Http\Controllers\GuestDocumentRequestController::class, 'upload'])
    ->name('external-upload.upload')
    ->middleware('throttle:20,1');
