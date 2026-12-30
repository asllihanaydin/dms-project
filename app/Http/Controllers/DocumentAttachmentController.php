<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\DocumentAttachment;
use App\Models\DocumentAttachmentVersion;
use App\Services\DocumentAttachmentService;
use App\Services\UdfParserService;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class DocumentAttachmentController extends Controller
{
    public function __construct(protected DocumentAttachmentService $attachmentService) {}

    private function attachmentFileRule(): callable
    {
        return function ($attribute, $value, $fail) {
            if (!$value instanceof UploadedFile) {
                return;
            }
            $error = app(\App\Services\UploadFileSecurityService::class)->validateUploadedFile($value);
            if ($error !== null) {
                $fail($error);
            }
        };
    }

    public function store(Request $request, Document $document)
    {
        Gate::authorize('manageAttachment', [$document]);

        $fileValidator = $this->attachmentFileRule();
        $maxKb = app(\App\Services\UploadFileSecurityService::class)->maxUploadCeilingKb();

        $request->validate([
            'files' => ['required_without:file', 'array', 'min:1', 'max:30'],
            'files.*' => ['required', 'file', 'max:' . $maxKb, $fileValidator],
            'titles' => ['nullable', 'array'],
            'titles.*' => ['nullable', 'string', 'max:255'],
            'descriptions' => ['nullable', 'array'],
            'descriptions.*' => ['nullable', 'string', 'max:1000'],
            'file' => ['required_without:files', 'file', 'max:' . $maxKb, $fileValidator],
            'title' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
        ], [
            'files.required_without' => 'Lütfen yüklemek için en az bir ek dosya seçin.',
            'files.max' => 'Tek seferde en fazla 30 adet ek belge yüklenebilir.',
            'files.*.max' => 'Ek dosya boyutu izin verilen sınırı aşıyor (belgeler 20 MB, videolar 200 MB).',
            'file.required_without' => 'Lütfen yüklemek için bir dosya seçin.',
            'file.max' => 'Ek dosya boyutu izin verilen sınırı aşıyor (belgeler 20 MB, videolar 200 MB).',
        ]);

        try {
            $entries = [];
            $fallbackDesc = $request->input('description');

            if ($request->hasFile('files')) {
                $files = $request->file('files');
                $titles = (array) $request->input('titles', []);
                $descriptions = (array) $request->input('descriptions', []);

                foreach ($files as $idx => $uploadedFile) {
                    $rowDesc = $descriptions[$idx] ?? null;
                    $entries[] = [
                        'file' => $uploadedFile,
                        'title' => $titles[$idx] ?? null,
                        'description' => ($rowDesc !== null && trim((string) $rowDesc) !== '') ? trim((string) $rowDesc) : $fallbackDesc,
                    ];
                }
            } else {
                $entries[] = [
                    'file' => $request->file('file'),
                    'title' => $request->input('title'),
                    'description' => $fallbackDesc,
                ];
            }

            $created = $this->attachmentService->storeMultipleAttachments(
                $document,
                $entries,
                Auth::id(),
                $request->ip() ?? '0.0.0.0'
            );

            $count = count($created);
            $msg = $count > 1
                ? "{$count} adet ek belge başarıyla sisteme yüklendi."
                : __('Ek belge başarıyla sisteme yüklendi.');

            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => true,
                    'count' => $count,
                    'message' => $msg,
                ]);
            }

            return back()->with('success', $msg);
        } catch (Exception $e) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage(),
                ], 422);
            }
            return back()->with('error', $e->getMessage());
        }
    }

    public function update(Request $request, DocumentAttachment $attachment)
    {
        Gate::authorize('manageAttachment', [$attachment->document, $attachment]);

        $maxKb = app(\App\Services\UploadFileSecurityService::class)->maxUploadCeilingKb();

        $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
            'version_number' => ['nullable', 'string', 'max:20', 'regex:/^[vV]?[0-9]+(\.[0-9]+)?$/'],
            'file' => ['nullable', 'file', 'max:' . $maxKb, $this->attachmentFileRule()],
        ], [
            'title.required' => 'Ek belge başlığı zorunludur.',
            'version_number.regex' => 'Versiyon numarası geçerli formatta olmalıdır (Örn: 1, 2, 1.1).',
            'file.max' => 'Ek dosya boyutu izin verilen sınırı aşıyor.',
        ]);

        try {
            $this->attachmentService->updateAttachmentMetadata(
                $attachment,
                $request->only(['title', 'description']),
                Auth::id(),
                $request->ip() ?? '0.0.0.0',
                $request->file('file'),
                $request->input('version_number')
            );
            return back()->with('success', __('Ek belge bilgileri başarıyla güncellendi.'));
        } catch (Exception $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function checkin(Request $request, DocumentAttachment $attachment)
    {
        Gate::authorize('manageAttachment', [$attachment->document, $attachment]);

        $fileValidator = $this->attachmentFileRule();
        $maxKb = app(\App\Services\UploadFileSecurityService::class)->maxUploadCeilingKb();

        $request->validate([
            'files' => ['required_without:file', 'array', 'min:1', 'max:30'],
            'files.*' => ['required', 'file', 'max:' . $maxKb, $fileValidator],
            'version_numbers' => ['nullable', 'array'],
            'version_numbers.*' => ['nullable', 'string', 'max:20', 'regex:/^[vV]?[0-9]+(\.[0-9]+)?$/'],
            'revision_reasons' => ['nullable', 'array'],
            'revision_reasons.*' => ['nullable', 'string', 'max:1000'],
            'file' => ['required_without:files', 'file', 'max:' . $maxKb, $fileValidator],
            'revision_reason' => ['nullable', 'string', 'max:1000'],
        ], [
            'files.required_without' => 'Lütfen yüklemek için en az bir revizyon dosyası seçin.',
            'files.max' => 'Tek seferde en fazla 30 adet revizyon yüklenebilir.',
            'files.*.max' => 'Dosya boyutu izin verilen sınırı aşıyor.',
            'version_numbers.*.regex' => 'Revizyon numarası geçerli formatta olmalıdır (Örn: 2, 3, 1.1).',
            'file.required_without' => 'Lütfen yüklemek için bir dosya seçin.',
            'file.max' => 'Ek dosya boyutu izin verilen sınırı aşıyor.',
        ]);

        try {
            $entries = [];
            $fallbackReason = $request->input('revision_reason');

            if ($request->hasFile('files')) {
                $files = $request->file('files');
                $verNumbers = (array) $request->input('version_numbers', []);
                $reasons = (array) $request->input('revision_reasons', []);

                foreach ($files as $idx => $uploadedFile) {
                    $rowReason = $reasons[$idx] ?? null;
                    $entries[] = [
                        'file' => $uploadedFile,
                        'version_number' => $verNumbers[$idx] ?? null,
                        'revision_reason' => ($rowReason !== null && trim((string) $rowReason) !== '') ? trim((string) $rowReason) : $fallbackReason,
                    ];
                }
            } else {
                $entries[] = [
                    'file' => $request->file('file'),
                    'version_number' => null,
                    'revision_reason' => $fallbackReason,
                ];
            }

            $created = $this->attachmentService->checkinMultipleAttachmentVersions(
                $attachment,
                $entries,
                Auth::id(),
                $request->ip() ?? '0.0.0.0'
            );

            $count = count($created);
            $msg = $count > 1
                ? "Ek belgeye {$count} adet revizyon başarıyla yüklendi."
                : __('Ek belgeye yeni bir versiyon başarıyla eklendi.');

            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => true,
                    'count' => $count,
                    'message' => $msg,
                ]);
            }

            return back()->with('success', $msg);
        } catch (Exception $e) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage(),
                ], 422);
            }
            return back()->with('error', $e->getMessage());
        }
    }

    public function download(Request $request, DocumentAttachment $attachment)
    {
        Gate::authorize('view', $attachment->document);

        try {
            $versionId = $request->query('v');
            $fileData = $this->attachmentService->downloadAttachment($attachment, $versionId);

            return app(\App\Services\SecureStorageService::class)->downloadResponse(
                $fileData['path'],
                $fileData['name'],
                ['Content-Type' => $fileData['mime_type'] ?? 'application/octet-stream'],
                $request
            );
        } catch (Exception $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function destroy(DocumentAttachment $attachment)
    {
        Gate::authorize('manageAttachment', [$attachment->document, $attachment]);

        try {
            $this->attachmentService->deleteAttachment($attachment, Auth::id(), request()->ip());
            return back()->with('success', __('Ek belge başarıyla silindi.'));
        } catch (Exception $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function updateVersion(Request $request, DocumentAttachmentVersion $version)
    {
        Gate::authorize('manageAttachment', [$version->attachment->document, $version->attachment]);

        $maxKb = app(\App\Services\UploadFileSecurityService::class)->maxUploadCeilingKb();

        $request->validate([
            'version_number' => ['nullable', 'string', 'max:20', 'regex:/^[0-9]+(\.[0-9]+)?$/'],
            'revision_reason' => ['nullable', 'string', 'max:1000'],
            'file' => ['nullable', 'file', 'max:' . $maxKb, $this->attachmentFileRule()],
        ], [
            'version_number.regex' => 'Versiyon numarası geçerli bir formatta olmalıdır (Örn: 1, 2, 1.1).',
            'file.max' => 'Ek dosya boyutu izin verilen sınırı aşıyor.',
        ]);

        try {
            $this->attachmentService->updateAttachmentVersion(
                $version,
                $request->input('revision_reason'),
                $request->file('file'),
                Auth::id(),
                $request->ip() ?? '0.0.0.0',
                $request->input('version_number')
            );

            return back()->with('success', __('Ek belgenin ilgili revizyonu başarıyla güncellendi.'));
        } catch (Exception $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function destroyVersion(DocumentAttachmentVersion $version)
    {
        Gate::authorize('manageAttachment', [$version->attachment->document, $version->attachment]);

        try {
            $this->attachmentService->deleteAttachmentVersion($version, Auth::id(), request()->ip());
            return back()->with('success', __('Ek belgenin ilgili versiyonu silindi.'));
        } catch (Exception $e) {
            return back()->with('error', $e->getMessage());
        }
    }
}
