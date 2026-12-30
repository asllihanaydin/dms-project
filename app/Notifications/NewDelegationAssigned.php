<?php

namespace App\Notifications;

use App\Models\UserDelegation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue; // Ekranda donmayı engelleyen sihir!
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Carbon\Carbon;

class NewDelegationAssigned extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @var UserDelegation
     */
    public $delegation;

    /**
     * Constructor Injection
     */
    public function __construct(UserDelegation $delegation)
    {
        $this->delegation = $delegation;
    }

    /**
     * Bildirimin gönderileceği kanallar.
     */
    public function via(object $notifiable): array
    {
        // Sistem içi zil ikonu (database) ve E-posta (mail)
        return ['database', 'mail'];
    }

    /**
     * KÖKSAN Kurumsal E-posta Şablonu
     */
    public function toMail(object $notifiable): MailMessage
    {
        $delegatorName = $this->delegation->delegator?->name ?? 'Sistem Kullanıcısı';
        $startDate = Carbon::parse($this->delegation->start_date)->format('d.m.Y H:i');
        $endDate = Carbon::parse($this->delegation->end_date)->format('d.m.Y H:i');
        $reason = $this->delegation->reason ?? 'Belirtilmedi';

        $scopeText = $this->delegation->include_strictly_confidential
            ? 'Tam Kapsam (Çok Gizli / Kasa Korumalı Belgeler Dahil)'
            : 'Standart Kapsam (Çok Gizli / Kasa Korumalı Belgeler Hariç)';

        return (new MailMessage)
            ->subject("KÖKSAN DMS - Yeni Vekalet Ataması: {$delegatorName}")
            ->greeting("Merhaba {$notifiable->name},")
            ->line("Sistem üzerinden **{$delegatorName}** tarafından size yeni bir vekalet tanımlanmıştır.")
            ->line("**Başlangıç:** {$startDate}")
            ->line("**Bitiş:** {$endDate}")
            ->line("**Sebep / Açıklama:** {$reason}")
            ->line("**Erişim Kapsamı:** {$scopeText}")
            ->line("Bu tarihler arasında, tanımlanan kapsam dahilindeki iş akışlarına ve belgelere kendi profiliniz üzerinden erişebilir ve vekaleten işlem yapabilirsiniz.")
            ->action('Vekaletlerimi Görüntüle', route('profile.delegations'))
            ->line('İyi çalışmalar.');
    }

    /**
     * Sistem İçi (Zil İkonu) Bildirim İçeriği
     */
    public function toArray(object $notifiable): array
    {
        $delegatorName = $this->delegation->delegator?->name ?? 'Sistem Kullanıcısı';
        $startDate = Carbon::parse($this->delegation->start_date)->format('d.m.Y');
        $endDate = Carbon::parse($this->delegation->end_date)->format('d.m.Y');

        $scopeTag = $this->delegation->include_strictly_confidential
            ? ' (Çok Gizli Belgeler Dahil)'
            : ' (Standart Kapsam — Kasa Hariç)';

        return [
            'delegation_id' => $this->delegation->id,
            'title' => 'Yeni Vekalet Ataması',
            'message' => "📝 {$delegatorName} size {$startDate} - {$endDate} tarihleri arasında vekalet vermiştir.{$scopeTag}",
            'icon' => '🤝',
            'url' => route('profile.delegations')
        ];
    }
}
