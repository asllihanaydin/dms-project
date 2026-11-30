<?php

namespace App\Http\Controllers;

use App\Http\Requests\BatchAnalyzeRequest;
use App\Http\Requests\BatchUploadItemRequest;
use App\Services\DocumentMatchingService;
use App\Services\DocumentService;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class DocumentBatchController extends Controller
{
    public function __construct(
        protected DocumentMatchingService $matchingService,
        protected DocumentService $documentService
    ) {}

    /**
     * Sürükle-bırak yapılan dosyaların adlarından/kodlarından mevcut belgelerle otomatik revizyon eşleştirmesi yapar.
     * Route: POST /documents/batch/analyze
     */
    public function analyze(BatchAnalyzeRequest $request): JsonResponse
    {
        /** @var \App\Models\User $user */
        $user = Auth::user();
        $files = $request->validated('files');

        $matches = $this->matchingService->analyzeBatchFiles($files, $user);

        return response()->json([
            'success' => true,
            'matches' => $matches,
        ]);
    }

    /**
     * Kart içindeki TomSelect kutusundan mevcut hedef belgeyi aramak için kullanılır.
     * Route: GET /documents/batch/search-targets
     */
    public function searchTargets(Request $request): JsonResponse
    {
        /** @var \App\Models\User $user */
        $user = Auth::user();
        $query = (string) $request->query('q', '');

        $items = $this->matchingService->searchTargetDocuments($query, $user, 20);

        return response()->json([
            'success' => true,
            'items' => $items,
        ]);
    }

    /**
     * Tek bir dosya kartını (Yeni Belge veya Mevcut Belgeye Yeni Revizyon) asenkron olarak işler.
     * Route: POST /documents/batch/upload-item
     */
    public function uploadItem(BatchUploadItemRequest $request): JsonResponse
    {
        try {
            /** @var \App\Models\User $user */
            $user = Auth::user();
            $validated = $request->validated();
            $file = $request->file('file');

            $result = $this->documentService->uploadSingleItemInBatch(
                $validated,
                $file,
                $user,
                $request->ip() ?? '0.0.0.0',
                $request->userAgent() ?? 'Unknown'
            );

            $actionLabel = $result['mode'] === 'revision'
                ? "Yeni revizyon (v{$result['version_number']}) başarıyla kaydedildi."
                : "Yeni belge ({$result['document_number']}) başarıyla oluşturuldu.";

            return response()->json([
                'success' => true,
                'message' => $actionLabel,
                'data' => $result,
            ]);
        } catch (Exception $e) {
            Log::warning('DMS Batch Tekil Yükleme Hatası: ' . $e->getMessage(), [
                'user_id' => Auth::id(),
                'mode' => $request->input('mode'),
            ]);

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }
}
