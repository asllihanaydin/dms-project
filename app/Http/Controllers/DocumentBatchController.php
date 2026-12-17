<?php

namespace App\Http\Controllers;

use App\Http\Requests\BatchAnalyzeRequest;
use App\Http\Requests\BatchUploadItemRequest;
use App\Models\Document;
use App\Models\DocumentVersion;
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
     * Sürükle-bırak yapılan dosyaların SHA-256 içerik özetlerini yetkili belgelerle
     * tek sorguda karşılaştırır (Mükerrer Dosya Kalkanı).
     * Route: POST /documents/batch/check-duplicates
     */
    public function checkDuplicates(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'files' => ['required', 'array', 'min:1', 'max:200'],
            'files.*.client_id' => ['required', 'string', 'max:100'],
            'files.*.file_hash' => ['required', 'string', 'size:64', 'regex:/^[a-f0-9]{64}$/i'],
        ]);

        /** @var \App\Models\User $user */
        $user = Auth::user();

        $hashes = array_values(array_unique(array_map(
            static fn(array $f) => strtolower((string) $f['file_hash']),
            $validated['files']
        )));

        $authorizedDocIds = Document::authorizedForUser($user)->select('id');

        $matchedVersions = DocumentVersion::with([
            'document.folder:id,name',
            'createdBy:id,name',
        ])
            ->whereIn('file_hash', $hashes)
            ->whereIn('document_id', $authorizedDocIds)
            ->latest('id')
            ->get()
            ->keyBy(static fn(DocumentVersion $v) => strtolower((string) $v->file_hash));

        $duplicates = [];
        foreach ($validated['files'] as $f) {
            $hash = strtolower((string) $f['file_hash']);
            /** @var DocumentVersion|null $v */
            $v = $matchedVersions->get($hash);
            if ($v && $v->document) {
                $doc = $v->document;
                $duplicates[$f['client_id']] = [
                    'reason' => 'file_hash',
                    'reason_label' => 'Birebir aynı dosya içeriği (SHA-256) sistemde zaten mevcut',
                    'document_id' => $doc->id,
                    'document_number' => $doc->document_number,
                    'title' => $doc->title,
                    'version_number' => (string) $v->version_number,
                    'uploaded_by' => $v->createdBy?->name ?? 'Sistem',
                    'uploaded_at' => $v->created_at?->format('d.m.Y H:i') ?? '-',
                    'folder_name' => $doc->folder?->name ?? 'Ana Dizin',
                    'url' => route('documents.show', $doc->id),
                ];
            }
        }

        return response()->json([
            'success' => true,
            'duplicates' => $duplicates,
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

            // Mükerrer Dosya (SHA-256) ve Referans No Kalkanı (Yeni belge yüklemesinde onay verilmediyse uyar)
            if (($validated['mode'] ?? 'new') === 'new' && !$request->boolean('allow_duplicate')) {
                $fileHash = $this->documentService->computeFileHash($file);
                $duplicateMatch = $this->documentService->findDuplicateDocument(
                    $user,
                    $fileHash,
                    !empty($validated['document_type_id']) ? (int) $validated['document_type_id'] : null,
                    is_array($validated['metadata'] ?? null) ? $validated['metadata'] : []
                );

                if ($duplicateMatch !== null) {
                    return response()->json([
                        'success' => false,
                        'code' => 'duplicate_detected',
                        'duplicate_match' => $duplicateMatch,
                        'message' => sprintf(
                            'Mükerrer belge tespit edildi (%s): [%s] %s. Yine de yüklemek için karttaki onay kutusunu işaretleyip tekrar deneyin.',
                            $duplicateMatch['reason_label'],
                            $duplicateMatch['document_number'],
                            $duplicateMatch['title']
                        ),
                    ], 409);
                }
            }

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
