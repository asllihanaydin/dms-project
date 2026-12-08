<?php

namespace App\Http\Controllers;

use App\Models\SystemSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class MailSettingsController extends Controller
{
    /**
     * Mail ayarları sayfasını gösterir
     */
    public function index()
    {
        if (!Auth::user()->hasAnyRole(['Super Admin', 'Admin'])) {
            abort(403, 'Bu sayfaya erişim yetkiniz bulunmamaktadır.');
        }

        $settings = SystemSetting::pluck('value', 'key')->toArray();

        return view('settings.mail', compact('settings'));
    }

    /**
     * Formdan gelen ayarları veritabanına kaydeder
     */
    public function update(Request $request): RedirectResponse
    {
        if (!Auth::user()->hasAnyRole(['Super Admin', 'Admin'])) {
            abort(403, 'Yetkisiz işlem.');
        }

        // _token ve _method (PUT/PATCH spoof) kesinlikle system_settings tablosuna yazılmaz
        $data = $request->except(['_token', '_method']);

        foreach ($data as $key => $value) {
            if (!is_string($key) || $key === '' || str_starts_with($key, '_')) {
                continue;
            }

            SystemSetting::updateOrCreate(
                ['key' => $key],
                ['value' => $value]
            );
        }

        // Eski hatalı kayıtlardan kalmış olabilecek _method satırını da temizle
        SystemSetting::where('key', '_method')->delete();

        return back()->with('success', 'Mail şablonları ve uyarı ayarları başarıyla güncellendi.');
    }

    /**
     * Aktif mail sürücüsünü (Microsoft Graph / SMTP) canlı doğrulamak için test e-postası gönderir.
     */
    public function sendTestMail(Request $request): RedirectResponse
    {
        if (!Auth::user()->hasAnyRole(['Super Admin', 'Admin'])) {
            abort(403, 'Yetkisiz işlem.');
        }

        $validated = $request->validate([
            'test_email' => ['required', 'email', 'max:255'],
        ], [
            'test_email.required' => 'Test maili gönderilecek e-posta adresi zorunludur.',
            'test_email.email'    => 'Lütfen geçerli bir e-posta adresi girin.',
        ]);

        $mailer = (string) config('mail.default');
        $sentAt = now()->format('d.m.Y H:i:s');
        $senderName = e((string) (Auth::user()?->name ?? 'Yönetici'));

        try {
            $html = "<h3>KÖKSAN DMS — Test E-Postası</h3>"
                . "<p>Bu e-posta, <strong>KÖKSAN DMS</strong> e-posta altyapısının sorunsuz çalıştığını doğrulamak amacıyla <strong>{$senderName}</strong> tarafından gönderilmiştir.</p>"
                . "<ul>"
                . "<li><strong>Aktif Mail Sürücüsü:</strong> " . e($mailer) . "</li>"
                . "<li><strong>Gönderim Zamanı:</strong> {$sentAt}</li>"
                . "</ul>"
                . "<p>Bu mesajı görüyorsanız sistem bildirimleri ve otomatik rapor e-postaları başarıyla teslim ediliyor demektir.</p>";

            Mail::html($html, function ($message) use ($validated) {
                $message->to($validated['test_email'])
                    ->subject('KÖKSAN DMS — E-Posta Bağlantı Testi');
            });

            return back()->with('success', "Test e-postası '{$validated['test_email']}' adresine ({$mailer} sürücüsü ile) başarıyla gönderildi.");
        } catch (\Throwable $e) {
            Log::error('Test Mail Gönderim Hatası: ' . $e->getMessage());
            return back()->with('error', 'Test e-postası gönderilemedi: ' . $e->getMessage());
        }
    }
}
