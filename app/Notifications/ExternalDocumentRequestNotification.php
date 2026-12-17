<?php

namespace App\Notifications;

use App\Models\ExternalDocumentRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ExternalDocumentRequestNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public int $requestId
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $docReq = ExternalDocumentRequest::with(['creator', 'folder'])->find($this->requestId);
        if (!$docReq) {
            return (new MailMessage())->subject('KÖKSAN DMS | Belge Talebi');
        }

        $requesterName = $docReq->creator?->name ?? 'KÖKSAN Yetkilisi';
        $greetingName = $docReq->recipient_name ? "Sayın {$docReq->recipient_name}," : 'Sayın İlgili,';
        $expiresText = $docReq->expires_at
            ? $docReq->expires_at->format('d.m.Y H:i') . ' tarihine kadar geçerlidir.'
            : 'Süresiz olarak erişilebilir.';

        $mail = (new MailMessage())
            ->subject('KÖKSAN DMS | Güvenli Belge Yükleme Talebi: ' . $docReq->title)
            ->greeting($greetingName)
            ->line("{$requesterName} sizden kurumsal güvenli portal üzerinden aşağıdaki belgeleri yüklemenizi talep etmiştir:")
            ->line('**Talep Konusu:** ' . $docReq->title);

        if (!empty($docReq->requested_items) && is_array($docReq->requested_items)) {
            $itemsList = implode(', ', array_map('strval', $docReq->requested_items));
            $mail->line('**İstenen Evraklar:** ' . $itemsList);
        }

        if (!empty($docReq->note)) {
            $mail->line('**Yetkili Notu:** ' . $docReq->note);
        }

        $mail->line('**Geçerlilik:** ' . $expiresText);

        if ($docReq->hasPin()) {
            $mail->line('🔒 **Güvenlik Notu:** Bu yükleme bağlantısı ek PIN kodu ile korunmaktadır. Lütfen PIN kodunu talebi ileten yetkiliden ayrı kanaldan (telefon/SMS/mesaj) temin ediniz.');
        }

        $mail->action('Güvenli Belge Yükleme Portalını Aç', $docReq->portal_url)
            ->line('Bu bağlantı yalnızca dosya yüklemek içindir; yüklenen tüm belgeler şifreli sistemimize "Onay Bekleyen" olarak aktarılır ve kayıt altına alınır.');

        return $mail;
    }
}
