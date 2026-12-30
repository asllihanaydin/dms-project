@extends('layouts.app')

@section('content')
    @php
        $selectedRoles = old('roles', $user->roles->pluck('name')->toArray());
        if (!is_array($selectedRoles)) {
            $selectedRoles = [];
        }
        $nameParts = preg_split('/\s+/', trim((string) $user->name));
        $initials = mb_strtoupper(
            mb_substr($nameParts[0] ?? 'K', 0, 1, 'UTF-8') .
            mb_substr($nameParts[count($nameParts) - 1] ?? '', 0, 1, 'UTF-8'),
            'UTF-8'
        );
        if (mb_strlen($initials, 'UTF-8') < 2 && mb_strlen((string) $user->name, 'UTF-8') >= 2) {
            $initials = mb_strtoupper(mb_substr((string) $user->name, 0, 2, 'UTF-8'), 'UTF-8');
        }
    @endphp

    <div class="dms-user-form-shell">
        {{-- Üst Profil Özet Kartı --}}
        <div class="dms-user-hero-card">
            <div style="display: flex; align-items: center; gap: 15px; min-width: 0; flex: 1;">
                <div class="dms-user-avatar">{{ $initials }}</div>
                <div style="min-width: 0;">
                    <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                        <h1 class="page-title" style="margin: 0; font-size: 1.32rem;">{{ $user->name }}</h1>
                        @if ($user->is_active)
                            <span style="background: #dcfce7; color: #166534; font-size: 0.7rem; font-weight: 800; padding: 2px 9px; border-radius: 999px;">
                                {{ __('AKTİF') }}
                            </span>
                        @else
                            <span style="background: #fee2e2; color: #991b1b; font-size: 0.7rem; font-weight: 800; padding: 2px 9px; border-radius: 999px;">
                                {{ __('PASİF') }}
                            </span>
                        @endif
                    </div>
                    <div style="font-size: 0.82rem; color: var(--text-muted); margin-top: 4px; display: flex; align-items: center; gap: 12px; flex-wrap: wrap;">
                        <span style="display: inline-flex; align-items: center; gap: 4px;">
                            <i data-lucide="mail" style="width: 13px; height: 13px;"></i> {{ $user->email }}
                        </span>
                        @if ($user->department)
                            <span style="display: inline-flex; align-items: center; gap: 4px;">
                                <i data-lucide="building-2" style="width: 13px; height: 13px;"></i> {{ $user->department->name }}
                            </span>
                        @endif
                        <span style="display: inline-flex; align-items: center; gap: 4px;">
                            <i data-lucide="clock" style="width: 13px; height: 13px;"></i>
                            {{ $user->last_login_at ? __('Son giriş:') . ' ' . $user->last_login_at->format('d.m.Y H:i') : __('Henüz giriş yapmadı') }}
                        </span>
                    </div>
                </div>
            </div>

            <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                @if (auth()->user()->hasRole('Super Admin'))
                    <a href="{{ route('settings.permissions.explorer', ['user_id' => $user->id]) }}"
                        class="btn btn-sm btn-outline-primary"
                        style="display: inline-flex; align-items: center; gap: 6px; font-weight: 600;">
                        <i data-lucide="scan-line" style="width: 14px; height: 14px;"></i> {{ __('Yetki Röntgeni') }}
                    </a>
                @endif
                <a href="{{ route('profile.show', $user->id) }}"
                    class="btn btn-sm btn-outline-secondary"
                    style="display: inline-flex; align-items: center; gap: 6px; font-weight: 600;">
                    <i data-lucide="user" style="width: 14px; height: 14px;"></i> {{ __('Profil') }}
                </a>
                <a href="{{ route('users.index') }}"
                    class="btn btn-sm btn-outline-secondary"
                    style="display: inline-flex; align-items: center; gap: 6px; font-weight: 600;">
                    <i data-lucide="arrow-left" style="width: 14px; height: 14px;"></i> {{ __('Listeye Dön') }}
                </a>
            </div>
        </div>

        @if ($errors->any())
            <div class="alert alert-danger" style="background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; padding: 14px 18px; border-radius: 10px; margin-bottom: 18px;">
                <strong>{{ __('Lütfen formdaki eksikleri kontrol edin:') }}</strong>
                <ul style="margin: 6px 0 0 0; padding-left: 18px;">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if (session('error'))
            <div class="alert alert-danger" style="background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; padding: 14px 18px; border-radius: 10px; margin-bottom: 18px;">
                <strong>{{ __('Sistem Hatası:') }}</strong> {{ session('error') }}
            </div>
        @endif

        <form action="{{ route('users.update', $user->id) }}" method="POST" class="modern-form">
            @csrf
            @method('PUT')

            {{-- 1. BÖLÜM: GENEL VE KURUMSAL BİLGİLER --}}
            <div class="dms-user-section-card">
                <div class="dms-user-section-head">
                    <h2 class="dms-user-section-title">
                        <i data-lucide="id-card" style="width: 18px; height: 18px; color: var(--primary-color);"></i>
                        {{ __('Genel ve Kurumsal Bilgiler') }}
                    </h2>
                    <span style="font-size: 0.76rem; color: var(--text-muted);">
                        <span class="text-danger">*</span> {{ __('Zorunlu alanlar') }}
                    </span>
                </div>

                <div class="dms-user-section-body">
                    <div class="dms-user-form-grid">
                        <div class="dms-user-field">
                            <label for="userNameInput">{{ __('Ad Soyad') }} <span class="text-danger">*</span></label>
                            <input type="text" id="userNameInput" name="name"
                                class="form-control @error('name') is-invalid @enderror"
                                value="{{ old('name', $user->name) }}" required>
                            @error('name')
                                <div class="form-error-text">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="dms-user-field">
                            <label for="userEmailInput">{{ __('E-Posta Adresi') }} <span class="text-danger">*</span></label>
                            <input type="email" id="userEmailInput" name="email"
                                class="form-control @error('email') is-invalid @enderror"
                                value="{{ old('email', $user->email) }}" required>
                            @error('email')
                                <div class="form-error-text">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="dms-user-field">
                            <label for="userTcInput">{{ __('TC Kimlik No') }}</label>
                            <input type="text" id="userTcInput" name="tc_no"
                                class="form-control @error('tc_no') is-invalid @enderror"
                                value="{{ old('tc_no', $user->tc_no) }}" maxlength="11"
                                placeholder="{{ __('11 haneli TC Kimlik Numarası') }}">
                            @error('tc_no')
                                <div class="form-error-text">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="dms-user-field">
                            <label for="userRegInput">{{ __('Sicil No') }} <span class="dms-field-hint">({{ __('Opsiyonel') }})</span></label>
                            <input type="text" id="userRegInput" name="registration_no"
                                class="form-control @error('registration_no') is-invalid @enderror"
                                value="{{ old('registration_no', $user->registration_no) }}"
                                placeholder="{{ __('Kurum içi sicil numarası') }}">
                            @error('registration_no')
                                <div class="form-error-text">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="dms-user-field">
                            <label for="userDeptSelect">{{ __('Departman / Tesis') }}</label>
                            <select id="userDeptSelect" name="department_id"
                                class="form-control @error('department_id') is-invalid @enderror">
                                <option value="">{{ __('-- Bağımsız (Departmansız) --') }}</option>
                                @foreach ($departments as $unit => $unitDepartments)
                                    <optgroup label="🏢 {{ $unit ?: __('Genel') }}">
                                        @foreach ($unitDepartments as $dept)
                                            <option value="{{ $dept->id }}"
                                                {{ (string) old('department_id', $user->department_id) === (string) $dept->id ? 'selected' : '' }}>
                                                {{ $dept->name }}
                                            </option>
                                        @endforeach
                                    </optgroup>
                                @endforeach
                            </select>
                            @error('department_id')
                                <div class="form-error-text">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="dms-user-field">
                            <label for="userPasswordInput">
                                {{ __('Yeni Şifre') }}
                                <span class="dms-field-hint">({{ __('Değiştirmek istemiyorsanız boş bırakın') }})</span>
                            </label>
                            <div class="dms-password-wrap">
                                <input type="password" id="userPasswordInput" name="password"
                                    class="form-control @error('password') is-invalid @enderror"
                                    placeholder="••••••••" autocomplete="new-password">
                                <button type="button" class="dms-password-toggle" id="toggleUserPasswordBtn"
                                    title="{{ __('Şifreyi Göster/Gizle') }}">
                                    <i data-lucide="eye" style="width: 16px; height: 16px;"></i>
                                </button>
                            </div>
                            @error('password')
                                <div class="form-error-text">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>
                </div>
            </div>

            {{-- 2. BÖLÜM: SİSTEM ROLLERİ --}}
            <div class="dms-user-section-card">
                <div class="dms-user-section-head">
                    <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                        <h2 class="dms-user-section-title">
                            <i data-lucide="shield" style="width: 18px; height: 18px; color: #4f46e5;"></i>
                            {{ __('Sistem Rolleri') }}
                        </h2>
                        <span id="dmsSelectedRolesCount"
                            style="background: #eef2ff; color: #4338ca; border: 1px solid #c7d2fe; font-size: 0.74rem; font-weight: 800; padding: 2px 10px; border-radius: 999px;">
                            {{ count($selectedRoles) }} {{ __('rol seçili') }}
                        </span>
                    </div>

                    @if ($roles->count() >= 6)
                        <div style="position: relative; width: 220px; max-width: 100%;">
                            <i data-lucide="search" style="position: absolute; left: 10px; top: 50%; transform: translateY(-50%); width: 14px; height: 14px; color: var(--text-muted);"></i>
                            <input type="text" id="dmsRoleFilterInput" class="form-control"
                                placeholder="{{ __('Rol ara...') }}"
                                style="padding: 6px 10px 6px 30px; font-size: 0.8rem;">
                        </div>
                    @endif
                </div>

                <div class="dms-user-section-body">
                    <p style="margin: 0 0 14px 0; font-size: 0.82rem; color: var(--text-muted);">
                        {{ __('Kullanıcıya atanacak bir veya birden fazla sistem rolünü seçin. Kartlara tıklayarak yetkileri kolayca ekleyip çıkarabilirsiniz.') }}
                    </p>

                    <div class="dms-role-grid" id="dmsRoleGrid">
                        @foreach ($roles as $role)
                            @php
                                $isChecked = in_array($role->name, $selectedRoles, true);
                                $lvl = (int) ($role->hierarchy_level ?? 0);
                                $lvlClass = $lvl >= 80 ? 'dms-role-level-high' : ($lvl >= 40 ? 'dms-role-level-mid' : 'dms-role-level-std');
                                $permCount = (int) ($role->permissions_count ?? 0);
                            @endphp
                            <label class="dms-role-card {{ $isChecked ? 'is-selected' : '' }}"
                                data-role-name="{{ mb_strtolower($role->name, 'UTF-8') }}">
                                <input type="checkbox" name="roles[]" value="{{ $role->name }}"
                                    class="dms-role-checkbox" {{ $isChecked ? 'checked' : '' }}>
                                <span class="dms-role-check-box" aria-hidden="true">
                                    <i data-lucide="check" style="width: 13px; height: 13px; stroke-width: 3;"></i>
                                </span>
                                <div class="dms-role-card-info">
                                    <div class="dms-role-card-name">{{ $role->name }}</div>
                                    <div class="dms-role-card-meta">
                                        <span class="dms-role-level-pill {{ $lvlClass }}">
                                            {{ __('Seviye') }} {{ $lvl }}
                                        </span>
                                        <span>{{ $permCount }} {{ __('yetki') }}</span>
                                    </div>
                                </div>
                            </label>
                        @endforeach
                    </div>

                    @error('roles')
                        <div class="form-error-text" style="margin-top: 12px;">{{ $message }}</div>
                    @enderror
                </div>
            </div>

            {{-- 3. BÖLÜM: HESAP DURUMU & KAYDET --}}
            <div class="dms-user-section-card">
                <div class="dms-user-section-head">
                    <h2 class="dms-user-section-title">
                        <i data-lucide="sliders-horizontal" style="width: 18px; height: 18px; color: #16a34a;"></i>
                        {{ __('Hesap Durumu ve Erişim Ayarları') }}
                    </h2>
                </div>

                <div class="dms-user-section-body" style="display: flex; flex-direction: column; gap: 12px;">
                    <div class="dms-switch-row">
                        <div>
                            <div style="font-size: 0.9rem; font-weight: 700; color: var(--text-color);">
                                {{ __('Kullanıcı Hesabı Aktif') }}
                            </div>
                            <div style="font-size: 0.78rem; color: var(--text-muted); margin-top: 2px;">
                                {{ __('Pasif yapılan kullanıcılar sisteme giriş yapamaz ve yeni onay akışlarında listelenmez.') }}
                            </div>
                        </div>
                        <label class="dms-switch" aria-label="{{ __('Kullanıcı Hesabı Aktif') }}">
                            <input type="checkbox" name="is_active" value="1"
                                {{ old() ? (old('is_active') ? 'checked' : '') : ($user->is_active ? 'checked' : '') }}>
                            <span class="dms-switch-track"></span>
                        </label>
                    </div>

                    @if (auth()->user()->hasAnyRole(['Super Admin', 'Admin']))
                        <div class="dms-switch-row">
                            <div>
                                <div style="font-size: 0.9rem; font-weight: 700; color: var(--text-color);">
                                    {{ __('Klasör ve Belge Özel Erişim İzni Yönetimi') }}
                                </div>
                                <div style="font-size: 0.78rem; color: var(--text-muted); margin-top: 2px;">
                                    {{ __('Bu kullanıcı klasör ve belge bazlı özel erişim izinlerini (okuma/yazma istisnaları) yönetebilir.') }}
                                </div>
                            </div>
                            <label class="dms-switch" aria-label="{{ __('Özel Erişim İzni Yönetimi') }}">
                                <input type="checkbox" name="can_manage_acl" value="1"
                                    {{ old() ? (old('can_manage_acl') ? 'checked' : '') : ($user->can_manage_acl ? 'checked' : '') }}>
                                <span class="dms-switch-track"></span>
                            </label>
                        </div>
                    @endif
                </div>

                <div class="dms-user-form-footer">
                    <a href="{{ route('users.index') }}" class="btn btn-outline-secondary" style="font-weight: 600;">
                        {{ __('Vazgeç') }}
                    </a>
                    <button type="submit" class="btn btn-primary"
                        style="display: inline-flex; align-items: center; gap: 8px; padding: 10px 24px; font-weight: 700;">
                        <i data-lucide="save" style="width: 17px; height: 17px;"></i>
                        {{ __('Değişiklikleri Kaydet') }}
                    </button>
                </div>
            </div>
        </form>

        {{-- 4. BÖLÜM: ÖZEL KASA ŞİFRESİ YÖNETİMİ (YALNIZCA SUPER ADMIN / ADMIN) --}}
        @if (auth()->user()->hasAnyRole(['Super Admin', 'Admin']) && (!$user->hasRole('Super Admin') || auth()->user()->hasRole('Super Admin')))
            <div class="dms-user-section-card" style="margin-top: 18px; border-color: #fecaca;">
                <div class="dms-user-section-head">
                    <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                        <h2 class="dms-user-section-title" style="color: #b91c1c;">
                            <i data-lucide="key-round" style="width: 18px; height: 18px; color: #b91c1c;"></i>
                            {{ __('Özel Kasa Şifresi Yönetimi') }}
                        </h2>
                        @if ($user->vault_password)
                            <span class="badge" style="background: #dcfce7; color: #166534; border: 1px solid #bbf7d0; font-size: 0.74rem; font-weight: 800; padding: 3px 10px; border-radius: 999px;">
                                🔐 {{ __('Özel Kasa Şifresi Aktif') }}
                            </span>
                        @else
                            <span class="badge" style="background: #f1f5f9; color: #475569; border: 1px solid #cbd5e1; font-size: 0.74rem; font-weight: 700; padding: 3px 10px; border-radius: 999px;">
                                ⚪ {{ __('Tanımlı Değil') }}
                            </span>
                        @endif
                    </div>
                </div>

                <div class="dms-user-section-body" style="display: flex; justify-content: space-between; align-items: center; gap: 16px; flex-wrap: wrap;">
                    <div style="flex: 1; min-width: 240px;">
                        <div style="font-size: 0.88rem; font-weight: 700; color: var(--text-color);">
                            {{ __('Unutulan Kasa Şifresini Yönetici Yetkisiyle Sıfırla') }}
                        </div>
                        <div style="font-size: 0.8rem; color: var(--text-muted); margin-top: 3px; line-height: 1.45;">
                            {{ __('Kullanıcı kasa şifresini unuttuysa ve kurumsal e-postasına erişemiyorsa buradan sıfırlayabilirsiniz. Sıfırlama sonrası kullanıcı /profile/vault-security sayfasından mevcut şifre sorulmadan yeni kasa şifresi oluşturabilir (işlem Audit Log\'a kaydedilir).') }}
                        </div>
                    </div>

                    @if ($user->vault_password)
                        <form action="{{ route('users.vault-password.reset', $user->id) }}" method="POST" style="margin: 0;"
                            onsubmit="return confirm('{{ __(':name kullanıcısının özel kasa şifresi sıfırlanacak. Emin misiniz?', ['name' => $user->name]) }}');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-danger"
                                style="display: inline-flex; align-items: center; gap: 6px; font-weight: 700; white-space: nowrap;">
                                🗑️ {{ __('Kasa Şifresini Sıfırla') }}
                            </button>
                        </form>
                    @else
                        <span style="font-size: 0.8rem; color: #64748b; font-weight: 600;">
                            {{ __('Sıfırlanacak kasa şifresi yok') }}
                        </span>
                    @endif
                </div>
            </div>
        @endif
    </div>

    @push('scripts')
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                const countBadge = document.getElementById('dmsSelectedRolesCount');
                const checkboxes = document.querySelectorAll('.dms-role-checkbox');

                function syncRoleCards() {
                    let count = 0;
                    checkboxes.forEach(cb => {
                        const card = cb.closest('.dms-role-card');
                        if (cb.checked) {
                            count++;
                            if (card) card.classList.add('is-selected');
                        } else if (card) {
                            card.classList.remove('is-selected');
                        }
                    });
                    if (countBadge) {
                        countBadge.textContent = count + ' rol seçili';
                    }
                }

                checkboxes.forEach(cb => cb.addEventListener('change', syncRoleCards));
                syncRoleCards();

                const roleFilter = document.getElementById('dmsRoleFilterInput');
                if (roleFilter) {
                    roleFilter.addEventListener('input', function () {
                        const q = this.value.trim().toLocaleLowerCase('tr-TR');
                        document.querySelectorAll('#dmsRoleGrid .dms-role-card').forEach(card => {
                            const name = card.getAttribute('data-role-name') || '';
                            card.style.display = (!q || name.includes(q)) ? 'flex' : 'none';
                        });
                    });
                }

                const togglePassBtn = document.getElementById('toggleUserPasswordBtn');
                const passInput = document.getElementById('userPasswordInput');
                if (togglePassBtn && passInput) {
                    togglePassBtn.addEventListener('click', function () {
                        const showing = passInput.type === 'text';
                        passInput.type = showing ? 'password' : 'text';
                        this.innerHTML = showing
                            ? '<i data-lucide="eye" style="width: 16px; height: 16px;"></i>'
                            : '<i data-lucide="eye-off" style="width: 16px; height: 16px;"></i>';
                        if (window.lucide) window.lucide.createIcons();
                    });
                }
            });
        </script>
    @endpush
@endsection
