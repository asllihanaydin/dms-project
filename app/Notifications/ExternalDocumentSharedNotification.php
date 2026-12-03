<?php

namespace App\Notifications;

use App\Models\Document;
use App\Models\DocumentExternalShare;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ExternalDocumentSharedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    protected Document $document;
    protected string $token;
    protected ?string $note;
    protected bool $hasPin;

    public function __construct(Document $document, string $token, ?string $note = null, bool $hasPin = false)
    {
        $this->document = $document;
        $this->token = $token;
        $this->note = $note;
        $this->hasPin = $hasPin;
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $this->document->loadMissing(['currentVersion.createdBy', 'documentType', 'attachments.currentVersion']);

        $share = DocumentExternalShare::with('creator')->where('token', $this->token)->first();

        $sharedByName = $share?->creator?->name
            ?? $this->document->currentVersion?->createdBy?->name
            ?? __('KÖKSAN DMS Yetkilisi');

        $documentType = $this->document->documentType?->name ?? __('Genel Doküman');
        $versionNumber = $this->document->currentVersion?->version_number ?? '1.0';
        $uploadDateTime = $this->document->created_at?->format('d.m.Y H:i') ?? '-';
        $expiresText = $share?->expires_at
            ? $share->expires_at->format('d.m.Y H:i') . ' tarihine kadar'
            : 'Süresiz';
        $maxViews = $share?->max_views;
        $hasPin = $this->hasPin || ($share?->hasPin() ?? false);
        $shareUrl = route('shared.document.show', $this->token);

        return (new MailMessage)
            ->subject('KÖKSAN DMS | Doküman Paylaşımı: ' . $this->document->title)
            ->markdown('emails.external-document-shared', [
                'document' => $this->document,
                'documentType' => $documentType,
                'versionNumber' => $versionNumber,
                'sharedByName' => $sharedByName,
                'uploadDateTime' => $uploadDateTime,
                'expiresText' => $expiresText,
                'maxViews' => $maxViews,
                'hasPin' => $hasPin,
                'note' => $this->note,
                'attachments' => $this->document->attachments,
                'shareUrl' => $shareUrl,
            ]);
    }
}
