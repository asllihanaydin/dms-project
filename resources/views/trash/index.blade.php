@extends('layouts.app')

@section('content')
    <div class="page-header flex-between"
        style="background: var(--surface-color); padding: 24px; border-radius: 14px; border: 1px solid var(--border-color); box-shadow: var(--card-shadow); margin-bottom: 24px; flex-wrap: wrap; gap: 15px;">
        <div style="display: flex; align-items: center; gap: 15px;">
            <div style="background: #fef2f2; color: #dc2626; padding: 14px; border-radius: 12px;">
                <i data-lucide="trash-2" style="width: 30px; height: 30px;"></i>
            </div>
            <div>
                <h1 class="page-title" style="margin: 0 0 4px 0; font-size: 1.45rem; color: var(--primary-color); display: flex; align-items: center; flex-wrap: wrap; gap: 8px;">
                    {{ __('Çöp Kutusu ve Kalıcı İmha Merkezi (Recycle Bin)') }}
                    @include('partials.iso10013-tip', ['tip' => 'trash_disposition'])
                </h1>
                <p class="text-muted" style="margin: 0; font-size: 0.9rem;">
                    {{ __('Silinmiş (Soft Delete) belgeleri ve klasörleri tek tek veya toplu olarak geri yükleyebilir, gerekçeli olarak kalıcı imha edebilirsiniz.') }}
                </p>
            </div>
        </div>

        <form action="{{ route('trash.index') }}" method="GET" style="display: flex; gap: 8px; min-width: 280px;">
            <input type="text" name="q" value="{{ $q }}" class="form-control"
                placeholder="{{ __('Doküman kodu, başlık veya klasör ara...') }}"
                style="padding: 9px 14px; border: 1px solid var(--border-color); border-radius: 8px;">
            <button type="submit" class="btn btn-primary" style="padding: 9px 16px;">
                <i data-lucide="search" style="width: 16px;"></i>
            </button>
            @if ($q !== '')
                <a href="{{ route('trash.index') }}" class="btn btn-outline-secondary" style="padding: 9px 12px;">{{ __('Temizle') }}</a>
            @endif
        </form>
    </div>

    @include('partials.alerts')

    {{-- SEKMELER --}}
    <div style="display: flex; gap: 10px; border-bottom: 2px solid var(--border-color); margin-bottom: 20px;">
        <button type="button" class="trash-tab-btn active" data-target="trash-docs-pane"
            style="padding: 12px 22px; background: none; border: none; border-bottom: 3px solid var(--primary-color); font-weight: 700; color: var(--primary-color); cursor: pointer;">
            📄 {{ __('Silinmiş Belgeler') }} ({{ $trashedDocuments->total() }})
        </button>
        <button type="button" class="trash-tab-btn" data-target="trash-folders-pane"
            style="padding: 12px 22px; background: none; border: none; border-bottom: 3px solid transparent; font-weight: 600; color: var(--text-muted); cursor: pointer;">
            📁 {{ __('Silinmiş Klasörler') }} ({{ $trashedFolders->total() }})
        </button>
    </div>

    {{-- SEKME 1: SİLİNMİŞ BELGELER --}}
    <div id="trash-docs-pane" class="trash-pane">
        {{-- Toplu İşlem Çubuğu (Belgeler) --}}
        <div id="bulkBarDocument"
            style="display: none; margin-bottom: 14px; padding: 12px 18px; border-radius: 10px; background: #eff6ff; border: 1px solid #bfdbfe; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px;">
            <div style="display: flex; align-items: center; gap: 10px; font-weight: 700; color: #1e40af; font-size: 0.9rem;">
                <i data-lucide="check-square" style="width: 18px;"></i>
                <span id="bulkCountDocument">0</span> {{ __('belge seçildi') }}
            </div>
            <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                <button type="button" class="btn btn-sm btn-success" onclick="submitTrashBulkRestore('document')"
                    style="display: inline-flex; align-items: center; gap: 5px; font-weight: 600;">
                    <i data-lucide="rotate-ccw" style="width: 14px;"></i> {{ __('Seçilenleri Geri Yükle') }}
                </button>
                @if ($canForceDelete)
                    <button type="button" class="btn btn-sm btn-danger" onclick="openBulkForceDeleteModal('document')"
                        style="display: inline-flex; align-items: center; gap: 5px; font-weight: 600;">
                        <i data-lucide="flame" style="width: 14px;"></i> {{ __('Seçilenleri Kalıcı İmha Et') }}
                    </button>
                @endif
                <button type="button" class="btn btn-sm btn-outline-secondary" onclick="clearTrashSelection('document')"
                    style="background: #fff;">
                    {{ __('Seçimi Temizle') }}
                </button>
            </div>
        </div>

        <div class="card" style="background: #fff; border: 1px solid var(--border-color); border-radius: 12px; overflow: hidden;">
            <table class="table" style="width: 100%; border-collapse: collapse; text-align: left; font-size: 0.9rem;">
                <thead style="background: #f8fafc; border-bottom: 1px solid var(--border-color); color: var(--text-muted);">
                    <tr>
                        <th style="padding: 14px 14px; width: 42px; text-align: center;">
                            <input type="checkbox" id="selectAllDocuments" onchange="toggleAllTrashCheckboxes('document', this.checked)"
                                title="{{ __('Tümünü Seç') }}" style="cursor: pointer; width: 16px; height: 16px;">
                        </th>
                        <th style="padding: 14px 18px;">{{ __('Doküman Kodu & Başlık') }}</th>
                        <th style="padding: 14px 18px;">{{ __('Orijinal Klasör') }}</th>
                        <th style="padding: 14px 18px;">{{ __('Hazırlayan') }}</th>
                        <th style="padding: 14px 18px;">{{ __('Silinme Tarihi') }}</th>
                        <th style="padding: 14px 18px; text-align: right;">{{ __('İşlemler') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($trashedDocuments as $doc)
                        <tr style="border-bottom: 1px solid #f1f5f9;">
                            <td style="padding: 14px 14px; text-align: center;">
                                <input type="checkbox" class="trash-checkbox-document" value="{{ $doc->id }}"
                                    onchange="updateTrashBulkBar('document')" style="cursor: pointer; width: 16px; height: 16px;">
                            </td>
                            <td style="padding: 14px 18px;">
                                <div style="font-weight: 700; color: var(--primary-color);">{{ $doc->document_number }}</div>
                                <div style="font-weight: 500; color: var(--text-color);">{{ $doc->title }}</div>
                            </td>
                            <td style="padding: 14px 18px;">
                                {{ $doc->folder?->name ?? __('Silinmiş/Belirsiz') }}
                                @if ($doc->folder && $doc->folder->trashed())
                                    <span class="badge badge-warning" style="font-size: 0.68rem;">{{ __('Klasör de Çöpte') }}</span>
                                @endif
                            </td>
                            <td style="padding: 14px 18px;">{{ $doc->currentVersion?->createdBy?->name ?? '-' }}</td>
                            <td style="padding: 14px 18px; color: var(--text-muted);">
                                {{ $doc->deleted_at?->format('d.m.Y H:i') }}
                            </td>
                            <td style="padding: 14px 18px; text-align: right;">
                                <div style="display: inline-flex; gap: 8px;">
                                    <form action="{{ route('trash.restore', ['type' => 'document', 'id' => $doc->id]) }}" method="POST" style="margin: 0;">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-outline-success" style="display: inline-flex; align-items: center; gap: 5px; font-weight: 600;">
                                            <i data-lucide="rotate-ccw" style="width: 14px;"></i> {{ __('Geri Yükle') }}
                                        </button>
                                    </form>
                                    @if ($canForceDelete)
                                        <button type="button" class="btn btn-sm btn-outline-danger"
                                            onclick="openForceDeleteModal('{{ route('trash.force-delete', ['type' => 'document', 'id' => $doc->id]) }}', '[{{ addslashes($doc->document_number) }}] {{ addslashes($doc->title) }}')"
                                            style="display: inline-flex; align-items: center; gap: 5px; font-weight: 600;">
                                            <i data-lucide="flame" style="width: 14px;"></i> {{ __('Kalıcı İmha') }}
                                        </button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" style="padding: 36px; text-align: center; color: var(--text-muted);">
                                {{ __('Çöp kutusunda silinmiş belge bulunmuyor.') }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
            <div style="padding: 14px 18px; background: #f8fafc; border-top: 1px solid var(--border-color); display: flex; justify-content: flex-end;">
                {{ $trashedDocuments->links() }}
            </div>
        </div>
    </div>

    {{-- SEKME 2: SİLİNMİŞ KLASÖRLER --}}
    <div id="trash-folders-pane" class="trash-pane" style="display: none;">
        {{-- Toplu İşlem Çubuğu (Klasörler) --}}
        <div id="bulkBarFolder"
            style="display: none; margin-bottom: 14px; padding: 12px 18px; border-radius: 10px; background: #eff6ff; border: 1px solid #bfdbfe; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px;">
            <div style="display: flex; align-items: center; gap: 10px; font-weight: 700; color: #1e40af; font-size: 0.9rem;">
                <i data-lucide="check-square" style="width: 18px;"></i>
                <span id="bulkCountFolder">0</span> {{ __('klasör seçildi') }}
            </div>
            <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                <button type="button" class="btn btn-sm btn-success" onclick="submitTrashBulkRestore('folder')"
                    style="display: inline-flex; align-items: center; gap: 5px; font-weight: 600;">
                    <i data-lucide="rotate-ccw" style="width: 14px;"></i> {{ __('Seçilenleri Geri Yükle') }}
                </button>
                @if ($canForceDelete)
                    <button type="button" class="btn btn-sm btn-danger" onclick="openBulkForceDeleteModal('folder')"
                        style="display: inline-flex; align-items: center; gap: 5px; font-weight: 600;">
                        <i data-lucide="flame" style="width: 14px;"></i> {{ __('Seçilenleri Kalıcı İmha Et') }}
                    </button>
                @endif
                <button type="button" class="btn btn-sm btn-outline-secondary" onclick="clearTrashSelection('folder')"
                    style="background: #fff;">
                    {{ __('Seçimi Temizle') }}
                </button>
            </div>
        </div>

        <div class="card" style="background: #fff; border: 1px solid var(--border-color); border-radius: 12px; overflow: hidden;">
            <table class="table" style="width: 100%; border-collapse: collapse; text-align: left; font-size: 0.9rem;">
                <thead style="background: #f8fafc; border-bottom: 1px solid var(--border-color); color: var(--text-muted);">
                    <tr>
                        <th style="padding: 14px 14px; width: 42px; text-align: center;">
                            <input type="checkbox" id="selectAllFolders" onchange="toggleAllTrashCheckboxes('folder', this.checked)"
                                title="{{ __('Tümünü Seç') }}" style="cursor: pointer; width: 16px; height: 16px;">
                        </th>
                        <th style="padding: 14px 18px;">{{ __('Klasör Adı & Önek') }}</th>
                        <th style="padding: 14px 18px;">{{ __('Üst Klasör') }}</th>
                        <th style="padding: 14px 18px;">{{ __('Silinme Tarihi') }}</th>
                        <th style="padding: 14px 18px; text-align: right;">{{ __('İşlemler') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($trashedFolders as $fld)
                        <tr style="border-bottom: 1px solid #f1f5f9;">
                            <td style="padding: 14px 14px; text-align: center;">
                                <input type="checkbox" class="trash-checkbox-folder" value="{{ $fld->id }}"
                                    onchange="updateTrashBulkBar('folder')" style="cursor: pointer; width: 16px; height: 16px;">
                            </td>
                            <td style="padding: 14px 18px; font-weight: 700;">
                                📁 {{ $fld->name }}
                                @if ($fld->prefix)
                                    <code style="margin-left: 6px;">({{ $fld->prefix }})</code>
                                @endif
                            </td>
                            <td style="padding: 14px 18px;">{{ $fld->parent?->name ?? __('Ana Dizin (Root)') }}</td>
                            <td style="padding: 14px 18px; color: var(--text-muted);">{{ $fld->deleted_at?->format('d.m.Y H:i') }}</td>
                            <td style="padding: 14px 18px; text-align: right;">
                                <div style="display: inline-flex; gap: 8px;">
                                    <form action="{{ route('trash.restore', ['type' => 'folder', 'id' => $fld->id]) }}" method="POST" style="margin: 0;">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-outline-success" style="display: inline-flex; align-items: center; gap: 5px; font-weight: 600;">
                                            <i data-lucide="rotate-ccw" style="width: 14px;"></i> {{ __('Geri Yükle') }}
                                        </button>
                                    </form>
                                    @if ($canForceDelete)
                                        <button type="button" class="btn btn-sm btn-outline-danger"
                                            onclick="openForceDeleteModal('{{ route('trash.force-delete', ['type' => 'folder', 'id' => $fld->id]) }}', '{{ addslashes($fld->name) }}')"
                                            style="display: inline-flex; align-items: center; gap: 5px; font-weight: 600;">
                                            <i data-lucide="flame" style="width: 14px;"></i> {{ __('Kalıcı İmha') }}
                                        </button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" style="padding: 36px; text-align: center; color: var(--text-muted);">
                                {{ __('Çöp kutusunda silinmiş klasör bulunmuyor.') }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
            <div style="padding: 14px 18px; background: #f8fafc; border-top: 1px solid var(--border-color); display: flex; justify-content: flex-end;">
                {{ $trashedFolders->links() }}
            </div>
        </div>
    </div>

    {{-- GİZLİ TOPLU GERİ YÜKLEME FORMU --}}
    <form id="trashBulkRestoreForm" action="{{ route('trash.bulk.restore') }}" method="POST" style="display: none;">
        @csrf
        <input type="hidden" name="type" id="trashBulkRestoreType" value="">
        <div id="trashBulkRestoreIds"></div>
    </form>

    {{-- KALICI İMHA (FORCE DELETE) ONAY MODALI (TEKLİ & TOPLU ORTAK) --}}
    @if ($canForceDelete)
        <div id="forceDeleteModal" class="modal-overlay"
            style="display: none; position: fixed; inset: 0; background: rgba(15, 23, 42, 0.55); z-index: 1050; justify-content: center; align-items: center; backdrop-filter: blur(3px);"
            onclick="if (event.target === this) this.style.display='none';">
            <div class="modal-content"
                style="background: #fff; padding: 28px; border-radius: 12px; width: 100%; max-width: 480px; box-shadow: 0 20px 25px -5px rgba(0,0,0,0.2);">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
                    <h2 style="font-size: 1.15rem; margin: 0; color: #dc2626; display: flex; align-items: center; gap: 8px;">
                        <i data-lucide="flame" style="width: 20px;"></i> {{ __('Kalıcı İmha Onayı (Geri Alınamaz)') }}
                    </h2>
                    <button type="button" onclick="document.getElementById('forceDeleteModal').style.display='none'"
                        style="background: none; border: none; font-size: 1.5rem; cursor: pointer; color: var(--text-muted);">&times;</button>
                </div>

                <div class="alert alert-danger"
                    style="background: #fef2f2; border-left: 4px solid #dc2626; color: #991b1b; padding: 12px; border-radius: 6px; font-size: 0.84rem; margin-bottom: 18px;">
                    <strong id="forceDeleteTargetLabel"></strong>
                    {{ __('kaydını ve diskteki tüm fiziksel dosyalarını kalıcı olarak imha etmek üzeresiniz. Bu işlem geri alınamaz (Denetim izi / AuditLog kaydı saklanır).') }}
                </div>

                <form id="forceDeleteForm" method="POST" action="">
                    @csrf
                    @method('DELETE')
                    <div id="forceDeleteBulkInputs"></div>
                    <div style="margin-bottom: 20px;">
                        <label style="display: block; font-size: 0.88rem; font-weight: 600; margin-bottom: 6px;">
                            {{ __('Kalıcı İmha Gerekçesi (Zorunlu)') }} <span style="color: #dc2626;">*</span>
                        </label>
                        <textarea name="force_delete_reason" id="forceDeleteReasonInput" rows="3" required minlength="5"
                            style="width: 100%; padding: 10px 12px; border: 1px solid var(--border-color); border-radius: 6px; font-family: inherit; font-size: 0.9rem;"
                            placeholder="{{ __('Örn: Saklama süresi dolduğu ve imha tutanağı onaylandığı için kalıcı olarak imha edildi...') }}"></textarea>
                    </div>

                    <div style="display: flex; justify-content: flex-end; gap: 10px;">
                        <button type="button" class="btn btn-outline-secondary"
                            onclick="document.getElementById('forceDeleteModal').style.display='none'">{{ __('Vazgeç') }}</button>
                        <button type="submit" class="btn btn-danger" style="display: inline-flex; align-items: center; gap: 6px; font-weight: 600;">
                            <i data-lucide="flame" style="width: 16px;"></i> {{ __('Kalıcı Olarak İmha Et') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif
@endsection

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            if (window.lucide) window.lucide.createIcons();

            document.querySelectorAll('.trash-tab-btn').forEach(btn => {
                btn.addEventListener('click', function () {
                    document.querySelectorAll('.trash-tab-btn').forEach(b => {
                        b.classList.remove('active');
                        b.style.borderBottomColor = 'transparent';
                        b.style.color = 'var(--text-muted)';
                    });
                    document.querySelectorAll('.trash-pane').forEach(p => p.style.display = 'none');

                    this.classList.add('active');
                    this.style.borderBottomColor = 'var(--primary-color)';
                    this.style.color = 'var(--primary-color)';
                    const target = document.getElementById(this.getAttribute('data-target'));
                    if (target) target.style.display = 'block';
                });
            });
        });

        function getSelectedTrashIds(type) {
            return Array.from(document.querySelectorAll(`.trash-checkbox-${type}:checked`)).map(cb => cb.value);
        }

        window.toggleAllTrashCheckboxes = function (type, checked) {
            document.querySelectorAll(`.trash-checkbox-${type}`).forEach(cb => {
                cb.checked = checked;
            });
            window.updateTrashBulkBar(type);
        };

        window.clearTrashSelection = function (type) {
            const selectAll = document.getElementById(type === 'document' ? 'selectAllDocuments' : 'selectAllFolders');
            if (selectAll) selectAll.checked = false;
            window.toggleAllTrashCheckboxes(type, false);
        };

        window.updateTrashBulkBar = function (type) {
            const checkboxes = Array.from(document.querySelectorAll(`.trash-checkbox-${type}`));
            const checkedIds = checkboxes.filter(cb => cb.checked).map(cb => cb.value);
            const bar = document.getElementById(type === 'document' ? 'bulkBarDocument' : 'bulkBarFolder');
            const countEl = document.getElementById(type === 'document' ? 'bulkCountDocument' : 'bulkCountFolder');
            const selectAll = document.getElementById(type === 'document' ? 'selectAllDocuments' : 'selectAllFolders');

            if (countEl) countEl.textContent = String(checkedIds.length);
            if (bar) bar.style.display = checkedIds.length > 0 ? 'flex' : 'none';
            if (selectAll) {
                selectAll.checked = checkboxes.length > 0 && checkedIds.length === checkboxes.length;
                selectAll.indeterminate = checkedIds.length > 0 && checkedIds.length < checkboxes.length;
            }
        };

        window.submitTrashBulkRestore = function (type) {
            const ids = getSelectedTrashIds(type);
            if (!ids.length) return;
            const label = type === 'document' ? 'belgeyi' : 'klasörü';
            if (!confirm(`Seçili ${ids.length} ${label} çöp kutusundan geri yüklemek istediğinize emin misiniz?`)) {
                return;
            }

            const form = document.getElementById('trashBulkRestoreForm');
            const typeInput = document.getElementById('trashBulkRestoreType');
            const idsContainer = document.getElementById('trashBulkRestoreIds');

            typeInput.value = type;
            idsContainer.innerHTML = '';
            ids.forEach(id => {
                const inp = document.createElement('input');
                inp.type = 'hidden';
                inp.name = 'ids[]';
                inp.value = id;
                idsContainer.appendChild(inp);
            });

            form.submit();
        };

        window.openForceDeleteModal = function (actionUrl, label) {
            const modal = document.getElementById('forceDeleteModal');
            const form = document.getElementById('forceDeleteForm');
            const lbl = document.getElementById('forceDeleteTargetLabel');
            const bulkContainer = document.getElementById('forceDeleteBulkInputs');
            const reasonInput = document.getElementById('forceDeleteReasonInput');

            if (bulkContainer) bulkContainer.innerHTML = '';
            if (reasonInput) reasonInput.value = '';
            if (form) form.action = actionUrl;
            if (lbl) lbl.textContent = label;
            if (modal) modal.style.display = 'flex';
        };

        window.openBulkForceDeleteModal = function (type) {
            const ids = getSelectedTrashIds(type);
            if (!ids.length) return;

            const modal = document.getElementById('forceDeleteModal');
            const form = document.getElementById('forceDeleteForm');
            const lbl = document.getElementById('forceDeleteTargetLabel');
            const bulkContainer = document.getElementById('forceDeleteBulkInputs');
            const reasonInput = document.getElementById('forceDeleteReasonInput');

            if (bulkContainer) {
                bulkContainer.innerHTML = '';
                const typeInput = document.createElement('input');
                typeInput.type = 'hidden';
                typeInput.name = 'type';
                typeInput.value = type;
                bulkContainer.appendChild(typeInput);

                ids.forEach(id => {
                    const inp = document.createElement('input');
                    inp.type = 'hidden';
                    inp.name = 'ids[]';
                    inp.value = id;
                    bulkContainer.appendChild(inp);
                });
            }

            if (reasonInput) reasonInput.value = '';
            if (form) form.action = '{{ route('trash.bulk.force-delete') }}';
            const label = type === 'document' ? 'belge' : 'klasör';
            if (lbl) lbl.textContent = `Seçili ${ids.length} ${label}`;
            if (modal) modal.style.display = 'flex';
        };
    </script>
@endpush
