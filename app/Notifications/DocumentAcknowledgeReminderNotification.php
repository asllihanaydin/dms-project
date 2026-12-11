<?php

namespace App\Notifications;

use App\Models\Document;
use App\Models\SystemSetting;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class DocumentAcknowledgeReminderNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public Document $document,
        public string $versionNumber,
        public string $senderName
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
        $actionUrl = route('documents.show', $this->document->id);

        return (new MailMessage())
            ->subject("📌 Okudum/Anladım Onay Hatırlatması: {$this->document->document_number} (v{$this->versionNumber})")
            ->greeting("Sayın {$notifiable->name},")
            ->line("{$this->senderName}, \"{$this->document->document_number} — {$this->document->title}\" belgesinin güncel v{$this->versionNumber} sürümünü inceleyip sistem üzerinden \"Okudum ve Anladım\" onayı vermenizi hatırlatmaktadır.")
            ->line('ISO doküman dağıtım takibi gereği belgenin güncel sürümünü incelemeniz ve onay butonuna tıklamanız beklenmektedir.')
            ->action('Belgeyi Aç ve Onayla', $actionUrl);
    }

    public function toArray(object $notifiable): array
    {
        return [
            'document_id' => $this->document->id,
            'title'       => 'Okudum/Anladım Onayı Bekleniyor',
            'message'     => "{$this->document->document_number} (v{$this->versionNumber}) belgesi için okudum/anladım onayınız bekleniyor.",
            'icon'        => '📌',
            'url'         => route('documents.show', $this->document->id),
        ];
    }
}
