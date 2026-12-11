<?php

namespace App\Services;

use App\Models\Document;
use App\Models\User;
use Illuminate\Support\Str;

class DocumentMatchingService
{
    public function __construct(protected DocumentService $documentService) {}

    /**
     * Sürükle-bırak yapılan dosyaların metadata listesini (filename, size, mime) analiz eder,
     * kullanıcının view + checkout yetkisi olduğu belgeler arasında akıllı revizyon eşleştirmesi yapar.
     *
     * @param array $files [['client_id' => '...', 'name' => '...', 'size' => 1234, 'type' => '...'], ...]
     * @param User $user
     * @return array
     */
    public function analyzeBatchFiles(array $files, User $user): array
    {
        $results = [];

        foreach ($files as $fileMeta) {
            $clientId = (string) ($fileMeta['client_id'] ?? Str::uuid());
            $rawFilename = (string) ($fileMeta['name'] ?? '');
            $baseNameWithoutExt = pathinfo($rawFilename, PATHINFO_FILENAME);

            $candidateCodes = $this->extractCandidateCodes($baseNameWithoutExt);
            $cleanedTitle = $this->cleanFilenameForTitleMatch($baseNameWithoutExt);

            $matchedDoc = null;
            $matchReason = null;

            // ÖNCELİK 1: Dinamik Doküman Kodu Eşleşmesi (Örn: PR-OPX-001, KYS-TL-012, GENEL-005)
            if (!empty($candidateCodes)) {
                $codeCandidates = Document::authorizedForUser($user)
                    ->with(['currentVersion.createdBy', 'lockedBy', 'folder.departments', 'documentType', 'specificUsers'])
                    ->where(function ($q) use ($candidateCodes) {
                        foreach ($candidateCodes as $code) {
                            $q->orWhere('document_number', $code);
                        }
                    })
                    ->limit(10)
                    ->get();

                foreach ($codeCandidates as $candidate) {
                    if ($user->can('view', $candidate) && $user->can('checkout', $candidate)) {
                        $matchedDoc = $candidate;
                        $matchReason = 'code_exact';
                        break;
                    }
                }
            }

            // ÖNCELİK 2: Temizlenmiş Dosya Adı / Başlık veya Orijinal Dosya Adı Eşleşmesi
            if (!$matchedDoc && mb_strlen($cleanedTitle, 'UTF-8') >= 3) {
                $titleCandidates = Document::authorizedForUser($user)
                    ->with(['currentVersion.createdBy', 'lockedBy', 'folder.departments', 'documentType', 'specificUsers'])
                    ->where(function ($q) use ($cleanedTitle, $rawFilename) {
                        $q->where('title', $cleanedTitle)
                            ->orWhereHas('currentVersion', function ($vq) use ($rawFilename, $cleanedTitle) {
                                $vq->where('original_file_name', $rawFilename)
                                    ->orWhere('original_file_name', 'LIKE', $cleanedTitle . '.%');
                            });
                    })
                    ->latest('updated_at')
                    ->limit(10)
                    ->get();

                foreach ($titleCandidates as $candidate) {
                    if ($user->can('view', $candidate) && $user->can('checkout', $candidate)) {
                        $matchedDoc = $candidate;
                        $matchReason = 'title_or_filename';
                        break;
                    }
                }
            }

            if ($matchedDoc) {
                $docPayload = $this->formatTargetDocumentPayload($matchedDoc, $user);
                $results[$clientId] = [
                    'client_id' => $clientId,
                    'matched' => true,
                    'match_reason' => $matchReason,
                    'suggested_mode' => $docPayload['has_conflict'] ? 'conflict' : 'revision',
                    'suggested_title' => $matchedDoc->title,
                    'extracted_code' => $candidateCodes[0] ?? null,
                    'target_document' => $docPayload,
                ];
            } else {
                $results[$clientId] = [
                    'client_id' => $clientId,
                    'matched' => false,
                    'match_reason' => null,
                    'suggested_mode' => 'new',
                    'suggested_title' => $cleanedTitle !== '' ? $cleanedTitle : $baseNameWithoutExt,
                    'extracted_code' => $candidateCodes[0] ?? null,
                    'target_document' => null,
                ];
            }
        }

        return $results;
    }

    /**
     * Kart içindeki TomSelect canlı arama kutusu için kullanıcının revizyon yetkisi olan belgeleri arar.
     */
    public function searchTargetDocuments(string $query, User $user, int $limit = 20): array
    {
        $qStr = trim($query);

        $builder = Document::authorizedForUser($user)
            ->with(['currentVersion.createdBy', 'lockedBy', 'folder.departments', 'documentType', 'specificUsers'])
            ->latest('updated_at');

        if ($qStr !== '') {
            $like = '%' . $qStr . '%';
            $builder->where(function ($q) use ($like) {
                $q->where('document_number', 'LIKE', $like)
                    ->orWhere('title', 'LIKE', $like)
                    ->orWhereHas('currentVersion', function ($vq) use ($like) {
                        $vq->where('original_file_name', 'LIKE', $like);
                    });
            });
        }

        $candidates = $builder->limit($limit * 2)->get();
        $authorizedResults = [];

        foreach ($candidates as $doc) {
            if ($user->can('view', $doc) && $user->can('checkout', $doc)) {
                $authorizedResults[] = $this->formatTargetDocumentPayload($doc, $user);
                if (count($authorizedResults) >= $limit) {
                    break;
                }
            }
        }

        return $authorizedResults;
    }

    /**
     * Dosya adından kurumsal doküman kodu paternlerini çıkarır.
     * Örn: "PR-OPX-001_Satinalma_Proseduru_v1.2.pdf" -> ["PR-OPX-001"]
     *      "KYS-IK-TL-045 Rev02.docx" -> ["KYS-IK-TL-045"]
     */
    public function extractCandidateCodes(string $text): array
    {
        $normalized = mb_strtoupper($text, 'UTF-8');
        $matches = [];

        // En az 1 harf/rakam önek bloğu + tire + 2..5 haneli sıra numarası (Örn: PR-OPX-001, IK-012, KYS-TL-IG-068)
        if (preg_match_all('/\b([A-ZÇĞİÖŞÜ0-9]{2,12}(?:-[A-ZÇĞİÖŞÜ0-9]{1,12}){0,4}-\d{2,5})\b/u', $normalized, $found)) {
            foreach ($found[1] as $code) {
                $matches[] = $code;
            }
        }

        return array_values(array_unique($matches));
    }

    /**
     * Dosya adındaki versiyon, revizyon, kopya ve doküman kodu eklerini temizleyerek yalın belge başlığını üretir.
     */
    public function cleanFilenameForTitleMatch(string $baseName): string
    {
        $cleaned = $baseName;

        // 1. Başta yer alan doküman kodunu (Örn: "PR-OPX-001_" veya "PR-OPX-001 - ") ayıkla
        $cleaned = preg_replace('/^[A-Za-zÇĞİÖŞÜçğıöşü0-9]{2,12}(?:-[A-Za-zÇĞİÖŞÜçğıöşü0-9]{1,12}){0,4}-\d{2,5}[\s_\-]+/u', '', $cleaned);

        // 2. Sonda yer alan versiyon / revizyon / kopya kalıplarını temizle:
        // Örn: _v1, _v1.2, -v2.0, _Rev02, _rev.3, (1), (2), - Kopya, _copy
        $patterns = [
            '/[\s_\-\.]*(?:v|ver|version|rev|revizyon|surum)[\s_\-\.]*\d+(?:[\.\-_]\d+)?$/iu',
            '/[\s_\-]*\(\d+\)$/u',
            '/[\s_\-]*(?:kopya|copy|son|final)$/iu',
        ];

        foreach ($patterns as $pattern) {
            $cleaned = preg_replace($pattern, '', $cleaned);
        }

        // Alt çizgileri boşluğa çevir ve fazla boşlukları sadeleştir
        $cleaned = str_replace('_', ' ', $cleaned);
        $cleaned = preg_replace('/\s+/u', ' ', trim($cleaned));

        return $cleaned !== '' ? $cleaned : trim($baseName);
    }

    /**
     * Eşleşen hedef belgeyi ön yüz kartları ve çakışma kalkanı için standart diziye dönüştürür.
     */
    public function formatTargetDocumentPayload(Document $doc, User $user): array
    {
        $currentVersionStr = (string) ($doc->currentVersion?->version_number ?? '1.0');
        $nextMinor = $this->documentService->calculateNextVersion($currentVersionStr, 'minor');
        $nextMajor = $this->documentService->calculateNextVersion($currentVersionStr, 'major');

        $hasConflict = false;
        $conflictType = null;
        $conflictMessage = null;

        $lockedAtHuman = $doc->locked_at ? $doc->locked_at->diffForHumans() : null;

        if ($doc->is_locked && (int) $doc->locked_by !== (int) $user->id) {
            $lockerName = $doc->lockedBy?->name ?? 'Başka bir kullanıcı';
            $lockDurationText = $lockedAtHuman ? " ({$lockedAtHuman})" : '';
            $hasConflict = true;
            $conflictType = 'locked';
            $conflictMessage = "🔒 {$lockerName} tarafından kilitli{$lockDurationText} — Revizyon yüklenemez";
        } elseif (in_array($doc->status, ['pending_approval', 'pending'], true)) {
            $hasConflict = true;
            $conflictType = 'pending_approval';
            $conflictMessage = '⏳ Belge şu an onay sürecinde — Revizyon yüklenemez';
        } elseif (in_array($doc->status, ['archived', 'obsolete', 'destroyed'], true)) {
            $hasConflict = true;
            $conflictType = 'archived';
            $conflictMessage = '📦 Belge arşivlenmiş (salt-okunur) — Revizyon yüklenemez';
        }

        return [
            'id' => $doc->id,
            'document_number' => $doc->document_number,
            'title' => $doc->title,
            'status' => $doc->status,
            'status_text' => $doc->status_text,
            'folder_id' => $doc->folder_id,
            'folder_name' => $doc->folder?->name ?? 'Ana Dizin',
            'document_type_id' => $doc->document_type_id,
            'document_type_name' => $doc->documentType?->name ?? '-',
            'related_department_id' => $doc->related_department_id,
            'privacy_level' => $doc->privacy_level,
            'current_version' => $currentVersionStr,
            'current_extension' => strtolower(pathinfo((string) ($doc->currentVersion?->original_file_name ?: $doc->currentVersion?->file_path ?? ''), PATHINFO_EXTENSION)),
            'next_minor_version' => $nextMinor,
            'next_major_version' => $nextMajor,
            'is_locked' => (bool) $doc->is_locked,
            'locked_by_id' => $doc->locked_by,
            'locked_by_name' => $doc->lockedBy?->name,
            'locked_at_human' => $lockedAtHuman,
            'has_conflict' => $hasConflict,
            'conflict_type' => $conflictType,
            'conflict_message' => $conflictMessage,
            'url' => route('documents.show', $doc->id),
        ];
    }
}
