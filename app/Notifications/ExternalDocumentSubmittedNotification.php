<?php

namespace App\Notifications;

use App\Models\Document;
use App\Models\ExternalDocumentRequest;
use App\Models\SystemSetting;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ExternalDocumentSubmittedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param array<int, string> $uploadedFileNames
     */
    public function __construct(
        public ExternalDocumentRequest $docRequest,
        public array $uploadedFileNames,
        public ?Document $firstDocument = null,
        public ?string $uploaderName = null
    ) {}

    public function via(object $notifiable): array
    {
        $prefs = $notifiable->notification_preferences ?? [];
        $channels = ['database'];

        $globalSettings = SystemSetting::getByKey('global_notifications', []);
        $isGlobalMailEnabled = $globalSettings['mail_enabled'] ?? true;
        $isUserMailEnabled = $prefs['workflow_action']['mail'] ?? true;

        if ($isGlobalMailEnabled && $isUserMailEnabled) {
            $channels[] = 'mail';
        }

        return $channels;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $count = count($this->uploadedFileNames);
        $senderLabel = $this->uploaderName ?: ($this->docRequest->recipient_name ?: $this->docRequest->recipient_email);
        $targetUrl = $count === 1 && $this->firstDocument
            ? route('documents.show', $this->firstDocument->id)
            : route('approvals.index');

        $mail = (new MailMessage())
            ->subject("📥 Dış Paydaş Belge Yükledi ({$count} dosya): {$this->docRequest->title}")
            ->greeting("Sayın {$notifiable->name},")
            ->line("**{$senderLabel}** ({$this->docRequest->recipient_email}), oluşturduğunuz **\"{$this->docRequest->title}\"** belge talebi kapsamında **{$count} adet** belge yükledi.")
            ->line('**Yüklenen Dosyalar:** ' . implode(', ', array_slice($this->uploadedFileNames, 0, 10)))
            ->line('Yüklenen belgeler ilgili klasöre **"Onay Bekliyor"** statüsünde kaydedildi ve Onay Merkezinize iletildi.');

        return $mail->action('Belgeleri İncele ve Onayla', $targetUrl);
    }

    public function toArray(object $notifiable): array
    {
        $count = count($this->uploadedFileNames);
        $senderLabel = $this->uploaderName ?: ($this->docRequest->recipient_name ?: $this->docRequest->recipient_email);
        $url = $count === 1 && $this->firstDocument
            ? route('documents.show', $this->firstDocument->id)
            : route('approvals.index');

        return [
            'document_id' => $this->firstDocument?->id,
            'request_id' => $this->docRequest->id,
            'title' => 'Dış Paydaştan Belge Geldi (Onay Bekliyor)',
            'message' => "{$senderLabel}, \"{$this->docRequest->title}\" talebi için {$count} belge yükledi. Onay Merkezinizden inceleyebilirsiniz.",
            'icon' => '📥',
            'url' => $url,
        ];
    }
}
