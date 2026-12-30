@extends('layouts.app')

@section('content')
    <div class="dt-page-header">
        <div>
            <h1 class="page-title" style="font-size: 1.65rem; color: var(--primary-color); display: flex; align-items: center; gap: 10px; margin: 0;">
                <i data-lucide="file-type" style="width: 26px;"></i> {{ __('Doküman Tipleri ve Formlar') }}
            </h1>
            <p class="text-muted" style="margin: 6px 0 0 0; font-size: 0.9rem;">
                {{ __('Sistemdeki belge tiplerini, departman izolasyon kurallarını ve dinamik özel alan şablonlarını yönetin.') }}
            </p>
        </div>

        <button type="button" class="btn btn-primary" onclick="openAddModal()"
            style="display: inline-flex; align-items: center; gap: 7px; font-weight: 700;">
            <i data-lucide="plus" style="width: 17px;"></i> {{ __('Yeni Doküman Tipi Ekle') }}
        </button>
    </div>

    @if (session('success'))
        <div class="dt-alert dt-alert-success">
            <i data-lucide="check-circle" style="width: 19px; flex-shrink: 0;"></i>
            <span>{{ session('success') }}</span>
        </div>
    @endif

    @if (session('error'))
        <div class="dt-alert dt-alert-danger">
            <i data-lucide="alert-triangle" style="width: 19px; flex-shrink: 0;"></i>
            <span>{{ session('error') }}</span>
        </div>
    @endif

    @if ($errors->any())
        <div class="dt-alert dt-alert-danger" style="align-items: flex-start;">
            <i data-lucide="alert-circle" style="width: 19px; flex-shrink: 0; margin-top: 2px;"></i>
            <ul style="margin: 0; padding-left: 18px;">
                @foreach ($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- DOKÜMAN TİPLERİ TABLOSU VE ARAMA --}}
    <div class="card" style="background: var(--surface-color); border: 1px solid var(--border-color); border-top: 4px solid var(--accent-color); border-radius: 12px; overflow: hidden;">
        <div class="dt-toolbar">
            <div style="position: relative; width: 100%; max-width: 360px;">
                <i data-lucide="search" style="position: absolute; left: 12px; top: 50%; transform: translateY(-50%); width: 17px; color: #94a3b8; pointer-events: none;"></i>
                <input type="text" id="docTypeSearch" class="form-control" placeholder="{{ __('Doküman tipi veya departman ara...') }}"
                    style="padding: 9px 12px 9px 38px; border-radius: 8px; border: 1px solid #cbd5e1; width: 100%;">
            </div>
            <div class="text-muted" style="font-size: 0.85rem; font-weight: 600;">
                <span id="rowCount">{{ count($documentTypes) }}</span> {{ __('kayıt listeleniyor') }}
            </div>
        </div>

        <div style="overflow-x: auto;">
            <table class="dt-table">
                <thead>
                    <tr>
                        <th>{{ __('Doküman Tipi Adı') }}</th>
                        <th style="width: 190px;">{{ __('Tür') }}</th>
                        <th style="width: 220px;">{{ __('Erişim & İzolasyon') }}</th>
                        <th style="text-align: center; width: 120px;">{{ __('Belge') }}</th>
                        <th style="text-align: center; width: 130px;">{{ __('Özel Alan') }}</th>
                        <th style="text-align: right; width: 130px;">{{ __('İşlem') }}</th>
                    </tr>
                </thead>
                <tbody id="docTypeTableBody">
                    @forelse ($documentTypes as $type)
                        @php
                            $fieldCount = is_array($type->custom_fields) ? count($type->custom_fields) : 0;
                            $editPayload = [
                                'id' => $type->id,
                                'name' => $type->name,
                                'department_id' => $type->department_id,
                                'custom_fields' => $type->custom_fields ?? [],
                                'requires_expiration_date' => (bool) $type->requires_expiration_date,
                                'is_form_based' => (bool) $type->is_form_based,
                                'skip_iso_stamp' => (bool) $type->skip_iso_stamp,
                                'expiry_notify_group_id' => $type->expiry_notify_group_id,
                            ];
                        @endphp
                        <tr class="dt-row">
                            <td style="font-weight: 700; color: #0f172a;" class="searchable-text">
                                <div>{{ $type->name }}</div>
                                @if ($type->requires_expiration_date)
                                    <span style="display: inline-block; margin-top: 3px; font-size: 0.71rem; font-weight: 600; color: #b45309; background: #fef3c7; padding: 1px 7px; border-radius: 5px;">
                                        ⏰ {{ __('Geçerlilik Tarihi Zorunlu') }}
                                    </span>
                                @endif
                                @if ($type->skip_iso_stamp)
                                    <span style="display: inline-block; margin-top: 3px; font-size: 0.71rem; font-weight: 600; color: #0f766e; background: #ccfbf1; padding: 1px 7px; border-radius: 5px;"
                                        title="{{ __('Resmi/e-imzalı PDF belgelerde orijinal dosya korunur, otomatik ISO anteti basılmaz.') }}">
                                        🛡️ {{ __('Orijinal PDF Korunur (Antetsiz)') }}
                                    </span>
                                @endif
                                @if ($type->expiryNotifyGroup)
                                    <span style="display: inline-block; margin-top: 3px; font-size: 0.71rem; font-weight: 600; color: #1d4ed8; background: #dbeafe; padding: 1px 7px; border-radius: 5px;"
                                        title="{{ __('Vade / süre sonu uyarıları bu kullanıcı grubuna da otomatik iletilir.') }}">
                                        🔔 {{ $type->expiryNotifyGroup->name }}
                                    </span>
                                @endif
                            </td>
                            <td>
                                @if ($type->is_form_based)
                                    <span class="dt-badge" style="background: #ede9fe; color: #6d28d9;">
                                        <i data-lucide="zap" style="width: 13px;"></i> {{ __('Akıllı Form') }}
                                    </span>
                                @else
                                    <span class="dt-badge" style="background: #f1f5f9; color: #475569;">
                                        <i data-lucide="file-up" style="width: 13px;"></i> {{ __('Dosya / PDF Yükleme') }}
                                    </span>
                                @endif
                            </td>
                            <td>
                                @if ($type->department_id && $type->department)
                                    <span class="dt-badge searchable-text" style="background: #fee2e2; color: #b91c1c;">
                                        <i data-lucide="shield" style="width: 13px;"></i>
                                        {{ $type->department->name }} {{ __('Özel') }}
                                    </span>
                                @else
                                    <span class="dt-badge searchable-text" style="background: #dcfce7; color: #15803d;">
                                        <i data-lucide="globe" style="width: 13px;"></i>
                                        {{ __('Tüm Şirkete Açık') }}
                                    </span>
                                @endif
                            </td>
                            <td style="text-align: center;">
                                <span class="dt-count-pill {{ $type->documents_count > 0 ? 'has-items' : '' }}">
                                    {{ number_format($type->documents_count, 0, ',', '.') }}
                                </span>
                            </td>
                            <td style="text-align: center;">
                                <span class="dt-count-pill">
                                    {{ $fieldCount }} {{ __('alan') }}
                                </span>
                            </td>
                            <td>
                                <div style="display: flex; gap: 7px; justify-content: flex-end; align-items: center;">
                                    <button type="button" class="btn btn-sm btn-outline-primary"
                                        onclick='openEditModal(@json($editPayload))'
                                        title="{{ __('Düzenle') }}"
                                        style="display: inline-flex; align-items: center; justify-content: center;">
                                        <i data-lucide="edit-2" style="width: 15px;"></i>
                                    </button>
                                    @if ($type->documents_count > 0)
                                        <button type="button" class="btn btn-sm btn-outline-secondary" disabled
                                            title="{{ __('Bu doküman tipine bağlı :count belge bulunduğu için silinemez.', ['count' => $type->documents_count]) }}"
                                            style="display: inline-flex; align-items: center; justify-content: center; opacity: 0.45; cursor: not-allowed;">
                                            <i data-lucide="trash-2" style="width: 15px;"></i>
                                        </button>
                                    @else
                                        <form action="{{ route('admin.document-types.destroy', $type->id) }}" method="POST"
                                            onsubmit="return confirm('{{ __('Bu doküman tipini silmek istediğinize emin misiniz? Bu işlem geri alınamaz.') }}')"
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
                            <td colspan="6" style="text-align: center; color: #64748b; padding: 40px;">
                                {{ __('Henüz hiç doküman tipi eklenmemiş.') }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>

            <div id="noResultRow" style="text-align: center; color: #64748b; padding: 36px; display: none;">
                {{ __('Aradığınız kritere uygun doküman tipi bulunamadı.') }}
            </div>
        </div>
    </div>

    {{-- DOKÜMAN TİPİ EKLE / DÜZENLE MODALI --}}
    <div id="docTypeModal" class="dt-modal-overlay" style="display: none;"
        onclick="if (event.target === this) closeModal();">
        <div class="dt-modal-box">
            <div style="padding: 18px 22px; border-bottom: 1px solid #e2e8f0; display: flex; justify-content: space-between; align-items: center; background: #f8fafc;">
                <h3 id="modalTitle" style="margin: 0; font-size: 1.15rem; font-weight: 700; color: #0f172a;">
                    {{ __('Yeni Doküman Tipi Ekle') }}
                </h3>
                <button type="button" onclick="closeModal()"
                    style="background: none; border: none; font-size: 1.5rem; color: #64748b; cursor: pointer; line-height: 1;">&times;</button>
            </div>

            <form id="docTypeForm" method="POST" action="{{ route('admin.document-types.store') }}" style="padding: 22px; overflow-y: auto; max-height: 80vh;">
                @csrf
                <input type="hidden" name="_method" id="formMethod" value="POST">

                <div class="dt-form-grid">
                    <div>
                        <label for="dtName" style="font-weight: 700; font-size: 0.85rem; margin-bottom: 6px; display: block; color: #334155;">
                            {{ __('Doküman Tipi Adı *') }}
                        </label>
                        <input type="text" name="name" id="dtName" class="form-control" required
                            placeholder="{{ __('Örn: Ticari Sözleşme') }}"
                            style="width: 100%; border-radius: 8px; padding: 10px 12px; border: 1px solid #cbd5e1;">
                    </div>

                    <div>
                        <label for="dtDepartment" style="font-weight: 700; font-size: 0.85rem; margin-bottom: 6px; display: block; color: #334155;">
                            {{ __('Yetkili Departman (İzolasyon)') }}
                        </label>
                        <select name="department_id" id="dtDepartment" class="form-control"
                            style="width: 100%; border-radius: 8px; padding: 10px 12px; border: 1px solid #cbd5e1; background: #fff;">
                            <option value="">{{ __('-- Tüm Şirkete Açık Şablon --') }}</option>
                            @foreach ($departments as $dept)
                                <option value="{{ $dept->id }}">{{ $dept->unit ? "[{$dept->unit}] " : '' }}{{ $dept->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div style="background: #f8fafc; border: 1px dashed #cbd5e1; border-radius: 8px; padding: 12px 14px; margin-bottom: 14px;">
                    <label style="display: flex; align-items: center; gap: 8px; cursor: pointer; font-weight: 700; color: #6d28d9; margin: 0;">
                        <input type="checkbox" name="is_form_based" id="dtIsFormBased" value="1" style="width: 18px; height: 18px; accent-color: #7c3aed;">
                        <span>{{ __('Akıllı Form Şablonu') }}</span>
                    </label>
                    <p style="margin: 5px 0 0 26px; font-size: 0.8rem; color: #64748b;">
                        {{ __('İşaretlenirse kullanıcılar dışarıdan PDF yüklemek yerine aşağıdaki dinamik alanları doldurur ve sistem otomatik PDF üretir.') }}
                    </p>
                </div>

                <div style="margin-bottom: 14px;">
                    <label style="display: flex; align-items: center; gap: 8px; font-size: 0.88rem; font-weight: 600; color: #1e293b; cursor: pointer;">
                        <input type="checkbox" name="requires_expiration_date" id="dtRequiresExp" value="1" style="width: 18px; height: 18px; accent-color: var(--primary-color);">
                        <span>{{ __('Belge yüklenirken geçerlilik tarihi girmek zorunlu olsun') }}</span>
                    </label>
                </div>

                <div style="background: #f0fdfa; border: 1px dashed #5eead4; border-radius: 8px; padding: 12px 14px; margin-bottom: 14px;">
                    <label style="display: flex; align-items: center; gap: 8px; cursor: pointer; font-weight: 700; color: #0f766e; margin: 0;">
                        <input type="checkbox" name="skip_iso_stamp" id="dtSkipIsoStamp" value="1" style="width: 18px; height: 18px; accent-color: #0d9488;">
                        <span>🛡️ {{ __('Orijinal Belgeyi Koru (ISO Anteti Basma)') }}</span>
                    </label>
                    <p style="margin: 5px 0 0 26px; font-size: 0.8rem; color: #115e59;">
                        {{ __('Banka dekontu, Gümrük Beyannamesi (GÇB), Teminat Mektubu, İmza Sirküleri veya e-İmzalı PDF gibi resmi dış evraklarda kriptografik imzayı ve resmi görünümü bozmamak için indirme/paylaşım sırasında otomatik ISO anteti basılmaz.') }}
                    </p>
                </div>

                <div style="margin-bottom: 18px;">
                    <label for="dtExpiryNotifyGroup" style="font-weight: 700; font-size: 0.85rem; margin-bottom: 6px; display: block; color: #334155;">
                        🔔 {{ __('Vade / Süre Sonu Ek Bildirim Grubu (Opsiyonel)') }}
                    </label>
                    <select name="expiry_notify_group_id" id="dtExpiryNotifyGroup" class="form-control"
                        style="width: 100%; border-radius: 8px; padding: 9px 12px; border: 1px solid #cbd5e1; background: #fff;">
                        <option value="">{{ __('-- Grup Seçilmedi (Sahip + Departman Yöneticileri + Bilgilendirilenler) --') }}</option>
                        @foreach ($userGroups ?? [] as $grp)
                            <option value="{{ $grp->id }}">{{ $grp->name }}</option>
                        @endforeach
                    </select>
                    <div style="font-size: 0.76rem; color: #64748b; margin-top: 4px;">
                        {{ __('Örn: "Finans Hazine Grubu" seçilirse bu türdeki tüm belgelerin vade uyarıları (30/15/7 gün) o gruptaki tüm aktif üyelere de otomatik gönderilir.') }}
                    </div>
                </div>

                <hr style="border: none; border-top: 1px solid #e2e8f0; margin: 18px 0;">

                {{-- DİNAMİK FORM ALANLARI --}}
                <div style="margin-bottom: 20px;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px; gap: 10px;">
                        <label style="font-size: 0.92rem; font-weight: 700; color: #334155; margin: 0;">
                            {{ __('Dinamik Form Alanları (Opsiyonel)') }}
                        </label>
                        <button type="button" id="addCustomFieldBtn" class="btn btn-sm btn-outline-primary"
                            style="display: inline-flex; align-items: center; gap: 5px; font-weight: 700;">
                            + {{ __('Alan Ekle') }}
                        </button>
                    </div>

                    <div id="customFieldsWrapper" style="display: flex; flex-direction: column; gap: 10px;"></div>
                </div>

                <div style="display: flex; justify-content: flex-end; gap: 8px; border-top: 1px solid #e2e8f0; padding-top: 16px;">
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
    (function () {
        const STORE_URL = @json(route('admin.document-types.store'));
        const DT_BASE_URL = @json(url('/admin/document-types'));

        const modal = document.getElementById('docTypeModal');
        const form = document.getElementById('docTypeForm');
        const methodInput = document.getElementById('formMethod');
        const modalTitle = document.getElementById('modalTitle');
        const submitBtn = document.getElementById('submitBtn');
        const wrapper = document.getElementById('customFieldsWrapper');
        let fieldIndex = 0;

        function escapeHtml(val) {
            return String(val ?? '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;');
        }

        function slugifyTr(val) {
            return String(val || '').toLocaleLowerCase('tr-TR')
                .replace(/ğ/g, 'g').replace(/ü/g, 'u').replace(/ş/g, 's')
                .replace(/ı/g, 'i').replace(/ö/g, 'o').replace(/ç/g, 'c')
                .replace(/[^a-z0-9]/g, '_').replace(/_+/g, '_').replace(/^_|_$/g, '');
        }

        window.addFieldRow = function (data = null) {
            if (!wrapper) return;
            const row = document.createElement('div');
            row.className = 'dt-field-row';

            const labelValue = data ? (data.label || '') : '';
            const nameValue = data ? (data.name || '') : '';
            const typeValue = data ? (data.type || 'text') : 'text';
            const placeholderValue = data ? (data.placeholder || '') : '';
            const optionsValue = (data && Array.isArray(data.options)) ? data.options.join(', ') : '';
            const isRequired = (data && data.required) ? 'checked' : '';
            const autoSlug = data ? 'false' : 'true';
            const idx = fieldIndex++;

            row.innerHTML = `
                <div style="display: grid; grid-template-columns: 1.5fr 1.2fr 1.15fr auto auto; gap: 8px; align-items: center;">
                    <input type="text" name="custom_fields[${idx}][label]" class="form-control label-input"
                        value="${escapeHtml(labelValue)}" placeholder="Görünen Ad (Örn: Sözleşme Türü)" required
                        style="padding: 7px 9px; font-size: 0.82rem; border-radius: 6px; border: 1px solid #cbd5e1;">
                    <input type="text" name="custom_fields[${idx}][name]" class="form-control key-input"
                        value="${escapeHtml(nameValue)}" placeholder="sistem_anahtari" required data-auto="${autoSlug}"
                        style="padding: 7px 9px; font-size: 0.82rem; border-radius: 6px; border: 1px solid #cbd5e1; font-family: monospace; background: #f1f5f9;">
                    <select name="custom_fields[${idx}][type]" class="form-control type-select"
                        style="padding: 7px 8px; font-size: 0.82rem; border-radius: 6px; border: 1px solid #cbd5e1; background: #fff;">
                        <option value="text" ${typeValue === 'text' ? 'selected' : ''}>Kısa Metin</option>
                        <option value="number" ${typeValue === 'number' ? 'selected' : ''}>Sayısal</option>
                        <option value="date" ${typeValue === 'date' ? 'selected' : ''}>Tarih</option>
                        <option value="textarea" ${typeValue === 'textarea' ? 'selected' : ''}>Uzun Metin</option>
                        <option value="select" ${typeValue === 'select' ? 'selected' : ''}>Açılır Liste (Seçenekli)</option>
                        <option value="user" ${typeValue === 'user' ? 'selected' : ''}>Personel Seçici (MYS)</option>
                    </select>
                    <label title="Zorunlu Alan" style="display: inline-flex; align-items: center; gap: 4px; font-size: 0.76rem; font-weight: 600; color: #334155; cursor: pointer; white-space: nowrap;">
                        <input type="checkbox" name="custom_fields[${idx}][required]" value="1" ${isRequired}
                            style="width: 17px; height: 17px; accent-color: var(--primary-color); cursor: pointer;">
                        <span>Zorunlu</span>
                    </label>
                    <button type="button" class="btn btn-sm btn-outline-danger remove-field-btn" title="Alanı Kaldır"
                        style="padding: 4px 8px; font-weight: 700;">&times;</button>
                </div>
                <div class="options-wrap" style="margin-top: 6px; display: ${typeValue === 'select' ? 'block' : 'none'};">
                    <input type="text" name="custom_fields[${idx}][options_text]" class="form-control options-input"
                        value="${escapeHtml(optionsValue)}"
                        placeholder="Liste seçenekleri (virgülle ayırın — Örn: Belirsiz Süreli, Belirli Süreli, Kısmi Süreli, Stajyer)"
                        style="width: 100%; padding: 6px 9px; font-size: 0.78rem; border-radius: 6px; border: 1px solid #93c5fd; background: #eff6ff;">
                </div>
                <div style="margin-top: 6px;">
                    <input type="text" name="custom_fields[${idx}][placeholder]" class="form-control"
                        value="${escapeHtml(placeholderValue)}" placeholder="İpucu metni (opsiyonel, örn: TL cinsinden giriniz...)"
                        style="width: 100%; padding: 6px 9px; font-size: 0.78rem; border-radius: 6px; border: 1px solid #e2e8f0; background: #fff;">
                </div>
            `;

            wrapper.appendChild(row);

            const currentLabel = row.querySelector('.label-input');
            const currentKey = row.querySelector('.key-input');
            const currentType = row.querySelector('.type-select');
            const optionsWrap = row.querySelector('.options-wrap');

            currentLabel.addEventListener('input', function () {
                if (currentKey.getAttribute('data-auto') === 'true') {
                    currentKey.value = slugifyTr(this.value);
                }
            });
            currentKey.addEventListener('input', () => currentKey.setAttribute('data-auto', 'false'));
            if (currentType && optionsWrap) {
                currentType.addEventListener('change', function () {
                    optionsWrap.style.display = this.value === 'select' ? 'block' : 'none';
                });
            }
            row.querySelector('.remove-field-btn').addEventListener('click', () => row.remove());
        };

        window.openAddModal = function () {
            form.reset();
            if (wrapper) wrapper.innerHTML = '';
            fieldIndex = 0;
            form.action = STORE_URL;
            methodInput.value = 'POST';
            modalTitle.textContent = @json(__('Yeni Doküman Tipi Ekle'));
            submitBtn.textContent = @json(__('Ekle'));
            modal.style.display = 'flex';
            setTimeout(() => document.getElementById('dtName')?.focus(), 40);
        };

        window.openEditModal = function (payload) {
            if (!payload) return;
            form.action = DT_BASE_URL + '/' + encodeURIComponent(payload.id);
            methodInput.value = 'PUT';
            document.getElementById('dtName').value = payload.name || '';
            document.getElementById('dtDepartment').value = payload.department_id || '';
            document.getElementById('dtRequiresExp').checked = !!payload.requires_expiration_date;
            document.getElementById('dtIsFormBased').checked = !!payload.is_form_based;
            const skipIsoEl = document.getElementById('dtSkipIsoStamp');
            if (skipIsoEl) skipIsoEl.checked = !!payload.skip_iso_stamp;
            const notifyGroupEl = document.getElementById('dtExpiryNotifyGroup');
            if (notifyGroupEl) notifyGroupEl.value = payload.expiry_notify_group_id || '';

            if (wrapper) wrapper.innerHTML = '';
            fieldIndex = 0;
            if (Array.isArray(payload.custom_fields)) {
                payload.custom_fields.forEach(field => window.addFieldRow(field));
            }

            modalTitle.textContent = @json(__('Doküman Tipi Düzenle'));
            submitBtn.textContent = @json(__('Güncelle'));
            modal.style.display = 'flex';
            setTimeout(() => document.getElementById('dtName')?.focus(), 40);
        };

        window.closeModal = function () {
            modal.style.display = 'none';
        };

        document.addEventListener('DOMContentLoaded', function () {
            if (window.lucide) lucide.createIcons();

            const addBtn = document.getElementById('addCustomFieldBtn');
            if (addBtn) addBtn.addEventListener('click', () => window.addFieldRow());

            const searchInput = document.getElementById('docTypeSearch');
            if (searchInput) {
                searchInput.addEventListener('input', function () {
                    const searchTerm = this.value.trim().toLocaleLowerCase('tr-TR');
                    const rows = document.querySelectorAll('#docTypeTableBody tr.dt-row');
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

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && modal && modal.style.display === 'flex') {
                window.closeModal();
            }
        });
    })();
</script>

<style>
    .dt-page-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 14px;
        flex-wrap: wrap;
        margin-bottom: 20px;
    }
    .dt-alert {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 13px 16px;
        border-radius: 9px;
        font-weight: 500;
        font-size: 0.9rem;
        margin-bottom: 16px;
    }
    .dt-alert-success {
        background: #dcfce7;
        color: #166534;
        border: 1px solid #bbf7d0;
    }
    .dt-alert-danger {
        background: #fee2e2;
        color: #991b1b;
        border: 1px solid #fecaca;
    }
    .dt-toolbar {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 12px;
        flex-wrap: wrap;
        background: #f8fafc;
        border-bottom: 1px solid var(--border-color);
        padding: 14px 20px;
    }
    .dt-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 0.92rem;
    }
    .dt-table thead {
        background: #fff;
        border-bottom: 2px solid var(--border-color);
    }
    .dt-table th {
        padding: 14px 18px;
        font-weight: 700;
        font-size: 0.8rem;
        text-transform: uppercase;
        letter-spacing: 0.3px;
        color: #475569;
        text-align: left;
    }
    .dt-table td {
        padding: 13px 18px;
        border-bottom: 1px solid #f1f5f9;
        vertical-align: middle;
    }
    .dt-table tbody tr:hover {
        background: #f8fafc;
    }
    .dt-badge {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 4px 10px;
        border-radius: 6px;
        font-size: 0.8rem;
        font-weight: 600;
    }
    .dt-count-pill {
        display: inline-block;
        background: #f1f5f9;
        color: #64748b;
        font-size: 0.8rem;
        font-weight: 600;
        padding: 3px 10px;
        border-radius: 999px;
    }
    .dt-count-pill.has-items {
        background: #eff6ff;
        color: #1d4ed8;
    }
    .dt-modal-overlay {
        position: fixed;
        inset: 0;
        background: rgba(15, 23, 42, 0.6);
        z-index: 1050;
        justify-content: center;
        align-items: center;
        padding: 16px;
        backdrop-filter: blur(3px);
    }
    .dt-modal-box {
        background: #fff;
        border-radius: 12px;
        width: 100%;
        max-width: 720px;
        overflow: hidden;
        box-shadow: 0 20px 50px rgba(15, 23, 42, 0.25);
    }
    .dt-form-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 14px;
        margin-bottom: 16px;
    }
    @media (max-width: 640px) {
        .dt-form-grid {
            grid-template-columns: 1fr;
        }
    }
    .dt-field-row {
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 8px;
        padding: 10px 12px;
    }
</style>
@endpush
