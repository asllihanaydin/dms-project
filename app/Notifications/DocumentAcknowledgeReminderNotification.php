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
        public string $senderName,
        public ?string $dueDateFormatted = null,
        public ?string $campaignNote = null,
        public bool $isInitialAssignment = false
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
        $subjectPrefix = $this->isInitialAssignment
            ? '📌 Yeni Tebliğ / Okudum-Anladım Onayı'
            : '⏰ Okudum/Anladım Onay Hatırlatması';

        $mail = (new MailMessage())
            ->subject("{$subjectPrefix}: {$this->document->document_number} (v{$this->versionNumber})")
            ->greeting("Sayın {$notifiable->name},")
            ->line($this->isInitialAssignment
                ? "{$this->senderName}, \"{$this->document->document_number} — {$this->document->title}\" belgesinin güncel v{$this->versionNumber} sürümünü bilginize ve \"Okudum, Anladım ve Kabul Ediyorum\" onayınıza sunmuştur."
                : "{$this->senderName}, \"{$this->document->document_number} — {$this->document->title}\" belgesinin güncel v{$this->versionNumber} sürümünü inceleyip sistem üzerinden \"Okudum ve Anladım\" onayı vermenizi hatırlatmaktadır.");

        if (!empty($this->dueDateFormatted)) {
            $mail->line("📅 Son Onay / Tebellüğ Tarihi: {$this->dueDateFormatted}");
        }

        if (!empty($this->campaignNote)) {
            $mail->line("📝 Not: {$this->campaignNote}");
        }

        return $mail
            ->line('Kurumsal doküman dağıtım ve tebliğ takibi gereği belgenin güncel sürümünü inceleyip onay butonuna tıklamanız beklenmektedir.')
            ->action('Belgeyi Aç ve Onayla', $actionUrl);
    }

    public function toArray(object $notifiable): array
    {
        $dueSuffix = !empty($this->dueDateFormatted) ? " (Son Tarih: {$this->dueDateFormatted})" : '';

        return [
            'document_id' => $this->document->id,
            'title'       => $this->isInitialAssignment ? 'Yeni Tebliğ / Okudum Onayı' : 'Okudum/Anladım Onayı Bekleniyor',
            'message'     => "{$this->document->document_number} (v{$this->versionNumber}) — {$this->document->title} belgesi için okudum/anladım onayınız bekleniyor.{$dueSuffix}",
            'icon'        => $this->isInitialAssignment ? '📋' : '📌',
            'url'         => route('documents.show', $this->document->id),
        ];
    }
}
