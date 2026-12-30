<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use App\Models\User;
use App\Services\ProfileService;
use Illuminate\Support\Facades\Gate;

class ProfileController extends Controller
{
    /**
     * Bağımlılık Enjeksiyonu
     */
    public function __construct(protected ProfileService $profileService) {}

    public function edit(Request $request)
    {
        return view('profile.edit', ['user' => $request->user()]);
    }

    public function update(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'password' => 'nullable|min:6|confirmed',
        ]);

        $user = $request->user();
        $user->name = $validated['name'];

        if ($request->filled('password')) {
            $user->password = Hash::make($validated['password']);
        }
        $user->save();

        return back()->with('success', 'Profil bilgileriniz güncellendi.');
    }

    public function notificationSettings(Request $request)
    {
        $prefs = $request->user()->notification_preferences ?? [];
        return view('profile.notifications', compact('prefs'));
    }

    public function updateNotificationSettings(Request $request)
    {
        // İş mantığı servise devredildi
        $this->profileService->updateNotificationPreferences($request->user(), $request->all());

        return back()->with('success', 'Bildirim tercihleriniz başarıyla güncellendi.');
    }

    public function markAllNotificationsRead(Request $request)
    {
        $request->user()->unreadNotifications->markAsRead();
        return back();
    }

    public function notificationsHistory(Request $request)
    {
        $notifications = $request->user()->notifications()->paginate(15);
        return view('profile.notifications-history', compact('notifications'));
    }

    public function clearAllNotifications(Request $request)
    {
        $request->user()->notifications()->delete();
        return back()->with('success', '🧹 Tüm bildirim geçmişiniz başarıyla temizlendi.');
    }

    /**
     * Tek bir bildirimi siler
     * DİKKAT: Laravel bildirim ID'leri string (UUID) tipindedir!
     */
    public function deleteNotification(Request $request, string $id)
    {
        $notification = $request->user()->notifications()->findOrFail($id);
        $notification->delete();

        return back()->with('success', '🗑️ Bildirim silindi.');
    }

    public function checkUnreadNotifications(Request $request)
    {
        
        if (!\Illuminate\Support\Facades\Auth::check()) {
            return response()->json(['count' => 0]);
        }

        return response()->json(['count' => $request->user()->unreadNotifications()->count()]);
    }

    public function updateVaultPassword(Request $request)
    {
        $user = $request->user();
        $hasExistingVaultPassword = !empty($user->vault_password);

        $rules = [
            'vault_password' => ['required', 'string', 'min:6', 'confirmed'],
        ];
        if ($hasExistingVaultPassword) {
            $rules['current_vault_password'] = ['required', 'string'];
        }

        $request->validate($rules, [
            'current_vault_password.required' => 'Kasa şifrenizi değiştirebilmek için mevcut kasa şifrenizi girmeniz zorunludur.',
            'vault_password.required' => 'Lütfen yeni bir kasa şifresi girin.',
            'vault_password.min' => 'Kasa şifreniz güvenlik sebebiyle en az 6 karakter olmalıdır.',
            'vault_password.confirmed' => 'Girdiğiniz şifreler birbiriyle eşleşmiyor. Lütfen kontrol edin.',
        ]);

        // ZIRH: Zaten tanımlı bir kasa şifresi varsa mevcut şifre doğrulanmadan değişiklik yapılamaz
        if ($hasExistingVaultPassword && !Hash::check((string) $request->input('current_vault_password'), (string) $user->vault_password)) {
            return back()->withErrors([
                'current_vault_password' => 'Girdiğiniz mevcut kasa şifresi hatalı. Güvenlik gereği doğrulama yapılmadan şifre değiştirilemez.',
            ]);
        }

        $user->update([
            'vault_password' => Hash::make($request->input('vault_password')),
        ]);

        // Yeni şifrenin anında geçerli olması için açık kasa oturumunu kilitle
        $request->session()->forget('vault_unlocked_until');

        \App\Models\AuditLog::create([
            'user_id'        => $user->id,
            'event'          => $hasExistingVaultPassword ? 'vault_password_updated' : 'vault_password_created',
            'auditable_type' => User::class,
            'auditable_id'   => $user->id,
            'new_values'     => ['status' => $hasExistingVaultPassword ? 'updated' : 'created'],
            'ip_address'     => $request->ip(),
            'user_agent'     => $request->userAgent(),
        ]);

        return back()->with('success', $hasExistingVaultPassword
            ? '🔐 Kasa şifreniz başarıyla güncellendi. Yeni erişimlerde güncel şifreniz istenecektir.'
            : '🔐 Özel kasa şifreniz başarıyla tanımlandı.');
    }

    public function resetVaultPassword(Request $request)
    {
        $request->validate([
            'current_password' => ['required', 'current_password'],
        ], [
            'current_password.required' => 'Sıfırlama işlemi için mevcut sistem şifrenizi girmelisiniz.',
            'current_password.current_password' => 'Girdiğiniz ana sistem şifresi hatalı. İşlem reddedildi.',
        ]);

        $user = $request->user();
        $user->update(['vault_password' => null]);
        $request->session()->forget('vault_unlocked_until');

        \App\Models\AuditLog::create([
            'user_id'        => $user->id,
            'event'          => 'vault_password_reset',
            'auditable_type' => User::class,
            'auditable_id'   => $user->id,
            'new_values'     => ['status' => 'reset'],
            'ip_address'     => $request->ip(),
            'user_agent'     => $request->userAgent(),
        ]);

        return back()->with('success', '🗑️ Kasa şifreniz başarıyla sıfırlandı.');
    }

    /**
     * Kasa şifresini unutan kullanıcıya (SSO dahil) kurumsal e-postasına 6 haneli tek kullanımlık doğrulama kodu gönderir.
     */
    public function sendVaultResetCode(Request $request)
    {
        $user = $request->user();

        if (empty($user->vault_password)) {
            return back()->with('info', 'Henüz tanımlı bir özel kasa şifreniz bulunmuyor. Yukarıdaki formdan doğrudan yeni kasa şifresi oluşturabilirsiniz.');
        }

        $email = trim((string) ($user->email ?? ''));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return back()->with('error', 'Hesabınızda geçerli bir kurumsal e-posta adresi tanımlı değil. Lütfen sistem yöneticisinden (Super Admin / IT) kasa şifrenizi sıfırlamasını talep edin.');
        }

        $cooldownKey = "vault_reset_otp_cooldown:user:{$user->id}";
        if (\Illuminate\Support\Facades\Cache::has($cooldownKey)) {
            return back()->with('warning', 'Az önce doğrulama kodu gönderildi. Yeni kod talep edebilmek için lütfen 60 saniye bekleyin.')
                ->with('vault_otp_sent', true);
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $otpCacheKey = "vault_reset_otp:user:{$user->id}";

        try {
            $user->notify(new \App\Notifications\VaultPasswordResetCodeNotification($code, (string) $request->ip()));
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Kasa Şifresi OTP E-Posta Hatası: ' . $e->getMessage(), [
                'user_id' => $user->id,
            ]);
            return back()->with('error', 'Doğrulama kodu e-posta ile gönderilemedi. Lütfen daha sonra tekrar deneyin veya sistem yöneticisine başvurun.');
        }

        $expiresAt = now()->addMinutes(10);
        \Illuminate\Support\Facades\Cache::put($otpCacheKey, [
            'code_hash'  => Hash::make($code),
            'attempts'   => 0,
            'expires_at' => $expiresAt->timestamp,
        ], $expiresAt);
        \Illuminate\Support\Facades\Cache::put($cooldownKey, true, now()->addSeconds(60));

        \App\Models\AuditLog::create([
            'user_id'        => $user->id,
            'event'          => 'vault_password_reset_code_sent',
            'auditable_type' => User::class,
            'auditable_id'   => $user->id,
            'new_values'     => ['email' => $email],
            'ip_address'     => $request->ip(),
            'user_agent'     => $request->userAgent(),
        ]);

        $maskedEmail = $this->maskEmail($email);

        return back()
            ->with('success', "📧 6 haneli doğrulama kodu {$maskedEmail} adresine gönderildi (10 dakika geçerlidir).")
            ->with('vault_otp_sent', true);
    }

    /**
     * E-posta ile gelen 6 haneli doğrulama kodunu kontrol ederek yeni kasa şifresini tanımlar.
     */
    public function resetVaultPasswordWithCode(Request $request)
    {
        $user = $request->user();

        $request->validate([
            'otp_code'           => ['required', 'digits:6'],
            'new_vault_password' => ['required', 'string', 'min:6', 'confirmed'],
        ], [
            'otp_code.required'            => 'Lütfen e-postanıza gelen 6 haneli doğrulama kodunu girin.',
            'otp_code.digits'              => 'Doğrulama kodu tam olarak 6 rakamdan oluşmalıdır.',
            'new_vault_password.required'  => 'Lütfen yeni kasa şifrenizi girin.',
            'new_vault_password.min'       => 'Yeni kasa şifreniz en az 6 karakter olmalıdır.',
            'new_vault_password.confirmed' => 'Yeni kasa şifreleri birbiriyle eşleşmiyor.',
        ]);

        $otpCacheKey = "vault_reset_otp:user:{$user->id}";
        $payload = \Illuminate\Support\Facades\Cache::get($otpCacheKey);

        if (!is_array($payload) || empty($payload['code_hash']) || now()->timestamp > (int) ($payload['expires_at'] ?? 0)) {
            \Illuminate\Support\Facades\Cache::forget($otpCacheKey);
            return back()
                ->withErrors(['otp_code' => 'Doğrulama kodunun süresi dolmuş veya geçerli bir kod bulunamadı. Lütfen yeni kod isteyin.'])
                ->with('vault_otp_sent', true);
        }

        $attempts = (int) ($payload['attempts'] ?? 0);
        if ($attempts >= 5) {
            \Illuminate\Support\Facades\Cache::forget($otpCacheKey);
            return back()
                ->withErrors(['otp_code' => 'Çok fazla hatalı deneme yapıldı. Güvenlik gereği kod iptal edildi; lütfen yeni doğrulama kodu isteyin.'])
                ->with('vault_otp_sent', true);
        }

        $enteredCode = trim((string) $request->input('otp_code'));
        if (!Hash::check($enteredCode, (string) $payload['code_hash'])) {
            $attempts++;
            $remaining = max(0, 5 - $attempts);
            if ($remaining === 0) {
                \Illuminate\Support\Facades\Cache::forget($otpCacheKey);
                $msg = 'Doğrulama kodu hatalı. 5 hatalı deneme nedeniyle kod iptal edildi; lütfen yeni kod isteyin.';
            } else {
                $remainingSeconds = max(60, (int) $payload['expires_at'] - now()->timestamp);
                $payload['attempts'] = $attempts;
                \Illuminate\Support\Facades\Cache::put($otpCacheKey, $payload, $remainingSeconds);
                $msg = "Doğrulama kodu hatalı. Kalan deneme hakkınız: {$remaining}.";
            }

            return back()
                ->withErrors(['otp_code' => $msg])
                ->with('vault_otp_sent', true);
        }

        // Kod doğrulandı: tek kullanımlık kodu sil, yeni şifreyi kaydet ve açık kasayı kilitle
        \Illuminate\Support\Facades\Cache::forget($otpCacheKey);
        \Illuminate\Support\Facades\Cache::forget("vault_reset_otp_cooldown:user:{$user->id}");

        $user->update([
            'vault_password' => Hash::make((string) $request->input('new_vault_password')),
        ]);
        $request->session()->forget('vault_unlocked_until');

        \App\Models\AuditLog::create([
            'user_id'        => $user->id,
            'event'          => 'vault_password_reset_via_otp',
            'auditable_type' => User::class,
            'auditable_id'   => $user->id,
            'new_values'     => ['method' => 'email_otp'],
            'ip_address'     => $request->ip(),
            'user_agent'     => $request->userAgent(),
        ]);

        return back()->with('success', '🔐 E-posta doğrulama kodu onaylandı ve yeni özel kasa şifreniz başarıyla tanımlandı!');
    }

    private function maskEmail(string $email): string
    {
        if (!str_contains($email, '@')) {
            return $email;
        }
        [$local, $domain] = explode('@', $email, 2);
        $visible = mb_substr($local, 0, min(2, mb_strlen($local, 'UTF-8')), 'UTF-8');

        return $visible . str_repeat('*', max(3, mb_strlen($local, 'UTF-8') - mb_strlen($visible, 'UTF-8'))) . '@' . $domain;
    }

    /**
     * Kişisel Verimlilik ve Performans Profilini Gösterir
     * DİKKAT: Kullanıcı ID'si bir integer'dır, gelmeyebilir (?int).
     */
    public function show(Request $request, ?int $id = null)
    {
        $targetUser = $id ? User::findOrFail($id) : $request->user();

        // ZIRH: Başkasının profilini görüntülüyorsa yetkisi var mı?
        if ($id && $id !== $request->user()->id && !$request->user()->hasAnyRole(['Super Admin', 'Admin', 'Direktör', 'Müdür'])) {
            abort(403, 'Bu personelin performans profilini görüntüleme yetkiniz yok.');
        }

        // İşi Servise (Uzmana) devret
        $stats = $this->profileService->getUserPerformanceStats($targetUser);

        return view('profile.show', $stats);
    }

    /**
     * Tek bir bildirimi okundu olarak işaretler ve hedefe yönlendirir.
     * DİKKAT: Laravel bildirim ID'leri string (UUID) tipindedir!
     */
    public function readAndRedirect(Request $request, string $id)
    {
        $notification = $request->user()->notifications()->findOrFail($id);
        $notification->markAsRead();

        $url = $notification->data['url'] ?? route('dashboard');

        return redirect($url);
    }
}
