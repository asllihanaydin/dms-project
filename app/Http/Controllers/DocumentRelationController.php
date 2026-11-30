<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Document;
use App\Models\DocumentRelation;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

class DocumentRelationController extends Controller
{
    /**
     * İlişkilendirilecek hedef belge araması (AJAX).
     * Yalnızca kullanıcının görmeye yetkili olduğu (Document::authorizedForUser) belgeleri döner.
     */
    public function search(Request $request, Document $document): JsonResponse
    {
        Gate::authorize('view', $document);

        /** @var User $user */
        $user = Auth::user();
        $keyword = trim((string) $request->query('q', ''));

        $documents = Document::authorizedForUser($user)
            ->with(['currentVersion', 'documentType'])
            ->where('id', '!=', $document->id)
            ->when($keyword !== '', function ($query) use ($keyword) {
                $query->where(function ($sub) use ($keyword) {
                    $sub->where('document_number', 'LIKE', "%{$keyword}%")
                        ->orWhere('title', 'LIKE', "%{$keyword}%");
                });
            })
            ->latest('updated_at')
            ->limit(15)
            ->get()
            ->map(function (Document $doc) {
                return [
                    'id' => $doc->id,
                    'document_number' => $doc->document_number,
                    'title' => $doc->title,
                    'version' => $doc->currentVersion?->version_number ?? '1.0',
                    'status_text' => $doc->status_text,
                    'type_name' => $doc->documentType?->name ?? 'Genel',
                ];
            });

        return response()->json([
            'results' => $documents,
        ]);
    }

    /**
     * Kaynak belgeye yeni bir doküman ilişkisi ekler.
     */
    public function store(Request $request, Document $document): RedirectResponse
    {
        Gate::authorize('update', $document);

        $validated = $request->validate([
            'target_document_id' => [
                'required',
                'integer',
                'exists:documents,id',
                function ($attribute, $value, $fail) use ($document) {
                    if ((int) $value === (int) $document->id) {
                        $fail('Bir doküman kendisiyle ilişkilendirilemez.');
                    }
                },
            ],
            'relation_type' => 'required|string|in:parent,child,reference,related',
            'note' => 'nullable|string|max:500',
        ], [
            'target_document_id.required' => 'Lütfen ilişkilendirilecek hedef dokümanı seçin.',
            'target_document_id.exists' => 'Seçilen hedef doküman bulunamadı.',
            'relation_type.required' => 'İlişki tipi seçimi zorunludur.',
            'relation_type.in' => 'Geçersiz ilişki tipi seçildi.',
        ]);

        /** @var User $user */
        $user = Auth::user();

        // Hedef doküman kullanıcının yetki kapsamında mı kontrol et
        $targetDocument = Document::authorizedForUser($user)
            ->where('id', (int) $validated['target_document_id'])
            ->first();

        if (!$targetDocument) {
            return back()->with('error', 'Seçilen hedef dokümana erişim yetkiniz bulunmuyor veya doküman mevcut değil.');
        }

        $relation = DocumentRelation::firstOrCreate(
            [
                'source_document_id' => $document->id,
                'target_document_id' => $targetDocument->id,
                'relation_type' => $validated['relation_type'],
            ],
            [
                'created_by' => $user->id,
                'note' => $validated['note'] ?? null,
            ]
        );

        if (!$relation->wasRecentlyCreated) {
            return back()->with('warning', 'Bu iki doküman arasında aynı tipte bir ilişki zaten tanımlı.');
        }

        AuditLog::create([
            'user_id' => $user->id,
            'event' => 'relation_added',
            'auditable_type' => Document::class,
            'auditable_id' => $document->id,
            'old_values' => null,
            'new_values' => [
                'target_document_id' => $targetDocument->id,
                'target_document_number' => $targetDocument->document_number,
                'target_title' => $targetDocument->title,
                'relation_type' => $relation->relation_type_label,
                'note' => $relation->note,
            ],
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return back()->with('success', "{$targetDocument->document_number} kodlu doküman ile '{$relation->relation_type_label}' ilişkisi başarıyla kuruldu.");
    }

    /**
     * Mevcut bir doküman ilişkisini kaldırır.
     */
    public function destroy(Request $request, Document $document, DocumentRelation $relation): RedirectResponse
    {
        Gate::authorize('update', $document);

        if ((int) $relation->source_document_id !== (int) $document->id && (int) $relation->target_document_id !== (int) $document->id) {
            abort(404, 'Bu ilişki belirtilen dokümana ait değil.');
        }

        $relation->loadMissing(['sourceDocument', 'targetDocument']);
        $otherDoc = (int) $relation->source_document_id === (int) $document->id
            ? $relation->targetDocument
            : $relation->sourceDocument;

        $oldSnapshot = [
            'related_document_id' => $otherDoc?->id,
            'related_document_number' => $otherDoc?->document_number,
            'related_title' => $otherDoc?->title,
            'relation_type' => $relation->relation_type_label,
            'note' => $relation->note,
        ];

        $relation->delete();

        AuditLog::create([
            'user_id' => Auth::id(),
            'event' => 'relation_removed',
            'auditable_type' => Document::class,
            'auditable_id' => $document->id,
            'old_values' => $oldSnapshot,
            'new_values' => null,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return back()->with('success', 'Doküman ilişkisi başarıyla kaldırıldı.');
    }
}
