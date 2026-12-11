@extends('layouts.app')

@section('content')
    @php
        $selectedRoles = old('roles', []);
        if (!is_array($selectedRoles)) {
            $selectedRoles = [];
        }
    @endphp

    <div class="dms-user-form-shell">
        <div class="dms-user-hero-card">
            <div style="display: flex; align-items: center; gap: 15px;">
                <div class="dms-user-avatar">
                    <i data-lucide="user-plus" style="width: 24px; height: 24px;"></i>
                </div>
                <div>
                    <h1 class="page-title" style="margin: 0; font-size: 1.32rem;">{{ __('Yeni Personel Ekle') }}</h1>
                    <p style="margin: 4px 0 0 0; font-size: 0.84rem; color: var(--text-muted);">
                        {{ __('Sisteme yeni bir kullanıcı tanımlayın, departmanını ve sistem rollerini belirleyin.') }}
                    </p>
                </div>
            </div>
            <a href="{{ route('users.index') }}" class="btn btn-sm btn-outline-secondary"
                style="display: inline-flex; align-items: center; gap: 6px; font-weight: 600;">
                <i data-lucide="arrow-left" style="width: 14px; height: 14px;"></i> {{ __('Listeye Dön') }}
            </a>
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

        <form action="{{ route('users.store') }}" method="POST" class="modern-form">
            @csrf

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
                            <label for="createNameInput">{{ __('Ad Soyad') }} <span class="text-danger">*</span></label>
                            <input type="text" id="createNameInput" name="name"
                                class="form-control @error('name') is-invalid @enderror"
                                value="{{ old('name') }}" placeholder="{{ __('Örn: Ahmet Yılmaz') }}" required>
                            @error('name')
                                <div class="form-error-text">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="dms-user-field">
                            <label for="createEmailInput">{{ __('E-Posta Adresi') }} <span class="text-danger">*</span></label>
                            <input type="email" id="createEmailInput" name="email"
                                class="form-control @error('email') is-invalid @enderror"
                                value="{{ old('email') }}" placeholder="ahmet.yilmaz@koksan.com" required>
                            @error('email')
                                <div class="form-error-text">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="dms-user-field">
                            <label for="createTcInput">{{ __('TC Kimlik No') }}</label>
                            <input type="text" id="createTcInput" name="tc_no"
                                class="form-control @error('tc_no') is-invalid @enderror"
                                value="{{ old('tc_no') }}" maxlength="11"
                                placeholder="{{ __('11 haneli TC Kimlik Numarası') }}">
                            @error('tc_no')
                                <div class="form-error-text">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="dms-user-field">
                            <label for="createRegInput">{{ __('Sicil No') }} <span class="dms-field-hint">({{ __('Opsiyonel') }})</span></label>
                            <input type="text" id="createRegInput" name="registration_no"
                                class="form-control @error('registration_no') is-invalid @enderror"
                                value="{{ old('registration_no') }}" placeholder="{{ __('Kurum içi sicil numarası') }}">
                            @error('registration_no')
                                <div class="form-error-text">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="dms-user-field">
                            <label for="createDeptSelect">{{ __('Departman / Tesis') }}</label>
                            <select id="createDeptSelect" name="department_id"
                                class="form-control @error('department_id') is-invalid @enderror">
                                <option value="">{{ __('-- Bağımsız (Departmansız) --') }}</option>
                                @foreach ($departments as $unit => $unitDepartments)
                                    <optgroup label="🏢 {{ $unit ?: __('Genel') }}">
                                        @foreach ($unitDepartments as $dept)
                                            <option value="{{ $dept->id }}"
                                                {{ (string) old('department_id') === (string) $dept->id ? 'selected' : '' }}>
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
                            <label for="createPasswordInput">{{ __('Geçici Şifre') }} <span class="text-danger">*</span></label>
                            <div class="dms-password-wrap">
                                <input type="password" id="createPasswordInput" name="password"
                                    class="form-control @error('password') is-invalid @enderror"
                                    placeholder="{{ __('En az 6 karakter') }}" required autocomplete="new-password">
                                <button type="button" class="dms-password-toggle" id="toggleCreatePasswordBtn"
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

            <div class="dms-user-section-card">
                <div class="dms-user-section-head">
                    <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                        <h2 class="dms-user-section-title">
                            <i data-lucide="shield" style="width: 18px; height: 18px; color: #4f46e5;"></i>
                            {{ __('Sistem Rolleri') }} <span class="text-danger">*</span>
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
                        {{ __('Yeni kullanıcı için en az bir sistem rolü seçin.') }}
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

            <div class="dms-user-section-card">
                <div class="dms-user-section-body">
                    <div class="dms-switch-row">
                        <div>
                            <div style="font-size: 0.9rem; font-weight: 700; color: var(--text-color);">
                                {{ __('Kullanıcı Hesabı Aktif Olsun') }}
                            </div>
                            <div style="font-size: 0.78rem; color: var(--text-muted); margin-top: 2px;">
                                {{ __('Hesap oluşturulduğu anda kullanıcı sisteme giriş yapabilir.') }}
                            </div>
                        </div>
                        <label class="dms-switch" aria-label="{{ __('Kullanıcı Hesabı Aktif Olsun') }}">
                            <input type="checkbox" name="is_active" value="1"
                                {{ old() ? (old('is_active') ? 'checked' : '') : 'checked' }}>
                            <span class="dms-switch-track"></span>
                        </label>
                    </div>
                </div>

                <div class="dms-user-form-footer">
                    <a href="{{ route('users.index') }}" class="btn btn-outline-secondary" style="font-weight: 600;">
                        {{ __('Vazgeç') }}
                    </a>
                    <button type="submit" class="btn btn-primary"
                        style="display: inline-flex; align-items: center; gap: 8px; padding: 10px 24px; font-weight: 700;">
                        <i data-lucide="user-plus" style="width: 17px; height: 17px;"></i>
                        {{ __('Kullanıcıyı Kaydet') }}
                    </button>
                </div>
            </div>
        </form>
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

                const togglePassBtn = document.getElementById('toggleCreatePasswordBtn');
                const passInput = document.getElementById('createPasswordInput');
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
