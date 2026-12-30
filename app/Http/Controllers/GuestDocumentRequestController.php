<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Document;
use App\Models\DocumentApproval;
use App\Models\ExternalDocumentRequest;
use App\Models\ExternalDocumentRequestSubmission;
use App\Models\Folder;
use App\Notifications\ExternalDocumentSubmittedNotification;
use App\Services\DocumentNumberService;
use App\Services\DocumentService;
use App\Services\UploadFileSecurityService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\View\View;

class GuestDocumentRequestController extends Controller
{
    public function __construct(
        protected DocumentService $documentService,
        protected DocumentNumberService $numberService,
        protected UploadFileSecurityService $uploadSecurity
    ) {}

    private function pinSessionKey(ExternalDocumentRequest $docReq): string
    {
        return 'external_request_pin_ok_' . $docReq->id;
    }

    private function resolveRequest(string $token): ExternalDocumentRequest
    {
        $docReq = ExternalDocumentRequest::with(['folder', 'documentType', 'creator', 'submissions.document'])
            ->where('token', $token)
            ->first();

        if (!$docReq || !$docReq->folder) {
            abort(404, 'Geçersiz veya kaldırılmış belge yükleme bağlantısı.');
        }

        return $docReq;
    }

    private function ensureAccessible(ExternalDocumentRequest $docReq): void
    {
        if ($docReq->isRevoked()) {
            abort(403, 'Bu belge yükleme bağlantısı yetkili tarafından iptal edilmiştir.');
        }

        if ($docReq->isExpired()) {
            abort(403, 'Bu belge yükleme bağlantısının geçerlilik süresi dolmuştur.');
        }
    }

    /**
     * Dış paydaş güvenli belge yükleme portalı (PIN korumalı).
     */
    public function show(string $token, Request $request): View
    {
        $docReq = $this->resolveRequest($token);
        $this->ensureAccessible($docReq);

        if ($docReq->hasPin() && !$request->session()->get($this->pinSessionKey($docReq), false)) {
            return view('external_requests.guest-pin', [
                'docRequest' => $docReq,
                'token' => $token,
            ]);
        }

        $docReq->updateQuietly([
            'last_accessed_at' => now(),
            'last_accessed_ip' => $request->ip(),
        ]);

        $uploadedByItem = $docReq->submissions
            ->filter(fn($s) => !empty($s->requested_item_label))
            ->groupBy('requested_item_label');

        $guestVideoMaxMb = max(0, (int) config('dms.uploads.max_guest_video_file_size', 50));
        $guestAllowedExts = $guestVideoMaxMb > 0
            ? $this->uploadSecurity->allowedExtensions()
            : array_values(array_diff($this->uploadSecurity->allowedExtensions(), $this->uploadSecurity->videoExtensions()));

        return view('external_requests.guest-upload', [
            'docRequest' => $docReq,
            'token' => $token,
            'uploadedByItem' => $uploadedByItem,
            'allowedExtensions' => $guestAllowedExts,
            'acceptAttr' => $this->uploadSecurity->acceptAttribute($guestAllowedExts),
            'maxSingleFileSizeMB' => (int) config('dms.uploads.max_single_file_size', 20),
            'maxVideoFileSizeMB' => $guestVideoMaxMb,
        ]);
    }

    /**
     * Dış paydaş PIN doğrulaması.
     */
    public function verifyPin(string $token, Request $request): RedirectResponse
    {
        $docReq = $this->resolveRequest($token);
        $this->ensureAccessible($docReq);

        $request->validate([
            'pin' => ['required', 'string', 'max:20'],
        ], [
            'pin.required' => 'Lütfen erişim PIN kodunu giriniz.',
        ]);

        if (!$docReq->verifyPin((string) $request->input('pin'))) {
            AuditLog::create([
                'user_id' => $docReq->created_by,
                'event' => 'external_request_pin_failed',
                'auditable_type' => Folder::class,
                'auditable_id' => $docReq->folder_id,
                'new_values' => [
                    'request_id' => $docReq->id,
                    'recipient_email' => $docReq->recipient_email,
                ],
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            return back()->withErrors(['pin' => 'Girdiğiniz PIN kodu hatalı. Lütfen kontrol edip tekrar deneyin.']);
        }

        $request->session()->put($this->pinSessionKey($docReq), true);

        return redirect()->route('external-upload.show', $token);
    }

    /**
     * Dış paydaşın yüklediği belgeleri doğrular, hedef klasöre "Onay Bekleyen" (pending_approval)
     * olarak kaydeder ve talep sahibinin Onay Merkezine düşürür.
     */
    public function upload(string $token, Request $request): RedirectResponse
    {
        $docReq = $this->resolveRequest($token);
        $this->ensureAccessible($docReq);

        if ($docReq->hasPin() && !$request->session()->get($this->pinSessionKey($docReq), false)) {
            return redirect()->route('external-upload.show', $token)
                ->withErrors(['pin' => 'Lütfen önce PIN kodunu doğrulayınız.']);
        }

        $remaining = $docReq->remainingSlots();
        if ($docReq->max_files > 0 && $remaining <= 0) {
            return back()->with('error', 'Bu talep için belirlenen maksimum dosya yükleme sınırına ulaşılmıştır.');
        }

        $maxMb = (int) config('dms.uploads.max_single_file_size', 20);
        $maxGuestVideoMb = max(0, (int) config('dms.uploads.max_guest_video_file_size', 50));
        $maxKb = max($maxMb, $maxGuestVideoMb) * 1024;
        $maxPerSubmit = $docReq->max_files > 0 ? min(10, $remaining) : 10;

        $validationRules = [
            'files' => ['required', 'array', 'min:1', 'max:' . $maxPerSubmit],
            'files.*' => [
                'required',
                'file',
                'max:' . $maxKb,
                function ($attribute, $value, $fail) use ($maxGuestVideoMb) {
                    if (!$value instanceof \Illuminate\Http\UploadedFile) {
                        return;
                    }
                    $err = $this->uploadSecurity->validateUploadedFile($value, null, $maxGuestVideoMb);
                    if ($err !== null) {
                        $fail($err);
                    }
                },
            ],
            'requested_item_label' => ['nullable', 'string', 'max:255'],
            'uploader_name' => ['nullable', 'string', 'max:255'],
            'uploader_note' => ['nullable', 'string', 'max:1000'],
        ];

        if ($docReq->require_kvkk_consent) {
            $validationRules['kvkk_accepted'] = ['accepted'];
        }

        $validated = $request->validate($validationRules, [
            'files.required' => 'Lütfen yüklemek için en az bir dosya seçiniz.',
            'files.max' => "Tek seferde en fazla {$maxPerSubmit} dosya yükleyebilirsiniz.",
            'files.*.max' => $maxGuestVideoMb > 0
                ? "Dosya boyutu sınırı aşıldı (belgeler maks. {$maxMb} MB, videolar maks. {$maxGuestVideoMb} MB)."
                : "Dosya boyutu maksimum {$maxMb} MB sınırını aşamaz.",
            'kvkk_accepted.accepted' => 'Belge yükleyebilmek için 6698 Sayılı KVKK Aydınlatma Metnini okuyup onaylamanız zorunludur.',
        ]);

        $kvkkConsentedAt = $docReq->require_kvkk_consent ? now() : null;
        $kvkkConsentVersion = $docReq->require_kvkk_consent ? $docReq->kvkk_consent_version_hash : null;

        $itemLabel = trim((string) ($validated['requested_item_label'] ?? '')) ?: null;
        $uploaderName = trim((string) ($validated['uploader_name'] ?? '')) ?: ($docReq->recipient_name ?: $docReq->recipient_email);
        $uploaderNote = trim((string) ($validated['uploader_note'] ?? '')) ?: null;
        $uploadedFiles = $request->file('files', []);

        $createdDocs = [];
        $uploadedFileNames = [];

        DB::transaction(function () use (
            $docReq,
            $uploadedFiles,
            $itemLabel,
            $uploaderName,
            $uploaderNote,
            $kvkkConsentedAt,
            $kvkkConsentVersion,
            $request,
            &$createdDocs,
            &$uploadedFileNames
        ) {
            $lockedReq = ExternalDocumentRequest::where('id', $docReq->id)->lockForUpdate()->firstOrFail();

            if ($lockedReq->max_files > 0 && ($lockedReq->uploaded_count + count($uploadedFiles)) > $lockedReq->max_files) {
                throw new \RuntimeException('Seçilen dosya adedi kalan yükleme kotasını aşıyor.');
            }

            foreach ($uploadedFiles as $file) {
                $origName = $file->getClientOriginalName();
                $baseName = trim((string) pathinfo($origName, PATHINFO_FILENAME));
                $senderShort = $docReq->recipient_name ?: $uploaderName;

                if ($itemLabel !== null) {
                    $title = count($uploadedFiles) > 1
                        ? "{$itemLabel} — {$baseName}"
                        : ($senderShort ? "{$itemLabel} ({$senderShort})" : $itemLabel);
                } else {
                    $title = $senderShort && !str_contains(mb_strtolower($baseName, 'UTF-8'), mb_strtolower($senderShort, 'UTF-8'))
                        ? "{$baseName} ({$senderShort})"
                        : $baseName;
                }
                $title = Str::limit(trim($title), 240, '');

                $docNumber = $this->numberService->generateNextNumber($lockedReq->folder_id);

                $meta = array_filter([
                    'dis_talep_basligi' => $lockedReq->title,
                    'istenen_evrak_kalemi' => $itemLabel,
                    'dis_gonderen_ad' => $uploaderName,
                    'dis_gonderen_eposta' => $lockedReq->recipient_email,
                    'dis_gonderen_not' => $uploaderNote,
                    'dis_yukleme_ip' => $request->ip(),
                    'kvkk_onay_tarihi' => $kvkkConsentedAt?->format('d.m.Y H:i:s'),
                    'kvkk_metin_kodu' => $kvkkConsentVersion,
                    'iso_origin' => 'external',
                    'iso_external_source' => $senderShort ?: $lockedReq->recipient_email,
                ], static fn($v) => $v !== null && $v !== '');

                /** @var Document $doc */
                $doc = $this->documentService->storeDocument([
                    'folder_id' => $lockedReq->folder_id,
                    'title' => $title,
                    'document_number' => $docNumber,
                    'document_type_id' => $lockedReq->document_type_id,
                    'related_department_id' => $lockedReq->related_department_id,
                    'subject_user_id' => $lockedReq->subject_user_id,
                    'privacy_level' => $lockedReq->privacy_level ?: 'confidential',
                    'metadata' => $meta,
                    'created_by' => $lockedReq->created_by,
                ], $file);

                // Belgeyi "Onay Bekliyor" durumuna al ve talep sahibinin Onay Merkezine düşür
                $doc->updateQuietly([
                    'status' => 'pending_approval',
                    'auto_publish_on_approval' => true,
                ]);

                DocumentApproval::create([
                    'document_id' => $doc->id,
                    'user_id' => $lockedReq->created_by,
                    'step_order' => 1,
                    'role_type' => 'approver',
                    'status' => 'pending',
                ]);

                ExternalDocumentRequestSubmission::create([
                    'request_id' => $lockedReq->id,
                    'document_id' => $doc->id,
                    'requested_item_label' => $itemLabel,
                    'original_file_name' => $origName,
                    'uploader_name' => $uploaderName,
                    'uploader_note' => $uploaderNote,
                    'kvkk_consented_at' => $kvkkConsentedAt,
                    'kvkk_consent_version' => $kvkkConsentVersion,
                    'ip_address' => $request->ip(),
                    'user_agent' => Str::limit((string) $request->userAgent(), 490, ''),
                ]);

                AuditLog::create([
                    'user_id' => $lockedReq->created_by,
                    'event' => 'external_request_file_submitted',
                    'auditable_type' => Document::class,
                    'auditable_id' => $doc->id,
                    'new_values' => [
                        'request_id' => $lockedReq->id,
                        'original_file_name' => $origName,
                        'requested_item_label' => $itemLabel,
                        'uploader_name' => $uploaderName,
                        'recipient_email' => $lockedReq->recipient_email,
                        'subject_user_id' => $lockedReq->subject_user_id,
                        'kvkk_consented_at' => $kvkkConsentedAt?->format('d.m.Y H:i:s'),
                        'kvkk_consent_version' => $kvkkConsentVersion,
                    ],
                    'ip_address' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                ]);

                $createdDocs[] = $doc;
                $uploadedFileNames[] = $origName;
            }

            $lockedReq->update([
                'uploaded_count' => $lockedReq->uploaded_count + count($uploadedFiles),
                'last_accessed_at' => now(),
                'last_accessed_ip' => $request->ip(),
            ]);
        });

        // Talep sahibine anlık sistem içi zil + e-posta bildirimi gönder
        try {
            if ($docReq->creator && $docReq->creator->is_active && !empty($uploadedFileNames)) {
                $docReq->creator->notify(new ExternalDocumentSubmittedNotification(
                    $docReq->fresh(),
                    $uploadedFileNames,
                    $createdDocs[0] ?? null,
                    $uploaderName
                ));
            }
        } catch (\Throwable $e) {
            Log::warning('Dış belge yükleme iç bildirimi gönderilemedi: ' . $e->getMessage(), [
                'request_id' => $docReq->id,
            ]);
        }

        $count = count($uploadedFileNames);
        return redirect()
            ->route('external-upload.show', $token)
            ->with('success', "{$count} adet belgeniz güvenli olarak alındı ve yetkili onayına iletildi. Teşekkür ederiz.");
    }
}
