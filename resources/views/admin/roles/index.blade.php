@extends('layouts.app')

@section('content')
    <div class="roles-page-header">
        <div>
            <h1 class="page-title" style="font-size: 1.65rem; color: var(--primary-color); display: flex; align-items: center; gap: 10px; margin: 0;">
                <i data-lucide="shield" style="width: 26px; color: var(--success-color);"></i>
                {{ __('Rol ve Hiyerarşi Yönetimi') }}
            </h1>
            <p class="text-muted" style="margin: 6px 0 0 0; font-size: 0.9rem;">
                {{ __('Sistemdeki rolleri oluşturun, hiyerarşilerini belirleyin ve her rol için yetki matrislerini yönetin.') }}
            </p>
        </div>
        <button type="button" class="btn btn-success" onclick="openAddModal()"
            style="display: inline-flex; align-items: center; gap: 7px; font-weight: 700; padding: 10px 16px; border-radius: 8px;">
            <i data-lucide="plus" style="width: 17px;"></i> {{ __('Yeni Rol Ekle') }}
        </button>
    </div>

    @if (session('success'))
        <div class="roles-alert roles-alert-success">
            <i data-lucide="check-circle" style="width: 19px; flex-shrink: 0;"></i>
            <span>{{ session('success') }}</span>
        </div>
    @endif

    @if (session('error'))
        <div class="roles-alert roles-alert-danger">
            <i data-lucide="alert-triangle" style="width: 19px; flex-shrink: 0;"></i>
            <span>{{ session('error') }}</span>
        </div>
    @endif

    @if ($errors->any())
        <div class="roles-alert roles-alert-danger" style="align-items: flex-start;">
            <i data-lucide="alert-circle" style="width: 19px; flex-shrink: 0; margin-top: 2px;"></i>
            <ul style="margin: 0; padding-left: 18px;">
                @foreach ($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="card" style="background: var(--surface-color); border: 1px solid var(--border-color); border-top: 4px solid var(--success-color); border-radius: 12px; overflow: hidden;">
        <div style="overflow-x: auto;">
            <table class="roles-table">
                <thead>
                    <tr>
                        <th>{{ __('Rol Adı') }}</th>
                        <th style="text-align: center; width: 140px;">{{ __('Hiyerarşi') }}</th>
                        <th style="text-align: center; width: 150px;">{{ __('Kullanıcı Sayısı') }}</th>
                        <th style="text-align: left; width: 280px;">{{ __('Aktif Yetki Özeti') }}</th>
                        <th style="text-align: right; width: 220px;">{{ __('İşlemler') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($roles as $role)
                        @php
                            $isProtected = in_array($role->name, $protectedRoles, true);
                            $dtCount = (int) ($docTypeCounts[$role->id] ?? 0);
                            $fCount = (int) ($folderRuleCounts[$role->id] ?? 0);
                        @endphp
                        <tr>
                            <td style="font-weight: 700; color: #0f172a;">
                                <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                                    <span>{{ $role->name }}</span>
                                    @if ($isProtected)
                                        <span class="roles-badge-system">🔒 {{ __('Sistem Rolü') }}</span>
                                    @endif
                                </div>
                            </td>
                            <td style="text-align: center;">
                                <span class="roles-badge-level">{{ $role->hierarchy_level ?? 0 }}</span>
                            </td>
                            <td style="text-align: center;">
                                <span class="roles-badge-users {{ $role->users_count > 0 ? 'has-users' : '' }}">
                                    {{ number_format($role->users_count, 0, ',', '.') }} {{ __('kişi') }}
                                </span>
                            </td>
                            <td>
                                <div style="display: flex; flex-wrap: wrap; gap: 5px;">
                                    <span class="roles-summary-chip">{{ $role->permissions_count }} {{ __('Yetki/Menü') }}</span>
                                    @if ($dtCount > 0)
                                        <span class="roles-summary-chip chip-green">{{ $dtCount }} {{ __('Belge Türü') }}</span>
                                    @endif
                                    @if ($fCount > 0)
                                        <span class="roles-summary-chip chip-purple">{{ $fCount }} {{ __('Klasör') }}</span>
                                    @endif
                                </div>
                            </td>
                            <td>
                                <div style="display: flex; gap: 7px; justify-content: flex-end; align-items: center;">
                                    <a href="{{ route('admin.roles.edit', $role->id) }}" class="btn btn-sm"
                                        style="background: #f0fdf4; color: #166534; border: 1px solid #bbf7d0; display: inline-flex; align-items: center; gap: 5px; font-weight: 700; text-decoration: none;">
                                        <i data-lucide="shield-check" style="width: 14px;"></i> {{ __('Matris') }}
                                    </a>

                                    @if (!$isProtected)
                                        <button type="button" class="btn btn-sm btn-outline-primary"
                                            title="{{ __('Rol Adı / Hiyerarşi Düzenle') }}"
                                            onclick='openEditModal({{ (int) $role->id }}, @json($role->name), {{ (int) ($role->hierarchy_level ?? 0) }})'
                                            style="display: inline-flex; align-items: center; justify-content: center;">
                                            <i data-lucide="edit-2" style="width: 14px;"></i>
                                        </button>

                                        @if ($role->users_count > 0)
                                            <button type="button" class="btn btn-sm btn-outline-secondary" disabled
                                                title="{{ __('Bu role atanmış :count kullanıcı olduğu için silinemez.', ['count' => $role->users_count]) }}"
                                                style="display: inline-flex; align-items: center; justify-content: center; opacity: 0.45; cursor: not-allowed;">
                                                <i data-lucide="trash-2" style="width: 14px;"></i>
                                            </button>
                                        @else
                                            <form action="{{ route('admin.roles.destroy', $role->id) }}" method="POST"
                                                onsubmit="return confirm('{{ __('Bu rolü ve bağlı tüm yetkilerini kalıcı olarak silmek istediğinize emin misiniz?') }}')"
                                                style="margin: 0;">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-sm btn-outline-danger" title="{{ __('Rolü Sil') }}"
                                                    style="display: inline-flex; align-items: center; justify-content: center;">
                                                    <i data-lucide="trash-2" style="width: 14px;"></i>
                                                </button>
                                            </form>
                                        @endif
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" style="text-align: center; padding: 36px; color: #64748b;">
                                {{ __('Henüz düzenlenebilir rol bulunmuyor.') }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- ROL EKLE / DÜZENLE MODALI --}}
    <div id="roleModal" class="roles-modal-overlay" style="display: none;"
        onclick="if (event.target === this) closeModal();">
        <div class="roles-modal-box">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
                <h3 id="modalTitle" style="margin: 0; font-size: 1.18rem; font-weight: 700; color: #0f172a;">
                    {{ __('Yeni Rol Ekle') }}
                </h3>
                <button type="button" onclick="closeModal()"
                    style="background: none; border: none; font-size: 1.5rem; color: #64748b; cursor: pointer; line-height: 1;">&times;</button>
            </div>
            <form id="roleForm" method="POST" action="{{ route('admin.roles.store') }}">
                @csrf
                <input type="hidden" name="_method" id="formMethod" value="POST">

                <div style="margin-bottom: 14px;">
                    <label for="roleName" style="display: block; font-weight: 700; font-size: 0.85rem; color: #334155; margin-bottom: 6px;">
                        {{ __('Rol Adı *') }}
                    </label>
                    <input type="text" name="name" id="roleName" class="form-control" required
                        placeholder="{{ __('Örn: Kalite Yöneticisi') }}"
                        style="width: 100%; border-radius: 8px; padding: 10px 12px; border: 1px solid #cbd5e1;">
                </div>

                <div style="margin-bottom: 20px;">
                    <label for="roleLevel" style="display: block; font-weight: 700; font-size: 0.85rem; color: #334155; margin-bottom: 6px;">
                        {{ __('Hiyerarşi Seviyesi *') }}
                    </label>
                    <input type="number" name="hierarchy_level" id="roleLevel" class="form-control" required min="0" max="999" value="20"
                        style="width: 100%; border-radius: 8px; padding: 10px 12px; border: 1px solid #cbd5e1;">
                    <small style="display: block; margin-top: 4px; font-size: 0.76rem; color: #64748b;">
                        {{ __('Yüksek sayı organizasyon hiyerarşisinde daha üst yetki düzeyini temsil eder (Örn: Müdür = 70, Standart Kullanıcı = 10).') }}
                    </small>
                </div>

                <div style="display: flex; justify-content: flex-end; gap: 8px;">
                    <button type="button" onclick="closeModal()" class="btn btn-outline-secondary">{{ __('İptal') }}</button>
                    <button type="submit" class="btn btn-success" style="font-weight: 700;">{{ __('Kaydet') }}</button>
                </div>
            </form>
        </div>
    </div>
@endsection

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        if (window.lucide) lucide.createIcons();
    });

    (function () {
        const modal = document.getElementById('roleModal');
        const form = document.getElementById('roleForm');
        const methodInput = document.getElementById('formMethod');
        const modalTitle = document.getElementById('modalTitle');
        const storeUrl = @json(route('admin.roles.store'));
        const updateBaseUrl = @json(url('/admin/roles'));

        window.openAddModal = function () {
            form.reset();
            form.action = storeUrl;
            methodInput.value = 'POST';
            document.getElementById('roleLevel').value = 20;
            modalTitle.textContent = @json(__('Yeni Rol Ekle'));
            modal.style.display = 'flex';
            setTimeout(() => document.getElementById('roleName')?.focus(), 40);
        };

        window.openEditModal = function (id, name, level) {
            form.action = updateBaseUrl + '/' + encodeURIComponent(id);
            methodInput.value = 'PUT';
            document.getElementById('roleName').value = name || '';
            document.getElementById('roleLevel').value = Number(level) || 0;
            modalTitle.textContent = @json(__('Rol Bilgilerini Düzenle'));
            modal.style.display = 'flex';
            setTimeout(() => document.getElementById('roleName')?.focus(), 40);
        };

        window.closeModal = function () {
            modal.style.display = 'none';
        };

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && modal && modal.style.display === 'flex') {
                window.closeModal();
            }
        });
    })();
</script>
<style>
    .roles-page-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 14px;
        flex-wrap: wrap;
        margin-bottom: 20px;
    }
    .roles-alert {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 13px 16px;
        border-radius: 9px;
        font-weight: 500;
        font-size: 0.9rem;
        margin-bottom: 16px;
    }
    .roles-alert-success {
        background: #dcfce7;
        color: #166534;
        border: 1px solid #bbf7d0;
    }
    .roles-alert-danger {
        background: #fee2e2;
        color: #991b1b;
        border: 1px solid #fecaca;
    }
    .roles-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 0.9rem;
    }
    .roles-table thead {
        background: #f8fafc;
        border-bottom: 1px solid #e2e8f0;
    }
    .roles-table th {
        padding: 14px 18px;
        font-weight: 700;
        font-size: 0.8rem;
        text-transform: uppercase;
        letter-spacing: 0.3px;
        color: #475569;
        text-align: left;
    }
    .roles-table td {
        padding: 14px 18px;
        border-bottom: 1px solid #f1f5f9;
        vertical-align: middle;
    }
    .roles-table tbody tr:hover {
        background: #f8fafc;
        transition: background 0.15s ease;
    }
    .roles-badge-system {
        background: #fef08a;
        color: #854d0e;
        font-size: 0.72rem;
        font-weight: 700;
        padding: 2px 8px;
        border-radius: 999px;
    }
    .roles-badge-level {
        display: inline-block;
        background: #e2e8f0;
        color: #334155;
        font-weight: 700;
        font-size: 0.84rem;
        padding: 3px 10px;
        border-radius: 999px;
        min-width: 42px;
    }
    .roles-badge-users {
        display: inline-block;
        background: #f1f5f9;
        color: #64748b;
        font-weight: 600;
        font-size: 0.8rem;
        padding: 3px 10px;
        border-radius: 999px;
    }
    .roles-badge-users.has-users {
        background: #eff6ff;
        color: #1d4ed8;
    }
    .roles-summary-chip {
        display: inline-block;
        background: #f1f5f9;
        color: #334155;
        font-size: 0.74rem;
        font-weight: 600;
        padding: 2px 8px;
        border-radius: 6px;
        border: 1px solid #e2e8f0;
    }
    .roles-summary-chip.chip-green {
        background: #f0fdf4;
        color: #166534;
        border-color: #bbf7d0;
    }
    .roles-summary-chip.chip-purple {
        background: #faf5ff;
        color: #7e22ce;
        border-color: #e9d5ff;
    }
    .roles-modal-overlay {
        position: fixed;
        inset: 0;
        background: rgba(15, 23, 42, 0.6);
        z-index: 1050;
        justify-content: center;
        align-items: center;
        padding: 16px;
        backdrop-filter: blur(2px);
    }
    .roles-modal-box {
        background: #fff;
        border-radius: 12px;
        width: 100%;
        max-width: 430px;
        padding: 24px;
        box-shadow: 0 20px 50px rgba(15, 23, 42, 0.25);
    }
</style>
@endpush
