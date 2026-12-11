@extends('layouts.app')

@section('content')
    <div style="margin-bottom: 20px;">
        <h1 class="page-title" style="font-size: 1.65rem; color: var(--primary-color); display: flex; align-items: center; gap: 10px; margin: 0;">
            <i data-lucide="scan-line" style="width: 26px; height: 26px; color: var(--accent-color);"></i>
            {{ __('Kullanıcı Yetki Röntgeni') }}
        </h1>
        <p class="text-muted" style="margin: 6px 0 0 0; font-size: 0.9rem;">
            {{ __('Sistemdeki her kullanıcının rol, kritik yetki, menü erişimi, vekalet, belge türü ve özel klasör/belge izinlerini tek ekranda analiz edin.') }}
        </p>
    </div>

    <div class="explorer-layout">
        {{-- SOL PANEL: KULLANICI LİSTESİ VE FİLTRELER --}}
        <div class="card explorer-left">
            <div style="padding: 16px; border-bottom: 1px solid var(--border-color); background: #f8fafc; display: flex; flex-direction: column; gap: 9px;">
                <input type="text" id="userSearchInput" class="form-control"
                    placeholder="{{ __('Ad, e-posta veya sicil no ile ara...') }}"
                    style="width: 100%; border-radius: 8px; padding: 9px 12px; border: 1px solid #cbd5e1;">

                <select id="deptFilterInput" class="form-control"
                    style="width: 100%; border-radius: 8px; padding: 8px 10px; border: 1px solid #cbd5e1; background: #fff; font-size: 0.85rem;">
                    <option value="">{{ __('Tüm Departmanlar') }}</option>
                    @foreach ($departments as $dept)
                        <option value="{{ $dept->id }}">{{ $dept->name }}</option>
                    @endforeach
                </select>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 8px;">
                    <select id="roleFilterInput" class="form-control"
                        style="width: 100%; border-radius: 8px; padding: 8px 9px; border: 1px solid #cbd5e1; background: #fff; font-size: 0.82rem;">
                        <option value="">{{ __('Tüm Roller') }}</option>
                        @foreach ($roles as $rl)
                            <option value="{{ $rl->name }}">{{ $rl->name }}</option>
                        @endforeach
                    </select>
                    <select id="statusFilterInput" class="form-control"
                        style="width: 100%; border-radius: 8px; padding: 8px 9px; border: 1px solid #cbd5e1; background: #fff; font-size: 0.82rem;">
                        <option value="">{{ __('Tüm Durumlar') }}</option>
                        <option value="1">{{ __('Yalnızca Aktif') }}</option>
                        <option value="0">{{ __('Yalnızca Pasif') }}</option>
                    </select>
                </div>

                <div style="font-size: 0.78rem; color: #64748b; font-weight: 600;">
                    <span id="visibleUsersCount">{{ number_format($users->count(), 0, ',', '.') }}</span> {{ __('kullanıcı listeleniyor') }}
                </div>
            </div>

            <div class="custom-scrollbar" style="padding: 0; overflow-y: auto; flex: 1;">
                <ul class="user-list" id="userList" style="list-style: none; padding: 0; margin: 0;">
                    @foreach ($users as $usr)
                        @php
                            $searchBlob = mb_strtolower(trim($usr->name . ' ' . ($usr->email ?? '') . ' ' . ($usr->registration_no ?? '')), 'UTF-8');
                            $roleNames = $usr->roles->pluck('name')->implode('|');
                        @endphp
                        <li class="user-list-item"
                            data-id="{{ $usr->id }}"
                            data-search="{{ $searchBlob }}"
                            data-dept-id="{{ $usr->department_id ?? '' }}"
                            data-roles="{{ $roleNames }}"
                            data-active="{{ $usr->is_active ? '1' : '0' }}">
                            <div style="display: flex; justify-content: space-between; align-items: center; gap: 6px;">
                                <span style="font-weight: 700; color: #0f172a; font-size: 0.88rem;">{{ $usr->name }}</span>
                                @if (!$usr->is_active)
                                    <span style="background: #fee2e2; color: #b91c1c; font-size: 0.68rem; font-weight: 700; padding: 1px 6px; border-radius: 999px;">{{ __('Pasif') }}</span>
                                @endif
                            </div>
                            <div style="font-size: 0.76rem; color: #64748b; display: flex; justify-content: space-between; gap: 6px; margin-top: 3px;">
                                <span style="white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">{{ $usr->department ? $usr->department->name : __('Departman Yok') }}</span>
                                <span style="background: #f1f5f9; color: #334155; padding: 1px 7px; border-radius: 999px; font-weight: 600; flex-shrink: 0;">
                                    {{ $usr->roles->pluck('name')->first() ?? __('Rol Yok') }}
                                </span>
                            </div>
                        </li>
                    @endforeach
                </ul>
                <div id="noUserFoundMsg" style="display: none; padding: 28px; text-align: center; color: #64748b; font-size: 0.86rem;">
                    {{ __('Arama kriterlerine uygun kullanıcı bulunamadı.') }}
                </div>
            </div>
        </div>

        {{-- SAĞ PANEL: YETKİ RÖNTGEN SONUCU --}}
        <div class="card explorer-right">
            {{-- Boş Durum --}}
            <div id="emptyState" style="display: flex; flex-direction: column; align-items: center; justify-content: center; min-height: 60vh; color: var(--text-muted); padding: 40px; text-align: center;">
                <i data-lucide="microscope" style="width: 58px; height: 58px; opacity: 0.25; margin-bottom: 14px;"></i>
                <h3 style="margin: 0 0 6px 0; color: #334155;">{{ __('Kullanıcı Seçin') }}</h3>
                <p style="margin: 0; font-size: 0.9rem;">{{ __('Tüm yetki katmanlarını incelemek istediğiniz kullanıcıyı sol panelden seçin.') }}</p>
            </div>

            {{-- Yükleniyor --}}
            <div id="loaderState" style="display: none; align-items: center; justify-content: center; min-height: 60vh; color: var(--primary-color); gap: 10px;">
                <i data-lucide="loader" class="spin" style="width: 34px; height: 34px;"></i>
                <span style="font-weight: 600;">{{ __('Yetki röntgeni hazırlanıyor...') }}</span>
            </div>

            {{-- Hata Durumu --}}
            <div id="errorState" style="display: none; align-items: center; justify-content: center; min-height: 60vh; padding: 30px; text-align: center; color: #b91c1c;">
                <div>
                    <h4 style="margin: 0 0 6px 0;">{{ __('Veriler Alınamadı') }}</h4>
                    <p id="errorStateMsg" style="margin: 0; font-size: 0.88rem; color: #64748b;"></p>
                </div>
            </div>

            {{-- Röntgen Veri Alanı --}}
            <div id="dataState" style="display: none; padding: 24px 26px; animation: fadeIn 0.25s ease;">
                {{-- Başlık & Temel Bilgiler --}}
                <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; flex-wrap: wrap; border-bottom: 2px solid #e2e8f0; padding-bottom: 18px; margin-bottom: 20px;">
                    <div>
                        <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                            <h2 id="rName" style="margin: 0; color: var(--primary-color); font-size: 1.45rem;"></h2>
                            <span id="rStatusBadge"></span>
                            <span id="rSuperAdminBadge" style="display: none; background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; font-size: 0.74rem; font-weight: 800; padding: 3px 9px; border-radius: 999px;">
                                🛡️ {{ __('Tam Yetkili (Super Admin)') }}
                            </span>
                        </div>
                        <div style="color: #64748b; font-size: 0.85rem; margin-top: 6px; display: flex; flex-wrap: wrap; gap: 14px;">
                            <span>📧 <span id="rEmail"></span></span>
                            <span>🆔 Sicil: <strong id="rRegNo"></strong></span>
                            <span>🕒 Son Giriş: <span id="rLastLogin"></span></span>
                        </div>
                    </div>
                    <div style="text-align: right;">
                        <span id="rDept" style="display: inline-block; background: #e0e7ff; color: #3730a3; padding: 6px 12px; border-radius: 7px; font-size: 0.84rem; font-weight: 700;"></span>
                        <div style="margin-top: 6px; font-size: 0.8rem; color: #64748b;">
                            {{ __('Hiyerarşi Seviyesi:') }} <strong id="rHierarchy" style="color: #0f172a; font-size: 1rem;">0</strong>
                        </div>
                    </div>
                </div>

                {{-- 1. Satır: Roller + Kritik Yetkiler & Vekaletler --}}
                <div class="explorer-two-col">
                    <div style="background: #f8fafc; padding: 18px; border-radius: 10px; border: 1px solid #e2e8f0;">
                        <h4 class="exp-box-title" style="color: #1e293b;">
                            <i data-lucide="shield-check" style="width: 17px;"></i> {{ __('Sahip Olduğu Roller') }}
                        </h4>
                        <div id="rRoles" style="display: flex; flex-wrap: wrap; gap: 7px; margin-bottom: 18px;"></div>

                        <h4 class="exp-box-title" style="color: #b91c1c;">
                            <i data-lucide="alert-triangle" style="width: 17px;"></i> {{ __('Kritik / Yüksek Düzey Yetkiler') }}
                        </h4>
                        <div id="rDangerous" style="font-size: 0.83rem; display: flex; flex-direction: column; gap: 6px;"></div>
                    </div>

                    <div style="background: #fffbeb; padding: 18px; border-radius: 10px; border: 1px solid #fde68a;">
                        <h4 class="exp-box-title" style="color: #92400e;">
                            <i data-lucide="users" style="width: 17px;"></i> {{ __('Aktif Vekaletler (Devralınan)') }}
                        </h4>
                        <div id="rDelegators" style="margin-bottom: 16px;"></div>

                        <h4 class="exp-box-title" style="color: #92400e;">
                            <i data-lucide="arrow-right-left" style="width: 17px;"></i> {{ __('Başkasına Verdiği Aktif Vekaletler') }}
                        </h4>
                        <div id="rOutgoingDelegations"></div>
                    </div>
                </div>

                {{-- 2. Satır: Menü Erişimleri --}}
                <div style="background: #eff6ff; padding: 16px 18px; border-radius: 10px; border: 1px solid #bfdbfe; margin-bottom: 18px;">
                    <h4 class="exp-box-title" style="color: #1e3a8a;">
                        <i data-lucide="layout-dashboard" style="width: 17px;"></i> {{ __('Erişebildiği Sistem Menüleri') }}
                    </h4>
                    <div id="rMenus" style="display: flex; flex-wrap: wrap; gap: 7px;"></div>
                </div>

                {{-- 3. Satır: Belge Türü Yetki Matrisi --}}
                <div style="background: #fff; padding: 16px 18px; border-radius: 10px; border: 1px solid #e2e8f0; margin-bottom: 18px;">
                    <h4 class="exp-box-title" style="color: #0f172a;">
                        <i data-lucide="file-text" style="width: 17px;"></i> {{ __('Rollerinden Gelen Belge Türü Matrisi') }}
                    </h4>
                    <div style="overflow-x: auto;">
                        <table class="exp-table">
                            <thead>
                                <tr>
                                    <th style="text-align: left;">{{ __('Belge Türü') }}</th>
                                    <th>{{ __('Görüntüle') }}</th>
                                    <th>{{ __('Oluştur') }}</th>
                                    <th>{{ __('Düzenle') }}</th>
                                    <th>{{ __('Sil') }}</th>
                                    <th>{{ __('Versiyon') }}</th>
                                </tr>
                            </thead>
                            <tbody id="rDocTypeMatrix"></tbody>
                        </table>
                    </div>
                </div>

                {{-- 4. Satır: Özel Klasör Erişimleri & Rol Klasör Kuralları --}}
                <div style="background: #f0fdf4; padding: 16px 18px; border-radius: 10px; border: 1px solid #bbf7d0; margin-bottom: 18px;">
                    <h4 class="exp-box-title" style="color: #166534;">
                        <i data-lucide="folder-lock" style="width: 17px;"></i> {{ __('Özel Bireysel Klasör Erişimleri') }}
                    </h4>
                    <div style="overflow-x: auto;">
                        <table class="exp-table" style="background: #fff;">
                            <thead>
                                <tr>
                                    <th style="text-align: left;">{{ __('Klasör Adı') }}</th>
                                    <th>{{ __('Kapsam') }}</th>
                                    <th>{{ __('Erişim Seviyesi') }}</th>
                                </tr>
                            </thead>
                            <tbody id="rExternalFolders"></tbody>
                        </table>
                    </div>

                    <div id="rFolderRoleSection" style="margin-top: 14px; display: none;">
                        <div style="font-size: 0.82rem; font-weight: 700; color: #166534; margin-bottom: 6px;">
                            {{ __('Rol Matrisinden Gelen Klasör Kuralları') }}
                        </div>
                        <div style="overflow-x: auto;">
                            <table class="exp-table" style="background: #fff;">
                                <thead>
                                    <tr>
                                        <th style="text-align: left;">{{ __('Klasör') }}</th>
                                        <th>{{ __('Görüntüle') }}</th>
                                        <th>{{ __('Yükle') }}</th>
                                        <th>{{ __('Alt Klasör') }}</th>
                                        <th>{{ __('Yönet') }}</th>
                                    </tr>
                                </thead>
                                <tbody id="rFolderRolePerms"></tbody>
                            </table>
                        </div>
                    </div>
                </div>

                {{-- 5. Satır: Bireysel Belge Erişimleri --}}
                <div id="rSpecificDocsBox" style="background: #faf5ff; padding: 16px 18px; border-radius: 10px; border: 1px solid #e9d5ff; display: none;">
                    <h4 class="exp-box-title" style="color: #6b21a8;">
                        <i data-lucide="file-key-2" style="width: 17px;"></i> {{ __('Bireysel Özel Belge Erişimleri') }}
                    </h4>
                    <div style="overflow-x: auto;">
                        <table class="exp-table" style="background: #fff;">
                            <thead>
                                <tr>
                                    <th style="text-align: left;">{{ __('Belge') }}</th>
                                    <th>{{ __('Erişim Seviyesi') }}</th>
                                </tr>
                            </thead>
                            <tbody id="rSpecificDocs"></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
<style>
    .explorer-layout {
        display: grid;
        grid-template-columns: 330px minmax(0, 1fr);
        gap: 20px;
        align-items: start;
    }
    @media (max-width: 960px) {
        .explorer-layout {
            grid-template-columns: 1fr;
        }
    }
    .explorer-left {
        background: var(--surface-color);
        border: 1px solid var(--border-color);
        border-radius: 12px;
        box-shadow: var(--card-shadow);
        height: 78vh;
        display: flex;
        flex-direction: column;
        overflow: hidden;
    }
    .explorer-right {
        background: var(--surface-color);
        border: 1px solid var(--border-color);
        border-radius: 12px;
        box-shadow: var(--card-shadow);
        min-height: 78vh;
    }
    .explorer-two-col {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 18px;
        margin-bottom: 18px;
    }
    @media (max-width: 820px) {
        .explorer-two-col {
            grid-template-columns: 1fr;
        }
    }
    .user-list-item {
        padding: 12px 16px;
        border-bottom: 1px solid #f1f5f9;
        cursor: pointer;
        transition: background 0.15s;
        border-left: 4px solid transparent;
    }
    .user-list-item:hover,
    .user-list-item.active {
        background: #eff6ff;
        border-left-color: #2563eb;
    }
    .exp-box-title {
        margin: 0 0 10px 0;
        font-size: 0.92rem;
        font-weight: 700;
        display: flex;
        align-items: center;
        gap: 7px;
    }
    .exp-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 0.83rem;
        border-radius: 8px;
        overflow: hidden;
    }
    .exp-table th {
        background: #f8fafc;
        color: #475569;
        padding: 9px 12px;
        font-size: 0.75rem;
        text-transform: uppercase;
        border-bottom: 1px solid #e2e8f0;
        text-align: center;
    }
    .exp-table td {
        padding: 9px 12px;
        border-bottom: 1px solid #f1f5f9;
        text-align: center;
    }
    .badge-red {
        background: #fee2e2;
        color: #991b1b;
        padding: 5px 10px;
        border-radius: 6px;
        font-weight: 600;
        border: 1px solid #fecaca;
        font-size: 0.8rem;
    }
    .badge-role {
        background: #fff;
        color: #1e293b;
        padding: 4px 10px;
        border-radius: 6px;
        border: 1px solid #cbd5e1;
        font-size: 0.82rem;
        font-weight: 600;
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        gap: 5px;
    }
    .badge-role:hover {
        border-color: #4f46e5;
        color: #4f46e5;
    }
    .badge-menu {
        background: #fff;
        color: #1e3a8a;
        border: 1px solid #93c5fd;
        padding: 4px 9px;
        border-radius: 6px;
        font-size: 0.78rem;
        font-weight: 600;
    }
    .spin {
        animation: spin 1s linear infinite;
    }
    @keyframes spin {
        from { transform: rotate(0deg); }
        to { transform: rotate(360deg); }
    }
    @keyframes fadeIn {
        from { opacity: 0; transform: translateY(-4px); }
        to { opacity: 1; transform: translateY(0); }
    }
</style>

<script>
    (function () {
        const DETAILS_BASE_URL = @json(url('/settings/users'));

        function escapeHtml(val) {
            return String(val ?? '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;');
        }

        function boolIcon(v) {
            return v
                ? '<span style="color:#16a34a; font-weight:800;">✓</span>'
                : '<span style="color:#cbd5e1;">—</span>';
        }

        document.addEventListener('DOMContentLoaded', function () {
            if (window.lucide) lucide.createIcons();

            const searchInput = document.getElementById('userSearchInput');
            const deptInput = document.getElementById('deptFilterInput');
            const roleInput = document.getElementById('roleFilterInput');
            const statusInput = document.getElementById('statusFilterInput');
            const listItems = Array.from(document.querySelectorAll('.user-list-item'));
            const visibleCountEl = document.getElementById('visibleUsersCount');
            const noUserFoundMsg = document.getElementById('noUserFoundMsg');

            function filterUsers() {
                const term = (searchInput.value || '').trim().toLocaleLowerCase('tr-TR');
                const deptId = deptInput.value;
                const roleName = roleInput.value;
                const statusVal = statusInput.value;
                let visible = 0;

                listItems.forEach(item => {
                    const searchStr = (item.getAttribute('data-search') || '').toLocaleLowerCase('tr-TR');
                    const itemDeptId = item.getAttribute('data-dept-id') || '';
                    const itemRoles = (item.getAttribute('data-roles') || '').split('|').filter(Boolean);
                    const itemActive = item.getAttribute('data-active') || '1';

                    const matchesSearch = !term || searchStr.includes(term);
                    const matchesDept = !deptId || itemDeptId === deptId;
                    const matchesRole = !roleName || itemRoles.includes(roleName);
                    const matchesStatus = statusVal === '' || itemActive === statusVal;

                    if (matchesSearch && matchesDept && matchesRole && matchesStatus) {
                        item.style.display = 'block';
                        visible++;
                    } else {
                        item.style.display = 'none';
                    }
                });

                if (visibleCountEl) visibleCountEl.textContent = visible.toLocaleString('tr-TR');
                if (noUserFoundMsg) noUserFoundMsg.style.display = visible === 0 ? 'block' : 'none';
            }

            [searchInput, deptInput, roleInput, statusInput].forEach(el => {
                if (el) el.addEventListener(el.tagName === 'INPUT' ? 'input' : 'change', filterUsers);
            });

            const emptyState = document.getElementById('emptyState');
            const loaderState = document.getElementById('loaderState');
            const errorState = document.getElementById('errorState');
            const errorStateMsg = document.getElementById('errorStateMsg');
            const dataState = document.getElementById('dataState');

            let activeAbortController = null;

            listItems.forEach(item => {
                item.addEventListener('click', function () {
                    listItems.forEach(li => li.classList.remove('active'));
                    this.classList.add('active');

                    const userId = this.getAttribute('data-id');
                    emptyState.style.display = 'none';
                    dataState.style.display = 'none';
                    errorState.style.display = 'none';
                    loaderState.style.display = 'flex';

                    if (activeAbortController) activeAbortController.abort();
                    activeAbortController = new AbortController();

                    const targetUrl = `${DETAILS_BASE_URL}/${encodeURIComponent(userId)}/permission-details`;

                    fetch(targetUrl, {
                        signal: activeAbortController.signal,
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest',
                            'Accept': 'application/json'
                        }
                    })
                        .then(async response => {
                            const data = await response.json().catch(() => null);
                            if (!response.ok || !data) {
                                throw new Error((data && data.error) || `Sunucu hatası (HTTP ${response.status})`);
                            }
                            return data;
                        })
                        .then(data => {
                            const info = data.basic_info || {};
                            document.getElementById('rName').textContent = info.name || '-';
                            document.getElementById('rEmail').textContent = info.email || '-';
                            document.getElementById('rRegNo').textContent = info.registration_no || '-';
                            document.getElementById('rLastLogin').textContent = info.last_login_at || '-';
                            document.getElementById('rDept').textContent = info.department || 'Departman Atanmamış';
                            document.getElementById('rHierarchy').textContent = data.hierarchy_level ?? 0;

                            const statusBadge = document.getElementById('rStatusBadge');
                            statusBadge.innerHTML = info.is_active
                                ? '<span style="background:#dcfce7; color:#166534; font-size:0.74rem; font-weight:700; padding:3px 9px; border-radius:999px;">Aktif</span>'
                                : '<span style="background:#fee2e2; color:#991b1b; font-size:0.74rem; font-weight:700; padding:3px 9px; border-radius:999px;">Pasif</span>';

                            document.getElementById('rSuperAdminBadge').style.display = info.is_super_admin ? 'inline-block' : 'none';

                            // Roller
                            const rolesArr = Array.isArray(data.roles) ? data.roles : [];
                            document.getElementById('rRoles').innerHTML = rolesArr.length > 0
                                ? rolesArr.map(r => r.edit_url
                                    ? `<a href="${escapeHtml(r.edit_url)}" class="badge-role" title="Rol matrisini aç">${escapeHtml(r.name)} <span style="color:#64748b; font-size:0.72rem;">(${Number(r.hierarchy_level)})</span> ↗</a>`
                                    : `<span class="badge-role">${escapeHtml(r.name)} <span style="color:#64748b; font-size:0.72rem;">(${Number(r.hierarchy_level)})</span></span>`
                                ).join('')
                                : '<span class="text-muted" style="font-size:0.84rem;">Atanmış rol yok.</span>';

                            // Kritik Yetkiler
                            const dangerArr = Array.isArray(data.dangerous_permissions) ? data.dangerous_permissions : [];
                            if (info.is_super_admin) {
                                document.getElementById('rDangerous').innerHTML =
                                    '<div class="badge-red">🛡️ Super Admin rolü sistemdeki tüm yetki kapılarını otomatik olarak aşar.</div>' +
                                    dangerArr.map(p => `<div class="badge-red">⚠️ ${escapeHtml(p.label)} <span style="font-family:monospace; font-size:0.72rem; opacity:0.8;">(${escapeHtml(p.code)})</span></div>`).join('');
                            } else if (dangerArr.length > 0) {
                                document.getElementById('rDangerous').innerHTML = dangerArr
                                    .map(p => `<div class="badge-red">⚠️ ${escapeHtml(p.label)} <span style="font-family:monospace; font-size:0.72rem; opacity:0.8;">(${escapeHtml(p.code)})</span></div>`)
                                    .join('');
                            } else {
                                document.getElementById('rDangerous').innerHTML =
                                    '<span style="color:#15803d; font-weight:600;">✓ Güvenli. Yüksek riskli sistem yetkisi yok.</span>';
                            }

                            // Devralınan Vekaletler
                            const delArr = Array.isArray(data.delegators) ? data.delegators : [];
                            document.getElementById('rDelegators').innerHTML = delArr.length > 0
                                ? delArr.map(d =>
                                    `<div style="padding:9px 11px; background:#fff; border-radius:7px; margin-bottom:6px; border:1px solid #fde047; font-size:0.82rem;">
                                        <strong>${escapeHtml(d.name)}</strong> <span style="color:#64748b;">(${escapeHtml(d.department)})</span><br>
                                        <small style="color:#475569;">Roller: ${escapeHtml(d.roles)} · Bitiş: ${escapeHtml(d.end_date)}</small>
                                    </div>`
                                ).join('')
                                : '<span style="color:#92400e; font-size:0.82rem; opacity:0.8;">Şu an devralınan aktif vekalet yok.</span>';

                            // Verilen Vekaletler
                            const outArr = Array.isArray(data.outgoing_delegations) ? data.outgoing_delegations : [];
                            document.getElementById('rOutgoingDelegations').innerHTML = outArr.length > 0
                                ? outArr.map(d =>
                                    `<div style="padding:9px 11px; background:#fff; border-radius:7px; margin-bottom:6px; border:1px solid #fde047; font-size:0.82rem;">
                                        <strong>${escapeHtml(d.name)}</strong> <span style="color:#64748b;">(${escapeHtml(d.department)})</span><br>
                                        <small style="color:#475569;">Bitiş: ${escapeHtml(d.end_date)}</small>
                                    </div>`
                                ).join('')
                                : '<span style="color:#92400e; font-size:0.82rem; opacity:0.8;">Şu an başkasına verilen aktif vekalet yok.</span>';

                            // Menü Erişimleri
                            const menuArr = Array.isArray(data.menu_permissions) ? data.menu_permissions : [];
                            if (info.is_super_admin) {
                                document.getElementById('rMenus').innerHTML = '<span class="badge-menu">🌐 Tüm Sistem Menüleri Açık (Super Admin)</span>';
                            } else if (menuArr.length > 0) {
                                document.getElementById('rMenus').innerHTML = menuArr
                                    .map(m => `<span class="badge-menu">${escapeHtml(m.label)}</span>`)
                                    .join('');
                            } else {
                                document.getElementById('rMenus').innerHTML = '<span class="text-muted" style="font-size:0.82rem;">Özel menü yetkisi tanımlanmamış.</span>';
                            }

                            // Belge Türü Matrisi
                            const dtArr = Array.isArray(data.doc_type_matrix) ? data.doc_type_matrix : [];
                            document.getElementById('rDocTypeMatrix').innerHTML = dtArr.length > 0
                                ? dtArr.map(dt => `
                                    <tr>
                                        <td style="text-align:left; font-weight:600; color:#0f172a;">${escapeHtml(dt.category)}</td>
                                        <td>${boolIcon(dt.can_view)}</td>
                                        <td>${boolIcon(dt.can_create)}</td>
                                        <td>${boolIcon(dt.can_edit)}</td>
                                        <td>${boolIcon(dt.can_delete)}</td>
                                        <td>${boolIcon(dt.can_manage_versions)}</td>
                                    </tr>`).join('')
                                : '<tr><td colspan="6" style="padding:16px; color:#64748b;">Rol matrisinde tanımlı özel belge türü kuralı yok (standart departman izolasyonu geçerli).</td></tr>';

                            // Özel Bireysel Klasör Erişimleri
                            const extArr = Array.isArray(data.external_folders) ? data.external_folders : [];
                            document.getElementById('rExternalFolders').innerHTML = extArr.length > 0
                                ? extArr.map(f => {
                                    const lvlColor = f.access_level === 'manage'
                                        ? 'background:#fee2e2; color:#b91c1c;'
                                        : (f.access_level === 'upload' ? 'background:#fef3c7; color:#92400e;' : 'background:#eff6ff; color:#1d4ed8;');
                                    return `<tr>
                                        <td style="text-align:left; font-weight:600; color:#0f172a;">${f.prefix ? '[' + escapeHtml(f.prefix) + '] ' : ''}${escapeHtml(f.name)}</td>
                                        <td><span style="font-size:0.76rem; color:${f.is_external ? '#b91c1c' : '#475569'}; font-weight:600;">${escapeHtml(f.scope_label)}</span></td>
                                        <td><span style="${lvlColor} padding:3px 9px; border-radius:999px; font-size:0.75rem; font-weight:700;">${escapeHtml(f.access_label)}</span></td>
                                    </tr>`;
                                }).join('')
                                : '<tr><td colspan="3" style="padding:16px; color:#64748b;">Özel bireysel klasör erişimi bulunmuyor. Departman izolasyonu tam.</td></tr>';

                            // Rol Klasör Kuralları
                            const frpArr = Array.isArray(data.folder_role_permissions) ? data.folder_role_permissions : [];
                            const frpSec = document.getElementById('rFolderRoleSection');
                            if (frpArr.length > 0) {
                                document.getElementById('rFolderRolePerms').innerHTML = frpArr.map(f => `
                                    <tr>
                                        <td style="text-align:left; font-weight:600; color:#0f172a;">${f.prefix ? '[' + escapeHtml(f.prefix) + '] ' : ''}${escapeHtml(f.name)}</td>
                                        <td>${boolIcon(f.can_view)}</td>
                                        <td>${boolIcon(f.can_upload)}</td>
                                        <td>${boolIcon(f.can_create_subfolder)}</td>
                                        <td>${boolIcon(f.can_manage)}</td>
                                    </tr>`).join('');
                                frpSec.style.display = 'block';
                            } else {
                                frpSec.style.display = 'none';
                            }

                            // Bireysel Özel Belge Erişimleri
                            const specDocs = Array.isArray(data.specific_documents) ? data.specific_documents : [];
                            const specDocsBox = document.getElementById('rSpecificDocsBox');
                            if (specDocs.length > 0) {
                                document.getElementById('rSpecificDocs').innerHTML = specDocs.map(doc => `
                                    <tr>
                                        <td style="text-align:left;">
                                            <a href="${escapeHtml(doc.url)}" style="font-weight:600; color:#4f46e5; text-decoration:none;">
                                                ${doc.document_number ? '[' + escapeHtml(doc.document_number) + '] ' : ''}${escapeHtml(doc.title)} ↗
                                            </a>
                                        </td>
                                        <td><span style="background:#f3e8ff; color:#6b21a8; padding:3px 9px; border-radius:999px; font-size:0.75rem; font-weight:700;">${escapeHtml(doc.access_label)}</span></td>
                                    </tr>`).join('');
                                specDocsBox.style.display = 'block';
                            } else {
                                specDocsBox.style.display = 'none';
                            }

                            if (window.lucide) lucide.createIcons();
                            loaderState.style.display = 'none';
                            dataState.style.display = 'block';
                        })
                        .catch(error => {
                            if (error.name === 'AbortError') return;
                            loaderState.style.display = 'none';
                            if (errorStateMsg) errorStateMsg.textContent = error.message || 'Sunucuyla iletişim kurulamadı.';
                            errorState.style.display = 'flex';
                        });
                });
            });
        });
    })();
</script>
@endpush
