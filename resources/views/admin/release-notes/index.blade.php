@extends('layouts.app')

@section('content')
    @php
        $badgeMeta = [
            'new'      => ['label' => 'Yeni', 'bg' => '#dcfce7', 'color' => '#166534', 'border' => '#bbf7d0'],
            'improved' => ['label' => 'İyileştirme', 'bg' => '#dbeafe', 'color' => '#1d4ed8', 'border' => '#bfdbfe'],
            'fix'      => ['label' => 'Düzeltme', 'bg' => '#fef3c7', 'color' => '#92400e', 'border' => '#fde68a'],
            'security' => ['label' => 'Güvenlik', 'bg' => '#fee2e2', 'color' => '#991b1b', 'border' => '#fecaca'],
        ];
        $notesForJs = array_values($notes);
        $rnBaseUrl = url('/admin/release-notes');
        $todayIso = now()->format('Y-m-d');
    @endphp

    <div class="page-header flex-between" style="margin-bottom: 24px; flex-wrap: wrap; gap: 14px;">
        <div>
            <h1 class="page-title" style="display: flex; align-items: center; gap: 10px;">
                <i data-lucide="sparkles" style="width: 26px; color: #7c3aed;"></i>
                {{ __('Sürüm Duyuruları (Neler Yeni?)') }}
            </h1>
            <p class="text-muted" style="margin: 4px 0 0 0;">
                {{ __('Sisteme eklediğiniz yeni özellikleri ve iyileştirmeleri rol bazlı hedefleyerek kullanıcılara şık bir duyuru penceresiyle tanıtın.') }}
            </p>
        </div>
        <div style="display: flex; gap: 10px; flex-wrap: wrap;">
            <button type="button" class="btn btn-outline-primary" onclick="if (window.openWhatsNewModal) window.openWhatsNewModal();"
                style="display: inline-flex; align-items: center; gap: 7px; font-weight: 600;">
                <i data-lucide="eye" style="width: 16px;"></i> {{ __('Kullanıcı Penceresini Önizle') }}
            </button>
            <button type="button" class="btn btn-primary" onclick="openReleaseNoteModal(null)"
                style="display: inline-flex; align-items: center; gap: 7px; font-weight: 700;">
                <i data-lucide="plus-circle" style="width: 17px;"></i> {{ __('Yeni Duyuru Ekle') }}
            </button>
        </div>
    </div>

    @if (session('success'))
        <div class="alert alert-success" style="background: #dcfce7; color: #166534; border: 1px solid #bbf7d0; padding: 14px 18px; border-radius: 8px; margin-bottom: 18px;">
            <strong>{{ __('Başarılı:') }}</strong> {{ session('success') }}
        </div>
    @endif
    @if (session('error'))
        <div class="alert alert-danger" style="background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; padding: 14px 18px; border-radius: 8px; margin-bottom: 18px;">
            <strong>{{ __('Hata:') }}</strong> {{ session('error') }}
        </div>
    @endif
    @if ($errors->any())
        <div class="alert alert-danger" style="background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; padding: 14px 18px; border-radius: 8px; margin-bottom: 18px;">
            <ul style="margin: 0; padding-left: 18px;">
                @foreach ($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div style="background: #f5f3ff; border: 1px solid #ddd6fe; border-left: 4px solid #7c3aed; border-radius: 10px; padding: 14px 18px; margin-bottom: 22px; font-size: 0.85rem; color: #4c1d95; line-height: 1.55;">
        <strong>{{ __('Hibrit Çalışma Yapısı:') }}</strong>
        {{ __('Duyuruları dilediğiniz an doğrudan bu ekrandan ekleyip yayınlayabilir veya dilerseniz lokalde') }}
        <code style="background: rgba(124,58,237,0.12); padding: 1px 6px; border-radius: 4px; font-size: 0.8rem;">config/release_notes.php</code>
        {{ __('dosyasına ekleyip Git ile sunucuya çekerek otomatik aktarabilirsiniz. İki yöntem birbirini asla ezmez; kullanıcılar diledikleri zaman üst çubuktaki') }}
        <strong>✨</strong>
        {{ __('butonundan tüm sürüm geçmişine göz atabilir.') }}
    </div>

    @if (empty($notes))
        <div class="card" style="background: var(--surface-color); border: 1px dashed var(--border-color); border-radius: 12px; padding: 48px 24px; text-align: center;">
            <i data-lucide="sparkles" style="width: 44px; height: 44px; color: #94a3b8; margin-bottom: 10px;"></i>
            <h3 style="margin: 0 0 6px 0; color: var(--text-color);">{{ __('Henüz Sürüm Duyurusu Oluşturulmamış') }}</h3>
            <p style="margin: 0 0 18px 0; color: var(--text-muted); font-size: 0.9rem;">
                {{ __('Yeni özelliklerinizi maddeler halinde ve kısayol butonlarıyla paylaşarak kullanıcı adaptasyonunu artırın.') }}
            </p>
            <button type="button" class="btn btn-primary" onclick="openReleaseNoteModal(null)" style="font-weight: 700;">
                + {{ __('İlk Duyuruyu Oluştur') }}
            </button>
        </div>
    @else
        <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(min(440px, 100%), 1fr)); gap: 18px;">
            @foreach ($notes as $note)
                @php
                    $isActive = !empty($note['is_active']);
                    $showPopup = !empty($note['show_popup']);
                    $targetRoleIds = array_map('intval', (array) ($note['target_role_ids'] ?? []));
                    $items = (array) ($note['items'] ?? []);
                    $pubDisplay = (string) ($note['published_at'] ?? '');
                    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $pubDisplay)) {
                        $pubDisplay = \Carbon\Carbon::parse($pubDisplay)->format('d.m.Y');
                    }
                @endphp
                <div class="card" style="background: var(--surface-color); border: 1px solid var(--border-color); border-top: 4px solid {{ $isActive ? '#7c3aed' : '#94a3b8' }}; border-radius: 12px; padding: 18px 20px; opacity: {{ $isActive ? '1' : '0.7' }}; display: flex; flex-direction: column; justify-content: space-between; gap: 14px;">
                    <div>
                        <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap; margin-bottom: 8px;">
                            <div style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap;">
                                <span style="background: #ede9fe; color: #5b21b6; border: 1px solid #ddd6fe; font-weight: 800; font-size: 0.74rem; padding: 2px 9px; border-radius: 999px;">
                                    {{ $note['version'] }}
                                </span>
                                @if ($isActive)
                                    <span style="background: #dcfce7; color: #166534; font-weight: 700; font-size: 0.7rem; padding: 2px 8px; border-radius: 999px;">{{ __('YAYINDA') }}</span>
                                @else
                                    <span style="background: #f1f5f9; color: #64748b; font-weight: 700; font-size: 0.7rem; padding: 2px 8px; border-radius: 999px;">{{ __('TASLAK') }}</span>
                                @endif
                                @if ($showPopup)
                                    <span style="background: #eff6ff; color: #1d4ed8; font-weight: 700; font-size: 0.7rem; padding: 2px 8px; border-radius: 999px;">
                                        🔔 {{ __('Otomatik Pop-up') }}
                                    </span>
                                @else
                                    <span style="background: #f8fafc; color: #475569; border: 1px solid #e2e8f0; font-weight: 600; font-size: 0.7rem; padding: 2px 8px; border-radius: 999px;">
                                        {{ __('Yalnızca Üst Menü') }}
                                    </span>
                                @endif
                                @if (($note['source'] ?? 'admin') === 'git')
                                    <span style="background: #f0fdf4; color: #15803d; border: 1px solid #bbf7d0; font-weight: 700; font-size: 0.68rem; padding: 2px 7px; border-radius: 999px;" title="{{ __('config/release_notes.php dosyasından otomatik aktarıldı') }}">
                                        Git
                                    </span>
                                @else
                                    <span style="background: #f8fafc; color: #475569; border: 1px solid #cbd5e1; font-weight: 700; font-size: 0.68rem; padding: 2px 7px; border-radius: 999px;" title="{{ __('Admin Panel üzerinden oluşturuldu') }}">
                                        Admin Panel
                                    </span>
                                @endif
                            </div>
                            <span style="font-size: 0.76rem; color: var(--text-muted); font-weight: 600;">
                                📅 {{ $pubDisplay }}
                            </span>
                        </div>

                        <h3 style="margin: 4px 0 4px 0; font-size: 1.05rem; color: var(--text-color);">{{ $note['title'] }}</h3>
                        @if (!empty($note['summary']))
                            <p style="margin: 0 0 12px 0; font-size: 0.82rem; color: var(--text-muted); line-height: 1.48;">{{ $note['summary'] }}</p>
                        @endif

                        {{-- Hedef Roller --}}
                        <div style="margin-bottom: 12px; font-size: 0.75rem;">
                            @if (empty($targetRoleIds))
                                <span style="display: inline-flex; align-items: center; gap: 5px; background: #eff6ff; color: #1d4ed8; padding: 3px 9px; border-radius: 6px; font-weight: 600;">
                                    🌐 {{ __('Tüm Kullanıcılar') }}
                                </span>
                            @else
                                <span style="font-weight: 700; color: var(--text-muted); margin-right: 4px;">{{ __('Hedef Roller:') }}</span>
                                @foreach ($targetRoleIds as $rid)
                                    <span style="display: inline-block; background: #f1f5f9; border: 1px solid #cbd5e1; color: #334155; padding: 2px 7px; border-radius: 6px; margin: 2px 3px 0 0; font-size: 0.72rem; font-weight: 600;">
                                        {{ $roleMap[$rid] ?? ('Rol #' . $rid) }}
                                    </span>
                                @endforeach
                            @endif
                        </div>

                        {{-- Yenilik Maddeleri --}}
                        <div style="display: flex; flex-direction: column; gap: 8px; background: var(--bg-color); border: 1px solid var(--border-color); border-radius: 9px; padding: 10px 12px;">
                            @foreach ($items as $it)
                                @php
                                    $bKey = (string) ($it['badge'] ?? 'new');
                                    $bm = $badgeMeta[$bKey] ?? $badgeMeta['new'];
                                @endphp
                                <div style="display: flex; flex-direction: column; gap: 3px; {{ !$loop->last ? 'padding-bottom: 8px; border-bottom: 1px dashed var(--border-color);' : '' }}">
                                    <div style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap;">
                                        <span style="font-size: 0.66rem; font-weight: 800; padding: 1px 7px; border-radius: 999px; background: {{ $bm['bg'] }}; color: {{ $bm['color'] }}; border: 1px solid {{ $bm['border'] }};">
                                            {{ $bm['label'] }}
                                        </span>
                                        <strong style="font-size: 0.84rem; color: var(--text-color);">{{ $it['title'] ?? '' }}</strong>
                                    </div>
                                    @if (!empty($it['description']))
                                        <div style="font-size: 0.78rem; color: var(--text-muted); line-height: 1.45;">
                                            {{ $it['description'] }}
                                        </div>
                                    @endif
                                    @if (!empty($it['action_url']))
                                        <div style="font-size: 0.73rem; color: #2563eb; font-weight: 600; margin-top: 2px;">
                                            🔗 {{ !empty($it['action_label']) ? $it['action_label'] : __('Hemen Dene') }}
                                            <span style="color: var(--text-muted); font-weight: 400;">({{ $it['action_url'] }})</span>
                                        </div>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>

                    {{-- Alt İşlem Çubuğu --}}
                    <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap; padding-top: 10px; border-top: 1px solid var(--border-color);">
                        <span style="font-size: 0.73rem; color: var(--text-muted);">
                            {{ count($items) }} {{ __('madde') }}
                            @if (!empty($note['updated_at']))
                                · {{ __('Güncelleme:') }} {{ $note['updated_at'] }}
                            @endif
                        </span>
                        <div style="display: flex; gap: 6px; flex-wrap: wrap;">
                            <button type="button" class="btn btn-sm btn-outline-primary"
                                onclick="openReleaseNoteModal(@json($note['id']))"
                                style="display: inline-flex; align-items: center; gap: 5px; font-weight: 600;">
                                <i data-lucide="edit-3" style="width: 14px;"></i> {{ __('Düzenle') }}
                            </button>

                            <form action="{{ route('admin.release-notes.toggle', $note['id']) }}" method="POST" style="margin: 0;">
                                @csrf
                                @method('PATCH')
                                <button type="submit" class="btn btn-sm btn-outline-secondary"
                                    style="display: inline-flex; align-items: center; gap: 5px; font-weight: 600;">
                                    <i data-lucide="{{ $isActive ? 'eye-off' : 'send' }}" style="width: 14px;"></i>
                                    {{ $isActive ? __('Taslağa Al') : __('Yayınla') }}
                                </button>
                            </form>

                            <form action="{{ route('admin.release-notes.destroy', $note['id']) }}" method="POST" style="margin: 0;"
                                data-dms-confirm-title="{{ __('Duyuruyu Sil') }}"
                                data-dms-confirm="{{ $note['version'] }} ({{ $note['title'] }}) sürüm duyurusunu kalıcı olarak silmek istediğinize emin misiniz?">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-sm btn-outline-danger"
                                    style="display: inline-flex; align-items: center; gap: 5px; font-weight: 600;">
                                    <i data-lucide="trash-2" style="width: 14px;"></i> {{ __('Sil') }}
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    {{-- EKLE / DÜZENLE MODALI --}}
    <div id="releaseNoteModal"
        style="display: none; position: fixed; inset: 0; background: rgba(15, 23, 42, 0.62); z-index: 10045; justify-content: center; align-items: center; padding: 18px; backdrop-filter: blur(3px);"
        onclick="if (event.target === this) closeReleaseNoteModal();">
        <div style="background: var(--surface-color); border-radius: 14px; width: 100%; max-width: 820px; max-height: 92vh; display: flex; flex-direction: column; overflow: hidden; box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.35); border: 1px solid var(--border-color);">
            <div style="padding: 16px 22px; background: linear-gradient(135deg, #4f46e5 0%, #7c3aed 100%); color: #fff; display: flex; align-items: center; justify-content: space-between; gap: 12px;">
                <h3 id="rnModalTitle" style="margin: 0; font-size: 1.08rem; display: flex; align-items: center; gap: 8px; color: #fff;">
                    <i data-lucide="sparkles" style="width: 19px;"></i>
                    <span>{{ __('Yeni Sürüm Duyurusu Oluştur') }}</span>
                </h3>
                <button type="button" onclick="closeReleaseNoteModal()"
                    style="background: rgba(255,255,255,0.16); border: none; color: #fff; width: 32px; height: 32px; border-radius: 8px; font-size: 1.3rem; cursor: pointer; line-height: 1;">&times;</button>
            </div>

            <form id="releaseNoteForm" method="POST" action="{{ $rnBaseUrl }}" style="display: flex; flex-direction: column; overflow: hidden; flex: 1;">
                @csrf
                <input type="hidden" name="_method" id="rnMethodInput" value="POST">
                <input type="hidden" name="items_json" id="rnItemsJson" value="[]">

                <div style="padding: 20px 22px; overflow-y: auto; flex: 1; display: flex; flex-direction: column; gap: 16px;">
                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 14px;">
                        <div>
                            <label class="form-label" style="font-weight: 700; font-size: 0.84rem; display: block; margin-bottom: 5px;">
                                {{ __('Sürüm Kodu') }} <span style="color: #dc2626;">*</span>
                            </label>
                            <input type="text" name="version" id="rnVersion" class="form-control" required maxlength="30" placeholder="{{ __('Örn: v2.6') }}">
                        </div>
                        <div>
                            <label class="form-label" style="font-weight: 700; font-size: 0.84rem; display: block; margin-bottom: 5px;">
                                {{ __('Yayın Tarihi') }} <span style="color: #dc2626;">*</span>
                            </label>
                            <input type="date" name="published_at" id="rnPublishedAt" class="form-control" required value="{{ $todayIso }}">
                        </div>
                    </div>

                    <div>
                        <label class="form-label" style="font-weight: 700; font-size: 0.84rem; display: block; margin-bottom: 5px;">
                            {{ __('Duyuru Başlığı') }} <span style="color: #dc2626;">*</span>
                        </label>
                        <input type="text" name="title" id="rnTitle" class="form-control" required maxlength="160"
                            placeholder="{{ __('Örn: Toplu Belge İşlemleri ve Yeni Onay Kısayolları') }}">
                    </div>

                    <div>
                        <label class="form-label" style="font-weight: 700; font-size: 0.84rem; display: block; margin-bottom: 5px;">
                            {{ __('Kısa Özet (Opsiyonel)') }}
                        </label>
                        <textarea name="summary" id="rnSummary" class="form-control" rows="2" maxlength="400"
                            placeholder="{{ __('Bu güncellemenin kullanıcılara ne kazandırdığını 1 cümle ile özetleyin...') }}"></textarea>
                    </div>

                    {{-- Yayın & Pop-up Seçenekleri --}}
                    <div style="display: flex; gap: 18px; flex-wrap: wrap; background: var(--bg-color); border: 1px solid var(--border-color); border-radius: 10px; padding: 12px 14px;">
                        <label style="display: inline-flex; align-items: center; gap: 8px; cursor: pointer; font-size: 0.86rem; font-weight: 600;">
                            <input type="checkbox" name="is_active" id="rnIsActive" value="1" checked style="width: 17px; height: 17px;">
                            <span>{{ __('Yayında (Kullanıcılar görebilsin)') }}</span>
                        </label>
                        <label style="display: inline-flex; align-items: center; gap: 8px; cursor: pointer; font-size: 0.86rem; font-weight: 600;">
                            <input type="checkbox" name="show_popup" id="rnShowPopup" value="1" checked style="width: 17px; height: 17px;">
                            <span>{{ __('İlk girişte otomatik pop-up olarak aç') }}</span>
                        </label>
                    </div>

                    {{-- Dinamik Hedef Roller --}}
                    <div>
                        <label class="form-label" style="font-weight: 700; font-size: 0.84rem; display: block; margin-bottom: 6px;">
                            {{ __('Hedef Roller') }}
                            <span style="font-weight: 400; color: var(--text-muted); font-size: 0.78rem;">
                                ({{ __('Hiçbiri seçilmezse tüm kullanıcılara gösterilir') }})
                            </span>
                        </label>
                        <div style="display: flex; flex-wrap: wrap; gap: 8px; background: var(--bg-color); border: 1px solid var(--border-color); border-radius: 10px; padding: 10px 12px;">
                            @foreach ($roles as $role)
                                <label style="display: inline-flex; align-items: center; gap: 6px; padding: 4px 10px; border-radius: 999px; background: var(--surface-color); border: 1px solid var(--border-color); cursor: pointer; font-size: 0.8rem; font-weight: 600;">
                                    <input type="checkbox" class="rn-role-checkbox" name="target_role_ids[]" value="{{ $role->id }}">
                                    <span>{{ $role->name }}</span>
                                </label>
                            @endforeach
                        </div>
                    </div>

                    {{-- Yenilik Maddeleri Oluşturucu --}}
                    <div>
                        <div style="display: flex; align-items: center; justify-content: space-between; gap: 10px; margin-bottom: 8px;">
                            <label class="form-label" style="font-weight: 700; font-size: 0.86rem; margin: 0;">
                                {{ __('Yenilik Maddeleri') }} <span style="color: #dc2626;">*</span>
                            </label>
                            <button type="button" class="btn btn-sm btn-outline-primary" onclick="addReleaseNoteItemRow()"
                                style="display: inline-flex; align-items: center; gap: 5px; font-weight: 700;">
                                <i data-lucide="plus" style="width: 14px;"></i> {{ __('Madde Ekle') }}
                            </button>
                        </div>
                        <div id="rnItemsContainer" style="display: flex; flex-direction: column; gap: 10px;"></div>
                    </div>
                </div>

                <div style="padding: 14px 22px; background: var(--bg-color); border-top: 1px solid var(--border-color); display: flex; align-items: center; justify-content: flex-end; gap: 10px;">
                    <button type="button" class="btn btn-outline-secondary" onclick="closeReleaseNoteModal()">{{ __('Vazgeç') }}</button>
                    <button type="submit" class="btn btn-primary" style="font-weight: 700; display: inline-flex; align-items: center; gap: 6px;">
                        <i data-lucide="save" style="width: 16px;"></i> {{ __('Duyuruyu Kaydet') }}
                    </button>
                </div>
            </form>
        </div>
    </div>

    <datalist id="dmsRouteSuggestions">
        <option value="/documents">{{ __('Tüm Belgeler') }}</option>
        <option value="/documents/create">{{ __('Yeni Belge Yükle') }}</option>
        <option value="/documents/master-list">{{ __('ISO 10013 Ana Liste') }}</option>
        <option value="/documents/calendar">{{ __('Belge ve Sözleşme Takvimi') }}</option>
        <option value="/folders">{{ __('Klasörler') }}</option>
        <option value="/tasks">{{ __('Süreç Panosu') }}</option>
        <option value="/profile/delegations">{{ __('Vekalet Yönetimi') }}</option>
        <option value="/analytics">{{ __('Sistem Analitiği') }}</option>
        <option value="/admin/approval-templates">{{ __('Onay Akışı Şablonları') }}</option>
        <option value="/admin/iso-standards">{{ __('ISO Standartları & Kurallar') }}</option>
    </datalist>

    @push('scripts')
        <script>
            (function () {
                const NOTES_DATA = @json($notesForJs);
                const BASE_URL = @json($rnBaseUrl);
                const TODAY_ISO = @json($todayIso);

                function escAttr(str) {
                    return String(str ?? '')
                        .replace(/&/g, '&amp;')
                        .replace(/"/g, '&quot;')
                        .replace(/</g, '&lt;')
                        .replace(/>/g, '&gt;');
                }

                window.addReleaseNoteItemRow = function (item = null) {
                    const container = document.getElementById('rnItemsContainer');
                    if (!container) return;

                    const badge = (item && item.badge) ? item.badge : 'new';
                    const title = (item && item.title) ? item.title : '';
                    const desc = (item && item.description) ? item.description : '';
                    const actLabel = (item && item.action_label) ? item.action_label : '';
                    const actUrl = (item && item.action_url) ? item.action_url : '';

                    const row = document.createElement('div');
                    row.className = 'rn-item-row';
                    row.style.cssText = 'background: var(--bg-color); border: 1px solid var(--border-color); border-radius: 10px; padding: 12px; display: flex; flex-direction: column; gap: 8px;';

                    row.innerHTML = `
                        <div style="display: flex; gap: 8px; flex-wrap: wrap; align-items: center;">
                            <select class="form-control rn-item-badge" style="width: 140px; font-weight: 700; font-size: 0.82rem;">
                                <option value="new" ${badge === 'new' ? 'selected' : ''}>✨ Yeni</option>
                                <option value="improved" ${badge === 'improved' ? 'selected' : ''}>⚡ İyileştirme</option>
                                <option value="fix" ${badge === 'fix' ? 'selected' : ''}>🔧 Düzeltme</option>
                                <option value="security" ${badge === 'security' ? 'selected' : ''}>🛡️ Güvenlik</option>
                            </select>
                            <input type="text" class="form-control rn-item-title" style="flex: 1; min-width: 200px; font-weight: 600;"
                                placeholder="Madde başlığı (Örn: Toplu Belge Bilgilendirme)" value="${escAttr(title)}" required>
                            <button type="button" class="btn btn-sm btn-outline-danger rn-remove-item-btn" title="Maddeyi Kaldır"
                                style="padding: 6px 10px;">&times;</button>
                        </div>
                        <textarea class="form-control rn-item-desc" rows="2" placeholder="Kısa ve anlaşılır açıklama...">${escAttr(desc)}</textarea>
                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 8px;">
                            <input type="text" class="form-control rn-item-action-label" style="font-size: 0.82rem;"
                                placeholder="Kısayol buton metni (Opsiyonel, örn: Hemen Dene)" value="${escAttr(actLabel)}">
                            <input type="text" class="form-control rn-item-action-url" list="dmsRouteSuggestions" style="font-size: 0.82rem;"
                                placeholder="Kısayol adresi (Opsiyonel, örn: /documents)" value="${escAttr(actUrl)}">
                        </div>
                    `;

                    row.querySelector('.rn-remove-item-btn').addEventListener('click', function () {
                        if (container.querySelectorAll('.rn-item-row').length <= 1) {
                            if (window.DmsToast) window.DmsToast('Duyuruda en az 1 yenilik maddesi bulunmalıdır.', 'warning');
                            return;
                        }
                        row.remove();
                    });

                    container.appendChild(row);
                };

                window.openReleaseNoteModal = function (noteId) {
                    const modal = document.getElementById('releaseNoteModal');
                    const form = document.getElementById('releaseNoteForm');
                    const methodInput = document.getElementById('rnMethodInput');
                    const titleEl = document.getElementById('rnModalTitle').querySelector('span');
                    const container = document.getElementById('rnItemsContainer');
                    const roleBoxes = document.querySelectorAll('.rn-role-checkbox');

                    const note = noteId ? NOTES_DATA.find(n => n.id === noteId) : null;

                    container.innerHTML = '';
                    roleBoxes.forEach(cb => cb.checked = false);

                    if (note) {
                        titleEl.textContent = 'Sürüm Duyurusunu Düzenle (' + note.version + ')';
                        form.action = BASE_URL + '/' + encodeURIComponent(note.id);
                        methodInput.value = 'PUT';

                        document.getElementById('rnVersion').value = note.version || '';
                        document.getElementById('rnPublishedAt').value = note.published_at || TODAY_ISO;
                        document.getElementById('rnTitle').value = note.title || '';
                        document.getElementById('rnSummary').value = note.summary || '';
                        document.getElementById('rnIsActive').checked = !!note.is_active;
                        document.getElementById('rnShowPopup').checked = !!note.show_popup;

                        const targets = (note.target_role_ids || []).map(Number);
                        roleBoxes.forEach(cb => {
                            if (targets.includes(Number(cb.value))) cb.checked = true;
                        });

                        const items = Array.isArray(note.items) && note.items.length ? note.items : [null];
                        items.forEach(it => window.addReleaseNoteItemRow(it));
                    } else {
                        titleEl.textContent = 'Yeni Sürüm Duyurusu Oluştur';
                        form.action = BASE_URL;
                        methodInput.value = 'POST';

                        document.getElementById('rnVersion').value = '';
                        document.getElementById('rnPublishedAt').value = TODAY_ISO;
                        document.getElementById('rnTitle').value = '';
                        document.getElementById('rnSummary').value = '';
                        document.getElementById('rnIsActive').checked = true;
                        document.getElementById('rnShowPopup').checked = true;

                        window.addReleaseNoteItemRow(null);
                    }

                    modal.style.display = 'flex';
                    if (window.lucide) window.lucide.createIcons();
                };

                window.closeReleaseNoteModal = function () {
                    const modal = document.getElementById('releaseNoteModal');
                    if (modal) modal.style.display = 'none';
                };

                const form = document.getElementById('releaseNoteForm');
                if (form) {
                    form.addEventListener('submit', function (e) {
                        const rows = document.querySelectorAll('#rnItemsContainer .rn-item-row');
                        const items = [];
                        rows.forEach(row => {
                            const title = row.querySelector('.rn-item-title').value.trim();
                            if (!title) return;
                            items.push({
                                badge: row.querySelector('.rn-item-badge').value,
                                title: title,
                                description: row.querySelector('.rn-item-desc').value.trim(),
                                action_label: row.querySelector('.rn-item-action-label').value.trim(),
                                action_url: row.querySelector('.rn-item-action-url').value.trim(),
                            });
                        });

                        if (items.length === 0) {
                            e.preventDefault();
                            if (window.DmsToast) {
                                window.DmsToast('Lütfen en az 1 yenilik maddesi doldurun.', 'error');
                            } else {
                                alert('Lütfen en az 1 yenilik maddesi doldurun.');
                            }
                            return;
                        }

                        document.getElementById('rnItemsJson').value = JSON.stringify(items);
                    });
                }

                document.addEventListener('keydown', function (e) {
                    if (e.key === 'Escape') closeReleaseNoteModal();
                });
            })();
        </script>
    @endpush
@endsection
