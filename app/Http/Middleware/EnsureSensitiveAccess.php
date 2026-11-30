<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use App\Models\Document;
use App\Models\DocumentAttachment;
use App\Models\User;
use App\Services\VaultService;

class EnsureSensitiveAccess
{
    /**
     * Bağımlılık Enjeksiyonu (Dependency Injection)
     */
    public function __construct(protected VaultService $vaultService) {}

    public function handle(Request $request, Closure $next): Response
    {
        $document = $this->resolveDocument($request);

        if (!$document) {
            return $next($request);
        }

        // IDE'ye bu değişkenin kesinlikle bir Document olduğunu söylüyoruz
        assert($document instanceof Document);

        $user = $request->user();

        if (!$user) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'status' => 'error',
                    'success' => false,
                    'message' => 'Bu gizli evraka erişmek için sistemde oturum açmalısınız.'
                ], 401);
            }

            return redirect()->route('login')
                ->with('error', 'Bu gizli evraka erişmek için sistemde oturum açmalısınız.');
        }

        // IDE'nin $user->can() metodunda şüpheye düşmemesi için
        assert($user instanceof User);

        // --- 1. ADIM - YETKİ (AUTHORIZATION) KONTROLÜ ---
        if (!$user->can('view', $document)) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'status' => 'error',
                    'success' => false,
                    'message' => '🛑 Güvenlik İhlali: Bu gizli evrakı görüntüleme yetkiniz bulunmuyor.'
                ], 403);
            }

            return redirect()->route('dashboard')
                ->with('error', '🛑 Güvenlik İhlali: Bu gizli evrakı görüntüleme yetkiniz bulunmuyor. Erişiminiz engellendi.');
        }

        // --- 2. ADIM - DOĞRULAMA (ZERO TRUST / SUDO) KONTROLÜ ---
        if ($document->requires_vault && !$this->vaultService->isVaultUnlocked()) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'status' => 'error',
                    'success' => false,
                    'message' => '🔐 Kasa kilidi süresi dolmuş veya doğrulanmamış. Lütfen sayfayı yenileyerek Kasa Şifrenizi doğrulayın.'
                ], 403);
            }

            // ÇÖZÜM: Global session() yerine $request üzerinden session çağrıyoruz.
            $request->session()->put('url.intended', $request->fullUrl());

            return redirect()->route('documents.vault', $document->id)
                ->with('warning', 'Bu belge yüksek gizlilik seviyesine sahiptir. Devam etmek için kimliğinizi (Kasa Şifrenizi) doğrulayın.');
        }

        return $next($request);
    }

    /**
     * Rota parametresinden ({document} veya {attachment}) ya da request gövdesinden (document_id)
     * ilgili ana Document nesnesini çözümler.
     */
    private function resolveDocument(Request $request): ?Document
    {
        $routeDoc = $request->route('document');
        if ($routeDoc) {
            return $routeDoc instanceof Document ? $routeDoc : Document::find($routeDoc);
        }

        $routeAttachment = $request->route('attachment');
        if ($routeAttachment) {
            $attachment = $routeAttachment instanceof DocumentAttachment
                ? $routeAttachment
                : DocumentAttachment::find($routeAttachment);

            return $attachment?->document;
        }

        if ($request->filled('document_id')) {
            return Document::find($request->input('document_id'));
        }

        return null;
    }
}
