@extends('layouts.app')

@section('content')
    <div class="form-container">
        <div class="page-header">
            <h1 class="page-title">⚙️ {{ __('Özel Kasa Şifresi Ayarları') }}</h1>
        </div>

        @if (session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
        @endif
        @if (session('warning'))
            <div class="alert alert-warning">{{ session('warning') }}</div>
        @endif
        @if (session('info'))
            <div class="alert alert-info" style="background: #eff6ff; color: #1e40af; border: 1px solid #bfdbfe; padding: 12px 15px; border-radius: 8px; margin-bottom: 14px;">{{ session('info') }}</div>
        @endif
        @if (session('error'))
            <div class="alert alert-danger">{{ session('error') }}</div>
        @endif
        @if ($errors->any())
            <div class="alert alert-danger" style="margin-bottom: 16px;">
                <ul style="margin: 0; padding-left: 18px;">
                    @foreach ($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="grid-dashboard" style="grid-template-columns: repeat(auto-fit, minmax(350px, 1fr)); align-items: start;">

            {{-- <div class="card glass-card">
                <div class="card-header">👤 {{ __('Genel Bilgiler') }}</div>
                <div class="card-body">
                    <form action="{{ route('profile.update') }}" method="POST" class="modern-form">
                        @csrf
                        <div class="form-group">
                            <label class="form-label">{{ __('Ad Soyad') }}</label>
                            <input type="text" name="name" class="form-control" value="{{ $user->name }}" required>
                        </div>

                        <div class="form-group">
                            <label class="form-label">{{ __('E-Posta') }}</label>
                            <input type="email" class="form-control" value="{{ $user->email }}" disabled
                                style="background: #f1f5f9; cursor: not-allowed;">
                            <small class="form-help">{{ __('Kurumsal e-posta adresi değiştirilemez.') }}</small>
                        </div>

                        <div class="form-section-divider"></div>

                        <div class="form-group">
                            <label class="form-label">{{ __('Yeni Şifre (İsteğe Bağlı)') }}</label>
                            <div style="position: relative;">
                                <input type="password" name="password" class="form-control"
                                    placeholder="{{ __('Değiştirmek istemiyorsanız boş bırakın') }}"
                                    style="padding-right: 40px;">
                                <button type="button" class="toggle-password"
                                    style="position: absolute; right: 10px; top: 50%; transform: translateY(-50%); background: none; border: none; cursor: pointer; color: var(--secondary-color);">
                                    <i data-lucide="eye"></i>
                                </button>
                            </div>
                        </div>

                        <div class="form-group">
                            <label class="form-label">{{ __('Yeni Şifre (Tekrar)') }}</label>
                            <div style="position: relative;">
                                <input type="password" name="password_confirmation" class="form-control"
                                    placeholder="••••••••" style="padding-right: 40px;">
                                <button type="button" class="toggle-password"
                                    style="position: absolute; right: 10px; top: 50%; transform: translateY(-50%); background: none; border: none; cursor: pointer; color: var(--secondary-color);">
                                    <i data-lucide="eye"></i>
                                </button>
                            </div>
                        </div>

                        <button type="submit"
                            class="btn btn-primary btn-block mt-20">{{ __('Değişiklikleri Kaydet') }}</button>
                    </form>
                </div>
            </div> --}}

            <div class="card glass-card" style="border-top: 4px solid var(--danger-color);">
                <div class="card-header flex-between" style="color: var(--danger-color);">
                    <span>🔐 {{ __('Özel Kasa Şifresi') }}</span>
                    @if (auth()->user()->vault_password)
                        <span class="badge badge-success" style="font-size: 0.7rem;">{{ __('Aktif') }}</span>
                    @endif
                </div>

                <div class="card-body">
                    <p class="text-muted" style="font-size: 0.85rem; margin-bottom: 20px; line-height: 1.5;">
                        {!! __(
                            '"Çok Gizli" belgelere erişirken sistem giriş şifrenizden <strong>farklı bir şifre</strong> kullanmak istiyorsanız buradan belirleyebilirsiniz.',
                        ) !!}
                    </p>

                    <form action="{{ route('profile.vault-password.update') }}" method="POST" class="modern-form">
                        @csrf
                        @method('PUT')

                        @if (auth()->user()->vault_password)
                            <div class="form-group">
                                <label class="form-label">
                                    {{ __('Mevcut Kasa Şifreniz') }} <span class="text-danger">*</span>
                                </label>
                                <div style="position: relative;">
                                    <input type="password" name="current_vault_password" class="form-control"
                                        placeholder="{{ __('Doğrulama için mevcut kasa şifrenizi girin') }}" required
                                        autocomplete="current-password" style="padding-right: 40px;">
                                    <button type="button" class="toggle-password"
                                        style="position: absolute; right: 10px; top: 50%; transform: translateY(-50%); background: none; border: none; cursor: pointer; color: var(--secondary-color);">
                                        <i data-lucide="eye"></i>
                                    </button>
                                </div>
                                @error('current_vault_password')
                                    <small class="text-danger" style="display: block; margin-top: 4px;">⚠️ {{ $message }}</small>
                                @enderror
                            </div>
                        @endif

                        <div class="form-group">
                            <label class="form-label">
                                {{ auth()->user()->vault_password ? __('Yeni Kasa Şifresi') : __('Kasa Şifresi Oluştur') }}
                            </label>
                            <div style="position: relative;">
                                <input type="password" name="vault_password" class="form-control"
                                    placeholder="{{ __('Özel kasa şifrenizi girin') }}" required
                                    autocomplete="new-password" style="padding-right: 40px;">
                                <button type="button" class="toggle-password"
                                    style="position: absolute; right: 10px; top: 50%; transform: translateY(-50%); background: none; border: none; cursor: pointer; color: var(--secondary-color);">
                                    <i data-lucide="eye"></i>
                                </button>
                            </div>
                            @error('vault_password')
                                <small class="text-danger" style="display: block; margin-top: 4px;">⚠️ {{ $message }}</small>
                            @enderror
                        </div>

                        <div class="form-group">
                            <label class="form-label">{{ __('Şifreyi Onaylayın') }}</label>
                            <div style="position: relative;">
                                <input type="password" name="vault_password_confirmation" class="form-control"
                                    placeholder="{{ __('Tekrar girin') }}" required style="padding-right: 40px;">
                                <button type="button" class="toggle-password"
                                    style="position: absolute; right: 10px; top: 50%; transform: translateY(-50%); background: none; border: none; cursor: pointer; color: var(--secondary-color);">
                                    <i data-lucide="eye"></i>
                                </button>
                            </div>
                        </div>

                        <button type="submit" class="btn btn-outline-danger btn-block mt-10">
                            {{ auth()->user()->vault_password ? __('Kasa Şifresini Güncelle') : __('Kasa Şifresini Tanımla') }}
                        </button>
                    </form>

                    @if (auth()->user()->vault_password)
                        @php
                            $uEmail = trim((string) (auth()->user()->email ?? ''));
                            $hasValidEmail = $uEmail !== '' && filter_var($uEmail, FILTER_VALIDATE_EMAIL);
                            $maskedEmail = $uEmail;
                            if ($hasValidEmail && str_contains($uEmail, '@')) {
                                [$eLocal, $eDomain] = explode('@', $uEmail, 2);
                                $eVis = mb_substr($eLocal, 0, min(2, mb_strlen($eLocal, 'UTF-8')), 'UTF-8');
                                $maskedEmail = $eVis . str_repeat('*', max(3, mb_strlen($eLocal, 'UTF-8') - mb_strlen($eVis, 'UTF-8'))) . '@' . $eDomain;
                            }
                            $otpPanelOpen = session('vault_otp_sent') || $errors->has('otp_code') || $errors->has('new_vault_password');
                        @endphp
                        <div class="mt-30 pt-20" style="border-top: 1px dashed #cbd5e1;">
                            <h4 style="color: #0f172a; font-size: 0.98rem; margin-bottom: 8px; font-weight: 700;">
                                🔑 {{ __('Kasa Şifrenizi mi Unuttunuz?') }}
                            </h4>
                            <p class="text-muted" style="font-size: 0.84rem; margin-bottom: 14px; line-height: 1.5;">
                                {!! __(
                                    'Kurumsal e-posta adresinize <strong>10 dakika geçerli 6 haneli doğrulama kodu</strong> göndererek kasa şifrenizi güvenle yenileyebilirsiniz.',
                                ) !!}
                            </p>

                            @if ($hasValidEmail)
                                <form action="{{ route('profile.vault-password.send-code') }}" method="POST" style="margin-bottom: 14px;">
                                    @csrf
                                    <button type="submit" class="btn btn-outline-primary btn-block" style="font-weight: 700;">
                                        📧 {{ __('Doğrulama Kodu Gönder') }} ({{ $maskedEmail }})
                                    </button>
                                </form>

                                <details {{ $otpPanelOpen ? 'open' : '' }}
                                    style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 14px;">
                                    <summary style="cursor: pointer; font-weight: 700; font-size: 0.86rem; color: #1e293b;">
                                        📩 {{ __('Kodum Geldi — Yeni Kasa Şifresi Belirle') }}
                                    </summary>

                                    <form action="{{ route('profile.vault-password.reset-with-code') }}" method="POST"
                                        class="modern-form" style="margin-top: 14px;">
                                        @csrf

                                        <div class="form-group">
                                            <label class="form-label" style="font-size: 0.82rem;">
                                                {{ __('6 Haneli Doğrulama Kodu') }} <span class="text-danger">*</span>
                                            </label>
                                            <input type="text" name="otp_code" value="{{ old('otp_code') }}"
                                                class="form-control" inputmode="numeric" pattern="[0-9]{6}" maxlength="6"
                                                required placeholder="000000"
                                                style="letter-spacing: 6px; font-weight: 700; text-align: center; font-size: 1.05rem;">
                                            @error('otp_code')
                                                <small class="text-danger" style="display: block; margin-top: 4px;">⚠️ {{ $message }}</small>
                                            @enderror
                                        </div>

                                        <div class="form-group">
                                            <label class="form-label" style="font-size: 0.82rem;">
                                                {{ __('Yeni Kasa Şifresi') }} <span class="text-danger">*</span>
                                            </label>
                                            <div style="position: relative;">
                                                <input type="password" name="new_vault_password" class="form-control"
                                                    required minlength="6" autocomplete="new-password"
                                                    placeholder="{{ __('En az 6 karakter') }}" style="padding-right: 40px;">
                                                <button type="button" class="toggle-password"
                                                    style="position: absolute; right: 10px; top: 50%; transform: translateY(-50%); background: none; border: none; cursor: pointer; color: var(--secondary-color);">
                                                    <i data-lucide="eye"></i>
                                                </button>
                                            </div>
                                            @error('new_vault_password')
                                                <small class="text-danger" style="display: block; margin-top: 4px;">⚠️ {{ $message }}</small>
                                            @enderror
                                        </div>

                                        <div class="form-group">
                                            <label class="form-label" style="font-size: 0.82rem;">
                                                {{ __('Yeni Kasa Şifresi (Tekrar)') }} <span class="text-danger">*</span>
                                            </label>
                                            <div style="position: relative;">
                                                <input type="password" name="new_vault_password_confirmation" class="form-control"
                                                    required minlength="6" autocomplete="new-password"
                                                    placeholder="{{ __('Tekrar girin') }}" style="padding-right: 40px;">
                                                <button type="button" class="toggle-password"
                                                    style="position: absolute; right: 10px; top: 50%; transform: translateY(-50%); background: none; border: none; cursor: pointer; color: var(--secondary-color);">
                                                    <i data-lucide="eye"></i>
                                                </button>
                                            </div>
                                        </div>

                                        <button type="submit" class="btn btn-danger btn-block" style="font-weight: 700;">
                                            🔓 {{ __('Kodu Doğrula ve Kasa Şifresini Yenile') }}
                                        </button>
                                    </form>
                                </details>
                            @else
                                <div class="alert alert-warning" style="font-size: 0.82rem; margin-bottom: 0;">
                                    ⚠️ {{ __('Hesabınızda geçerli bir kurumsal e-posta adresi tanımlı olmadığı için otomatik kod gönderilemiyor.') }}
                                </div>
                            @endif

                            <p class="text-muted" style="font-size: 0.78rem; margin-top: 12px; margin-bottom: 0; line-height: 1.45;">
                                💡 {{ __('Kurumsal e-postanıza erişemiyorsanız sistem yöneticinizden (Super Admin / IT) Kullanıcı Yönetimi üzerinden kasa şifrenizi sıfırlamasını talep edebilirsiniz.') }}
                            </p>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Sınıfı 'toggle-password' olan tüm butonları seçiyoruz
            const toggleButtons = document.querySelectorAll('.toggle-password');

            toggleButtons.forEach(button => {
                button.addEventListener('click', function() {
                    // DOM Traversal: Tıklanan butonun bulunduğu kapsayıcıdaki 'input' elementini buluyoruz
                    const input = this.parentElement.querySelector('input');

                    // Input tipini kontrol edip tersine çeviriyoruz (Ternary mantığı)
                    const type = input.getAttribute('type') === 'password' ? 'text' : 'password';
                    input.setAttribute('type', type);

                    // İlgili butonun içindeki ikonu bulup güncelliyoruz
                    const iconElement = this.querySelector('svg') || this.querySelector('i');
                    iconElement.setAttribute('data-lucide', type === 'password' ? 'eye' :
                    'eye-off');

                    // Lucide kütüphanesi ile sadece bu butonu yeniden render ediyoruz
                    if (window.lucide) {
                        lucide.createIcons({
                            root: this
                        });
                    }
                });
            });
        });
    </script>
@endsection
