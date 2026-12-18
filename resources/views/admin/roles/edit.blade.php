@extends('layouts.app')

@section('content')
    @php
        $initialTab = session('active_tab', 'tab-global');
        if (!in_array($initialTab, ['tab-global', 'tab-doctype', 'tab-menu', 'tab-folder'], true)) {
            $initialTab = 'tab-global';
        }
    @endphp

    {{-- ÜST BAŞLIK --}}
    <div class="rm-top-header">
        <div style="display: flex; align-items: center; gap: 14px; flex-wrap: wrap;">
            <a href="{{ route('admin.roles.index') }}" class="rm-back-link">
                &larr; {{ __('Rollere Dön') }}
            </a>
            <h1 style="margin: 0; font-size: 1.5rem; font-weight: 700; color: #0f172a; display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                <span>{{ __('Rol Düzenle:') }} {{ $role->name }}</span>
                @if ($isProtectedRole)
                    <span class="rm-badge-protected">🔒 {{ __('Korumalı Sistem Rolü') }}</span>
                @endif
                <span class="rm-badge-users">{{ number_format($assignedUsersCount, 0, ',', '.') }} {{ __('kullanıcı') }}</span>
            </h1>
        </div>
    </div>

    @if (session('success'))
        <div class="rm-alert rm-alert-success">
            <i data-lucide="check-circle" style="width: 19px; flex-shrink: 0;"></i>
            <span>{{ session('success') }}</span>
        </div>
    @endif
    @if (session('error'))
        <div class="rm-alert rm-alert-danger">
            <i data-lucide="alert-triangle" style="width: 19px; flex-shrink: 0;"></i>
            <span>{{ session('error') }}</span>
        </div>
    @endif
    @if ($errors->any())
        <div class="rm-alert rm-alert-danger" style="align-items: flex-start;">
            <i data-lucide="alert-circle" style="width: 19px; flex-shrink: 0; margin-top: 2px;"></i>
            <ul style="margin: 0; padding-left: 18px;">
                @foreach ($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- ROL BİLGİSİ KARTI --}}
    <div class="rm-info-card">
        <form action="{{ route('admin.roles.update', $role->id) }}" method="POST">
            @csrf
            @method('PUT')
            <div class="rm-info-grid">
                <div>
                    <label for="editRoleName" class="rm-field-label">
                        {{ __('ROL ADI') }}
                    </label>
                    <input type="text" id="editRoleName" name="name" class="form-control rm-input"
                        value="{{ old('name', $role->name) }}" required
                        {{ $isProtectedRole ? 'readonly' : '' }}
                        style="{{ $isProtectedRole ? 'background:#e2e8f0; color:#475569; cursor:not-allowed;' : '' }}">
                </div>
                <div>
                    <label for="editRoleLevel" class="rm-field-label">
                        {{ __('HİYERARŞİ SEVİYESİ') }}
                    </label>
                    <input type="number" id="editRoleLevel" name="hierarchy_level" class="form-control rm-input"
                        value="{{ old('hierarchy_level', $role->hierarchy_level ?? 0) }}" required min="0" max="999">
                </div>
                <div>
                    <button type="submit" class="rm-btn-primary" style="width: 100%; padding: 11px 16px;">
                        {{ __('Rol Bilgilerini Güncelle') }}
                    </button>
                </div>
            </div>
            <p class="rm-info-note">
                @if ($isProtectedRole)
                    <strong>{{ __('Korumalı Rol:') }}</strong> {{ __('Sistem kök rollerinin adı değiştirilemez, ancak hiyerarşi seviyesi ve aşağıdaki tüm yetki matrisleri dilediğiniz gibi yapılandırılabilir.') }}
                @else
                    {{ __('Bu rolü kullanıcılara atayarak yetki matrisinde seçtiğiniz haklara sahip olmalarını sağlayabilirsiniz. Yetki değişiklikleri anında geçerli olur ve denetim kaydına yazılır.') }}
                @endif
            </p>
        </form>
    </div>

    {{-- YETKİ MATRİSİ BAŞLIĞI --}}
    <h3 class="rm-section-title">
        {{ __('Yetki Matrisi') }}
    </h3>

    {{-- 4 SEKMELİ NAVİGASYON --}}
    <div class="workflow-tabs">
        <button type="button" class="w-tab-btn {{ $initialTab === 'tab-global' ? 'active' : '' }}" data-target="tab-global">
            {{ __('Global Sistem Yetkileri') }}
        </button>
        <button type="button" class="w-tab-btn {{ $initialTab === 'tab-doctype' ? 'active' : '' }}" data-target="tab-doctype">
            {{ __('Doküman Şablonları') }}
        </button>
        <button type="button" class="w-tab-btn {{ $initialTab === 'tab-menu' ? 'active' : '' }}" data-target="tab-menu">
            {{ __('Menü Erişimleri') }}
        </button>
        <button type="button" class="w-tab-btn {{ $initialTab === 'tab-folder' ? 'active' : '' }}" data-target="tab-folder">
            {{ __('Klasör İzinleri') }}
        </button>
    </div>

    <div class="rm-tabs-wrapper">

        {{-- TAB 1: GLOBAL YETKİLER --}}
        <div id="tab-global" class="tab-pane-content {{ $initialTab === 'tab-global' ? 'is-active' : '' }}">
            <form action="{{ route('admin.roles.matrix.global', $role->id) }}" method="POST">
                @csrf
                @method('PUT')
                <div class="workflow-matrix-card">
                    <div class="rm-card-header">
                        <div class="rm-card-header-left">
                            <div class="icon-box" style="color: #d97706; background: #fef3c7;">
                                <i data-lucide="settings" style="width: 22px; height: 22px;"></i>
                            </div>
                            <div>
                                <h5 class="card-title">{{ __('Global Sistem Yönetimi') }}</h5>
                                <p class="card-desc">{{ __('Sistem geneli yetkiler, kullanıcı havuzu, gizlilik seviyeleri ve görev erişimleri') }}</p>
                            </div>
                        </div>
                        <div class="rm-bulk-btns">
                            <button type="button" class="rm-mini-btn" onclick="toggleContainerCheckboxes('tab-global', true)">{{ __('Tümünü Seç') }}</button>
                            <button type="button" class="rm-mini-btn" onclick="toggleContainerCheckboxes('tab-global', false)">{{ __('Temizle') }}</button>
                        </div>
                    </div>

                    <div class="rm-card-body">
                        @php
                            $globalPermMap = [
                                'document.create' => 'Genel Belge Oluşturma',
                                'document.view_all' => 'Tüm Belgeleri Görüntüleme',
                                'document.approve' => 'Belge Onaylama',
                                'document.delete' => 'Belge Silme (Çöp Kutusuna Taşıma)',
                                'document.restore' => 'Çöp Kutusundan Belge Geri Yükleme',
                                'document.force_delete' => 'Çöp Kutusundan Kalıcı Silme',
                                'document.hard_delete' => 'Belge Kalıcı İmha Etme',
                                'user.manage' => 'Kullanıcı Havuzunu Yönetebilir',
                                'department.manage' => 'Departmanları Yönetebilir',
                                'system.settings' => 'Sistem Ayarlarını Değiştirebilir',
                                'system.destroy' => 'Sistemi İmha Etme (Kritik)',
                                'document.force_unlock' => 'Kilitli Belgeleri Zorla Açma',
                                'document.view_strictly_confidential' => 'Çok Gizli Belgeleri Görme',
                                'document.view_confidential' => 'Gizli Belgeleri Görme',
                                'document.manage_all' => 'Tüm Belgeleri Yönetme',
                                'document.manage_versions' => 'Versiyonları Yönetebilir',
                                'document.manage_attachments' => 'Ek Belgeleri Yönetebilir',
                                'document.view_financial_summary' => 'Finansal Özet Görüntüleme (Döviz Toplamları)',
                                'notify.global' => 'Global Bildirim Gönderme',
                                'task.view_all' => 'Tüm Görevleri Görebilir',
                                'task.create' => 'Görev Başlatabilir',
                                'task.edit' => 'Görevleri Düzenleyebilir',
                                'task.delete' => 'Görevleri Silebilir',
                                'task.restrict_department' => 'Görevi Departmana Kısıtlama',
                            ];

                            $docTypeSlugs = $documentTypes->pluck('slug')->filter()->toArray();
                            $filteredGlobals = $specialPermissions->reject(function ($sp) use ($docTypeSlugs) {
                                foreach ($docTypeSlugs as $slug) {
                                    if (\Illuminate\Support\Str::startsWith($sp->name, $slug . '.')) {
                                        return true;
                                    }
                                }
                                return false;
                            });
                        @endphp

                        <div class="rm-perm-grid">
                            @foreach ($filteredGlobals as $sp)
                                @php
                                    $rawName = $sp->name;
                                    if (array_key_exists($rawName, $globalPermMap)) {
                                        $displayName = $globalPermMap[$rawName];
                                    } elseif (\Illuminate\Support\Str::startsWith($rawName, 'document.view_')) {
                                        $displayName = \Illuminate\Support\Str::title(str_replace('_', ' ', str_replace('document.view_', '', $rawName))) . ' Gizliliğini Görme';
                                    } else {
                                        $displayName = \Illuminate\Support\Str::title(str_replace(['.', '_'], ' ', $rawName));
                                    }
                                @endphp
                                <label class="permission-item">
                                    <input type="checkbox" name="permissions[]" value="{{ $rawName }}"
                                        {{ $role->hasPermissionTo($rawName) ? 'checked' : '' }} class="workflow-checkbox">
                                    <div>
                                        <div class="perm-title">{{ $displayName }}</div>
                                        <div class="perm-slug">{{ $rawName }}</div>
                                    </div>
                                </label>
                            @endforeach
                        </div>
                    </div>

                    <div class="rm-card-footer">
                        <button type="submit" class="workflow-save-btn">{{ __('Global Yetkileri Kaydet') }}</button>
                    </div>
                </div>
            </form>
        </div>

        {{-- TAB 2: DOKÜMAN TİPİ MATRİSİ --}}
        <div id="tab-doctype" class="tab-pane-content {{ $initialTab === 'tab-doctype' ? 'is-active' : '' }}">
            <form action="{{ route('admin.roles.matrix.document-type', $role->id) }}" method="POST">
                @csrf
                @method('PUT')
                <div class="workflow-matrix-card">
                    <div class="rm-card-header">
                        <div class="rm-card-header-left">
                            <div class="icon-box" style="color: #059669; background: #d1fae5;">
                                <i data-lucide="file-text" style="width: 22px; height: 22px;"></i>
                            </div>
                            <div>
                                <h5 class="card-title">{{ __('Şablon ve Belge Türü İzinleri') }}</h5>
                                <p class="card-desc">{{ __('Bu rolün hangi belge türlerinde görüntüleme, oluşturma, düzenleme, silme ve versiyon yönetme yetkisine sahip olduğunu belirleyin') }}</p>
                            </div>
                        </div>
                        <div class="rm-bulk-btns">
                            <button type="button" class="rm-mini-btn" onclick="toggleContainerCheckboxes('tab-doctype', true)">{{ __('Tümünü Seç') }}</button>
                            <button type="button" class="rm-mini-btn" onclick="toggleContainerCheckboxes('tab-doctype', false)">{{ __('Temizle') }}</button>
                        </div>
                    </div>

                    <div style="overflow-x: auto;">
                        <table class="rm-matrix-table">
                            <thead>
                                <tr>
                                    <th style="text-align: left;">{{ __('Doküman Tipi') }}</th>
                                    <th>{{ __('Görüntüle') }}</th>
                                    <th>{{ __('Yükle / Oluştur') }}</th>
                                    <th>{{ __('Düzenle') }}</th>
                                    <th>{{ __('Sil') }}</th>
                                    <th>{{ __('Versiyon') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($documentTypes as $type)
                                    @php $rule = $docTypeMatrix->get($type->name); @endphp
                                    <tr>
                                        <td style="text-align: left; font-weight: 600; color: #0f172a;">
                                            <div>{{ $type->name }}</div>
                                            @if ($type->slug)
                                                <div class="perm-slug">{{ $type->slug }}.*</div>
                                            @endif
                                        </td>
                                        <td><input type="checkbox" name="permissions[{{ $type->id }}][can_view]" value="1" {{ $rule && $rule->can_view ? 'checked' : '' }} class="workflow-checkbox"></td>
                                        <td><input type="checkbox" name="permissions[{{ $type->id }}][can_create]" value="1" {{ $rule && $rule->can_create ? 'checked' : '' }} class="workflow-checkbox"></td>
                                        <td><input type="checkbox" name="permissions[{{ $type->id }}][can_edit]" value="1" {{ $rule && $rule->can_edit ? 'checked' : '' }} class="workflow-checkbox"></td>
                                        <td><input type="checkbox" name="permissions[{{ $type->id }}][can_delete]" value="1" {{ $rule && $rule->can_delete ? 'checked' : '' }} class="workflow-checkbox"></td>
                                        <td><input type="checkbox" name="permissions[{{ $type->id }}][can_manage_versions]" value="1" {{ $rule && $rule->can_manage_versions ? 'checked' : '' }} class="workflow-checkbox"></td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="6" style="padding: 28px; color: #64748b;">
                                            {{ __('Sistemde aktif doküman tipi bulunmuyor.') }}
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    <div class="rm-card-footer">
                        <button type="submit" class="workflow-save-btn">{{ __('Belge Türü Matrisini Kaydet') }}</button>
                    </div>
                </div>
            </form>
        </div>

        {{-- TAB 3: MENÜ MATRİSİ --}}
        <div id="tab-menu" class="tab-pane-content {{ $initialTab === 'tab-menu' ? 'is-active' : '' }}">
            <form action="{{ route('admin.roles.matrix.menu', $role->id) }}" method="POST">
                @csrf
                @method('PUT')
                <div class="workflow-matrix-card">
                    <div class="rm-card-header">
                        <div class="rm-card-header-left">
                            <div class="icon-box" style="color: #2563eb; background: #dbeafe;">
                                <i data-lucide="layout-dashboard" style="width: 22px; height: 22px;"></i>
                            </div>
                            <div>
                                <h5 class="card-title">{{ __('Navigasyon ve Modül Görünürlüğü') }}</h5>
                                <p class="card-desc">{{ __('Sol menüde hangi sayfaların ve modüllerin bu role açık olacağını seçin') }}</p>
                            </div>
                        </div>
                        <div class="rm-bulk-btns">
                            <button type="button" class="rm-mini-btn" onclick="toggleContainerCheckboxes('tab-menu', true)">{{ __('Tümünü Seç') }}</button>
                            <button type="button" class="rm-mini-btn" onclick="toggleContainerCheckboxes('tab-menu', false)">{{ __('Temizle') }}</button>
                        </div>
                    </div>

                    <div class="rm-card-body">
                        @php
                            $menuMap = [
                                'analytics' => 'Analitik ve İstatistiklere Girebilir',
                                'approval_templates' => 'Onay Akışı Şablonlarını Yönetebilir',
                                'dashboard' => 'Ana Ekrana Girebilir',
                                'documents' => 'Doküman Modülünü Görebilir',
                                'executive_cockpit' => 'Yönetici Kokpitine Girebilir',
                                'folders' => 'Klasör Modülünü Görebilir',
                                'process_templates' => 'Süreç Tasarım Merkezini Görebilir',
                                'reports' => 'Sistem Raporlarını Alabilir',
                                'settings' => 'Sistem Ayarları Paneline Girebilir',
                                'tasks' => 'Görevler Sekmesini Görebilir',
                                'tasks_archive' => 'Görev Arşivine Bakabilir',
                                'user_groups' => 'Kullanıcı Gruplarını Görebilir',
                                'users' => 'Kullanıcılar Sayfasını Görebilir',
                            ];
                        @endphp

                        <div class="rm-perm-grid">
                            @foreach ($menuPermissions as $mp)
                                @php
                                    $rawMenuName = str_replace('menu.', '', $mp->name);
                                    $displayMenuName = $menuMap[$rawMenuName] ?? \Illuminate\Support\Str::title(str_replace('_', ' ', $rawMenuName));
                                @endphp
                                <label class="permission-item">
                                    <input type="checkbox" name="menu_permissions[]" value="{{ $mp->name }}"
                                        {{ $role->hasPermissionTo($mp->name) ? 'checked' : '' }} class="workflow-checkbox">
                                    <div>
                                        <div class="perm-title">{{ $displayMenuName }}</div>
                                        <div class="perm-slug">{{ $mp->name }}</div>
                                    </div>
                                </label>
                            @endforeach
                        </div>
                    </div>

                    <div class="rm-card-footer">
                        <button type="submit" class="workflow-save-btn">{{ __('Menü Erişimlerini Kaydet') }}</button>
                    </div>
                </div>
            </form>
        </div>

        {{-- TAB 4: KLASÖR YETKİ MATRİSİ --}}
        <div id="tab-folder" class="tab-pane-content {{ $initialTab === 'tab-folder' ? 'is-active' : '' }}">
            <form action="{{ route('admin.roles.matrix.folder', $role->id) }}" method="POST">
                @csrf
                @method('PUT')
                <div class="workflow-matrix-card">
                    <div class="rm-card-header">
                        <div class="rm-card-header-left">
                            <div class="icon-box" style="color: #9333ea; background: #f3e8ff;">
                                <i data-lucide="folder-open" style="width: 22px; height: 22px;"></i>
                            </div>
                            <div>
                                <h5 class="card-title">{{ __('Dinamik Klasör Yetkileri') }}</h5>
                                <p class="card-desc">{{ __('Klasör bazlı görüntüleme, yükleme, alt klasör açma ve yönetim sınırlarını belirleyin. Hiç kutu seçilmeyen klasörler departman izolasyonu kuralıyla çalışır.') }}</p>
                            </div>
                        </div>
                        <div class="rm-bulk-btns">
                            <input type="text" id="rmFolderSearch" placeholder="{{ __('Klasör ara...') }}"
                                oninput="filterRoleMatrixFolders(this.value)"
                                style="padding: 6px 10px; border: 1px solid #cbd5e1; border-radius: 7px; font-size: 0.82rem; width: 190px;">
                            <button type="button" class="rm-mini-btn" onclick="toggleContainerCheckboxes('tab-folder', true)">{{ __('Tümünü Seç') }}</button>
                            <button type="button" class="rm-mini-btn" onclick="toggleContainerCheckboxes('tab-folder', false)">{{ __('Temizle') }}</button>
                        </div>
                    </div>

                    <div style="overflow-x: auto;">
                        <table class="rm-matrix-table">
                            <thead>
                                <tr>
                                    <th style="text-align: left;">{{ __('Klasör Yolu') }}</th>
                                    <th>{{ __('Görüntüle') }}</th>
                                    <th>{{ __('Belge Yükle') }}</th>
                                    <th>{{ __('Alt Klasör Aç') }}</th>
                                    <th>{{ __('Yönet (Sil / Düzenle)') }}</th>
                                </tr>
                            </thead>
                            <tbody id="rmFolderTableBody">
                                @forelse ($flatFolders as $folderId => $folderPath)
                                    @php
                                        $folder = $foldersById->get($folderId);
                                        $fRule = $roleFolderPerms->get($folderId);
                                    @endphp
                                    <tr class="rm-folder-row" data-search="{{ mb_strtolower($folderPath . ' ' . ($folder?->prefix ?? '')) }}">
                                        <td style="text-align: left; font-weight: 600; color: #0f172a;">
                                            @if ($folder && $folder->prefix)
                                                <span class="rm-folder-prefix">[{{ $folder->prefix }}]</span>
                                            @endif
                                            <span>{{ $folderPath }}</span>
                                        </td>
                                        <td><input type="checkbox" name="folder_permissions[{{ $folderId }}][can_view]" value="1" {{ $fRule && $fRule->can_view ? 'checked' : '' }} class="workflow-checkbox"></td>
                                        <td><input type="checkbox" name="folder_permissions[{{ $folderId }}][can_upload]" value="1" {{ $fRule && $fRule->can_upload ? 'checked' : '' }} class="workflow-checkbox"></td>
                                        <td><input type="checkbox" name="folder_permissions[{{ $folderId }}][can_create_subfolder]" value="1" {{ $fRule && $fRule->can_create_subfolder ? 'checked' : '' }} class="workflow-checkbox"></td>
                                        <td><input type="checkbox" name="folder_permissions[{{ $folderId }}][can_manage]" value="1" {{ $fRule && $fRule->can_manage ? 'checked' : '' }} class="workflow-checkbox"></td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="5" style="padding: 28px; color: #64748b;">
                                            {{ __('Sistemde henüz klasör tanımlanmamış.') }}
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    <div class="rm-card-footer">
                        <button type="submit" class="workflow-save-btn">{{ __('Klasör Yetkilerini Kaydet') }}</button>
                    </div>
                </div>
            </form>
        </div>

    </div>
@endsection

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        if (window.lucide) lucide.createIcons();

        const tabBtns = document.querySelectorAll('.w-tab-btn');
        const tabContents = document.querySelectorAll('.tab-pane-content');

        function activateTab(targetId) {
            tabBtns.forEach(b => b.classList.toggle('active', b.getAttribute('data-target') === targetId));
            tabContents.forEach(pane => pane.classList.toggle('is-active', pane.id === targetId));
        }

        tabBtns.forEach(btn => {
            btn.addEventListener('click', function (e) {
                e.preventDefault();
                const targetId = this.getAttribute('data-target');
                activateTab(targetId);
                if (history.replaceState) {
                    history.replaceState(null, '', '#' + targetId);
                }
            });
        });

        // Sayfa doğrudan #tab-... hash'i ile açıldıysa (ve sunucudan farklı bir active_tab gelmediyse) o sekmeyi aç
        const hasSessionTab = @json(session()->has('active_tab'));
        const hashTab = window.location.hash ? window.location.hash.substring(1) : '';
        if (!hasSessionTab && ['tab-global', 'tab-doctype', 'tab-menu', 'tab-folder'].includes(hashTab)) {
            activateTab(hashTab);
        }
    });

    window.toggleContainerCheckboxes = function (containerId, checked) {
        const container = document.getElementById(containerId);
        if (!container) return;
        container.querySelectorAll('input[type="checkbox"].workflow-checkbox').forEach(cb => {
            const row = cb.closest('tr');
            if (row && row.style.display === 'none') return;
            cb.checked = checked;
        });
    };

    window.filterRoleMatrixFolders = function (query) {
        const needle = String(query || '').trim().toLocaleLowerCase('tr');
        document.querySelectorAll('#rmFolderTableBody .rm-folder-row').forEach(row => {
            const hay = (row.getAttribute('data-search') || '').toLocaleLowerCase('tr');
            row.style.display = (!needle || hay.indexOf(needle) !== -1) ? '' : 'none';
        });
    };
</script>

<style>
    .rm-top-header {
        margin-bottom: 18px;
    }
    .rm-back-link {
        color: #64748b;
        text-decoration: none;
        font-weight: 600;
        font-size: 0.9rem;
        padding: 6px 10px;
        border-radius: 7px;
        background: #f1f5f9;
        transition: background 0.15s;
    }
    .rm-back-link:hover {
        background: #e2e8f0;
        color: #0f172a;
    }
    .rm-badge-protected {
        background: #fef08a;
        color: #854d0e;
        font-size: 0.74rem;
        font-weight: 700;
        padding: 3px 10px;
        border-radius: 999px;
    }
    .rm-badge-users {
        background: #eff6ff;
        color: #1d4ed8;
        font-size: 0.74rem;
        font-weight: 700;
        padding: 3px 10px;
        border-radius: 999px;
    }
    .rm-alert {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 13px 16px;
        border-radius: 9px;
        font-weight: 500;
        font-size: 0.9rem;
        margin-bottom: 16px;
    }
    .rm-alert-success {
        background: #dcfce7;
        color: #166534;
        border: 1px solid #bbf7d0;
    }
    .rm-alert-danger {
        background: #fee2e2;
        color: #991b1b;
        border: 1px solid #fecaca;
    }
    .rm-info-card {
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        padding: 20px 22px;
        margin-bottom: 26px;
    }
    .rm-info-grid {
        display: grid;
        grid-template-columns: 1.5fr 1fr 220px;
        gap: 14px;
        align-items: end;
    }
    @media (max-width: 820px) {
        .rm-info-grid {
            grid-template-columns: 1fr;
        }
    }
    .rm-field-label {
        display: block;
        font-size: 0.74rem;
        font-weight: 700;
        color: #64748b;
        letter-spacing: 0.4px;
        margin-bottom: 6px;
    }
    .rm-input {
        width: 100%;
        border-radius: 8px;
        border: 1px solid #cbd5e1;
        padding: 10px 13px;
        font-weight: 600;
        color: #0f172a;
        background: #fff;
    }
    .rm-btn-primary {
        background: #4f46e5;
        color: #fff;
        border: none;
        border-radius: 8px;
        font-weight: 700;
        cursor: pointer;
        transition: background 0.15s;
    }
    .rm-btn-primary:hover {
        background: #4338ca;
    }
    .rm-info-note {
        margin: 12px 0 0 0;
        font-size: 0.83rem;
        color: #64748b;
        line-height: 1.5;
    }
    .rm-section-title {
        margin: 0 0 14px 0;
        font-size: 1.25rem;
        font-weight: 700;
        color: #0f172a;
        border-bottom: 2px solid #e2e8f0;
        padding-bottom: 10px;
    }
    .workflow-tabs {
        display: flex;
        gap: 6px;
        margin-bottom: 18px;
        overflow-x: auto;
        border-bottom: 1px solid #e2e8f0;
    }
    .workflow-tabs .w-tab-btn {
        background: transparent;
        border: none;
        padding: 10px 16px;
        font-size: 0.92rem;
        font-weight: 600;
        color: #64748b;
        cursor: pointer;
        border-bottom: 3px solid transparent;
        transition: all 0.15s;
        white-space: nowrap;
    }
    .workflow-tabs .w-tab-btn:hover {
        color: #1e293b;
    }
    .workflow-tabs .w-tab-btn.active {
        color: #4f46e5;
        border-bottom-color: #4f46e5;
    }
    .rm-tabs-wrapper {
        padding-bottom: 36px;
    }
    .tab-pane-content {
        display: none;
    }
    .tab-pane-content.is-active {
        display: block;
    }
    .workflow-matrix-card {
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        box-shadow: 0 1px 4px rgba(15, 23, 42, 0.05);
        background: #fff;
        overflow: hidden;
    }
    .rm-card-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 14px;
        flex-wrap: wrap;
        background: #fff;
        border-bottom: 1px solid #e2e8f0;
        padding: 20px 24px;
    }
    .rm-card-header-left {
        display: flex;
        align-items: flex-start;
        gap: 14px;
    }
    .workflow-matrix-card .icon-box {
        padding: 11px;
        border-radius: 10px;
        display: flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }
    .workflow-matrix-card .card-title {
        margin: 0 0 4px 0;
        font-size: 1.08rem;
        font-weight: 700;
        color: #0f172a;
    }
    .workflow-matrix-card .card-desc {
        margin: 0;
        font-size: 0.83rem;
        color: #64748b;
    }
    .rm-bulk-btns {
        display: flex;
        align-items: center;
        gap: 8px;
        flex-wrap: wrap;
    }
    .rm-mini-btn {
        background: #f8fafc;
        border: 1px solid #cbd5e1;
        color: #334155;
        border-radius: 7px;
        padding: 6px 11px;
        font-size: 0.78rem;
        font-weight: 600;
        cursor: pointer;
    }
    .rm-mini-btn:hover {
        background: #e2e8f0;
    }
    .rm-card-body {
        padding: 20px 24px;
    }
    .rm-perm-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 10px;
    }
    @media (max-width: 780px) {
        .rm-perm-grid {
            grid-template-columns: 1fr;
        }
    }
    .permission-item {
        display: flex;
        align-items: flex-start;
        gap: 12px;
        padding: 12px 14px;
        border-radius: 9px;
        border: 1px solid #f1f5f9;
        cursor: pointer;
        transition: background 0.15s, border-color 0.15s;
    }
    .permission-item:hover {
        background: #f8fafc;
        border-color: #cbd5e1;
    }
    .permission-item .perm-title {
        font-weight: 600;
        color: #1e293b;
        font-size: 0.92rem;
        line-height: 1.35;
    }
    .permission-item .perm-slug,
    .rm-matrix-table .perm-slug {
        color: #94a3b8;
        font-size: 0.74rem;
        font-family: monospace;
        margin-top: 2px;
    }
    .rm-matrix-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 0.88rem;
    }
    .rm-matrix-table thead {
        background: #f8fafc;
        border-bottom: 1px solid #e2e8f0;
    }
    .rm-matrix-table th {
        padding: 13px 16px;
        font-weight: 700;
        font-size: 0.78rem;
        text-transform: uppercase;
        color: #475569;
        text-align: center;
    }
    .rm-matrix-table td {
        padding: 13px 16px;
        border-bottom: 1px solid #f1f5f9;
        text-align: center;
        vertical-align: middle;
    }
    .rm-matrix-table tbody tr:hover {
        background: #f8fafc;
    }
    .rm-folder-prefix {
        display: inline-block;
        background: #f1f5f9;
        border: 1px solid #cbd5e1;
        color: #334155;
        font-size: 0.74rem;
        font-weight: 700;
        padding: 1px 6px;
        border-radius: 5px;
        margin-right: 6px;
    }
    .workflow-checkbox {
        width: 19px;
        height: 19px;
        accent-color: #4f46e5;
        cursor: pointer;
        flex-shrink: 0;
        margin-top: 2px;
    }
    .rm-card-footer {
        display: flex;
        justify-content: flex-end;
        padding: 16px 24px;
        background: #f8fafc;
        border-top: 1px solid #e2e8f0;
    }
    .workflow-save-btn {
        background: #4f46e5;
        color: #fff;
        border-radius: 8px;
        padding: 10px 22px;
        font-weight: 700;
        font-size: 0.92rem;
        transition: all 0.15s;
        border: none;
        cursor: pointer;
        box-shadow: 0 4px 10px -2px rgba(79, 70, 229, 0.35);
    }
    .workflow-save-btn:hover {
        background: #4338ca;
        transform: translateY(-1px);
    }
</style>
@endpush
