<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Services\DocumentApprovalService;
use App\Http\Requests\StartWorkflowRequest;
use App\Http\Requests\ApproveDocumentRequest;
use App\Http\Requests\RejectDocumentRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Exception;

class DocumentApprovalController extends Controller
{
    protected DocumentApprovalService $approvalService;

    // Dependency Injection
    public function __construct(DocumentApprovalService $approvalService)
    {
        $this->approvalService = $approvalService;
    }

    /**
     * Onay akışını başlatır. (StartWorkflowRequest güvenlik duvarı devrede)
     */
    public function start(StartWorkflowRequest $request, Document $document): RedirectResponse
    {
        Gate::authorize('checkout', $document);

        try {
            $autoPublish = $request->boolean('auto_publish_on_approval', true);
            $this->approvalService->startWorkflow(
                $document,
                $request->validated('approvers'),
                Auth::id(),
                $request->ip() ?? '0.0.0.0',
                $request->userAgent() ?? 'Unknown',
                $autoPublish
            );

            return back()->with('success', 'Onay akışı başarıyla başlatıldı.');
        } catch (Exception $e) {
            Log::error('DMS Workflow Start Hatası: ' . $e->getMessage(), ['doc_id' => $document->id]);
            return back()->with('error', 'Akış başlatılamadı: ' . $e->getMessage());
        }
    }

    /**
     * Bekleyen onay adımını onaylar. (ApproveDocumentRequest güvenlik duvarı devrede)
     */
    public function approve(ApproveDocumentRequest $request, Document $document): RedirectResponse
    {
        if ($document->requires_vault && !app(\App\Services\VaultService::class)->isVaultUnlocked()) {
            $request->session()->put('url.intended', route('documents.show', $document->id));
            return redirect()->route('documents.vault', $document->id)
                ->with('warning', 'Bu belge Çok Gizli (Kasa Korumalı) seviyesindedir. Onay işlemi yapmadan önce kasa şifrenizi doğrulamanız gerekir.');
        }

        try {
            $this->approvalService->approveDocument(
                $document,
                Auth::id(),
                $request->ip() ?? '0.0.0.0',
                $request->userAgent() ?? 'Unknown'
            );

            return back()->with('success', 'Belge başarıyla onaylandı.');
        } catch (Exception $e) {
            Log::error('DMS Onaylama Hatası: ' . $e->getMessage(), ['doc_id' => $document->id]);
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * Belgeyi reddeder. (RejectDocumentRequest güvenlik duvarı devrede - Yorumsuz geçilmez)
     */
    public function reject(RejectDocumentRequest $request, Document $document): RedirectResponse
    {
        if ($document->requires_vault && !app(\App\Services\VaultService::class)->isVaultUnlocked()) {
            $request->session()->put('url.intended', route('documents.show', $document->id));
            return redirect()->route('documents.vault', $document->id)
                ->with('warning', 'Bu belge Çok Gizli (Kasa Korumalı) seviyesindedir. Red işlemi yapmadan önce kasa şifrenizi doğrulamanız gerekir.');
        }

        try {
            $this->approvalService->rejectDocument(
                $document,
                Auth::id(),
                $request->validated('comment'), // Sadece zorunlu comment verisini al
                $request->ip() ?? '0.0.0.0',
                $request->userAgent() ?? 'Unknown'
            );

            return back()->with('success', 'Belge reddedildi ve onay akışı durduruldu.');
        } catch (Exception $e) {
            Log::error('DMS Reddetme Hatası: ' . $e->getMessage(), ['doc_id' => $document->id]);
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * Onaylanmış (approved) veya taslak (draft) durumundaki belgeyi yayınlar (published).
     */
    public function publish(Request $request, Document $document): RedirectResponse
    {
        Gate::authorize('checkout', $document);

        try {
            $this->approvalService->publishDocument(
                $document,
                Auth::id(),
                $request->ip() ?? '0.0.0.0',
                $request->userAgent() ?? 'Unknown'
            );

            return back()->with('success', 'Belge başarıyla yayına alındı.');
        } catch (Exception $e) {
            Log::error('DMS Yayınlama Hatası: ' . $e->getMessage(), ['doc_id' => $document->id]);
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * Belgeyi zorunlu gerekçeyle İptal / Arşive (Obsolete / Archived) kaldırır.
     */
    public function archive(Request $request, Document $document): RedirectResponse
    {
        Gate::authorize('update', $document);

        $validated = $request->validate([
            'archive_reason' => ['required', 'string', 'min:5', 'max:1000'],
        ], [
            'archive_reason.required' => 'Belgeyi iptal/arşive almak için gerekçe girilmesi zorunludur.',
            'archive_reason.min' => 'İptal/arşiv gerekçesi en az 5 karakter olmalıdır.',
        ]);

        try {
            $this->approvalService->archiveDocument(
                $document,
                $validated['archive_reason'],
                Auth::id(),
                $request->ip() ?? '0.0.0.0',
                $request->userAgent() ?? 'Unknown'
            );

            return back()->with('success', 'Belge gerekçesiyle birlikte İptal / Sistem Arşivine alındı.');
        } catch (Exception $e) {
            Log::error('DMS Arşivleme Hatası: ' . $e->getMessage(), ['doc_id' => $document->id]);
            return back()->with('error', $e->getMessage());
        }
    }
}
