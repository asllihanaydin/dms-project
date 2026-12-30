<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Kasa Şifresi Sıfırlama için tek kullanımlık 6 haneli doğrulama kodu (OTP) bildirimi.
 * Kullanıcı ekranda anlık beklediği için kuyruk gecikmesi olmadan senkron gönderilir.
 */
class VaultPasswordResetCodeNotification extends Notification
{
    public function __construct(
        public readonly string $code,
        public readonly string $ipAddress = ''
    ) {}

    public function via(mixed $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(mixed $notifiable): MailMessage
    {
        $name = $notifiable->name ?? 'Kullanıcı';
        $ipLine = $this->ipAddress !== ''
            ? "Talep IP Adresi: **{$this->ipAddress}**"
            : null;

        $mail = (new MailMessage)
            ->subject('KÖKSAN DMS - Kasa Şifresi Sıfırlama Doğrulama Kodu')
            ->greeting("Merhaba {$name},")
            ->line('KÖKSAN DMS hesabınızdaki **Özel Kasa Şifresini** sıfırlamak için bir doğrulama kodu talep edildi.')
            ->line("Tek kullanımlık doğrulama kodunuz: **{$this->code}**")
            ->line('Bu kod **10 dakika** boyunca geçerlidir ve yalnızca tek seferlik kullanılabilir.');

        if ($ipLine !== null) {
            $mail->line($ipLine);
        }

        return $mail
            ->line('Eğer bu talebi siz yapmadıysanız bu e-postayı dikkate almayın; kod paylaşılmadığı sürece kasa şifreniz değiştirilemez.')
            ->salutation('İyi çalışmalar dileriz, KÖKSAN DMS Güvenlik Sistemi');
    }
}
