<?php

namespace App\Services;

use App\Models\Document;
use App\Models\User;
use App\Models\DocumentVersion;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use App\Models\AuditLog;
use Exception;
use Illuminate\Support\Facades\Auth;
use App\Notifications\DocumentRevisionAlert;
use App\Notifications\WorkflowActionRequired;
use App\Services\PdfGeneratorService;
use App\Jobs\ProcessDocumentOcr;

class DocumentService
{
    /**
     * Bir dosya veya dosya yolunun SHA-256 içerik özetini (Mükerrer Dosya Kalkanı) hesaplar.
     */
    public function computeFileHash(UploadedFile|string $file): ?string
    {
        $path = $file instanceof UploadedFile ? $file->getRealPath() : $file;
        if (!$path || !file_exists($path)) {
            return null;
        }
        $hash = @hash_file('sha256', $path);
        return is_string($hash) && strlen($hash) === 64 ? strtolower($hash) : null;
    }

    /**
     * Yetkili belgeler arasında SHA-256 içerik özeti veya kritik finansal referans numarası
     * (Fatura No, Teminat Mektubu No, GÇB No, L/C No, Dekont No vb.) eşleşmesi arar.
     *
     * @param array<string, mixed> $metadata
     * @return array<string, mixed>|null
     */
    public function findDuplicateDocument(
        User $user,
        ?string $fileHash,
        ?int $documentTypeId = null,
        array $metadata = []
    ): ?array {
        $authorizedDocIdsSubquery = Document::authorizedForUser($user)->select('id');

        // 1. Kesin İçerik Eşleşmesi (SHA-256)
        if ($fileHash && preg_match('/^[a-f0-9]{64}$/i', $fileHash)) {
            $matchedVersion = DocumentVersion::with([
                'document.folder:id,name',
                'document.documentType:id,name',
                'createdBy:id,name',
            ])
                ->where('file_hash', strtolower($fileHash))
                ->whereIn('document_id', $authorizedDocIdsSubquery)
                ->latest('id')
                ->first();

            if ($matchedVersion && $matchedVersion->document) {
                $doc = $matchedVersion->document;
                return [
                    'reason' => 'file_hash',
                    'reason_label' => 'Birebir aynı dosya içeriği (SHA-256) sistemde zaten mevcut',
                    'document_id' => $doc->id,
                    'document_number' => $doc->document_number,
                    'title' => $doc->title,
                    'version_number' => (string) $matchedVersion->version_number,
                    'uploaded_by' => $matchedVersion->createdBy?->name ?? 'Sistem',
                    'uploaded_at' => $matchedVersion->created_at?->format('d.m.Y H:i') ?? '-',
                    'folder_name' => $doc->folder?->name ?? 'Ana Dizin',
                    'url' => route('documents.show', $doc->id),
                ];
            }
        }

        // 2. Finansal / Kurumsal Referans Numarası Eşleşmesi (Aynı Doküman Tipinde)
        if ($documentTypeId && !empty($metadata)) {
            $refKeys = [
                'mektup_no', 'teminat_mektubu_no', 'fatura_no', 'invoice_no',
                'gcb_no', 'beyanname_no', 'lc_no', 'akreditif_no',
                'dekont_no', 'swift_ref', 'referans_no', 'sozlesme_no', 'kredi_no', 'evrak_no',
            ];

            $docType = \App\Models\DocumentType::find($documentTypeId);
            $labelMap = [];
            if ($docType && is_array($docType->custom_fields)) {
                foreach ($docType->custom_fields as $f) {
                    if (!empty($f['name'])) {
                        $labelMap[$f['name']] = $f['label'] ?? $f['name'];
                    }
                }
            }

            foreach ($metadata as $rawKey => $rawVal) {
                $key = trim((string) $rawKey);
                if (!preg_match('/^[a-zA-Z0-9_]{1,64}$/', $key)) {
                    continue;
                }
                if (is_array($rawVal)) {
                    continue;
                }
                $val = trim((string) $rawVal);
                if ($val === '' || mb_strlen($val, 'UTF-8') < 3) {
                    continue;
                }

                $keyLower = strtolower($key);
                $isRefKey = in_array($keyLower, $refKeys, true)
                    || str_ends_with($keyLower, '_no')
                    || str_ends_with($keyLower, '_numarasi');

                if (!$isRefKey) {
                    continue;
                }

                $jsonPath = '$."' . $key . '"';
                $existingDoc = Document::authorizedForUser($user)
                    ->with(['currentVersion.createdBy:id,name', 'folder:id,name'])
                    ->where('document_type_id', $documentTypeId)
                    ->whereRaw('JSON_VALID(metadata) AND LOWER(TRIM(JSON_UNQUOTE(JSON_EXTRACT(metadata, ?)))) = ?', [
                        $jsonPath,
                        mb_strtolower($val, 'UTF-8'),
                    ])
                    ->latest('id')
                    ->first();

                if ($existingDoc) {
                    $label = $labelMap[$key] ?? ucfirst(str_replace('_', ' ', $key));
                    return [
                        'reason' => 'reference_number',
                        'reason_label' => "Aynı {$label} ({$val}) değerine sahip belge zaten kayıtlı",
                        'document_id' => $existingDoc->id,
                        'document_number' => $existingDoc->document_number,
                        'title' => $existingDoc->title,
                        'version_number' => (string) ($existingDoc->currentVersion?->version_number ?? '1.0'),
                        'uploaded_by' => $existingDoc->currentVersion?->createdBy?->name ?? 'Sistem',
                        'uploaded_at' => $existingDoc->created_at?->format('d.m.Y H:i') ?? '-',
                        'folder_name' => $existingDoc->folder?->name ?? 'Ana Dizin',
                        'url' => route('documents.show', $existingDoc->id),
                    ];
                }
            }
        }

        return null;
    }

    /**
     * Yüklenen dosya için güvenli kayıt uzantısını ve MIME tipini çözer
     * (UYAP .udf dosyalarının PHP fileinfo tarafından .zip'e çevrilmesini engeller).
     *
     * @return array{0: string, 1: string} [extension, mimeType]
     */
    private function resolveStoredExtensionAndMime(UploadedFile $file): array
    {
        return app(UploadFileSecurityService::class)->resolveStoredExtensionAndMime($file);
    }

    /**
     * Yeni bir doküman ve ilk versiyonunu oluşturur.
     * * @param array $data Doğrulanmış form verileri
     * @param UploadedFile $file Yüklenen fiziksel dosya
     * @return Document
     * @throws Exception
     */
    public function storeDocument(array $data, UploadedFile $file): Document
    {
        return DB::transaction(function () use ($data, $file) {

            $expireAt = !empty($data['is_indefinite']) ? null : ($data['expire_at'] ?? null);

            $metadata = $data['metadata'] ?? null;
            if (is_array($metadata) && ($metadata['iso_origin'] ?? 'internal') !== 'external') {
                if (array_key_exists('iso_origin', $metadata)) {
                    $metadata['iso_origin'] = 'internal';
                }
                unset($metadata['iso_external_source']);
            }

            // 1. Ana Dokümanı Oluştur (Değişmeyen üst veri - Metadata)
            /** @var Document $document */
            $document = Document::create([
                'folder_id' => $data['folder_id'],
                'title' => $data['title'],
                'document_number' => $data['document_number'],
                'document_type_id' => $data['document_type_id'],
                'related_department_id' => $data['related_department_id'] ?? null,
                'subject_user_id' => !empty($data['subject_user_id']) ? (int) $data['subject_user_id'] : null,
                'department_retention_years' => isset($data['department_retention_years']) && $data['department_retention_years'] !== '' ? (int) $data['department_retention_years'] : 0,
                'archive_retention_years' => isset($data['archive_retention_years']) && $data['archive_retention_years'] !== '' ? (int) $data['archive_retention_years'] : 0,
                'metadata' => $metadata,
                'privacy_level' => $data['privacy_level'],
                'expire_at' => $expireAt,
                'review_at' => !empty($data['review_at']) ? $data['review_at'] : null,
                'review_period_months' => !empty($data['review_period_months']) ? (int) $data['review_period_months'] : null,
                'validity_description' => $data['validity_description'] ?? null,
                'is_locked' => false,
                'status' => 'draft', // YENİ: Başlangıç statüsü
            ]);

            // YENİ: Etiketleri (Tags) Polymorphic Pivot Tabloya Bağla
            if (!empty($data['tags'])) {
                $document->tags()->sync($data['tags']);
            }

            // 2. Güvenli Dosya Yükleme
            [$storedExt, $storedMime] = $this->resolveStoredExtensionAndMime($file);
            $fileHash = $this->computeFileHash($file);
            $fileName = Str::uuid() . '.' . $storedExt;
            $directory = 'secure_documents/' . date('Y/m');

            $savedPath = app(SecureStorageService::class)->storeUploadedFile($file, $directory, $fileName);

            if (!$savedPath) {
                throw new Exception("Dosya sunucuya yazılırken kritik bir hata oluştu.");
            }

            // 3. İlk Versiyonu Oluştur
            try {
                DocumentVersion::create([
                    'document_id' => $document->id,
                    'version_number' => '1.0',
                    'original_file_name' => $file->getClientOriginalName(),
                    'file_path' => $savedPath,
                    'mime_type' => $storedMime,
                    'file_size' => $file->getSize(),
                    'file_hash' => $fileHash,
                    'created_by' => $data['created_by'] ?? Auth::id(),
                    'is_current' => true,
                ]);
            } catch (Exception $e) {
                // Hata durumunda yetim dosyayı (orphan file) temizle
                app(SecureStorageService::class)->delete($savedPath);
                throw $e;
            }
            ProcessDocumentOcr::dispatch($document)->afterCommit();
            return $document;
        });
    }

    /**
     * İndirme işlemi için güncel versiyonu bulur, loglar ve dosya yolunu döner.
     *
     * @param Document $document
     * @param int $userId İşlemi yapan kullanıcı
     * @param string $ipAddress Kullanıcının IP adresi
     * @param string $userAgent Kullanıcının Tarayıcı bilgisi
     * @return array Dosya yolu ve gösterilecek ismi
     * @throws Exception
     */
    public function downloadDocument(Document $document, int $userId, string $ipAddress, string $userAgent): array
    {
        // 1. Güncel Versiyonu Bul (Modeldeki currentVersion ilişkisini kullanıyoruz)
        $currentVersion = $document->currentVersion;

        if (!$currentVersion) {
            throw new Exception("Bu dokümana ait aktif bir versiyon bulunamadı.");
        }

        // 2. Fiziksel Dosya Kontrolü
        if (!app(SecureStorageService::class)->exists($currentVersion->file_path)) {
            throw new Exception("Fiziksel dosya sunucuda bulunamadı veya taşınmış.");
        }

        // 3. İzlenebilirlik (Audit Logging)
        // Polymorphic ilişki sayesinde tek bir satırla log atıyoruz.
        AuditLog::create([
            'user_id' => $userId,
            'event' => 'downloaded',
            'auditable_type' => Document::class,
            'auditable_id' => $document->id,
            'new_values' => ['version' => $currentVersion->version_number], // Hangi versiyonu indirdi?
            'ip_address' => $ipAddress,
            'user_agent' => $userAgent,
        ]);

        // 4. Controller'a dosya verilerini döndür
        // Kullanıcıya karmaşık UUID ismi yerine, evrak numarası ve versiyonu içeren temiz bir isim veriyoruz.
        $extension = pathinfo($currentVersion->file_path, PATHINFO_EXTENSION);
        $downloadName = sprintf("%s_v%s.%s", $document->document_number, $currentVersion->version_number, $extension);

        return [
            'path' => $currentVersion->file_path,
            'name' => $downloadName
        ];
    }
    /**
     * 1. CHECK-OUT: Belgeyi revizyon için kilitler.
     */
    public function checkoutDocument(Document $document, int $userId, string $ip, string $userAgent): void
    {
        // 1. Durum Kontrolü: Zaten kilitli mi?
        if ($document->is_locked) {
            $lockerName = $document->lockedBy ? $document->lockedBy->name : 'Bilinmeyen Kullanıcı';
            throw new Exception("Bu belge şu anda {$lockerName} tarafından revize edilmektedir. İşlem bitene kadar kilitlidir.");
        }

        // 2. Veritabanı İşlemleri (Transaction)
        DB::transaction(function () use ($document, $userId, $ip, $userAgent) {

            $document->updateQuietly([
                'is_locked' => true,
                'locked_by' => $userId,
                'locked_at' => now(),
            ]);

            AuditLog::create([
                'user_id' => $userId,
                'event' => 'locked_for_revision',
                'auditable_type' => Document::class,
                'auditable_id' => $document->id,
                'new_values' => ['locked_at' => now()->format('d.m.Y H:i')],
                'ip_address' => $ip,
                'user_agent' => $userAgent,
            ]);
        });

        // 3. BİLDİRİM TETİKLEYİCİ (Sadece Transaction başarıyla biterse çalışır)
        // Eğer belgeyi kilitleyen kişi, belgenin sahibi değilse sahibine haber ver!
        if ($document->currentVersion && $document->currentVersion->created_by !== $userId) {
            $owner = User::find($document->currentVersion->created_by);
            $actor = User::find($userId);

            if ($owner && $actor) {
                // Kuyruğa fırlat (Ekranda donma yapmaz)
                $owner->notify(new DocumentRevisionAlert($document, 'checked_out', $actor->name));
            }
        }
    }

    /**
     * Versiyon Hesaplayıcı (Eski Standart: 1 -> 2 -> 3)
     */
    public function calculateNextVersion(?string $currentVersion, string $revisionType = 'minor'): string
    {
        $clean = ltrim(trim((string) $currentVersion), 'vV');
        $currentMaxVersion = $clean !== '' ? (int) $clean : 0;

        return (string) ($currentMaxVersion + 1);
    }

    /**
     * 2. CHECK-IN: Belgeye yeni versiyon ekler, kilidi kaldırır ve ONAY AKIŞINI BAŞTAN BAŞLATIR.
     */
    public function checkinDocument(Document $document, UploadedFile $file, ?string $reason, int $userId, string $revisionType = 'minor'): void
    {
        // Bildirim atılacak onaycıları transaction dışında toplamak için boş bir dizi oluşturuyoruz
        $firstStepUsersToNotify = [];

        DB::transaction(function () use ($document, $file, $reason, $userId, &$firstStepUsersToNotify) {
            // Fiziksel olarak en son eklenen (en büyük ID'li) versiyonu buluyoruz.
            $lastVersion = $document->versions()->withTrashed()->latest('id')->first();
            $currentMaxVersion = $lastVersion ? (int) $lastVersion->version_number : 0;
            $newVersionNumber = $currentMaxVersion + 1;

            // Belgenin halihazırda bir onay akışı (workflow) var mı?
            $hasApprovals = $document->approvals()->exists();

            // SADECE ONAY GEREKMİYORSA ESKİLERİN YAYININI KES (Onay gerekiyorsa onaylanınca kesilecek)
            if (!$hasApprovals) {
                $document->versions()->update(['is_current' => false]);
            }

            [$storedExt, $storedMime] = $this->resolveStoredExtensionAndMime($file);
            $fileHash = $this->computeFileHash($file);
            $fileName = Str::uuid() . '.' . $storedExt;
            $filePath = app(SecureStorageService::class)->storeUploadedFile($file, 'secure_documents', $fileName);

            $newVersion = $document->versions()->create([
                'version_number' => $newVersionNumber,
                'original_file_name' => $file->getClientOriginalName(),
                'file_path' => $filePath,
                'mime_type' => $storedMime,
                'file_size' => $file->getSize(),
                'file_hash' => $fileHash,
                'created_by' => $userId,
                'is_current' => !$hasApprovals, // Onay gerekiyorsa False olarak başlar!
                'revision_reason' => $reason
            ]);

            // --- KİLİT VE AKIŞ GÜNCELLEMESİ ---
            if (!$hasApprovals) {
                // Onay akışı yoksa direkt yayınla ve kilidi aç
                $document->updateQuietly(['is_locked' => false, 'locked_by' => null, 'locked_at' => null, 'status' => 'published']);
            } else {
                // ONAY AKIŞI VARSA: Akışı baştan başlat, kilidi aç, statüyü bekliyor yap!
                $document->updateQuietly(['is_locked' => false, 'locked_by' => null, 'locked_at' => null, 'status' => 'pending_approval']);

                // Eski onayları ve redleri sıfırla ki tekrar onaycıların önüne düşsün
                $document->approvals()->update(['status' => 'pending']);

                // Akışın ilk adımındaki kullanıcıları bul (Bildirim atmak için)
                $minStep = $document->approvals()->min('step_order');
                $firstStepUserIds = $document->approvals()->where('step_order', $minStep)->pluck('user_id');
                $firstStepUsersToNotify = User::whereIn('id', $firstStepUserIds)->get();
            }

            AuditLog::create([
                'user_id' => $userId,
                'event' => 'attachment_version_added',
                'auditable_type' => Document::class,
                'auditable_id' => $document->id,
                'old_values' => ['version' => $lastVersion?->version_number ?? '1.0'],
                'new_values' => [
                    'version' => (string) $newVersionNumber,
                    'revision_reason' => $reason,
                    'status' => $hasApprovals ? 'pending_approval' : 'published',
                ],
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
            ]);

            if (!$hasApprovals) {
                \App\Jobs\ProcessDocumentForRAGJob::dispatch($newVersion)->afterCommit();
            }
        });

        // TRANSACTION BİTTİ, BİLDİRİMLERİ FIRLAT:
        $document->refresh();

        // 1. Belgenin Asıl Sahibine Bildirim (Eğer işlemi başkası yaptıysa)
        $originalOwnerId = $document->versions()->orderBy('version_number', 'asc')->first()->created_by ?? null;
        if ($originalOwnerId && $originalOwnerId !== $userId) {
            $owner = User::find($originalOwnerId);
            $actor = User::find($userId);

            if ($owner && $actor) {
                $owner->notify(new DocumentRevisionAlert($document, 'checked_in', $actor->name));
            }
        }

        if (!empty($firstStepUsersToNotify)) {
            app(DocumentApprovalService::class)->notifyApproversWithActiveProxies($document, $firstStepUsersToNotify, 'pending_your_approval');
        }
        ProcessDocumentOcr::dispatch($document)->afterCommit();
    }

    /**
     * 2.5 ÇOKLU / ÖZEL NUMARALI CHECK-IN:
     * Tek bir kilitleme işleminde bir veya birden fazla revizyonu (ör. geçmiş revizyonlar v2, v3, v4)
     * kullanıcı tarafından belirlenen revizyon numaraları ve açıklamalarıyla atomik olarak yükler.
     *
     * @param Document $document
     * @param array<int, array{file: UploadedFile, version_number?: ?string, revision_reason?: ?string}> $entries
     * @param int $userId
     * @return array<int, DocumentVersion>
     */
    public function checkinMultipleVersions(Document $document, array $entries, int $userId): array
    {
        if (empty($entries)) {
            throw new Exception('Lütfen en az bir revizyon dosyası seçin.');
        }

        // Mevcut (silinmemiş) versiyon numaralarını ve mevcut aktif sürümü al
        $existingVersions = $document->versions()->get();
        $existingNumbers = $existingVersions->pluck('version_number')->map(fn($v) => ltrim(trim((string) $v), 'vV'))->all();
        $currentActiveVersion = $existingVersions->where('is_current', true)->sortByDesc('id')->first();

        $lastVersionAny = $document->versions()->withTrashed()->latest('id')->first();
        $runningMaxInt = $lastVersionAny ? (int) ltrim(trim((string) $lastVersionAny->version_number), 'vV') : 0;
        foreach ($existingNumbers as $numStr) {
            $intVal = (int) $numStr;
            if ($intVal > $runningMaxInt) {
                $runningMaxInt = $intVal;
            }
        }

        // 1. Girdileri normalize et ve çakışmaları önceden yakala
        $normalized = [];
        $seenInBatch = [];

        foreach ($entries as $entry) {
            /** @var UploadedFile|null $file */
            $file = $entry['file'] ?? null;
            if (!$file instanceof UploadedFile) {
                continue;
            }

            $rawVer = isset($entry['version_number']) ? trim((string) $entry['version_number']) : '';
            $cleanVer = ltrim($rawVer, 'vV');

            if ($cleanVer === '') {
                $runningMaxInt++;
                $cleanVer = (string) $runningMaxInt;
            } else {
                $intVal = (int) $cleanVer;
                if ($intVal > $runningMaxInt) {
                    $runningMaxInt = $intVal;
                }
            }

            if (in_array($cleanVer, $existingNumbers, true)) {
                throw new Exception("Bu belgede v{$cleanVer} numaralı sürüm zaten kayıtlı. Lütfen farklı bir revizyon numarası girin.");
            }

            if (in_array($cleanVer, $seenInBatch, true)) {
                throw new Exception("Aynı yükleme içinde v{$cleanVer} revizyon numarası birden fazla kez girildi. Her dosya için benzersiz bir revizyon numarası belirleyin.");
            }

            $seenInBatch[] = $cleanVer;
            $normalized[] = [
                'file' => $file,
                'version_number' => $cleanVer,
                'revision_reason' => isset($entry['revision_reason']) && trim((string) $entry['revision_reason']) !== ''
                    ? trim((string) $entry['revision_reason'])
                    : null,
            ];
        }

        if (empty($normalized)) {
            throw new Exception('Yüklenecek geçerli bir dosya bulunamadı.');
        }

        // 2. Küçük revizyon numarasından büyük revizyon numarasına doğru sırala (v2 -> v3 -> v4)
        usort($normalized, fn($a, $b) => version_compare($a['version_number'], $b['version_number']));

        $firstStepUsersToNotify = [];
        $createdVersions = [];
        $storedPaths = [];

        try {
            DB::transaction(function () use (
                $document,
                $normalized,
                $userId,
                $currentActiveVersion,
                &$firstStepUsersToNotify,
                &$createdVersions,
                &$storedPaths
            ) {
                $hasApprovals = $document->approvals()->exists();
                $highestBatchVersionNumber = $normalized[count($normalized) - 1]['version_number'];

                // Yeni yüklenen en büyük sürüm, mevcut aktif sürümden daha yeni mi (veya aktif sürüm yoksa)?
                $currentActiveNum = $currentActiveVersion ? ltrim(trim((string) $currentActiveVersion->version_number), 'vV') : null;
                $shouldPromoteHighest = ($currentActiveNum === null)
                    || version_compare($highestBatchVersionNumber, $currentActiveNum, '>');

                // Sadece onay akışı yoksa ve daha yeni bir sürüm geliyorsa eskilerin aktifliğini kaldır
                if (!$hasApprovals && $shouldPromoteHighest) {
                    $document->versions()->update(['is_current' => false]);
                }

                $lastIndex = count($normalized) - 1;
                foreach ($normalized as $idx => $item) {
                    /** @var UploadedFile $file */
                    $file = $item['file'];
                    [$storedExt, $storedMime] = $this->resolveStoredExtensionAndMime($file);
                    $fileHash = $this->computeFileHash($file);
                    $fileName = Str::uuid() . '.' . $storedExt;
                    $filePath = app(SecureStorageService::class)->storeUploadedFile($file, 'secure_documents', $fileName);

                    if (!$filePath) {
                        throw new Exception("'{$file->getClientOriginalName()}' dosyası diske yazılırken hata oluştu.");
                    }
                    $storedPaths[] = $filePath;

                    $isHighestInBatch = ($idx === $lastIndex);
                    $isCurrentFlag = $isHighestInBatch && $shouldPromoteHighest && !$hasApprovals;

                    $created = $document->versions()->create([
                        'version_number' => $item['version_number'],
                        'original_file_name' => $file->getClientOriginalName(),
                        'file_path' => $filePath,
                        'mime_type' => $storedMime,
                        'file_size' => $file->getSize(),
                        'file_hash' => $fileHash,
                        'created_by' => $userId,
                        'is_current' => $isCurrentFlag,
                        'revision_reason' => $item['revision_reason'],
                    ]);

                    $createdVersions[] = $created;
                }

                // Kilit ve Akış Güncellemesi
                if (!$hasApprovals || !$shouldPromoteHighest) {
                    $document->updateQuietly([
                        'is_locked' => false,
                        'locked_by' => null,
                        'locked_at' => null,
                        'status' => $document->status === 'pending_approval' ? $document->status : 'published',
                    ]);
                } else {
                    $document->updateQuietly([
                        'is_locked' => false,
                        'locked_by' => null,
                        'locked_at' => null,
                        'status' => 'pending_approval',
                    ]);

                    $document->approvals()->update(['status' => 'pending']);

                    $minStep = $document->approvals()->min('step_order');
                    $firstStepUserIds = $document->approvals()->where('step_order', $minStep)->pluck('user_id');
                    $firstStepUsersToNotify = User::whereIn('id', $firstStepUserIds)->get();
                }

                $uploadedNumbers = array_map(fn($v) => 'v' . $v->version_number, $createdVersions);
                AuditLog::create([
                    'user_id' => $userId,
                    'event' => 'attachment_version_added',
                    'auditable_type' => Document::class,
                    'auditable_id' => $document->id,
                    'old_values' => ['version' => $currentActiveNum ?? '1.0'],
                    'new_values' => [
                        'versions' => implode(', ', $uploadedNumbers),
                        'count' => count($createdVersions),
                        'revision_reason' => $createdVersions[count($createdVersions) - 1]->revision_reason,
                        'status' => $document->status,
                    ],
                    'ip_address' => request()->ip(),
                    'user_agent' => request()->userAgent(),
                ]);

                $latestCreated = $createdVersions[count($createdVersions) - 1];
                if ($latestCreated->is_current) {
                    \App\Jobs\ProcessDocumentForRAGJob::dispatch($latestCreated)->afterCommit();
                }
            });
        } catch (Exception $e) {
            foreach ($storedPaths as $orphanPath) {
                app(SecureStorageService::class)->delete($orphanPath);
            }
            throw $e;
        }

        // Transaction sonrası bildirimler ve OCR
        $document->refresh();

        $originalOwnerId = $document->versions()->orderBy('id', 'asc')->first()->created_by ?? null;
        if ($originalOwnerId && (int) $originalOwnerId !== (int) $userId) {
            $owner = User::find($originalOwnerId);
            $actor = User::find($userId);

            if ($owner && $actor) {
                $owner->notify(new DocumentRevisionAlert($document, 'checked_in', $actor->name));
            }
        }

        if (!empty($firstStepUsersToNotify)) {
            app(DocumentApprovalService::class)->notifyApproversWithActiveProxies($document, $firstStepUsersToNotify, 'pending_your_approval');
        }

        ProcessDocumentOcr::dispatch($document)->afterCommit();

        return $createdVersions;
    }

    /**
     * 3. FORCE UNLOCK: Yöneticiler için zorunlu gerekçeli ve bildirimli zorla kilit açma metodu.
     */
    public function forceUnlock(Document $document, int $userId, string $ip, string $userAgent, ?string $reason = null): void
    {
        if (!$document->is_locked) {
            throw new Exception("Belge zaten kilitli değil.");
        }

        $oldLockerUser = $document->lockedBy;

        DB::transaction(function () use ($document, $userId, $ip, $userAgent, $reason, $oldLockerUser) {
            $oldLockerName = $oldLockerUser ? $oldLockerUser->name : 'Bilinmeyen';

            $document->updateQuietly([
                'is_locked' => false,
                'locked_by' => null,
                'locked_at' => null,
            ]);

            AuditLog::create([
                'user_id' => $userId,
                'event' => 'force_unlocked_by_admin',
                'auditable_type' => Document::class,
                'auditable_id' => $document->id,
                'old_values' => ['locked_by' => $oldLockerName],
                'new_values' => array_filter(['reason' => $reason]),
                'ip_address' => $ip,
                'user_agent' => $userAgent,
            ]);
        });

        // Kilidi kırılan kullanıcıya (işlemi yapan kendisi değilse) bildirim gönder
        if ($oldLockerUser && (int) $oldLockerUser->id !== (int) $userId) {
            $actor = User::find($userId);
            $actorName = $actor ? $actor->name : 'Sistem Yöneticisi';
            $oldLockerUser->notify(new DocumentRevisionAlert($document, 'force_unlocked', $actorName, $reason));
        }
    }
    /**
     * UI için Bildirim Gidebilecek Üst Yöneticileri Departmana Göre Gruplayarak Getirir.
     */
    public function getNotifiableSuperiors(User $user)
    {
        $isAdmin = $user->hasAnyRole(['Super Admin', 'Admin']);
        $userMaxLevel = $user->roles()->max('hierarchy_level') ?? 0;

        // Adminler otomatik olarak global yetkiye sahiptir
        $hasGlobalNotify = $isAdmin;
        if (!$hasGlobalNotify) {
            try {
                $hasGlobalNotify = $user->hasPermissionTo('notify.global');
            } catch (\Spatie\Permission\Exceptions\PermissionDoesNotExist $e) {
            }
        }

        $query = User::with(['department', 'roles'])
            ->where('is_active', true)
            ->where('id', '!=', $user->id);

        // HİYERARŞİ ÇÖZÜMÜ: Eğer kullanıcı Super Admin veya Admin DEĞİLSE kendinden üstleri arasın.
        // Yöneticiler bu sınıra takılmadan bildirim atabilecek tüm listeyi görebilir.
        if (!$isAdmin) {
            $query->whereHas('roles', function ($q) use ($userMaxLevel) {
                $q->where('hierarchy_level', '>', $userMaxLevel);
            });
        }

        // Global yetkisi YOKSA, sadece KENDİ departmanındaki üstlerini görsün
        if (!$hasGlobalNotify) {
            $query->where('department_id', $user->department_id);
        }

        return $query->get()->groupBy(function ($u) {
            return $u->department ? $u->department->name : __('Bağımsız Yöneticiler');
        });
    }

    /**
     * Belge Yüklendikten Sonra Seçili Yöneticilere Bildirim Atar ve Pivot Loga Yazar.
     */
    public function notifySuperiors(Document $document, array $notifiedUserIds, User $uploader): void
    {
        if (empty($notifiedUserIds)) return;

        $validUsers = User::whereIn('id', $notifiedUserIds)->get();
        $usersToNotify = collect();

        foreach ($validUsers as $targetUser) {
            /** @var User|\Spatie\Permission\Traits\HasRoles $targetUser */
            // GÜVENLİK DUVARI: Belge "Çok Gizli" ise ve yöneticinin bunu görme yetkisi yoksa, formu bypass etmiş olsa bile atla!
            if ($document->privacy_level === 'strictly_confidential') {
                $hasClearance = false;
                try {
                    $hasClearance = $targetUser->hasPermissionTo('document.view_strictly_confidential');
                } catch (\Spatie\Permission\Exceptions\PermissionDoesNotExist $e) {
                }

                if (!$hasClearance) continue;
            }

            $usersToNotify->push($targetUser);
        }

        if ($usersToNotify->isNotEmpty()) {
            // 1. Audit Pivot Tablosuna Yaz
            $document->notifiedUsers()->syncWithoutDetaching($usersToNotify->pluck('id')->toArray());

            // 2. Bildirimleri Fırlat
            \Illuminate\Support\Facades\Notification::send(
                $usersToNotify,
                new \App\Notifications\DocumentUploadedNotification($document, $uploader)
            );
        }
    }

    /**
     * Kurumsal Toplu Belge Yükleme ve Akıllı Form Belge Üretim Motoru (Batch/Smart Store)
     */
    public function batchStore(array $globalData, ?array $files, array $documentsMeta, array $approvers, array $notifiedUserIds, User $user, ?string $ip, ?string $userAgent): array
    {
        // GÜVENLİK ZIRHI: Hedef klasöre belge yükleme yetkisini sunucu tarafında da doğrula
        $targetFolder = \App\Models\Folder::with('departments')->findOrFail($globalData['folder_id']);
        if (
            $user->id !== 1 &&
            !$user->hasAnyRole(['Super Admin', 'Admin']) &&
            !$user->can('uploadDocument', $targetFolder) &&
            !$user->can('update', $targetFolder)
        ) {
            throw new Exception('Seçilen klasöre yeni belge yükleme yetkiniz bulunmamaktadır.');
        }

        $createdDocuments = [];
        $isFormBased = filter_var($globalData['is_form_based_submission'] ?? false, FILTER_VALIDATE_BOOLEAN);

        // DB::transaction ile Atomik Güvence Kalkanı
        DB::transaction(function () use ($globalData, $files, $documentsMeta, $approvers, $user, $ip, $userAgent, $isFormBased, &$createdDocuments) {

            // Hukuk / Departman Onay Hiyerarşi Mantığı
            if ($user->department && $user->department->requires_approval_on_upload) {
                $deptAdmin = User::role('Admin')->where('department_id', $user->department_id)->first() ?? User::role('Super Admin')->first();
                if ($deptAdmin) {
                    foreach ($approvers as &$app) {
                        $app['step_order'] += 1;
                    }
                    array_unshift($approvers, ['user_id' => $deptAdmin->id, 'step_order' => 1]);
                }
            }

            // Sürücü Array Seçimi (Form bazlıysa metadata kartlarını, değilse fiziksel dosyaları baz al)
            $loopTarget = $isFormBased ? $documentsMeta : $files;

            foreach ($loopTarget as $index => $item) {
                $docMeta = $documentsMeta[$index];
                $singleData = array_merge($globalData, $docMeta);

                // Numaratörü çalıştır (Her evraka özel kurumsal numara)
                $singleData['document_number'] = app(\App\Services\DocumentNumberService::class)->generateNextNumber($globalData['folder_id']);

                if ($isFormBased) {
                    // --- SMART FORM BELGE ÜRETİM ALTYAPISI ---
                    $documentType = \App\Models\DocumentType::findOrFail($docMeta['document_type_id']);

                    // 1. Ham PDF Çıktısını Al
                    $pdfBinary = app(PdfGeneratorService::class)->generateHtmlDocument(
                        $docMeta['title'],
                        $docMeta['metadata'] ?? [],
                        $documentType->custom_fields ?? []
                    );

                    // 2. Adapter Yaklaşımı: Binary veriyi geçici bir dosyaya yaz ve UploadedFile'a simüle et
                    $tmpFilePath = tempnam(sys_get_temp_dir(), 'koksan_dms_');
                    file_put_contents($tmpFilePath, $pdfBinary);

                    $virtualFile = new UploadedFile(
                        $tmpFilePath,
                        Str::slug($docMeta['title']) . '.pdf',
                        'application/pdf',
                        null,
                        true // Test/Sanal yükleme modu aktif
                    );

                    try {
                        // Mevcut güvenli store motorunu çalıştır
                        $document = $this->storeDocument($singleData, $virtualFile);
                    } finally {
                        // Performans ve çöp birikimini önlemek amacıyla geçici dosyayı imha et
                        if (file_exists($tmpFilePath)) {
                            @unlink($tmpFilePath);
                        }
                    }
                } else {
                    // --- STANDART FİZİKSEL DOSYA YÜKLEME AKIŞI ---
                    $file = $files[$index];
                    $document = $this->storeDocument($singleData, $file);
                }

                // Single Source of Truth: Diskte daima ham, antetsiz orijinal dosya saklanır.
                // ISO antet (DocumentStamperService) ve DLP filigranı (SecurityWatermarkService)
                // yalnızca indirme ve önizleme anında (on-the-fly) uygulanır.

                // İş Akışı (Workflow) Yönetimi Tetiği
                if (count($approvers) > 0) {
                    app(\App\Services\DocumentApprovalService::class)->startWorkflow($document, $approvers, $user->id, $ip ?? '0.0.0.0', $userAgent ?? 'Unknown');
                } else {
                    $document->updateQuietly(['status' => 'published']);
                    if ($document->currentVersion) {
                        \App\Jobs\ProcessDocumentForRAGJob::dispatch($document->currentVersion)->afterCommit();
                    }
                }
                // --- KÖKSAN SECURE GUEST TOKEN MOTORU (DİNAMİK TARİHLİ) ---
                // if (!empty($globalData['external_emails'])) {
                //     $this->processExternalShares(
                //         $document,
                //         $globalData['external_emails'],
                //         $globalData['external_note'] ?? null,
                //         $globalData['external_expires_at'] ?? null, // Formdan gelen dinamik tarih paslanıyor
                //         $user->id
                //     );
                // }
                $createdDocuments[] = $document;
            }
        });

        // Toplu Bildirim ve Arşiv Dağıtım Motorunu Tetikle
        $this->notifySuperiorsBatch($createdDocuments, $notifiedUserIds, $user);

        return $createdDocuments;
    }

    /**
     * Toplu Yükleme Bildirim ve Audit Log Motoru (DEBUG VERSİYONU)
     */
    public function notifySuperiorsBatch(array $documents, array $notifiedUserIds, User $uploader): void
    {
        \Illuminate\Support\Facades\Log::info('--- BİLDİRİM TESTİ BAŞLADI ---');
        \Illuminate\Support\Facades\Log::info('1. Fonksiyon tetiklendi. Formdan gelen Yönetici ID listesi:', $notifiedUserIds);

        if (empty($notifiedUserIds) || empty($documents)) {
            \Illuminate\Support\Facades\Log::warning('2. HATA: Bildirim iptal edildi! Çünkü seçili yönetici yok veya belge listesi boş geldi.');
            return;
        }

        $validUsers = User::whereIn('id', $notifiedUserIds)->get();
        $usersToNotify = collect();

        foreach ($validUsers as $targetUser) {
            $allowedDocs = collect();

            foreach ($documents as $doc) {
                /** @var User|\Spatie\Permission\Traits\HasRoles $targetUser */
                if ($doc->privacy_level === 'strictly_confidential') {
                    try {
                        if ($targetUser->hasPermissionTo('document.view_strictly_confidential')) {
                            $allowedDocs->push($doc);
                        }
                    } catch (Exception $e) {
                    }
                } else {
                    $allowedDocs->push($doc);
                }
            }

            if ($allowedDocs->isNotEmpty()) {
                foreach ($allowedDocs as $d) {
                    $d->notifiedUsers()->syncWithoutDetaching([$targetUser->id]);
                }
                $usersToNotify->push($targetUser);
            }
        }

        \Illuminate\Support\Facades\Log::info('3. Güvenlik filtresinden geçen ve bildirim atılacak son kişi sayısı: ' . $usersToNotify->count());

        if ($usersToNotify->isNotEmpty()) {
            try {
                \Illuminate\Support\Facades\Notification::send(
                    $usersToNotify,
                    new \App\Notifications\BatchDocumentUploadedNotification($documents, $uploader)
                );
                \Illuminate\Support\Facades\Log::info('4. BAŞARILI! Notification::send komutu çalıştırıldı ve işlem kuyruğa atıldı.');
            } catch (Exception $e) {
                \Illuminate\Support\Facades\Log::error('5. KRİTİK HATA: Bildirim gönderilirken kod çöktü: ' . $e->getMessage());
            }
        } else {
            \Illuminate\Support\Facades\Log::warning('4. İPTAL: Güvenlik duvarından (Clearance) geçebilen hiçbir yönetici kalmadı.');
        }
        \Illuminate\Support\Facades\Log::info('--- BİLDİRİM TESTİ BİTTİ ---');
    }
    /**
     * Sürükle-Bırak Belge Taşıma İş Mantığı
     */
    public function moveDocument(Document $document, \App\Models\Folder $targetFolder, int $userId, string $ip, string $userAgent): void
    {
        // Kural: Zaten aynı klasördeyse işlem yapma
        if ($document->folder_id === $targetFolder->id) {
            throw new Exception("Belge zaten hedef klasörde bulunuyor.");
        }

        // Kural: Kilitli belgeler (Check-out) başkası tarafından taşınamaz
        if ($document->is_locked && $document->locked_by !== $userId) {
            throw new Exception("Bu belge kilitli olduğu için taşınamaz.");
        }

        DB::transaction(function () use ($document, $targetFolder, $userId, $ip, $userAgent) {
            $oldFolderId = $document->folder_id;
            $oldDocumentNumber = $document->document_number;

            // 1. Zeki Numara Motoru: Yeni klasörün sıradaki numarasını al
            $newDocumentNumber = app(\App\Services\DocumentNumberService::class)->generateNextNumber($targetFolder->id);

            // 2. Belgeyi Güncelle (Akıllı Departman Çözümleme: Çoklu departmanlı klasörlerde asla rastgele ilk departmanı atama)
            $targetFolder->loadMissing('departments');
            $actor = User::find($userId);
            $originalCreator = $document->versions()->orderBy('id', 'asc')->with('createdBy')->first()?->createdBy;
            $targetDepartmentId = app(DocumentDepartmentResolver::class)->resolve(
                folder: $targetFolder,
                requestedDepartmentId: null,
                actor: $actor,
                privacyLevel: $document->privacy_level,
                existingDepartmentId: $document->related_department_id ? (int) $document->related_department_id : null,
                isCreating: false,
                folderChanged: true,
                originalCreator: $originalCreator
            );

            $document->updateQuietly([
                'folder_id' => $targetFolder->id,
                'document_number' => $newDocumentNumber,
                'related_department_id' => $targetDepartmentId
            ]);

            // 3. İzlenebilirlik (Audit Log)
            AuditLog::create([
                'user_id' => $userId,
                'event' => 'document_moved',
                'auditable_type' => Document::class,
                'auditable_id' => $document->id,
                'old_values' => [
                    'folder_id' => $oldFolderId,
                    'document_number' => $oldDocumentNumber
                ],
                'new_values' => [
                    'folder_id' => $targetFolder->id,
                    'document_number' => $newDocumentNumber,
                    'department_id' => $targetDepartmentId
                ],
                'ip_address' => $ip,
                'user_agent' => $userAgent,
            ]);
        });
    }
    /**
     * Harici dış paydaşlar için güvenli erişim jetonu üretir ve bildirim fırlatır.
     */
    /**
     * Harici dış paydaşlar için kullanıcı seçimli esnek erişim jetonu üretir.
     */
    private function processExternalShares(
        Document $document,
        array $emails,
        ?string $note,
        ?string $expiresAt,
        int $creatorId,
        ?string $pin = null,
        ?int $maxViews = null
    ): void {
        $parsedExpiry = $expiresAt ? \Illuminate\Support\Carbon::parse($expiresAt) : null;
        $cleanPin = $pin !== null && trim($pin) !== '' ? trim($pin) : null;
        $hashedPin = $cleanPin !== null ? \Illuminate\Support\Facades\Hash::make($cleanPin) : null;
        $encryptedPin = $cleanPin !== null ? \Illuminate\Support\Facades\Crypt::encryptString($cleanPin) : null;
        $cleanMaxViews = ($maxViews !== null && $maxViews > 0) ? $maxViews : null;

        foreach ($emails as $email) {
            // Kriptografik güvenli benzersiz token
            $token = Str::random(64);

            \App\Models\DocumentExternalShare::create([
                'document_id' => $document->id,
                'email' => $email,
                'token' => $token,
                'personal_note' => $note,
                'access_pin' => $hashedPin,
                'access_pin_encrypted' => $encryptedPin,
                'max_views' => $cleanMaxViews,
                'expires_at' => $parsedExpiry,
                'created_by' => $creatorId
            ]);

            // Asenkron e-posta bildirimi fırlatılıyor
            \Illuminate\Support\Facades\Notification::route('mail', $email)
                ->notify(new \App\Notifications\ExternalDocumentSharedNotification($document, $token, $note, $cleanPin !== null));
        }
    }
    /**
     * Dış Paydaşlar İçin Bağımsız Paylaşım Tetikleyicisi
     */
    public function shareWithExternalStakeholders(
        Document $document,
        array $emails,
        ?string $note,
        ?string $expiresAt,
        int $userId,
        ?string $pin = null,
        ?int $maxViews = null
    ): void {
        $this->processExternalShares($document, $emails, $note, $expiresAt, $userId, $pin, $maxViews);
    }
    /**
     * Kullanıcının daha önce en az 1 kez belge veya klasör paylaştığı tüm e-posta adreslerini
     * en son ve en sık kullanılanlara göre öneri listesi olarak getirir.
     */
    public function getFrequentExternalEmails(int $userId, int $limit = 200): array
    {
        return \App\Models\DocumentExternalShare::where('created_by', $userId)
            ->whereNotNull('email')
            ->where('email', '!=', '')
            ->select('email', DB::raw('COUNT(*) as total'), DB::raw('MAX(created_at) as last_used_at'))
            ->groupBy('email')
            ->orderByDesc('last_used_at')
            ->orderByDesc('total')
            ->limit($limit)
            ->pluck('email')
            ->map(fn ($e) => trim((string) $e))
            ->filter()
            ->unique(fn ($e) => strtolower($e))
            ->values()
            ->toArray();
    }

    /**
     * Kullanıcının yetkisine göre belgeye ait sistem ve okuma loglarını döndürür
     */
    public function getDocumentLogsForUser(Document $document, User $user, bool $isOwner): array
    {
        $auditLogs = collect();
        $readLogs = collect();

        // Sadece yetkililer ve belge sahibi görebilir
        if ($user->hasAnyRole(['Super Admin', 'Admin', 'Direktör', 'Müdür']) || $isOwner) {
            $auditLogs = AuditLog::with('user')
                ->where('auditable_type', Document::class)
                ->where('auditable_id', $document->id)
                ->latest()
                ->get();

            $readLogs = \App\Models\DocumentReadLog::with('user')
                ->where('document_id', $document->id)
                ->latest()
                ->get();
        }

        return [
            'auditLogs' => $auditLogs,
            'readLogs'  => $readLogs
        ];
    }
    /**
     * Spesifik bir versiyonun (revizyonun) versiyon numarasını, revizyon notunu veya fiziksel dosyasını günceller.
     */
    public function updateVersion(
        Document $document,
        DocumentVersion $version,
        ?string $reason,
        ?UploadedFile $file,
        int $userId,
        string $ip,
        string $userAgent,
        ?string $newVersionNumber = null
    ): void {
        // Güvenlik: Versiyon gerçekten bu belgeye mi ait?
        if ($version->document_id !== $document->id) {
            throw new Exception("Güvenlik İhlali: Bu versiyon belirtilen belgeye ait değil.");
        }

        $cleanVersionNumber = $newVersionNumber !== null && trim($newVersionNumber) !== ''
            ? ltrim(trim($newVersionNumber), 'vV')
            : null;

        if ($cleanVersionNumber !== null && $cleanVersionNumber !== (string) $version->version_number) {
            $existsConflict = $document->versions()
                ->where('id', '!=', $version->id)
                ->where('version_number', $cleanVersionNumber)
                ->exists();

            if ($existsConflict) {
                throw new Exception("Bu belgede v{$cleanVersionNumber} numaralı bir sürüm zaten mevcut. Lütfen farklı bir versiyon numarası girin.");
            }
        }

        DB::transaction(function () use ($document, $version, $reason, $file, $userId, $ip, $userAgent, $cleanVersionNumber) {
            $oldValues = $version->toArray();
            $newValues = ['revision_reason' => $reason];

            if ($cleanVersionNumber !== null) {
                $newValues['version_number'] = $cleanVersionNumber;
            }

            // 1. EĞER YENİ DOSYA YÜKLENMİŞSE (Fiziksel Dosya Güncellemesi)
            if ($file) {
                [$storedExt, $storedMime] = $this->resolveStoredExtensionAndMime($file);
                $fileHash = $this->computeFileHash($file);
                $fileName = Str::uuid() . '.' . $storedExt;
                $directory = 'secure_documents/' . date('Y/m');
                $filePath = app(SecureStorageService::class)->storeUploadedFile($file, $directory, $fileName);

                if (!$filePath) {
                    throw new Exception("Yeni dosya sunucuya yazılırken kritik bir hata oluştu.");
                }

                $newValues['file_path'] = $filePath;
                $newValues['original_file_name'] = $file->getClientOriginalName();
                $newValues['mime_type'] = $storedMime;
                $newValues['file_size'] = $file->getSize();
                $newValues['file_hash'] = $fileHash;
            }

            // 2. Veritabanını Güncelle
            $version->updateQuietly($newValues);

            // 3. İzlenebilirlik (Audit Log)
            AuditLog::create([
                'user_id' => $userId,
                'event' => 'version_updated',
                'auditable_type' => Document::class,
                'auditable_id' => $document->id,
                'old_values' => [
                    'version_number' => $oldValues['version_number'],
                    'revision_reason' => $oldValues['revision_reason'],
                    'original_file_name' => $oldValues['original_file_name'] ?? null,
                ],
                'new_values' => [
                    'version_number' => $version->version_number,
                    'revision_reason' => $version->revision_reason,
                    'original_file_name' => $version->original_file_name,
                    'file_changed' => $file ? true : false,
                ],
                'ip_address' => $ip,
                'user_agent' => $userAgent,
            ]);

            // Eğer dosya değiştiyse ve güncellenen versiyon aktif versiyonsa OCR ve RAG motorunu tekrar tetikle
            if ($file && $version->is_current) {
                ProcessDocumentOcr::dispatch($document)->afterCommit();
                if (in_array($document->status, ['published', 'approved'])) {
                    \App\Jobs\ProcessDocumentForRAGJob::dispatch($version)->afterCommit();
                }
            }
        });
    }

    /**
     * Spesifik bir versiyonu siler ve (gerekirse) Rollback işlemini otomatik yapar.
     */
    public function deleteVersion(Document $document, DocumentVersion $version, int $userId, string $ip, string $userAgent): void
    {
        if ($version->document_id !== $document->id) {
            throw new Exception("Güvenlik İhlali: Bu versiyon belirtilen belgeye ait değil.");
        }

        DB::transaction(function () use ($document, $version, $userId, $ip, $userAgent) {
            // 1. ZIRH: Belgenin tek (ilk) versiyonu silinemez!
            $totalVersions = $document->versions()->count();
            if ($totalVersions <= 1) {
                throw new Exception("Bu belgenin tek/ilk versiyonu silinemez. Sistemi tutarlı tutmak için belgeyi tamamen silmelisiniz.");
            }

            $wasCurrent = $version->is_current;
            $deletedVersionNumber = $version->version_number;

            // 2. Versiyonu Veritabanından Sil (Soft Delete model kullandığın için eski fiziksel dosya da DB kaydı da güvenle korunur)
            $version->delete();

            $newCurrentVersion = null;

            // 3. AKILLI ROLLBACK MANTIĞI: Eğer silinen versiyon sistemdeki "Aktif (is_current=true)" versiyon ise;
            if ($wasCurrent) {
                /** @var DocumentVersion|null $newCurrentVersion */
                // Silinmemiş kalan versiyonlar arasından son yükleneni (id bazlı) bul ve onu güncel yap
                $newCurrentVersion = $document->versions()->orderBy('id', 'desc')->first();
                if ($newCurrentVersion) {
                    $newCurrentVersion->updateQuietly(['is_current' => true]);
                }
            }

            // 4. İzlenebilirlik (Audit Log)
            AuditLog::create([
                'user_id' => $userId,
                'event' => 'version_deleted',
                'auditable_type' => Document::class,
                'auditable_id' => $document->id,
                'old_values' => [
                    'deleted_version' => $deletedVersionNumber, 
                    'was_current' => $wasCurrent
                ],
                'new_values' => [
                    'rollback_to_version' => $newCurrentVersion ? $newCurrentVersion->version_number : 'Yok'
                ],
                'ip_address' => $ip,
                'user_agent' => $userAgent,
            ]);
        });
    }

    /**
     * iLovePDF Tarzı Asenkron Toplu Yükleme & Akıllı Revizyon Orkestratörü
     * Her bir dosyayı kendi izole XHR isteğinde atomik olarak işler (Yeni Belge veya Mevcut Belgeye Revizyon).
     */
    public function uploadSingleItemInBatch(array $data, UploadedFile $file, User $user, string $ip, string $userAgent): array
    {
        $mode = $data['mode'] ?? 'new';
        $approvers = $data['approvers'] ?? [];
        $notifiedUserIds = $data['notified_user_ids'] ?? [];

        // Departman zorunlu onay politikası kontrolü
        if ($user->department && $user->department->requires_approval_on_upload) {
            $deptAdmin = User::role('Admin')->where('department_id', $user->department_id)->first()
                ?? User::role('Super Admin')->first();
            if ($deptAdmin) {
                $alreadyInList = collect($approvers)->contains(fn($a) => (int) ($a['user_id'] ?? 0) === (int) $deptAdmin->id);
                if (!$alreadyInList) {
                    foreach ($approvers as &$app) {
                        $app['step_order'] = ((int) ($app['step_order'] ?? 1)) + 1;
                    }
                    array_unshift($approvers, ['user_id' => $deptAdmin->id, 'step_order' => 1]);
                }
            }
        }

        // Etiketleri (sayısal ID veya yeni metin) çözümle
        $tagIds = [];
        if (!empty($data['tags']) && is_array($data['tags'])) {
            foreach ($data['tags'] as $tag) {
                if (is_numeric($tag)) {
                    $tagIds[] = (int) $tag;
                } elseif (is_string($tag) && trim($tag) !== '') {
                    $newTag = \App\Models\Tag::firstOrCreate(['name' => trim($tag)]);
                    $tagIds[] = $newTag->id;
                }
            }
        }

        if ($mode === 'revision') {
            $targetDocId = (int) ($data['target_document_id'] ?? 0);
            /** @var Document $document */
            $document = Document::with(['currentVersion', 'lockedBy', 'approvals'])->findOrFail($targetDocId);

            // 1. Yetki Kalkanı
            if (!$user->can('view', $document) || !$user->can('checkout', $document)) {
                throw new Exception('Bu belgeye yeni revizyon yükleme yetkiniz bulunmamaktadır.');
            }

            // 2. Çakışma Kalkanı (Başkası tarafından kilitli / Onay sürecinde / Arşivde)
            if ($document->is_locked && (int) $document->locked_by !== (int) $user->id) {
                $lockerName = $document->lockedBy?->name ?? 'Başka bir kullanıcı';
                throw new Exception("Bu belge şu anda {$lockerName} tarafından kilitli olduğu için revizyon yüklenemez.");
            }
            if (in_array($document->status, ['pending_approval', 'pending'], true)) {
                throw new Exception('Bu belge şu anda onay sürecinde olduğu için yeni revizyon yüklenemez.');
            }
            if (in_array($document->status, ['archived', 'obsolete', 'destroyed'], true)) {
                throw new Exception('Arşivlenmiş (salt-okunur) belgelere yeni revizyon yüklenemez.');
            }

            $revisionType = in_array(($data['revision_type'] ?? 'minor'), ['minor', 'major'], true)
                ? $data['revision_type']
                : 'minor';
            $revisionReason = $data['revision_reason'] ?? null;

            $firstStepUsersToNotify = collect();
            $oldVersionStr = '1.0';
            $newVersionNumber = '1.1';

            DB::transaction(function () use (
                $document,
                $file,
                $user,
                $ip,
                $userAgent,
                $revisionType,
                $revisionReason,
                $approvers,
                $tagIds,
                $data,
                &$firstStepUsersToNotify,
                &$oldVersionStr,
                &$newVersionNumber
            ) {
                $lastVersion = $document->versions()->withTrashed()->latest('id')->first();
                $oldVersionStr = (string) ($lastVersion?->version_number ?? '1.0');
                $newVersionNumber = $this->calculateNextVersion($oldVersionStr, $revisionType);

                $hasExistingApprovals = $document->approvals()->exists();
                $hasNewApprovers = !empty($approvers);
                $requiresApproval = $hasNewApprovers || $hasExistingApprovals;

                if (!$requiresApproval) {
                    $document->versions()->update(['is_current' => false]);
                }

                [$storedExt, $storedMime] = $this->resolveStoredExtensionAndMime($file);
                $fileHash = $this->computeFileHash($file);
                $fileName = Str::uuid() . '.' . $storedExt;
                $directory = 'secure_documents/' . date('Y/m');
                $filePath = app(SecureStorageService::class)->storeUploadedFile($file, $directory, $fileName);

                if (!$filePath) {
                    throw new Exception('Revizyon dosyası diske yazılırken hata oluştu.');
                }

                $newVersion = $document->versions()->create([
                    'version_number' => $newVersionNumber,
                    'original_file_name' => $file->getClientOriginalName(),
                    'file_path' => $filePath,
                    'mime_type' => $storedMime,
                    'file_size' => $file->getSize(),
                    'file_hash' => $fileHash,
                    'created_by' => $user->id,
                    'is_current' => !$requiresApproval,
                    'revision_reason' => $revisionReason,
                ]);

                // Opsiyonel: Kart üzerinde başlık, geçerlilik tarihi veya etiket güncellendiyse uygula
                $docUpdates = [
                    'is_locked' => false,
                    'locked_by' => null,
                    'locked_at' => null,
                    'status' => $requiresApproval ? 'pending_approval' : 'published',
                ];
                if (!empty($data['title']) && $data['title'] !== $document->title) {
                    $docUpdates['title'] = $data['title'];
                }
                if (!empty($data['document_type_id']) && (int) $data['document_type_id'] !== (int) $document->document_type_id) {
                    $docUpdates['document_type_id'] = (int) $data['document_type_id'];
                }
                if (array_key_exists('subject_user_id', $data) && !empty($data['subject_user_id'])) {
                    $docUpdates['subject_user_id'] = (int) $data['subject_user_id'];
                }
                if (array_key_exists('expire_at', $data) || !empty($data['is_indefinite'])) {
                    $docUpdates['expire_at'] = !empty($data['is_indefinite']) ? null : ($data['expire_at'] ?: $document->expire_at);
                }
                if (!empty($data['review_at'])) {
                    $docUpdates['review_at'] = $data['review_at'];
                }
                if (!empty($data['validity_description'])) {
                    $docUpdates['validity_description'] = $data['validity_description'];
                }
                if (!empty($data['metadata']) && is_array($data['metadata'])) {
                    $docUpdates['metadata'] = array_merge((array) ($document->metadata ?? []), $data['metadata']);
                }

                $document->updateQuietly($docUpdates);

                if (!empty($tagIds)) {
                    $document->tags()->syncWithoutDetaching($tagIds);
                }

                if ($hasNewApprovers) {
                    $document->approvals()->delete();
                    foreach ($approvers as $approver) {
                        $roleType = in_array(($approver['role_type'] ?? 'approver'), ['reviewer', 'approver'], true)
                            ? $approver['role_type']
                            : 'approver';
                        \App\Models\DocumentApproval::create([
                            'document_id' => $document->id,
                            'user_id' => $approver['user_id'],
                            'step_order' => $approver['step_order'],
                            'role_type' => $roleType,
                            'status' => 'pending',
                        ]);
                    }
                } elseif ($hasExistingApprovals) {
                    $document->approvals()->update(['status' => 'pending', 'action_date' => null]);
                }

                if ($requiresApproval) {
                    $minStep = $document->approvals()->min('step_order');
                    $firstStepUserIds = $document->approvals()->where('step_order', $minStep)->pluck('user_id');
                    $firstStepUsersToNotify = User::whereIn('id', $firstStepUserIds)->get();
                }

                AuditLog::create([
                    'user_id' => $user->id,
                    'event' => 'attachment_version_added',
                    'auditable_type' => Document::class,
                    'auditable_id' => $document->id,
                    'old_values' => ['version' => $oldVersionStr],
                    'new_values' => [
                        'version' => $newVersionNumber,
                        'revision_type' => $revisionType,
                        'revision_reason' => $revisionReason,
                        'status' => $document->status,
                    ],
                    'ip_address' => $ip,
                    'user_agent' => $userAgent,
                ]);

                ProcessDocumentOcr::dispatch($document)->afterCommit();
                if (!$requiresApproval) {
                    \App\Jobs\ProcessDocumentForRAGJob::dispatch($newVersion)->afterCommit();
                }
            });

            $document->refresh();

            // Bildirimleri Transaction sonrasında fırlat
            $originalOwnerId = $document->versions()->orderBy('id', 'asc')->value('created_by');
            if ($originalOwnerId && (int) $originalOwnerId !== (int) $user->id) {
                $owner = User::find($originalOwnerId);
                if ($owner) {
                    $owner->notify(new DocumentRevisionAlert($document, 'checked_in', $user->name));
                }
            }

            if ($firstStepUsersToNotify->isNotEmpty()) {
                app(DocumentApprovalService::class)->notifyApproversWithActiveProxies($document, $firstStepUsersToNotify, 'pending_your_approval');
            }

            if (!empty($notifiedUserIds)) {
                $this->notifySuperiors($document, $notifiedUserIds, $user);
            }

            $document->loadMissing('documentType');

            return [
                'mode' => 'revision',
                'document_id' => $document->id,
                'document_number' => $document->document_number,
                'title' => $document->title,
                'document_type_id' => $document->document_type_id,
                'document_type_name' => $document->documentType?->name ?? 'Genel Doküman',
                'old_version' => $oldVersionStr,
                'version_number' => $newVersionNumber,
                'status' => $document->status,
                'status_text' => $document->status_text,
                'url' => route('documents.show', $document->id),
            ];
        }

        // === YENİ BELGE OLUŞTURMA MODU (mode === 'new') ===
        $targetFolder = \App\Models\Folder::findOrFail($data['folder_id']);
        if (
            $user->id !== 1 &&
            !$user->hasAnyRole(['Super Admin', 'Admin']) &&
            !$user->can('uploadDocument', $targetFolder) &&
            !$user->can('update', $targetFolder)
        ) {
            throw new Exception('Seçilen klasöre yeni belge yükleme yetkiniz bulunmamaktadır.');
        }

        /** @var Document|null $createdDoc */
        $createdDoc = null;

        DB::transaction(function () use ($data, $file, $user, $ip, $userAgent, $approvers, $tagIds, &$createdDoc) {
            $singleData = $data;
            $singleData['tags'] = $tagIds;
            $singleData['document_number'] = app(DocumentNumberService::class)->generateNextNumber((int) $data['folder_id']);

            $document = $this->storeDocument($singleData, $file);

            if (!empty($data['revision_reason']) && $document->currentVersion) {
                $document->currentVersion->updateQuietly([
                    'revision_reason' => $data['revision_reason'],
                ]);
            }

            if (count($approvers) > 0) {
                app(DocumentApprovalService::class)->startWorkflow($document, $approvers, $user->id, $ip, $userAgent);
            } else {
                $document->updateQuietly(['status' => 'published']);
                if ($document->currentVersion) {
                    \App\Jobs\ProcessDocumentForRAGJob::dispatch($document->currentVersion)->afterCommit();
                }
            }

            $createdDoc = $document;
        });

        $createdDoc->refresh();
        $createdDoc->loadMissing('documentType');

        if (!empty($notifiedUserIds)) {
            $this->notifySuperiors($createdDoc, $notifiedUserIds, $user);
        }

        return [
            'mode' => 'new',
            'document_id' => $createdDoc->id,
            'document_number' => $createdDoc->document_number,
            'title' => $createdDoc->title,
            'document_type_id' => $createdDoc->document_type_id,
            'document_type_name' => $createdDoc->documentType?->name ?? 'Genel Doküman',
            'old_version' => null,
            'version_number' => '1.0',
            'status' => $createdDoc->status,
            'status_text' => $createdDoc->status_text,
            'url' => route('documents.show', $createdDoc->id),
        ];
    }

    /**
     * ISO 9001 Uyumlu Rollback (Promote-as-New-Version):
     * Geçmiş hiçbir versiyon kaydını silmeden ve tarihçe sıralamasını bozmadan,
     * seçilen geçmiş versiyonun fiziksel dosyasını kopyalar ve yeni aktif sürüm olarak yayınlar.
     */
    public function rollbackToVersion(
        Document $document,
        DocumentVersion $sourceVersion,
        string $reason,
        string $revisionType,
        int $userId,
        string $ip,
        string $userAgent
    ): DocumentVersion {
        if ($sourceVersion->document_id !== $document->id) {
            throw new Exception('Güvenlik İhlali: Seçilen versiyon bu belgeye ait değil.');
        }

        if ($document->is_locked) {
            throw new Exception('Belge şu anda revizyon için kilitli olduğundan geri alma yapılamaz.');
        }

        if (in_array($document->status, ['pending_approval', 'pending'], true)) {
            throw new Exception('Onay sürecindeki bir belgede sürüm geri alma işlemi yapılamaz.');
        }

        if (in_array($document->status, ['archived', 'obsolete', 'destroyed'], true)) {
            throw new Exception('Arşivlenmiş (salt-okunur) bir belgede sürüm geri alma işlemi yapılamaz.');
        }

        if ($sourceVersion->is_current) {
            throw new Exception('Seçilen versiyon zaten belgenin aktif sürümüdür.');
        }

        $secureStorage = app(SecureStorageService::class);

        if (!$secureStorage->exists($sourceVersion->file_path)) {
            throw new Exception('Geri dönülecek versiyona ait fiziksel dosya diskte bulunamadı.');
        }

        $revType = in_array($revisionType, ['minor', 'major'], true) ? $revisionType : 'minor';
        /** @var DocumentVersion|null $promotedVersion */
        $promotedVersion = null;

        DB::transaction(function () use (
            $document,
            $sourceVersion,
            $reason,
            $revType,
            $userId,
            $ip,
            $userAgent,
            $secureStorage,
            &$promotedVersion
        ) {
            $currentActive = $document->currentVersion;
            $lastVersion = $document->versions()->withTrashed()->latest('id')->first();
            $baseVersionNumber = (string) ($lastVersion?->version_number ?? $currentActive?->version_number ?? '1.0');
            $newVersionNumber = $this->calculateNextVersion($baseVersionNumber, $revType);

            $extension = pathinfo($sourceVersion->file_path, PATHINFO_EXTENSION) ?: 'pdf';
            $newFilePath = 'secure_documents/' . date('Y/m') . '/' . Str::uuid() . '.' . $extension;

            if (!$secureStorage->copy($sourceVersion->file_path, $newFilePath)) {
                throw new Exception('Fiziksel dosya kopyalanırken sunucu hatası oluştu.');
            }

            $document->versions()->update(['is_current' => false]);

            $formattedReason = sprintf(
                "[v%s Sürümünden Geri Yüklendi] %s",
                $sourceVersion->version_number,
                trim($reason)
            );

            $promotedVersion = $document->versions()->create([
                'version_number' => $newVersionNumber,
                'original_file_name' => $sourceVersion->original_file_name,
                'file_path' => $newFilePath,
                'mime_type' => $sourceVersion->mime_type,
                'file_size' => $sourceVersion->file_size,
                'file_hash' => $sourceVersion->file_hash ?: $secureStorage->computePlainHash($newFilePath),
                'created_by' => $userId,
                'is_current' => true,
                'revision_reason' => $formattedReason,
            ]);

            if ($document->status !== 'published') {
                $document->updateQuietly(['status' => 'published']);
            }

            AuditLog::create([
                'user_id' => $userId,
                'event' => 'version_rolled_back',
                'auditable_type' => Document::class,
                'auditable_id' => $document->id,
                'old_values' => [
                    'active_version' => $currentActive?->version_number ?? $baseVersionNumber,
                ],
                'new_values' => [
                    'source_version' => $sourceVersion->version_number,
                    'new_version' => $newVersionNumber,
                    'revision_type' => $revType,
                    'reason' => trim($reason),
                ],
                'ip_address' => $ip,
                'user_agent' => $userAgent,
            ]);

            ProcessDocumentOcr::dispatch($document)->afterCommit();
            \App\Jobs\ProcessDocumentForRAGJob::dispatch($promotedVersion)->afterCommit();
        });

        return $promotedVersion;
    }
}
