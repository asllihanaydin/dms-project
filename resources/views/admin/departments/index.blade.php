@extends('layouts.app')

@section('content')
    <div class="dept-page-header">
        <div>
            <h1 class="page-title" style="font-size: 1.65rem; color: var(--primary-color); display: flex; align-items: center; gap: 10px; margin: 0;">
                <i data-lucide="building-2" style="width: 26px;"></i> {{ __('Tesis ve Departman Yönetimi') }}
            </h1>
            <p class="text-muted" style="margin: 6px 0 0 0; font-size: 0.9rem;">
                {{ __('Şirketinizin tesislerini, bağlı departmanları ve departman bazlı zorunlu belge onayı kurallarını yönetin.') }}
            </p>
        </div>

        <div style="display: flex; gap: 10px; flex-wrap: wrap; align-items: center;">
            <form action="{{ route('settings.departments.sync') }}" method="POST" style="margin: 0;"
                onsubmit="const btn = this.querySelector('button'); btn.disabled = true; btn.innerHTML = '⏳ {{ __('Senkronize Ediliyor...') }}';">
                @csrf
                <button type="submit" class="btn btn-outline-primary" style="display: inline-flex; align-items: center; gap: 7px; font-weight: 600;">
                    <i data-lucide="refresh-cw" style="width: 16px;"></i>
                    {{ __('MYS\'den Senkronize Et') }}
                </button>
            </form>

            <button type="button" class="btn btn-primary" onclick="openAddModal()"
                style="display: inline-flex; align-items: center; gap: 7px; font-weight: 700;">
                <i data-lucide="plus" style="width: 17px;"></i> {{ __('Yeni Departman Ekle') }}
            </button>
        </div>
    </div>

    @if (session('success'))
        <div class="dept-alert dept-alert-success">
            <i data-lucide="check-circle" style="width: 19px; flex-shrink: 0;"></i>
            <span>{{ session('success') }}</span>
        </div>
    @endif

    @if (session('error'))
        <div class="dept-alert dept-alert-danger">
            <i data-lucide="alert-triangle" style="width: 19px; flex-shrink: 0;"></i>
            <span>{{ session('error') }}</span>
        </div>
    @endif

    @if ($errors->any())
        <div class="dept-alert dept-alert-danger" style="align-items: flex-start;">
            <i data-lucide="alert-circle" style="width: 19px; flex-shrink: 0; margin-top: 2px;"></i>
            <ul style="margin: 0; padding-left: 18px;">
                @foreach ($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div id="deptAjaxToast" class="dept-alert dept-alert-success" style="display: none;"></div>

    {{-- DEPARTMAN TABLOSU VE ARAMA ÇUBUĞU --}}
    <div class="card" style="background: var(--surface-color); border: 1px solid var(--border-color); border-top: 4px solid var(--primary-color); border-radius: 12px; overflow: hidden;">
        <div class="dept-toolbar">
            <div style="position: relative; width: 100%; max-width: 360px;">
                <i data-lucide="search" style="position: absolute; left: 12px; top: 50%; transform: translateY(-50%); width: 17px; color: #94a3b8; pointer-events: none;"></i>
                <input type="text" id="departmentSearch" class="form-control" placeholder="{{ __('Tesis veya departman adı ara...') }}"
                    style="padding: 9px 12px 9px 38px; border-radius: 8px; border: 1px solid #cbd5e1; width: 100%;">
            </div>
            <div class="text-muted" style="font-size: 0.85rem; font-weight: 600;">
                <span id="rowCount">{{ count($departments) }}</span> {{ __('kayıt listeleniyor') }}
            </div>
        </div>

        <div style="overflow-x: auto;">
            <table class="dept-table">
                <thead>
                    <tr>
                        <th style="width: 220px;">{{ __('Tesis (Ünite)') }}</th>
                        <th>{{ __('Departman Adı') }}</th>
                        <th style="text-align: center; width: 140px;">{{ __('Personel') }}</th>
                        <th style="text-align: center; width: 180px;">{{ __('Zorunlu Belge Onayı') }}</th>
                        <th style="text-align: right; width: 130px;">{{ __('İşlem') }}</th>
                    </tr>
                </thead>
                <tbody id="departmentTableBody">
                    @forelse ($departments as $dept)
                        <tr class="dept-row">
                            <td>
                                <span class="dept-unit-badge">
                                    <i data-lucide="map-pin" style="width: 13px;"></i>
                                    <span class="searchable-text">{{ $dept->unit ?? __('Merkez') }}</span>
                                </span>
                            </td>
                            <td style="font-weight: 600; color: #0f172a;" class="searchable-text">
                                {{ $dept->name }}
                            </td>
                            <td style="text-align: center;">
                                <span class="dept-user-badge {{ $dept->users_count > 0 ? 'has-users' : '' }}">
                                    {{ number_format($dept->users_count, 0, ',', '.') }} {{ __('kişi') }}
                                </span>
                            </td>
                            <td style="text-align: center;">
                                <label class="switch-custom" title="{{ __('Bu departmana yüklenen belgeler onaya düşsün mü?') }}">
                                    <input type="checkbox" onchange="toggleApproval({{ (int) $dept->id }}, this)"
                                        {{ $dept->requires_approval_on_upload ? 'checked' : '' }}>
                                    <span class="slider round"></span>
                                </label>
                            </td>
                            <td>
                                <div style="display: flex; gap: 7px; justify-content: flex-end; align-items: center;">
                                    <button type="button" class="btn btn-sm btn-outline-primary"
                                        onclick='openEditModal({{ (int) $dept->id }}, @json($dept->unit ?? ""), @json($dept->name))'
                                        title="{{ __('Düzenle') }}"
                                        style="display: inline-flex; align-items: center; justify-content: center;">
                                        <i data-lucide="edit-2" style="width: 15px;"></i>
                                    </button>
                                    @if ($dept->users_count > 0)
                                        <button type="button" class="btn btn-sm btn-outline-secondary" disabled
                                            title="{{ __('Bu departmanda :count personel bulunduğu için silinemez.', ['count' => $dept->users_count]) }}"
                                            style="display: inline-flex; align-items: center; justify-content: center; opacity: 0.45; cursor: not-allowed;">
                                            <i data-lucide="trash-2" style="width: 15px;"></i>
                                        </button>
                                    @else
                                        <form action="{{ route('admin.departments.destroy', $dept->id) }}" method="POST"
                                            onsubmit="return confirm('{{ __('Bu departmanı silmek istediğinize emin misiniz?') }}')"
                                            style="margin: 0;">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger" title="{{ __('Sil') }}"
                                                style="display: inline-flex; align-items: center; justify-content: center;">
                                                <i data-lucide="trash-2" style="width: 15px;"></i>
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr id="emptyRow">
                            <td colspan="5" style="text-align: center; color: #64748b; padding: 40px;">
                                {{ __('Henüz hiç departman eklenmemiş.') }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>

            <div id="noResultRow" style="text-align: center; color: #64748b; padding: 36px; display: none;">
                {{ __('Aradığınız kritere uygun departman bulunamadı.') }}
            </div>
        </div>
    </div>

    {{-- DEPARTMAN EKLE / DÜZENLE MODALI --}}
    <div id="deptModal" class="dept-modal-overlay" style="display: none;"
        onclick="if (event.target === this) closeModal();">
        <div class="dept-modal-box">
            <div style="padding: 18px 22px; border-bottom: 1px solid #e2e8f0; display: flex; justify-content: space-between; align-items: center; background: #f8fafc;">
                <h3 id="modalTitle" style="margin: 0; font-size: 1.15rem; font-weight: 700; color: #0f172a;">
                    {{ __('Yeni Departman Ekle') }}
                </h3>
                <button type="button" onclick="closeModal()"
                    style="background: none; border: none; font-size: 1.5rem; color: #64748b; cursor: pointer; line-height: 1;">&times;</button>
            </div>

            <form id="deptForm" method="POST" action="{{ route('admin.departments.store') }}" style="padding: 22px;">
                @csrf
                <input type="hidden" name="_method" id="formMethod" value="POST">

                <div style="margin-bottom: 14px;">
                    <label for="deptUnit" style="font-weight: 700; font-size: 0.85rem; margin-bottom: 6px; display: block; color: #334155;">
                        {{ __('Tesis (Ünite) Adı *') }}
                    </label>
                    <input type="text" name="unit" id="deptUnit" class="form-control" list="unit-list" required
                        placeholder="{{ __('Örn: Merkez, Preform, Levha') }}"
                        style="width: 100%; border-radius: 8px; padding: 10px 12px; border: 1px solid #cbd5e1;">
                    <datalist id="unit-list">
                        @foreach ($units as $unitOption)
                            <option value="{{ $unitOption }}">
                        @endforeach
                    </datalist>
                </div>

                <div style="margin-bottom: 20px;">
                    <label for="deptName" style="font-weight: 700; font-size: 0.85rem; margin-bottom: 6px; display: block; color: #334155;">
                        {{ __('Departman Adı *') }}
                    </label>
                    <input type="text" name="name" id="deptName" class="form-control" required
                        placeholder="{{ __('Örn: İnsan Kaynakları') }}"
                        style="width: 100%; border-radius: 8px; padding: 10px 12px; border: 1px solid #cbd5e1;">
                </div>

                <div style="display: flex; justify-content: flex-end; gap: 8px;">
                    <button type="button" onclick="closeModal()" class="btn btn-outline-secondary">{{ __('İptal') }}</button>
                    <button type="submit" id="submitBtn" class="btn btn-primary" style="font-weight: 700;">
                        {{ __('Kaydet') }}
                    </button>
                </div>
            </form>
        </div>
    </div>
@endsection

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        if (window.lucide) lucide.createIcons();

        const searchInput = document.getElementById('departmentSearch');
        if (searchInput) {
            searchInput.addEventListener('input', function () {
                const searchTerm = this.value.trim().toLocaleLowerCase('tr-TR');
                const rows = document.querySelectorAll('#departmentTableBody tr.dept-row');
                const noResultMsg = document.getElementById('noResultRow');
                let visibleCount = 0;

                rows.forEach(row => {
                    let rowText = '';
                    row.querySelectorAll('.searchable-text').forEach(el => {
                        rowText += el.textContent.toLocaleLowerCase('tr-TR') + ' ';
                    });

                    if (!searchTerm || rowText.includes(searchTerm)) {
                        row.style.display = '';
                        visibleCount++;
                    } else {
                        row.style.display = 'none';
                    }
                });

                const countEl = document.getElementById('rowCount');
                if (countEl) countEl.textContent = visibleCount;
                if (noResultMsg) {
                    noResultMsg.style.display = (visibleCount === 0 && rows.length > 0) ? 'block' : 'none';
                }
            });
        }
    });

    (function () {
        const STORE_URL = @json(route('admin.departments.store'));
        const DEPT_BASE_URL = @json(url('/admin/departments'));
        const CSRF_TOKEN = @json(csrf_token());

        const modal = document.getElementById('deptModal');
        const form = document.getElementById('deptForm');
        const methodInput = document.getElementById('formMethod');
        const modalTitle = document.getElementById('modalTitle');
        const submitBtn = document.getElementById('submitBtn');
        let toastTimer = null;

        function showToast(message, isError = false) {
            const toast = document.getElementById('deptAjaxToast');
            if (!toast) return;
            toast.className = 'dept-alert ' + (isError ? 'dept-alert-danger' : 'dept-alert-success');
            toast.textContent = message;
            toast.style.display = 'flex';
            if (toastTimer) clearTimeout(toastTimer);
            toastTimer = setTimeout(() => { toast.style.display = 'none'; }, 3500);
        }

        window.openAddModal = function () {
            form.reset();
            form.action = STORE_URL;
            methodInput.value = 'POST';
            modalTitle.textContent = @json(__('Yeni Departman Ekle'));
            submitBtn.textContent = @json(__('Ekle'));
            modal.style.display = 'flex';
            setTimeout(() => document.getElementById('deptUnit')?.focus(), 40);
        };

        window.openEditModal = function (id, unit, name) {
            form.action = DEPT_BASE_URL + '/' + encodeURIComponent(id);
            methodInput.value = 'PUT';
            document.getElementById('deptUnit').value = unit || '';
            document.getElementById('deptName').value = name || '';
            modalTitle.textContent = @json(__('Departman Düzenle'));
            submitBtn.textContent = @json(__('Güncelle'));
            modal.style.display = 'flex';
            setTimeout(() => document.getElementById('deptName')?.focus(), 40);
        };

        window.closeModal = function () {
            modal.style.display = 'none';
        };

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && modal && modal.style.display === 'flex') {
                window.closeModal();
            }
        });

        window.toggleApproval = async function (id, checkboxEl) {
            const isActive = !!checkboxEl.checked;
            checkboxEl.disabled = true;
            try {
                const response = await fetch(DEPT_BASE_URL + '/' + encodeURIComponent(id) + '/toggle-approval', {
                    method: 'PATCH',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': CSRF_TOKEN,
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify({ is_active: isActive })
                });

                const data = await response.json().catch(() => null);
                if (!response.ok || !data || !data.success) {
                    checkboxEl.checked = !isActive;
                    showToast((data && data.message) || @json(__('Kural güncellenirken bir hata oluştu.')), true);
                } else {
                    showToast(data.message || @json(__('Kural güncellendi.')), false);
                }
            } catch (error) {
                checkboxEl.checked = !isActive;
                showToast(@json(__('Sunucu ile bağlantı kurulamadı.')), true);
            } finally {
                checkboxEl.disabled = false;
            }
        };
    })();
</script>

<style>
    .dept-page-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 14px;
        flex-wrap: wrap;
        margin-bottom: 20px;
    }
    .dept-alert {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 13px 16px;
        border-radius: 9px;
        font-weight: 500;
        font-size: 0.9rem;
        margin-bottom: 16px;
    }
    .dept-alert-success {
        background: #dcfce7;
        color: #166534;
        border: 1px solid #bbf7d0;
    }
    .dept-alert-danger {
        background: #fee2e2;
        color: #991b1b;
        border: 1px solid #fecaca;
    }
    .dept-toolbar {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 12px;
        flex-wrap: wrap;
        background: #f8fafc;
        border-bottom: 1px solid var(--border-color);
        padding: 14px 20px;
    }
    .dept-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 0.92rem;
    }
    .dept-table thead {
        background: #fff;
        border-bottom: 2px solid var(--border-color);
    }
    .dept-table th {
        padding: 14px 18px;
        font-weight: 700;
        font-size: 0.8rem;
        text-transform: uppercase;
        letter-spacing: 0.3px;
        color: #475569;
        text-align: left;
    }
    .dept-table td {
        padding: 13px 18px;
        border-bottom: 1px solid #f1f5f9;
        vertical-align: middle;
    }
    .dept-table tbody tr:hover {
        background: #f8fafc;
    }
    .dept-unit-badge {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        font-size: 0.82rem;
        font-weight: 600;
        background: #e0e7ff;
        color: #3730a3;
        padding: 4px 10px;
        border-radius: 6px;
    }
    .dept-user-badge {
        display: inline-block;
        background: #f1f5f9;
        color: #64748b;
        font-size: 0.8rem;
        font-weight: 600;
        padding: 3px 10px;
        border-radius: 999px;
    }
    .dept-user-badge.has-users {
        background: #eff6ff;
        color: #1d4ed8;
    }
    .dept-modal-overlay {
        position: fixed;
        inset: 0;
        background: rgba(15, 23, 42, 0.6);
        z-index: 1050;
        justify-content: center;
        align-items: center;
        padding: 16px;
        backdrop-filter: blur(3px);
    }
    .dept-modal-box {
        background: #fff;
        border-radius: 12px;
        width: 100%;
        max-width: 450px;
        overflow: hidden;
        box-shadow: 0 20px 50px rgba(15, 23, 42, 0.25);
    }
    .switch-custom {
        position: relative;
        display: inline-block;
        width: 44px;
        height: 24px;
    }
    .switch-custom input {
        opacity: 0;
        width: 0;
        height: 0;
    }
    .slider {
        position: absolute;
        cursor: pointer;
        top: 0; left: 0; right: 0; bottom: 0;
        background-color: #cbd5e1;
        transition: 0.25s;
    }
    .slider:before {
        position: absolute;
        content: "";
        height: 18px;
        width: 18px;
        left: 3px;
        bottom: 3px;
        background-color: #fff;
        transition: 0.25s;
    }
    input:checked + .slider {
        background-color: var(--primary-color);
    }
    input:checked + .slider:before {
        transform: translateX(20px);
    }
    .slider.round {
        border-radius: 24px;
    }
    .slider.round:before {
        border-radius: 50%;
    }
</style>
@endpush
