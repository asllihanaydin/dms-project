<?php

namespace App\Notifications;

use App\Models\User;
use App\Models\UserDelegation;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class DelegationCancelled extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public UserDelegation $delegation,
        public string $cancelledByName,
        public bool $cancelledByAdmin = false
    ) {}

    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $delegatorName = $this->delegation->delegator?->name ?? 'Sistem Kullanıcısı';
        $proxyName = $this->delegation->proxy?->name ?? 'Vekil Personel';
        $startDate = Carbon::parse($this->delegation->start_date)->format('d.m.Y H:i');
        $endDate = Carbon::parse($this->delegation->end_date)->format('d.m.Y H:i');
        $actorLabel = $this->cancelledByAdmin
            ? "{$this->cancelledByName} (Yönetici)"
            : $this->cancelledByName;

        return (new MailMessage)
            ->subject("KÖKSAN DMS - Vekalet Sonlandırıldı: {$delegatorName} → {$proxyName}")
            ->greeting("Merhaba {$notifiable->name},")
            ->line("**{$delegatorName}** tarafından **{$proxyName}** adına tanımlanmış vekalet, **{$actorLabel}** tarafından iptal edilerek sonlandırılmıştır.")
            ->line("**Planlanan Aralık:** {$startDate} – {$endDate}")
            ->line('Bu andan itibaren ilgili vekalet yetkileri geçerliliğini yitirmiştir.')
            ->action('Vekaletlerimi Görüntüle', route('profile.delegations'))
            ->line('İyi çalışmalar.');
    }

    public function toArray(object $notifiable): array
    {
        $delegatorName = $this->delegation->delegator?->name ?? 'Sistem Kullanıcısı';
        $proxyName = $this->delegation->proxy?->name ?? 'Vekil Personel';
        $isRecipientProxy = ($notifiable instanceof User) && ((int) $notifiable->id === (int) $this->delegation->proxy_id);

        $message = $isRecipientProxy
            ? "⛔ {$delegatorName} tarafından size verilen vekalet {$this->cancelledByName} tarafından sonlandırıldı."
            : "⛔ {$proxyName} için tanımladığınız vekalet yönetici ({$this->cancelledByName}) tarafından sonlandırıldı.";

        return [
            'delegation_id' => $this->delegation->id,
            'title' => 'Vekalet Sonlandırıldı',
            'message' => $message,
            'icon' => '⛔',
            'url' => route('profile.delegations'),
        ];
    }
}
