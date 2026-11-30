<?php

namespace App\Notifications;

use App\Models\Document;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class DocumentReviewDueNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public Document $document,
        public int $daysLeft
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = route('documents.show', $this->document->id);
        $statusLine = $this->daysLeft < 0
            ? "Gözden geçirme tarihi " . abs($this->daysLeft) . " gün önce dolmuştur."
            : ($this->daysLeft === 0
                ? "Gözden geçirme tarihi BUGÜN dolmaktadır."
                : "Gözden geçirme tarihine {$this->daysLeft} gün kalmıştır.");

        return (new MailMessage)
            ->subject("📅 Periyodik Gözden Geçirme Hatırlatması: {$this->document->document_number}")
            ->greeting("Merhaba {$notifiable->name},")
            ->line("ISO 9001 kalite yönetim sistemi kapsamında '{$this->document->title}' ({$this->document->document_number}) başlıklı belgenin periyodik gözden geçirme zamanı gelmiştir.")
            ->line($statusLine)
            ->action('Belgeyi İncele / Revize Et', $url);
    }

    public function toArray(object $notifiable): array
    {
        $msg = $this->daysLeft < 0
            ? "{$this->document->document_number} kodlu belgenin periyodik gözden geçirme tarihi " . abs($this->daysLeft) . " gün gecikti."
            : ($this->daysLeft === 0
                ? "{$this->document->document_number} kodlu belgenin periyodik gözden geçirme tarihi BUGÜN!"
                : "{$this->document->document_number} kodlu belgenin periyodik gözden geçirme tarihine {$this->daysLeft} gün kaldı.");

        return [
            'document_id' => $this->document->id,
            'title' => 'Periyodik Gözden Geçirme Hatırlatması',
            'message' => $msg,
            'icon' => 'calendar-clock',
            'url' => route('documents.show', $this->document->id),
        ];
    }
}
