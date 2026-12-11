<?php

namespace App\Notifications;

use App\Models\Document;
use App\Models\SystemSetting;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class DocumentReviewDueNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param int $daysDiff Pozitif ise kalan gün, negatif ise geciken gün sayısı.
     */
    public function __construct(
        public Document $document,
        public int $daysDiff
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
        $reviewDate = $this->document->review_at
            ? Carbon::parse($this->document->review_at)->format('d.m.Y')
            : '-';

        $isOverdue = $this->daysDiff < 0;
        $absDays = abs($this->daysDiff);

        $subject = $isOverdue
            ? "🚨 ISO GECİKME: {$this->document->document_number} Gözden Geçirme Tarihi {$absDays} Gün Geçti"
            : "📋 ISO HATIRLATMA: {$this->document->document_number} Periyodik Gözden Geçirmeye {$absDays} Gün Kaldı";

        $mail = (new MailMessage())
            ->subject($subject)
            ->greeting("Sayın {$notifiable->name},")
            ->line($isOverdue
                ? "ISO 10013:2021 Md. 4.3.4 gereği \"{$this->document->document_number} — {$this->document->title}\" dokümanının periyodik gözden geçirme tarihi ({$reviewDate}) {$absDays} gün geçmiştir."
                : "ISO 10013:2021 Md. 4.3.4 gereği \"{$this->document->document_number} — {$this->document->title}\" dokümanının periyodik gözden geçirme tarihine ({$reviewDate}) {$absDays} gün kalmıştır."
            )
            ->line('Belgede değişiklik gerekiyorsa yeni revizyon yükleyebilir; içerik güncelliğini koruyorsa belge detay sayfasındaki "Gözden Geçirildi — Değişiklik Yok" butonuyla denetim kanıtı oluşturup bir sonraki gözden geçirme tarihini uzatabilirsiniz.')
            ->action('Belgeyi İncele / Onayla', $actionUrl);

        return $mail;
    }

    public function toArray(object $notifiable): array
    {
        $isOverdue = $this->daysDiff < 0;
        $absDays = abs($this->daysDiff);

        return [
            'document_id' => $this->document->id,
            'title'       => $isOverdue ? 'ISO Gözden Geçirme Gecikti' : 'ISO Gözden Geçirme Yaklaşıyor',
            'message'     => $isOverdue
                ? "{$this->document->document_number} ({$this->document->title}) gözden geçirme tarihi {$absDays} gün geçti."
                : "{$this->document->document_number} ({$this->document->title}) gözden geçirmesine {$absDays} gün kaldı.",
            'icon'        => $isOverdue ? '🚨' : '📋',
            'url'         => route('documents.show', $this->document->id),
        ];
    }
}
