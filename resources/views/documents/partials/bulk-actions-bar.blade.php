{{-- ========================================================================== --}}
{{-- TOPLU İŞLEM ÇUBUĞU VE MODALLARI (ZIP İndir, Taşı, Etiketle, Arşivle, Sil) --}}
{{-- ========================================================================== --}}
<style>
    #bulk-action-bar {
        display: flex;
        position: sticky;
        top: 12px;
        z-index: 950;
        background: #f8fafc;
        color: #334155;
        padding: 10px 16px;
        border-radius: 12px;
        margin-bottom: 14px;
        border: 1px solid #cbd5e1;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 10px;
        transition: background 0.2s ease, color 0.2s ease, box-shadow 0.2s ease, border-color 0.2s ease;
    }

    #bulk-action-bar.has-selection {
        background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
        color: #fff;
        box-shadow: 0 12px 28px rgba(15, 23, 42, 0.22);
        border-color: rgba(255, 255, 255, 0.14);
    }

    .bulk-action-btn {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 7px 12px;
        border-radius: 8px;
        font-size: 0.8rem;
        font-weight: 600;
        border: 1px solid #cbd5e1;
        background: #fff;
        color: #475569;
        cursor: pointer;
        transition: all 0.15s ease;
        white-space: nowrap;
    }

    #bulk-action-bar:not(.has-selection) .bulk-requires-selection {
        opacity: 0.58;
    }

    #bulk-action-bar:not(.has-selection) .bulk-requires-selection:hover {
        opacity: 0.85;
        border-color: #94a3b8;
    }

    #bulk-action-bar.has-selection .bulk-action-btn {
        border: 1px solid rgba(255, 255, 255, 0.18);
        background: rgba(255, 255, 255, 0.1);
        color: #fff;
    }

    #bulk-action-bar.has-selection .bulk-action-btn:hover {
        background: rgba(255, 255, 255, 0.22);
        transform: translateY(-1px);
    }

    #bulk-action-bar.has-selection .bulk-action-btn-zip {
        background: #2563eb;
        border-color: #3b82f6;
        color: #fff;
    }

    #bulk-action-bar.has-selection .bulk-action-btn-zip:hover {
        background: #1d4ed8;
    }

    #bulk-action-bar.has-selection .bulk-action-btn-pdf {
        background: #059669;
        border-color: #10b981;
        color: #fff;
    }

    #bulk-action-bar.has-selection .bulk-action-btn-pdf:hover {
        background: #047857;
    }

    #bulk-action-bar.has-selection .bulk-action-btn-danger {
        background: rgba(220, 38, 38, 0.22);
        border-color: rgba(248, 113, 113, 0.5);
        color: #fecaca;
    }

    #bulk-action-bar.has-selection .bulk-action-btn-danger:hover {
        background: #dc2626;
        color: #fff;
    }

    .bulk-count-pill {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-width: 26px;
        height: 26px;
        padding: 0 7px;
        border-radius: 8px;
        background: #e2e8f0;
        color: #334155;
        font-weight: 800;
        font-size: 0.82rem;
    }

    #bulk-action-bar.has-selection .bulk-count-pill {
        background: #2563eb;
        color: #fff;
    }

    .bulk-idle-hint {
        font-size: 0.78rem;
        color: #64748b;
    }

    #bulk-action-bar.has-selection .bulk-idle-hint {
        display: none;
    }

    .bulk-active-label {
        display: none;
        font-size: 0.88rem;
        font-weight: 600;
    }

    #bulk-action-bar.has-selection .bulk-active-label {
        display: inline;
    }

    #bulkBtnClear {
        display: none;
    }

    #bulk-action-bar.has-selection #bulkBtnClear {
        display: inline-flex;
    }

    tr.bulk-selected-row {
        background-color: #eff6ff !important;
    }

    .explorer-item.bulk-selected-card {
        border-color: #2563eb !important;
        background: #eff6ff !important;
        box-shadow: 0 0 0 2px rgba(37, 99, 235, 0.2) !important;
    }

    .bulk-modal-backdrop {
        display: none;
        position: fixed;
        inset: 0;
        background: rgba(15, 23, 42, 0.55);
        backdrop-filter: blur(2px);
        z-index: 2200;
        align-items: center;
        justify-content: center;
        padding: 16px;
    }

    .bulk-modal-card {
        background: #fff;
        border-radius: 14px;
        width: 100%;
        max-width: 480px;
        box-shadow: 0 20px 45px rgba(15, 23, 42, 0.3);
        overflow: hidden;
    }

    .bulk-tag-chip {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 5px 10px;
        border-radius: 999px;
        border: 1px solid #cbd5e1;
        background: #f8fafc;
        font-size: 0.8rem;
        font-weight: 600;
        color: #334155;
        cursor: pointer;
        user-select: none;
        transition: all 0.15s;
    }

    .bulk-tag-chip:has(input:checked) {
        background: #eff6ff;
        border-color: #2563eb;
        color: #1d4ed8;
    }
</style>

<div id="bulk-action-bar" role="region" aria-label="{{ __('Toplu Belge İşlemleri') }}">
    <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
        <span class="bulk-count-pill" id="bulk-selected-count">0</span>
        <span class="bulk-active-label">{{ __('belge seçildi') }}</span>
        <span class="bulk-idle-hint">
            <strong style="color: #1e293b;">{{ __('Toplu İşlemler:') }}</strong>
            {{ __('Tek PDF birleştirme, ZIP indirme, taşıma veya etiketleme için soldaki kutucuklardan belge seçin.') }}
        </span>
        <button type="button" class="bulk-action-btn" id="bulkBtnToggleAll" style="padding: 5px 10px; font-size: 0.76rem;">
            <i data-lucide="check-square" style="width: 14px; height: 14px;"></i>
            <span id="bulkToggleAllText">{{ __('Sayfadakileri Seç') }}</span>
        </button>
    </div>

    <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
        <button type="button" class="bulk-action-btn bulk-action-btn-zip bulk-requires-selection" id="bulkBtnZip" title="{{ __('Seçili belgeleri tek ZIP dosyasında indir') }}">
            <i data-lucide="archive" style="width: 15px; height: 15px;"></i> {{ __('ZIP İndir') }}
        </button>

        <button type="button" class="bulk-action-btn bulk-action-btn-pdf bulk-requires-selection" id="bulkBtnMergePdf" title="{{ __('Seçili PDF, görsel, Word ve Excel belgelerini kurum içinde güvenle tek PDF olarak birleştir') }}">
            <i data-lucide="file-stack" style="width: 15px; height: 15px;"></i> {{ __('Tek PDF Birleştir') }}
        </button>

        @if (!empty($flatFolders))
            <button type="button" class="bulk-action-btn bulk-requires-selection" id="bulkBtnMove" title="{{ __('Seçili belgeleri başka klasöre taşı') }}">
                <i data-lucide="folder-input" style="width: 15px; height: 15px;"></i> {{ __('Klasöre Taşı') }}
            </button>
        @endif

        <button type="button" class="bulk-action-btn bulk-requires-selection" id="bulkBtnTags" title="{{ __('Seçili belgelere toplu etiket ekle') }}">
            <i data-lucide="tags" style="width: 15px; height: 15px;"></i> {{ __('Etiket Ekle') }}
        </button>

        <button type="button" class="bulk-action-btn bulk-requires-selection" id="bulkBtnArchive" title="{{ __('Seçili belgeleri arşive al') }}">
            <i data-lucide="package-x" style="width: 15px; height: 15px;"></i> {{ __('Arşive Al') }}
        </button>

        <button type="button" class="bulk-action-btn bulk-action-btn-danger bulk-requires-selection" id="bulkBtnDelete" title="{{ __('Seçili belgeleri çöp kutusuna taşı') }}">
            <i data-lucide="trash-2" style="width: 15px; height: 15px;"></i> {{ __('Sil') }}
        </button>

        <button type="button" class="bulk-action-btn" id="bulkBtnClear" title="{{ __('Seçimi Temizle') }}"
            style="background: transparent; border-color: rgba(255,255,255,0.2); padding: 7px 9px;">
            <i data-lucide="x" style="width: 15px; height: 15px;"></i>
        </button>
    </div>
</div>

{{-- Gizli ZIP İndirme Formu --}}
<form id="bulkZipForm" action="{{ route('documents.bulk.download-zip') }}" method="POST" style="display: none;">
    @csrf
    <div class="bulk-hidden-ids"></div>
</form>

{{-- Gizli Tek PDF Birleştirme Formu --}}
<form id="bulkMergePdfForm" action="{{ route('documents.bulk.merge-pdf') }}" method="POST" style="display: none;">
    @csrf
    <div class="bulk-hidden-ids"></div>
</form>

{{-- Gizli Toplu Silme Formu --}}
<form id="bulkDeleteForm" action="{{ route('documents.bulk.delete') }}" method="POST" style="display: none;">
    @csrf
    <div class="bulk-hidden-ids"></div>
</form>

{{-- Modal 1: Toplu Klasöre Taşı --}}
@if (!empty($flatFolders))
    <div id="bulkMoveModal" class="bulk-modal-backdrop">
        <div class="bulk-modal-card">
            <div style="display: flex; justify-content: space-between; align-items: center; padding: 16px 20px; border-bottom: 1px solid #e2e8f0; background: #f8fafc;">
                <h3 style="margin: 0; font-size: 1rem; font-weight: 700; display: flex; align-items: center; gap: 8px;">
                    <i data-lucide="folder-input" style="width: 18px; color: var(--primary-color);"></i>
                    {{ __('Seçili Belgeleri Klasöre Taşı') }}
                </h3>
                <button type="button" class="bulk-modal-close" style="background: none; border: none; cursor: pointer; color: #64748b;">
                    <i data-lucide="x" style="width: 18px;"></i>
                </button>
            </div>
            <form id="bulkMoveForm" action="{{ route('documents.bulk.move') }}" method="POST" style="padding: 20px;">
                @csrf
                <div class="bulk-hidden-ids"></div>
                <p style="font-size: 0.85rem; color: #475569; margin: 0 0 14px 0;">
                    <strong class="bulk-modal-count">0</strong> {{ __('belge seçtiğiniz hedef klasöre taşınacak ve doküman numaraları hedef klasöre göre otomatik güncellenecektir.') }}
                </p>
                <div style="margin-bottom: 18px;">
                    <label style="display: block; font-size: 0.82rem; font-weight: 700; color: #334155; margin-bottom: 6px;">
                        {{ __('Hedef Klasör') }} <span style="color: #dc2626;">*</span>
                    </label>
                    <select name="target_folder_id" required class="form-control" style="width: 100%; height: 42px; border-radius: 8px; border: 1px solid #cbd5e1; padding: 8px 12px;">
                        <option value="">{{ __('-- Klasör Seçiniz --') }}</option>
                        @foreach ($flatFolders as $fId => $fPath)
                            <option value="{{ $fId }}">{{ $fPath }}</option>
                        @endforeach
                    </select>
                </div>
                <div style="display: flex; justify-content: flex-end; gap: 8px;">
                    <button type="button" class="btn btn-outline-secondary bulk-modal-close">{{ __('Vazgeç') }}</button>
                    <button type="submit" class="btn btn-primary">{{ __('Belgeleri Taşı') }}</button>
                </div>
            </form>
        </div>
    </div>
@endif

{{-- Modal 2: Toplu Etiket Ekle --}}
<div id="bulkTagsModal" class="bulk-modal-backdrop">
    <div class="bulk-modal-card">
        <div style="display: flex; justify-content: space-between; align-items: center; padding: 16px 20px; border-bottom: 1px solid #e2e8f0; background: #f8fafc;">
            <h3 style="margin: 0; font-size: 1rem; font-weight: 700; display: flex; align-items: center; gap: 8px;">
                <i data-lucide="tags" style="width: 18px; color: var(--primary-color);"></i>
                {{ __('Seçili Belgelere Etiket Ekle') }}
            </h3>
            <button type="button" class="bulk-modal-close" style="background: none; border: none; cursor: pointer; color: #64748b;">
                <i data-lucide="x" style="width: 18px;"></i>
            </button>
        </div>
        <form id="bulkTagsForm" action="{{ route('documents.bulk.tags') }}" method="POST" style="padding: 20px;">
            @csrf
            <div class="bulk-hidden-ids"></div>
            <p style="font-size: 0.85rem; color: #475569; margin: 0 0 14px 0;">
                <strong class="bulk-modal-count">0</strong> {{ __('belgeye mevcut etiketleri koruyarak aşağıdaki etiketler eklenecektir.') }}
            </p>

            @if (!empty($tags) && count($tags) > 0)
                <div style="margin-bottom: 14px;">
                    <label style="display: block; font-size: 0.82rem; font-weight: 700; color: #334155; margin-bottom: 8px;">
                        {{ __('Mevcut Etiketler') }}
                    </label>
                    <div style="display: flex; flex-wrap: wrap; gap: 6px; max-height: 150px; overflow-y: auto; padding: 4px 0;">
                        @foreach ($tags as $tag)
                            <label class="bulk-tag-chip">
                                <input type="checkbox" name="tag_ids[]" value="{{ $tag->id }}" style="margin: 0;">
                                #{{ $tag->name }}
                            </label>
                        @endforeach
                    </div>
                </div>
            @endif

            <div style="margin-bottom: 18px;">
                <label style="display: block; font-size: 0.82rem; font-weight: 700; color: #334155; margin-bottom: 6px;">
                    {{ __('Yeni Etiket Ekle (İsteğe Bağlı)') }}
                </label>
                <input type="text" name="new_tags" class="form-control" placeholder="{{ __('Örn: 2026-Denetim, Öncelikli (virgülle ayırın)') }}"
                    style="width: 100%; height: 40px; border-radius: 8px; border: 1px solid #cbd5e1; padding: 8px 12px;">
            </div>

            <div style="display: flex; justify-content: flex-end; gap: 8px;">
                <button type="button" class="btn btn-outline-secondary bulk-modal-close">{{ __('Vazgeç') }}</button>
                <button type="submit" class="btn btn-primary">{{ __('Etiketleri Uygula') }}</button>
            </div>
        </form>
    </div>
</div>

{{-- Modal 3: Toplu Arşive Al --}}
<div id="bulkArchiveModal" class="bulk-modal-backdrop">
    <div class="bulk-modal-card">
        <div style="display: flex; justify-content: space-between; align-items: center; padding: 16px 20px; border-bottom: 1px solid #e2e8f0; background: #fffbeb;">
            <h3 style="margin: 0; font-size: 1rem; font-weight: 700; color: #92400e; display: flex; align-items: center; gap: 8px;">
                <i data-lucide="package-x" style="width: 18px; color: #d97706;"></i>
                {{ __('Seçili Belgeleri Arşive Al') }}
            </h3>
            <button type="button" class="bulk-modal-close" style="background: none; border: none; cursor: pointer; color: #92400e;">
                <i data-lucide="x" style="width: 18px;"></i>
            </button>
        </div>
        <form id="bulkArchiveForm" action="{{ route('documents.bulk.archive') }}" method="POST" style="padding: 20px;">
            @csrf
            <div class="bulk-hidden-ids"></div>
            <p style="font-size: 0.85rem; color: #475569; margin: 0 0 14px 0;">
                <strong class="bulk-modal-count">0</strong> {{ __('belge Arşiv (Geçersiz) statüsüne alınacaktır. Bu işlem denetim kayıtlarına işlenir.') }}
            </p>
            <div style="margin-bottom: 18px;">
                <label style="display: block; font-size: 0.82rem; font-weight: 700; color: #334155; margin-bottom: 6px;">
                    {{ __('Arşivleme Gerekçesi (İsteğe Bağlı)') }}
                </label>
                <textarea name="archive_reason" rows="3" class="form-control" placeholder="{{ __('Örn: 2026 yılı revizyonu sonrası yürürlükten kaldırıldı.') }}"
                    style="width: 100%; border-radius: 8px; border: 1px solid #cbd5e1; padding: 8px 12px;"></textarea>
            </div>
            <div style="display: flex; justify-content: flex-end; gap: 8px;">
                <button type="button" class="btn btn-outline-secondary bulk-modal-close">{{ __('Vazgeç') }}</button>
                <button type="submit" class="btn btn-warning" style="color: #fff; font-weight: 600;">{{ __('Arşive Al') }}</button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
(function() {
    if (window.__dmsBulkActionsInitialized) return;
    window.__dmsBulkActionsInitialized = true;

    const selectedIds = new Set();

    function getBar() { return document.getElementById('bulk-action-bar'); }
    function getCheckboxes() { return Array.from(document.querySelectorAll('.bulk-doc-checkbox')); }

    function populateHiddenIds(form) {
        if (!form) return;
        const container = form.querySelector('.bulk-hidden-ids');
        if (!container) return;
        container.innerHTML = '';
        selectedIds.forEach(id => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'document_ids[]';
            input.value = id;
            container.appendChild(input);
        });
    }

    function syncUI() {
        const checkboxes = getCheckboxes();
        const selectAll = document.getElementById('bulkSelectAllDocs');
        const bar = getBar();
        const countEl = document.getElementById('bulk-selected-count');

        checkboxes.forEach(cb => {
            const id = String(cb.value);
            cb.checked = selectedIds.has(id);
            const row = cb.closest('tr');
            if (row) row.classList.toggle('bulk-selected-row', cb.checked);
            const card = cb.closest('.explorer-item');
            if (card) card.classList.toggle('bulk-selected-card', cb.checked);
        });

        if (selectAll) {
            const visibleCount = checkboxes.length;
            const checkedVisible = checkboxes.filter(cb => cb.checked).length;
            selectAll.checked = visibleCount > 0 && checkedVisible === visibleCount;
            selectAll.indeterminate = checkedVisible > 0 && checkedVisible < visibleCount;
        }

        const total = selectedIds.size;
        if (countEl) countEl.textContent = String(total);
        document.querySelectorAll('.bulk-modal-count').forEach(el => {
            el.textContent = String(total);
        });

        const toggleText = document.getElementById('bulkToggleAllText');
        if (toggleText) {
            const visibleCount = checkboxes.length;
            const checkedVisible = checkboxes.filter(cb => cb.checked).length;
            toggleText.textContent = (visibleCount > 0 && checkedVisible === visibleCount)
                ? 'Seçimi Kaldır'
                : 'Sayfadakileri Seç';
        }

        if (bar) {
            bar.classList.toggle('has-selection', total > 0);
        }
    }

    function requireSelectionOrNotify() {
        if (selectedIds.size > 0) return true;
        alert('Bu işlemi yapmak için önce listedeki soldaki kutucuklardan en az bir belge seçmelisiniz.');
        const firstCb = document.querySelector('.bulk-doc-checkbox');
        if (firstCb) firstCb.focus();
        return false;
    }

    function openModal(id) {
        const modal = document.getElementById(id);
        if (!modal) return;
        const form = modal.querySelector('form');
        populateHiddenIds(form);
        modal.style.display = 'flex';
        if (typeof lucide !== 'undefined') lucide.createIcons();
    }

    function closeAllModals() {
        document.querySelectorAll('.bulk-modal-backdrop').forEach(m => {
            m.style.display = 'none';
        });
    }

    document.addEventListener('change', function(e) {
        const target = e.target;
        if (!target) return;

        if (target.id === 'bulkSelectAllDocs') {
            const checked = target.checked;
            getCheckboxes().forEach(cb => {
                const id = String(cb.value);
                if (checked) selectedIds.add(id);
                else selectedIds.delete(id);
            });
            syncUI();
            return;
        }

        if (target.classList && target.classList.contains('bulk-doc-checkbox')) {
            const id = String(target.value);
            if (target.checked) selectedIds.add(id);
            else selectedIds.delete(id);
            syncUI();
        }
    });

    document.addEventListener('click', function(e) {
        if (e.target.closest('.bulk-checkbox-stop')) {
            e.stopPropagation();
        }

        if (e.target.closest('.bulk-modal-close') || e.target.classList.contains('bulk-modal-backdrop')) {
            closeAllModals();
        }
    });

    document.addEventListener('DOMContentLoaded', function() {
        const btnToggleAll = document.getElementById('bulkBtnToggleAll');
        const btnZip = document.getElementById('bulkBtnZip');
        const btnMergePdf = document.getElementById('bulkBtnMergePdf');
        const btnMove = document.getElementById('bulkBtnMove');
        const btnTags = document.getElementById('bulkBtnTags');
        const btnArchive = document.getElementById('bulkBtnArchive');
        const btnDelete = document.getElementById('bulkBtnDelete');
        const btnClear = document.getElementById('bulkBtnClear');

        if (btnToggleAll) {
            btnToggleAll.addEventListener('click', function() {
                const checkboxes = getCheckboxes();
                if (checkboxes.length === 0) return;
                const allChecked = checkboxes.every(cb => cb.checked);
                checkboxes.forEach(cb => {
                    const id = String(cb.value);
                    if (allChecked) selectedIds.delete(id);
                    else selectedIds.add(id);
                });
                syncUI();
            });
        }

        if (btnZip) {
            btnZip.addEventListener('click', function() {
                if (!requireSelectionOrNotify()) return;
                if (selectedIds.size > 50) {
                    alert('Tek seferde en fazla 50 belge ZIP olarak indirilebilir. Lütfen seçimi azaltın.');
                    return;
                }
                const form = document.getElementById('bulkZipForm');
                populateHiddenIds(form);
                form.submit();
            });
        }

        if (btnMergePdf) {
            btnMergePdf.addEventListener('click', function() {
                if (!requireSelectionOrNotify()) return;
                if (selectedIds.size > 50) {
                    alert('Tek seferde en fazla 50 belge tek PDF olarak birleştirilebilir. Lütfen seçimi azaltın.');
                    return;
                }
                const form = document.getElementById('bulkMergePdfForm');
                populateHiddenIds(form);
                form.submit();
            });
        }

        if (btnMove) {
            btnMove.addEventListener('click', function() {
                if (!requireSelectionOrNotify()) return;
                openModal('bulkMoveModal');
            });
        }

        if (btnTags) {
            btnTags.addEventListener('click', function() {
                if (!requireSelectionOrNotify()) return;
                openModal('bulkTagsModal');
            });
        }

        if (btnArchive) {
            btnArchive.addEventListener('click', function() {
                if (!requireSelectionOrNotify()) return;
                openModal('bulkArchiveModal');
            });
        }

        if (btnDelete) {
            btnDelete.addEventListener('click', function() {
                if (!requireSelectionOrNotify()) return;
                if (!confirm(selectedIds.size + ' adet seçili belge çöp kutusuna taşınacaktır. Devam etmek istiyor musunuz?')) {
                    return;
                }
                const form = document.getElementById('bulkDeleteForm');
                populateHiddenIds(form);
                form.submit();
            });
        }

        if (btnClear) {
            btnClear.addEventListener('click', function() {
                selectedIds.clear();
                syncUI();
            });
        }

        // AJAX tablo yenilemelerinde seçim durumunu otomatik geri yükle
        const listContainer = document.getElementById('document-list-container');
        if (listContainer && typeof MutationObserver !== 'undefined') {
            const observer = new MutationObserver(() => syncUI());
            observer.observe(listContainer, { childList: true });
        }

        syncUI();
    });
})();
</script>
@endpush
