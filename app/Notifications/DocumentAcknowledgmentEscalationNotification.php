<?php

namespace App\Notifications;

use App\Models\Document;
use App\Models\SystemSetting;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class DocumentAcknowledgmentEscalationNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param array<int, string> $overdueEmployeeNames
     */
    public function __construct(
        public Document $document,
        public string $versionNumber,
        public array $overdueEmployeeNames,
        public string $dueDateFormatted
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
        $count = count($this->overdueEmployeeNames);
        $previewNames = implode(', ', array_slice($this->overdueEmployeeNames, 0, 10));
        if ($count > 10) {
            $previewNames .= ' ve +' . ($count - 10) . ' personel';
        }

        return (new MailMessage())
            ->subject("⚠️ Geciken Tebliğ / Okudum Onayı Eskalasyonu: {$this->document->document_number}")
            ->greeting("Sayın {$notifiable->name},")
            ->line("\"{$this->document->document_number} — {$this->document->title}\" (v{$this->versionNumber}) belgesi için son onay tarihi ({$this->dueDateFormatted}) geçmiş olmasına rağmen aşağıda belirtilen {$count} personel henüz Okudum/Anladım onayı vermemiştir:")
            ->line("👥 Onaylamayan Personel: {$previewNames}")
            ->action('Belge Tebliğ Takibini Görüntüle', route('documents.show', $this->document->id));
    }

    public function toArray(object $notifiable): array
    {
        $count = count($this->overdueEmployeeNames);

        return [
            'document_id' => $this->document->id,
            'title'       => 'Geciken Tebliğ Onayı Eskalasyonu',
            'message'     => "{$this->document->document_number} (v{$this->versionNumber}) belgesinde son tarihi ({$this->dueDateFormatted}) geçen {$count} personel henüz onay vermedi.",
            'icon'        => '⚠️',
            'url'         => route('documents.show', $this->document->id),
        ];
    }
}
