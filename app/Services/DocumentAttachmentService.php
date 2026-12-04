<?php

namespace App\Services;

use App\Models\Document;
use App\Models\DocumentAttachment;
use App\Models\DocumentAttachmentVersion;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Exception;

class DocumentAttachmentService
{
    private function validateMimeType(UploadedFile $file): void
    {
        $allowedExtensions = (array) config('dms.uploads.allowed_extensions', [
            'pdf', 'doc', 'docx', 'xls', 'xlsx', 'png', 'jpg', 'jpeg', 'zip', 'rar', 'udf', 'html'
        ]);
        foreach (['html', 'udf'] as $extra) {
            if (!in_array($extra, $allowedExtensions, true)) {
                $allowedExtensions[] = $extra;
            }
        }

        $ext = strtolower($file->getClientOriginalExtension());
        if ($ext === 'udf') {
            if (!app(UdfParserService::class)->validateUdfUpload($file)) {
                throw new Exception("Geçersiz UYAP (.udf) dosyası.");
            }
            return;
        }

        $allowedMimes = [
            'application/pdf',
            'image/jpeg',
            'image/png',
            'application/msword',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/vnd.ms-excel',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'application/zip',
            'application/x-zip-compressed',
            'application/x-rar-compressed',
            'application/vnd.rar',
            'text/html',
            'text/plain',
        ];

        $detectedMime = $file->getMimeType();

        if (!in_array($ext, $allowedExtensions) || ($detectedMime && !in_array($detectedMime, $allowedMimes))) {
            throw new Exception("Bu dosya formatının ({$ext}) ek olarak yüklenmesine izin verilmiyor.");
        }
    }

    /**
     * 1. CREATE: Yeni Ek Belge ve İlk Versiyonunu (v1) Yükler
     */
    public function storeAttachment(Document $document, array $data, UploadedFile $file, int $userId, string $ip): DocumentAttachment
    {
        $created = $this->storeMultipleAttachments($document, [[
            'file' => $file,
            'title' => $data['title'] ?? null,
            'description' => $data['description'] ?? null,
        ]], $userId, $ip);

        return $created[0];
    }

    /**
     * 1.5 TOPLU EK BELGE YÜKLEME: Birden fazla ek belgeyi tek işlemde atomik olarak kaydeder.
     *
     * @param array<int, array{file: UploadedFile, title?: ?string, description?: ?string}> $entries
     * @return DocumentAttachment[]
     */
    public function storeMultipleAttachments(Document $document, array $entries, int $userId, string $ip): array
    {
        if (empty($entries)) {
            throw new Exception('Lütfen yüklemek için en az bir ek dosya seçin.');
        }

        foreach ($entries as $entry) {
            if (!isset($entry['file']) || !($entry['file'] instanceof UploadedFile)) {
                throw new Exception('Geçersiz dosya girdisi tespit edildi.');
            }
            $this->validateMimeType($entry['file']);
        }

        $storedPaths = [];
        $createdAttachments = [];

        try {
            DB::transaction(function () use ($document, $entries, $userId, $ip, &$storedPaths, &$createdAttachments) {
                $titles = [];

                foreach ($entries as $entry) {
                    /** @var UploadedFile $file */
                    $file = $entry['file'];
                    $rawTitle = isset($entry['title']) ? trim((string) $entry['title']) : '';
                    $title = $rawTitle !== ''
                        ? $rawTitle
                        : pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
                    $description = isset($entry['description']) && trim((string) $entry['description']) !== ''
                        ? trim((string) $entry['description'])
                        : null;

                    $attachment = DocumentAttachment::create([
                        'document_id' => $document->id,
                        'title' => $title,
                        'description' => $description,
                        'uploaded_by' => $userId,
                    ]);

                    $version = $this->createVersion($attachment, $file, '1', 'İlk yükleme', $userId);
                    $storedPaths[] = $version->file_path;
                    $createdAttachments[] = $attachment;
                    $titles[] = $attachment->title;
                }

                AuditLog::create([
                    'user_id' => $userId,
                    'event' => 'attachment_added',
                    'auditable_type' => Document::class,
                    'auditable_id' => $document->id,
                    'new_values' => [
                        'count' => count($createdAttachments),
                        'attachment_title' => implode(', ', $titles),
                    ],
                    'ip_address' => $ip,
                    'user_agent' => request()->userAgent(),
                ]);
            });
        } catch (Exception $e) {
            foreach ($storedPaths as $orphanPath) {
                Storage::disk('local')->delete($orphanPath);
            }
            throw $e;
        }

        return $createdAttachments;
    }

    /**
     * 2. UPDATE: Ek belgenin Başlık, Açıklama, aktif versiyon numarası ve isteğe bağlı fiziksel dosyasını günceller.
     */
    public function updateAttachmentMetadata(
        DocumentAttachment $attachment,
        array $data,
        int $userId,
        string $ip,
        ?UploadedFile $file = null,
        ?string $newVersionNumber = null
    ): void {
        if ($file) {
            $this->validateMimeType($file);
        }

        $currentVersion = $attachment->currentVersion;
        $cleanVersionNumber = $newVersionNumber !== null && trim($newVersionNumber) !== ''
            ? ltrim(trim($newVersionNumber), 'vV')
            : null;

        if ($currentVersion && $cleanVersionNumber !== null && $cleanVersionNumber !== (string) $currentVersion->version_number) {
            $existsConflict = $attachment->versions()
                ->where('id', '!=', $currentVersion->id)
                ->where('version_number', $cleanVersionNumber)
                ->exists();

            if ($existsConflict) {
                throw new Exception("Bu ek belgede v{$cleanVersionNumber} numaralı bir sürüm zaten mevcut.");
            }
        }

        DB::transaction(function () use ($attachment, $currentVersion, $data, $userId, $ip, $file, $cleanVersionNumber) {
            $oldValues = [
                'attachment_title' => $attachment->title,
                'description' => $attachment->description,
                'version_number' => $currentVersion?->version_number,
                'original_name' => $currentVersion?->original_name,
            ];

            $attachment->update([
                'title' => trim((string) $data['title']),
                'description' => isset($data['description']) && trim((string) $data['description']) !== ''
                    ? trim((string) $data['description'])
                    : null,
            ]);

            if ($currentVersion) {
                $verUpdates = [];
                if ($cleanVersionNumber !== null) {
                    $verUpdates['version_number'] = $cleanVersionNumber;
                }

                if ($file) {
                    $clientExt = strtolower($file->getClientOriginalExtension());
                    if ($clientExt === 'udf') {
                        $safeExt = 'udf';
                        $storedMime = UdfParserService::MIME_TYPE;
                    } else {
                        $safeExt = $file->extension() ?: $clientExt;
                        $storedMime = $file->getMimeType() ?? $file->getClientMimeType();
                    }

                    $fileName = Str::uuid() . '.' . $safeExt;
                    $directory = 'secure_documents/attachments/' . date('Y/m');
                    $savedPath = $file->storeAs($directory, $fileName, 'local');

                    if (!$savedPath) {
                        throw new Exception('Yeni ek dosyası sunucuya yazılırken hata oluştu.');
                    }

                    $verUpdates['file_path'] = $savedPath;
                    $verUpdates['original_name'] = $file->getClientOriginalName();
                    $verUpdates['mime_type'] = $storedMime;
                    $verUpdates['file_size'] = $file->getSize();
                }

                if (!empty($verUpdates)) {
                    $currentVersion->updateQuietly($verUpdates);
                }
            }

            AuditLog::create([
                'user_id' => $userId,
                'event' => 'attachment_metadata_updated',
                'auditable_type' => Document::class,
                'auditable_id' => $attachment->document_id,
                'old_values' => $oldValues,
                'new_values' => [
                    'attachment_title' => $attachment->title,
                    'description' => $attachment->description,
                    'version_number' => $currentVersion?->version_number,
                    'file_changed' => (bool) $file,
                ],
                'ip_address' => $ip,
                'user_agent' => request()->userAgent(),
            ]);
        });
    }

    /**
     * 3. CHECK-IN: Ek Belgeye Yeni Bir Dosya (Versiyon) Yükler
     */
    public function checkinAttachment(DocumentAttachment $attachment, UploadedFile $file, ?string $reason, int $userId, string $ip): void
    {
        $this->checkinMultipleAttachmentVersions($attachment, [[
            'file' => $file,
            'version_number' => null,
            'revision_reason' => $reason,
        ]], $userId, $ip);
    }

    /**
     * 3.2 TOPLU / ÖZEL NUMARALI EK BELGE CHECK-IN:
     * Ek belgeye tek seferde 1 veya birden fazla revizyonu (isteğe bağlı özel revizyon no ile) atomik olarak ekler.
     *
     * @param array<int, array{file: UploadedFile, version_number?: ?string, revision_reason?: ?string}> $entries
     * @return DocumentAttachmentVersion[]
     */
    public function checkinMultipleAttachmentVersions(DocumentAttachment $attachment, array $entries, int $userId, string $ip): array
    {
        if (empty($entries)) {
            throw new Exception('Lütfen yüklemek için en az bir revizyon dosyası seçin.');
        }

        $existingNumbers = $attachment->versions()
            ->pluck('version_number')
            ->map(fn ($v) => ltrim(trim((string) $v), 'vV'))
            ->toArray();

        $lastVersion = $attachment->versions()->withTrashed()->latest('id')->first();
        $autoNext = $lastVersion ? ((int) $lastVersion->version_number + 1) : 1;

        $normalized = [];
        $seenInBatch = [];

        foreach ($entries as $idx => $entry) {
            if (!isset($entry['file']) || !($entry['file'] instanceof UploadedFile)) {
                throw new Exception('Geçersiz dosya girdisi tespit edildi.');
            }
            $this->validateMimeType($entry['file']);

            $rawVer = isset($entry['version_number']) ? ltrim(trim((string) $entry['version_number']), 'vV') : '';
            if ($rawVer === '') {
                while (in_array((string) $autoNext, $existingNumbers, true) || isset($seenInBatch[(string) $autoNext])) {
                    $autoNext++;
                }
                $verNum = (string) $autoNext;
                $autoNext++;
            } else {
                if (!preg_match('/^[0-9]+(\.[0-9]+)?$/', $rawVer)) {
                    throw new Exception("Geçersiz revizyon numarası: \"{$rawVer}\". (Örn: 2, 3, 1.1)");
                }
                $verNum = $rawVer;
            }

            if (in_array($verNum, $existingNumbers, true)) {
                throw new Exception("Bu ek belgede v{$verNum} numaralı revizyon zaten kayıtlı.");
            }
            if (isset($seenInBatch[$verNum])) {
                throw new Exception("Yükleme listesinde v{$verNum} revizyon numarası birden fazla kez girilmiş.");
            }

            $seenInBatch[$verNum] = true;
            $normalized[] = [
                'file' => $entry['file'],
                'version_number' => $verNum,
                'revision_reason' => isset($entry['revision_reason']) && trim((string) $entry['revision_reason']) !== ''
                    ? trim((string) $entry['revision_reason'])
                    : null,
                'order' => $idx,
            ];
        }

        // Küçükten büyüğe sırala ki en yüksek revizyon en son oluşturulup is_current = true olsun
        usort($normalized, function (array $a, array $b) {
            $cmp = version_compare($a['version_number'], $b['version_number']);
            return $cmp !== 0 ? $cmp : ($a['order'] <=> $b['order']);
        });

        $storedPaths = [];
        $createdVersions = [];

        try {
            DB::transaction(function () use ($attachment, $normalized, $userId, $ip, &$storedPaths, &$createdVersions) {
                $uploadedNums = [];
                foreach ($normalized as $item) {
                    $ver = $this->createVersion(
                        $attachment,
                        $item['file'],
                        $item['version_number'],
                        $item['revision_reason'],
                        $userId
                    );
                    $storedPaths[] = $ver->file_path;
                    $createdVersions[] = $ver;
                    $uploadedNums[] = $item['version_number'];
                }

                AuditLog::create([
                    'user_id' => $userId,
                    'event' => 'attachment_version_added',
                    'auditable_type' => Document::class,
                    'auditable_id' => $attachment->document_id,
                    'new_values' => [
                        'attachment_title' => $attachment->title,
                        'versions' => implode(', ', $uploadedNums),
                        'count' => count($createdVersions),
                    ],
                    'ip_address' => $ip,
                    'user_agent' => request()->userAgent(),
                ]);
            });
        } catch (Exception $e) {
            foreach ($storedPaths as $orphanPath) {
                Storage::disk('local')->delete($orphanPath);
            }
            throw $e;
        }

        return $createdVersions;
    }

    /**
     * 3.5 UPDATE VERSION: Ek belgenin mevcut bir versiyonunun (revizyonunun) notunu, numarasını veya dosyasını günceller.
     */
    public function updateAttachmentVersion(
        DocumentAttachmentVersion $version,
        ?string $reason,
        ?UploadedFile $file,
        int $userId,
        string $ip,
        ?string $newVersionNumber = null
    ): void {
        if ($file) {
            $this->validateMimeType($file);
        }

        $attachment = $version->attachment;
        $cleanVersionNumber = $newVersionNumber !== null && trim($newVersionNumber) !== ''
            ? ltrim(trim($newVersionNumber), 'vV')
            : null;

        if ($cleanVersionNumber !== null && $cleanVersionNumber !== (string) $version->version_number) {
            $existsConflict = $attachment->versions()
                ->where('id', '!=', $version->id)
                ->where('version_number', $cleanVersionNumber)
                ->exists();

            if ($existsConflict) {
                throw new Exception("Bu ek belgede v{$cleanVersionNumber} numaralı bir sürüm zaten mevcut.");
            }
        }

        DB::transaction(function () use ($attachment, $version, $reason, $file, $userId, $ip, $cleanVersionNumber) {
            $oldValues = [
                'attachment_title' => $attachment->title,
                'version_number' => $version->version_number,
                'revision_reason' => $version->revision_reason,
                'original_name' => $version->original_name,
            ];

            $updateData = [
                'revision_reason' => $reason,
            ];

            if ($cleanVersionNumber !== null) {
                $updateData['version_number'] = $cleanVersionNumber;
            }

            if ($file) {
                $safeExt = $file->extension() ?: strtolower($file->getClientOriginalExtension());
                $fileName = Str::uuid() . '.' . $safeExt;
                $directory = 'secure_documents/attachments/' . date('Y/m');
                $savedPath = $file->storeAs($directory, $fileName, 'local');

                if (!$savedPath) {
                    throw new Exception("Yeni ek dosyası sunucuya yazılırken hata oluştu.");
                }

                $updateData['file_path'] = $savedPath;
                $updateData['original_name'] = $file->getClientOriginalName();
                $updateData['mime_type'] = $file->getMimeType() ?? $file->getClientMimeType();
                $updateData['file_size'] = $file->getSize();
            }

            $version->updateQuietly($updateData);

            AuditLog::create([
                'user_id' => $userId,
                'event' => 'attachment_version_updated',
                'auditable_type' => Document::class,
                'auditable_id' => $attachment->document_id,
                'old_values' => $oldValues,
                'new_values' => [
                    'attachment_title' => $attachment->title,
                    'version_number' => $version->version_number,
                    'revision_reason' => $version->revision_reason,
                    'original_name' => $version->original_name,
                    'file_changed' => $file ? true : false,
                ],
                'ip_address' => $ip,
                'user_agent' => request()->userAgent(),
            ]);
        });
    }

    /**
     * 4. DELETE VERSION (Rollback Destekli): Ek belgenin bir versiyonunu siler.
     */
    public function deleteAttachmentVersion(DocumentAttachmentVersion $version, int $userId, string $ip): void
    {
        DB::transaction(function () use ($version, $userId, $ip) {
            $attachment = $version->attachment;

            if ($attachment->versions()->count() <= 1) {
                throw new Exception("Ek belgenin tek versiyonu silinemez. Bunun yerine ek belgeyi tamamen silmelisiniz.");
            }

            $wasCurrent = $version->is_current;
            $deletedVersionNumber = $version->version_number;

            $version->delete(); // Soft Delete

            $newCurrentVersion = null;
            if ($wasCurrent) {
                $newCurrentVersion = $attachment->versions()->orderBy('id', 'desc')->first();
                if ($newCurrentVersion) {
                    $newCurrentVersion->updateQuietly(['is_current' => true]);
                }
            }

            AuditLog::create([
                'user_id' => $userId,
                'event' => 'attachment_version_deleted',
                'auditable_type' => Document::class,
                'auditable_id' => $attachment->document_id,
                'old_values' => ['deleted_version' => $deletedVersionNumber, 'attachment_title' => $attachment->title],
                'new_values' => ['rollback_to' => $newCurrentVersion ? $newCurrentVersion->version_number : 'Yok'],
                'ip_address' => $ip,
                'user_agent' => request()->userAgent()
            ]);
        });
    }

    /**
     * 5. DELETE ATTACHMENT: Ek belgeyi tüm geçmişiyle tamamen siler
     */
    public function deleteAttachment(DocumentAttachment $attachment, int $userId, string $ip): void
    {
        $documentId = $attachment->document_id;
        $title = $attachment->title;

        $attachment->delete(); // Cascade soft deletes versions via DB if setup, or just soft deletes the parent

        AuditLog::create([
            'user_id' => $userId,
            'event' => 'attachment_deleted',
            'auditable_type' => Document::class,
            'auditable_id' => $documentId,
            'old_values' => ['attachment_title' => $title],
            'ip_address' => $ip,
            'user_agent' => request()->userAgent()
        ]);
    }

    /**
     * 6. DOWNLOAD: Akıllı versiyon çözücü ile dosya indirir
     */
    public function downloadAttachment(DocumentAttachment $attachment, ?int $requestedVersionId = null): array
    {
        $version = $requestedVersionId
            ? $attachment->versions()->findOrFail($requestedVersionId)
            : $attachment->currentVersion;

        if (!$version || !Storage::disk('local')->exists($version->file_path)) {
            throw new Exception("Fiziksel dosya sunucuda bulunamadı veya taşınmış.");
        }

        return [
            'path' => $version->file_path,
            'name' => $version->original_name
        ];
    }

    /**
     * YARDIMCI METOT: Dosyayı diske yazar ve veritabanı kaydını oluşturur
     */
    private function createVersion(DocumentAttachment $attachment, UploadedFile $file, int|string $vNumber, ?string $reason, int $userId)
    {
        $clientExt = strtolower($file->getClientOriginalExtension());
        if ($clientExt === 'udf') {
            $safeExt = 'udf';
            $storedMime = UdfParserService::MIME_TYPE;
        } else {
            $safeExt = $file->extension() ?: $clientExt;
            $storedMime = $file->getMimeType() ?? $file->getClientMimeType();
        }

        $fileName = Str::uuid() . '.' . $safeExt;
        $directory = 'secure_documents/attachments/' . date('Y/m');
        $savedPath = $file->storeAs($directory, $fileName, 'local');

        if (!$savedPath) {
            throw new Exception("Dosya sunucuya yazılırken hata oluştu.");
        }

        // Eski versiyonların aktifliğini kaldır
        $attachment->versions()->update(['is_current' => false]);

        return $attachment->versions()->create([
            'version_number' => (string) $vNumber,
            'original_name' => $file->getClientOriginalName(),
            'file_path' => $savedPath,
            'mime_type' => $storedMime,
            'file_size' => $file->getSize(),
            'created_by' => $userId,
            'is_current' => true,
            'revision_reason' => $reason
        ]);
    }
}
