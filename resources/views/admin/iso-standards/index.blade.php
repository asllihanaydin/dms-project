@extends('layouts.app')

@section('content')
    <div class="page-header flex-between" style="margin-bottom: 24px; flex-wrap: wrap; gap: 14px;">
        <div>
            <h1 class="page-title" style="display: flex; align-items: center; gap: 10px;">
                <i data-lucide="award" style="width: 26px; color: var(--primary-color);"></i>
                {{ __('Dinamik ISO Standartları & Kural Motoru') }}
            </h1>
            <p class="text-muted" style="margin: 4px 0 0 0;">
                {{ __('Hangi ISO standardının hangi departman, klasör, belge türü veya gizlilik sınıfında otomatik denetleneceğini kod yazmadan yönetin.') }}
            </p>
        </div>
        <div style="display: flex; gap: 10px; flex-wrap: wrap;">
            <form action="{{ route('admin.iso-standards.reset') }}" method="POST" style="margin: 0;"
                onsubmit="return confirm('{{ __('Varsayılan ISO standartları ve mevcut departman önerileri yeniden yüklenecektir. Özel düzenlemeleriniz sıfırlanır. Devam etmek istiyor musunuz?') }}');">
                @csrf
                <button type="submit" class="btn btn-outline-secondary" style="display: inline-flex; align-items: center; gap: 6px;">
                    <i data-lucide="rotate-ccw" style="width: 16px;"></i> {{ __('Varsayılan Önerileri Yenile') }}
                </button>
            </form>
            <button type="button" class="btn btn-primary" onclick="openIsoStandardModal(null)"
                style="display: inline-flex; align-items: center; gap: 6px; font-weight: 700;">
                <i data-lucide="plus-circle" style="width: 17px;"></i> {{ __('Yeni ISO Standardı Ekle') }}
            </button>
        </div>
    </div>

    @if (session('success'))
        <div class="alert alert-success mb-20" style="background: #dcfce7; color: #166534; border: 1px solid #bbf7d0; padding: 14px 18px; border-radius: 8px; margin-bottom: 18px;">
            <strong>{{ __('Başarılı:') }}</strong> {{ session('success') }}
        </div>
    @endif
    @if (session('error'))
        <div class="alert alert-danger mb-20" style="background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; padding: 14px 18px; border-radius: 8px; margin-bottom: 18px;">
            <strong>{{ __('Hata:') }}</strong> {{ session('error') }}
        </div>
    @endif
    @if ($errors->any())
        <div class="alert alert-danger mb-20" style="background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; padding: 14px 18px; border-radius: 8px; margin-bottom: 18px;">
            <ul style="margin: 0; padding-left: 18px;">
                @foreach ($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div style="background: #eff6ff; border: 1px solid #bfdbfe; border-left: 4px solid #2563eb; border-radius: 10px; padding: 14px 18px; margin-bottom: 22px; font-size: 0.85rem; color: #1e3a8a; line-height: 1.55;">
        <strong>{{ __('Nasıl Çalışır?') }}</strong>
        {{ __('Herhangi bir belgede "ISO Uyumluluğunu Kontrol Et" butonuna basıldığında sistem önce çekirdek ISO 10013:2021 maddelerini, ardından o belgenin departmanına, klasörüne (alt klasörler dahil), belge türüne, gizlilik seviyesine veya belgeye özel manuel seçimine eşleşen tüm aktif ISO standartlarını otomatik olarak tek raporda denetler. Yeni bir departman açıldığında buradan tek tıkla ilgili standarda ekleyebilirsiniz.') }}
    </div>

    <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(430px, 1fr)); gap: 18px;">
        @foreach ($standards as $std)
            @php
                $isCore = !empty($std['is_core']);
                $isActive = !empty($std['is_active']);
                $badgeColor = $std['badge_color'] ?? '#1d4ed8';
                $deptIds = (array) ($std['department_ids'] ?? []);
                $folderIds = (array) ($std['folder_ids'] ?? []);
                $typeIds = (array) ($std['document_type_ids'] ?? []);
                $privs = (array) ($std['privacy_levels'] ?? []);
                $rules = (array) ($std['rules'] ?? []);
            @endphp
            <div class="card" style="background: var(--surface-color); border: 1px solid var(--border-color); border-top: 4px solid {{ $badgeColor }}; border-radius: 12px; padding: 18px 20px; opacity: {{ $isActive ? '1' : '0.68' }}; display: flex; flex-direction: column; justify-content: space-between; gap: 14px;">
                <div>
                    <div style="display: flex; align-items: flex-start; justify-content: space-between; gap: 10px; margin-bottom: 8px;">
                        <div>
                            <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                                <span style="background: {{ $badgeColor }}; color: #fff; font-weight: 800; font-size: 0.78rem; padding: 3px 10px; border-radius: 999px;">
                                    {{ $std['code'] }}
                                </span>
                                @if ($isCore)
                                    <span style="background: #dbeafe; color: #1e40af; font-weight: 700; font-size: 0.7rem; padding: 2px 8px; border-radius: 999px;">
                                        {{ __('ÇEKİRDEK (ZORUNLU)') }}
                                    </span>
                                @elseif ($isActive)
                                    <span style="background: #dcfce7; color: #166534; font-weight: 700; font-size: 0.7rem; padding: 2px 8px; border-radius: 999px;">
                                        {{ __('AKTİF') }}
                                    </span>
                                @else
                                    <span style="background: #f1f5f9; color: #64748b; font-weight: 700; font-size: 0.7rem; padding: 2px 8px; border-radius: 999px;">
                                        {{ __('PASİF') }}
                                    </span>
                                @endif
                            </div>
                            <h3 style="margin: 8px 0 4px 0; font-size: 1.02rem; color: var(--text-color);">
                                {{ $std['name'] }}
                            </h3>
                            @if (!empty($std['description']))
                                <p style="margin: 0; font-size: 0.8rem; color: var(--text-muted); line-height: 1.45;">
                                    {{ $std['description'] }}
                                </p>
                            @endif
                        </div>
                    </div>

                    {{-- Kapsam Özeti --}}
                    <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 10px 12px; font-size: 0.78rem; margin-top: 10px;">
                        <div style="font-weight: 700; color: #334155; margin-bottom: 6px; display: flex; align-items: center; gap: 5px;">
                            <i data-lucide="target" style="width: 13px;"></i> {{ __('Otomatik Tetikleme Kapsamı') }}
                        </div>

                        @if (!empty($std['applies_globally']) || $isCore)
                            <span style="display: inline-block; background: #dbeafe; color: #1e40af; padding: 2px 8px; border-radius: 6px; font-weight: 600; margin: 2px 4px 2px 0;">
                                🌐 {{ __('Tüm Belgeler (Global)') }}
                            </span>
                        @endif

                        @if (!empty($deptIds))
                            <div style="margin-top: 4px; color: #475569;">
                                <strong>{{ __('Departmanlar') }} ({{ count($deptIds) }}):</strong>
                                @foreach (array_slice($deptIds, 0, 5) as $dId)
                                    <span style="display: inline-block; background: #fff; border: 1px solid #cbd5e1; padding: 1px 7px; border-radius: 5px; margin: 2px 2px 0 0; font-size: 0.72rem;">
                                        {{ $departmentMap[$dId] ?? ('#' . $dId) }}
                                    </span>
                                @endforeach
                                @if (count($deptIds) > 5)
                                    <span style="font-size: 0.72rem; color: #64748b; font-weight: 600;">+{{ count($deptIds) - 5 }} {{ __('diğer') }}</span>
                                @endif
                            </div>
                        @endif

                        @if (!empty($folderIds))
                            <div style="margin-top: 4px; color: #475569;">
                                <strong>{{ __('Klasörler') }} ({{ count($folderIds) }}):</strong>
                                @foreach (array_slice($folderIds, 0, 3) as $fId)
                                    <span style="display: inline-block; background: #fff; border: 1px solid #cbd5e1; padding: 1px 7px; border-radius: 5px; margin: 2px 2px 0 0; font-size: 0.72rem;">
                                        📁 {{ trim((string) ($folderMap[$fId] ?? ('#' . $fId))) }}
                                    </span>
                                @endforeach
                                @if (count($folderIds) > 3)
                                    <span style="font-size: 0.72rem; color: #64748b;">+{{ count($folderIds) - 3 }}</span>
                                @endif
                            </div>
                        @endif

                        @if (!empty($typeIds))
                            <div style="margin-top: 4px; color: #475569;">
                                <strong>{{ __('Belge Türleri') }}:</strong>
                                @foreach ($typeIds as $tId)
                                    <span style="display: inline-block; background: #fff; border: 1px solid #cbd5e1; padding: 1px 7px; border-radius: 5px; margin: 2px 2px 0 0; font-size: 0.72rem;">
                                        {{ $docTypeMap[$tId] ?? ('#' . $tId) }}
                                    </span>
                                @endforeach
                            </div>
                        @endif

                        @if (!empty($privs))
                            <div style="margin-top: 4px; color: #475569;">
                                <strong>{{ __('Gizlilik Sınıfları') }}:</strong>
                                @foreach ($privs as $pKey)
                                    <span style="display: inline-block; background: #fef3c7; color: #92400e; border: 1px solid #fde68a; padding: 1px 7px; border-radius: 5px; margin: 2px 2px 0 0; font-size: 0.72rem; font-weight: 600;">
                                        🔒 {{ $privacyLevels[$pKey] ?? $pKey }}
                                    </span>
                                @endforeach
                            </div>
                        @endif

                        @if (empty($std['applies_globally']) && !$isCore && empty($deptIds) && empty($folderIds) && empty($typeIds) && empty($privs))
                            <span style="color: #94a3b8; font-style: italic;">{{ __('Yalnızca belgelere manuel eklendiğinde çalışır.') }}</span>
                        @endif
                    </div>

                    {{-- Kurallar Özeti --}}
                    <div style="margin-top: 10px; font-size: 0.78rem;">
                        @if ($isCore)
                            <div style="color: #1e40af; font-weight: 600;">
                                ✓ {{ __('12 yerleşik çekirdek kontrol (8 üst veri + 4 fiziksel dosya/antet/metin analizi)') }}
                            </div>
                        @else
                            <div style="font-weight: 700; color: #334155; margin-bottom: 4px;">
                                {{ __('Denetim Kuralları') }} ({{ count($rules) }})
                            </div>
                            @if (!empty($rules))
                                <ul style="margin: 0; padding-left: 16px; color: #475569; line-height: 1.5;">
                                    @foreach ($rules as $r)
                                        <li>
                                            <strong style="color: #1d4ed8;">{{ $r['clause'] ?? '' }}</strong>
                                            {{ $r['label'] ?? '' }}
                                            @if (($r['severity'] ?? 'warn') === 'fail')
                                                <span style="color: #dc2626; font-weight: 700; font-size: 0.7rem;">[{{ __('Kritik') }}]</span>
                                            @endif
                                        </li>
                                    @endforeach
                                </ul>
                            @else
                                <span style="color: #94a3b8; font-style: italic;">{{ __('Henüz kural eklenmemiş — "Düzenle" ile kural ekleyebilirsiniz.') }}</span>
                            @endif
                        @endif
                    </div>
                </div>

                {{-- Kart Aksiyonları --}}
                <div style="display: flex; justify-content: flex-end; gap: 8px; border-top: 1px solid #f1f5f9; padding-top: 12px; flex-wrap: wrap;">
                    @if (!$isCore)
                        <button type="button" class="btn btn-sm btn-outline-primary"
                            onclick='openIsoStandardModal(@json($std))'
                            style="display: inline-flex; align-items: center; gap: 5px;">
                            <i data-lucide="sliders-horizontal" style="width: 14px;"></i> {{ __('Kapsam & Kuralları Düzenle') }}
                        </button>
                        <form action="{{ route('admin.iso-standards.toggle', $std['id']) }}" method="POST" style="margin: 0;">
                            @csrf
                            @method('PATCH')
                            <button type="submit" class="btn btn-sm {{ $isActive ? 'btn-outline-secondary' : 'btn-success' }}">
                                {{ $isActive ? __('Pasife Al') : __('Aktif Et') }}
                            </button>
                        </form>
                        <form action="{{ route('admin.iso-standards.destroy', $std['id']) }}" method="POST" style="margin: 0;"
                            onsubmit="return confirm('{{ __('Bu ISO standardını katalogdan silmek istediğinize emin misiniz?') }}');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-sm btn-outline-danger">{{ __('Sil') }}</button>
                        </form>
                    @else
                        <span style="font-size: 0.76rem; color: #64748b; align-self: center;">
                            {{ __('ISO 10013 çekirdek motoru tüm belgelerde otomatik aktiftir.') }}
                        </span>
                    @endif
                </div>
            </div>
        @endforeach
    </div>

    {{-- OLUŞTURMA / DÜZENLEME MODALI --}}
    <div id="isoStandardModal"
        style="display: none; position: fixed; inset: 0; background: rgba(15, 23, 42, 0.65); z-index: 10050; justify-content: center; align-items: center; padding: 18px; backdrop-filter: blur(3px);"
        onclick="if (event.target === this) this.style.display='none';">
        <div style="background: #fff; border-radius: 14px; width: 100%; max-width: 960px; max-height: 92vh; display: flex; flex-direction: column; overflow: hidden; box-shadow: 0 25px 60px rgba(0,0,0,0.3);">
            <div style="padding: 16px 22px; background: linear-gradient(135deg, #1e3a8a, #2563eb); color: #fff; display: flex; align-items: center; justify-content: space-between;">
                <div style="font-weight: 800; font-size: 1.05rem;" id="isoModalTitle">
                    {{ __('Yeni ISO Standardı Ekle') }}
                </div>
                <button type="button" onclick="document.getElementById('isoStandardModal').style.display='none'"
                    style="background: rgba(255,255,255,0.18); border: none; color: #fff; width: 32px; height: 32px; border-radius: 8px; font-size: 1.3rem; cursor: pointer;">&times;</button>
            </div>

            <form id="isoStandardForm" method="POST" action="{{ route('admin.iso-standards.store') }}"
                style="display: flex; flex-direction: column; overflow: hidden; flex: 1;"
                onsubmit="serializeIsoRulesBeforeSubmit()">
                @csrf
                <input type="hidden" name="_method" id="isoFormMethod" value="POST">
                <input type="hidden" name="rules_json" id="isoRulesJsonInput" value="[]">

                <div style="padding: 20px 24px; overflow-y: auto; flex: 1; background: #f8fafc;">
                    {{-- 1. Temel Kimlik --}}
                    <div style="background: #fff; border: 1px solid #e2e8f0; border-radius: 10px; padding: 16px; margin-bottom: 16px;">
                        <div style="font-weight: 800; font-size: 0.88rem; color: #1e3a8a; margin-bottom: 12px;">
                            1. {{ __('Standart Kimliği') }}
                        </div>
                        <div style="display: grid; grid-template-columns: 1fr 2fr 100px; gap: 12px; margin-bottom: 12px;">
                            <div>
                                <label style="display: block; font-size: 0.78rem; font-weight: 700; margin-bottom: 4px;">{{ __('Standart Kodu *') }}</label>
                                <input type="text" name="code" id="isoFieldCode" class="form-control" placeholder="Örn: IATF 16949:2016" required>
                            </div>
                            <div>
                                <label style="display: block; font-size: 0.78rem; font-weight: 700; margin-bottom: 4px;">{{ __('Standart Adı *') }}</label>
                                <input type="text" name="name" id="isoFieldName" class="form-control" placeholder="Örn: Otomotiv Kalite Yönetim Sistemi" required>
                            </div>
                            <div>
                                <label style="display: block; font-size: 0.78rem; font-weight: 700; margin-bottom: 4px;">{{ __('Rozet Rengi') }}</label>
                                <input type="color" name="badge_color" id="isoFieldColor" value="#1d4ed8" style="width: 100%; height: 38px; border: 1px solid #cbd5e1; border-radius: 6px; padding: 2px; cursor: pointer;">
                            </div>
                        </div>
                        <div style="margin-bottom: 10px;">
                            <label style="display: block; font-size: 0.78rem; font-weight: 700; margin-bottom: 4px;">{{ __('Kısa Açıklama') }}</label>
                            <input type="text" name="description" id="isoFieldDesc" class="form-control" placeholder="Bu standardın denetlediği kapsam ve amaç...">
                        </div>
                        <div style="display: flex; gap: 20px; flex-wrap: wrap;">
                            <label style="display: inline-flex; align-items: center; gap: 7px; font-size: 0.82rem; font-weight: 600; cursor: pointer;">
                                <input type="checkbox" name="is_active" id="isoFieldActive" value="1" checked>
                                {{ __('Standart Aktif') }}
                            </label>
                            <label style="display: inline-flex; align-items: center; gap: 7px; font-size: 0.82rem; font-weight: 600; cursor: pointer;">
                                <input type="checkbox" name="applies_globally" id="isoFieldGlobal" value="1">
                                {{ __('Tüm Belgelere Otomatik Uygula (Global)') }}
                            </label>
                        </div>
                    </div>

                    {{-- 2. Dinamik Kapsam Bağlama --}}
                    <div style="background: #fff; border: 1px solid #e2e8f0; border-radius: 10px; padding: 16px; margin-bottom: 16px;">
                        <div style="font-weight: 800; font-size: 0.88rem; color: #1e3a8a; margin-bottom: 6px;">
                            2. {{ __('Dinamik Kapsam Bağlama (Hangi Belgelerde Otomatik Çalışsın?)') }}
                        </div>
                        <p style="margin: 0 0 12px 0; font-size: 0.76rem; color: #64748b;">
                            {{ __('Aşağıdaki kriterlerden herhangi biri eşleştiğinde bu standart belgeye otomatik uygulanır. Yeni departman eklendikçe buradan işaretleyebilirsiniz.') }}
                        </p>

                        <div style="display: grid; grid-template-columns: 1.3fr 1fr; gap: 14px; margin-bottom: 12px;">
                            {{-- Departmanlar --}}
                            <div style="border: 1px solid #e2e8f0; border-radius: 8px; padding: 10px;">
                                <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 6px;">
                                    <label style="font-size: 0.78rem; font-weight: 700; margin: 0;">{{ __('Departmanlar') }}</label>
                                    <input type="text" id="isoDeptSearchInput" placeholder="Departman ara..."
                                        oninput="filterIsoDepts(this.value)"
                                        style="font-size: 0.74rem; padding: 3px 8px; border: 1px solid #cbd5e1; border-radius: 5px; width: 170px;">
                                </div>
                                <div id="isoDeptCheckboxList" style="max-height: 175px; overflow-y: auto; display: flex; flex-direction: column; gap: 4px; font-size: 0.78rem;">
                                    @foreach ($departments as $dept)
                                        <label class="iso-dept-row" data-name="{{ mb_strtolower($dept->name) }}"
                                            style="display: flex; align-items: center; gap: 7px; padding: 3px 5px; border-radius: 4px; cursor: pointer;">
                                            <input type="checkbox" name="department_ids[]" value="{{ $dept->id }}" class="iso-dept-cb">
                                            <span>{{ $dept->name }}</span>
                                        </label>
                                    @endforeach
                                </div>
                            </div>

                            {{-- Klasörler + Türler + Gizlilik --}}
                            <div style="display: flex; flex-direction: column; gap: 10px;">
                                <div style="border: 1px solid #e2e8f0; border-radius: 8px; padding: 10px;">
                                    <label style="display: block; font-size: 0.78rem; font-weight: 700; margin-bottom: 5px;">
                                        {{ __('Klasörler (Alt klasörlere miras kalır)') }}
                                    </label>
                                    <div style="max-height: 80px; overflow-y: auto; display: flex; flex-direction: column; gap: 3px; font-size: 0.76rem;">
                                        @foreach ($folderMap as $fId => $fName)
                                            <label style="display: flex; align-items: center; gap: 6px; cursor: pointer;">
                                                <input type="checkbox" name="folder_ids[]" value="{{ $fId }}" class="iso-folder-cb">
                                                <span>{{ $fName }}</span>
                                            </label>
                                        @endforeach
                                    </div>
                                </div>

                                <div style="border: 1px solid #e2e8f0; border-radius: 8px; padding: 10px;">
                                    <label style="display: block; font-size: 0.78rem; font-weight: 700; margin-bottom: 5px;">
                                        {{ __('Belge Türleri & Gizlilik Sınıfları') }}
                                    </label>
                                    <div style="display: flex; flex-wrap: wrap; gap: 8px; font-size: 0.75rem; margin-bottom: 8px;">
                                        @foreach ($documentTypes as $dt)
                                            <label style="display: inline-flex; align-items: center; gap: 5px; background: #f8fafc; border: 1px solid #e2e8f0; padding: 2px 8px; border-radius: 6px; cursor: pointer;">
                                                <input type="checkbox" name="document_type_ids[]" value="{{ $dt->id }}" class="iso-type-cb">
                                                <span>{{ $dt->name }}</span>
                                            </label>
                                        @endforeach
                                    </div>
                                    <div style="display: flex; flex-wrap: wrap; gap: 8px; font-size: 0.75rem;">
                                        @foreach ($privacyLevels as $pKey => $pLabel)
                                            <label style="display: inline-flex; align-items: center; gap: 5px; background: #fffbeb; border: 1px solid #fde68a; padding: 2px 8px; border-radius: 6px; cursor: pointer;">
                                                <input type="checkbox" name="privacy_levels[]" value="{{ $pKey }}" class="iso-priv-cb">
                                                <span>🔒 {{ $pLabel }}</span>
                                            </label>
                                        @endforeach
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- 3. Dinamik Kural Oluşturucu --}}
                    <div style="background: #fff; border: 1px solid #e2e8f0; border-radius: 10px; padding: 16px;">
                        <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 10px; gap: 10px;">
                            <div>
                                <div style="font-weight: 800; font-size: 0.88rem; color: #1e3a8a;">
                                    3. {{ __('Dinamik Denetim Kuralları') }}
                                </div>
                                <div style="font-size: 0.75rem; color: #64748b;">
                                    {{ __('Hazır atomik kural motorundan istediğiniz kadar kontrol maddesi ekleyin.') }}
                                </div>
                            </div>
                            <button type="button" class="btn btn-sm btn-outline-primary" onclick="addIsoRuleRow()"
                                style="display: inline-flex; align-items: center; gap: 5px; font-weight: 700;">
                                + {{ __('Kural Ekle') }}
                            </button>
                        </div>

                        <div id="isoRulesContainer" style="display: flex; flex-direction: column; gap: 10px;"></div>
                    </div>
                </div>

                <div style="padding: 14px 22px; background: #fff; border-top: 1px solid #e2e8f0; display: flex; justify-content: flex-end; gap: 10px;">
                    <button type="button" class="btn btn-outline-secondary"
                        onclick="document.getElementById('isoStandardModal').style.display='none'">{{ __('İptal') }}</button>
                    <button type="submit" class="btn btn-primary" style="font-weight: 700;">
                        {{ __('Kaydet') }}
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        (function () {
            const RULE_DEFS = @json($ruleDefinitions);
            const STORE_URL = @json(route('admin.iso-standards.store'));
            const UPDATE_BASE_URL = @json(url('/admin/iso-standards'));
            let currentRules = [];

            function escapeHtml(val) {
                return String(val ?? '')
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;')
                    .replace(/'/g, '&#39;');
            }

            window.filterIsoDepts = function (q) {
                const needle = String(q || '').trim().toLocaleLowerCase('tr');
                document.querySelectorAll('#isoDeptCheckboxList .iso-dept-row').forEach(function (row) {
                    const name = (row.getAttribute('data-name') || '').toLocaleLowerCase('tr');
                    row.style.display = (!needle || name.indexOf(needle) !== -1) ? 'flex' : 'none';
                });
            };

            function renderRuleParams(rule, idx) {
                const def = RULE_DEFS[rule.type];
                if (!def || !def.params || Object.keys(def.params).length === 0) {
                    return '<div style="font-size:0.72rem; color:#94a3b8; margin-top:4px;">Ek parametre gerektirmez.</div>';
                }
                let html = '<div style="display:flex; flex-wrap:wrap; gap:10px; margin-top:8px; padding-top:8px; border-top:1px dashed #e2e8f0;">';
                Object.keys(def.params).forEach(function (pKey) {
                    const pDef = def.params[pKey];
                    const val = (rule.params && rule.params[pKey] !== undefined) ? rule.params[pKey] : pDef.default;
                    if (pDef.type === 'boolean') {
                        html += `<label style="display:inline-flex; align-items:center; gap:6px; font-size:0.76rem; cursor:pointer;">
                            <input type="checkbox" ${val ? 'checked' : ''} onchange="updateIsoRuleParam(${idx}, '${escapeHtml(pKey)}', this.checked)">
                            <span>${escapeHtml(pDef.label)}</span>
                        </label>`;
                    } else if (pDef.type === 'number') {
                        html += `<label style="display:inline-flex; align-items:center; gap:6px; font-size:0.76rem;">
                            <span>${escapeHtml(pDef.label)}:</span>
                            <input type="number" min="${Number(pDef.min || 1)}" max="${Number(pDef.max || 120)}" value="${Number(val || pDef.default)}"
                                onchange="updateIsoRuleParam(${idx}, '${escapeHtml(pKey)}', Number(this.value))"
                                style="width:74px; padding:3px 6px; border:1px solid #cbd5e1; border-radius:5px; font-size:0.76rem;">
                        </label>`;
                    } else {
                        html += `<label style="display:flex; align-items:center; gap:6px; font-size:0.76rem; flex:1; min-width:240px;">
                            <span style="white-space:nowrap;">${escapeHtml(pDef.label)}:</span>
                            <input type="text" value="${escapeHtml(val)}"
                                onchange="updateIsoRuleParam(${idx}, '${escapeHtml(pKey)}', this.value)"
                                style="flex:1; padding:3px 8px; border:1px solid #cbd5e1; border-radius:5px; font-size:0.76rem;">
                        </label>`;
                    }
                });
                html += '</div>';
                return html;
            }

            function renderRulesList() {
                const container = document.getElementById('isoRulesContainer');
                if (!container) return;

                if (currentRules.length === 0) {
                    container.innerHTML = '<div style="text-align:center; padding:18px; color:#94a3b8; font-size:0.8rem; border:1px dashed #cbd5e1; border-radius:8px;">Henüz kural eklenmedi. "+ Kural Ekle" butonuna tıklayarak kontrol maddesi ekleyebilirsiniz.</div>';
                    return;
                }

                const typeOptionsHtml = function (selectedType) {
                    return Object.keys(RULE_DEFS).map(function (tKey) {
                        return `<option value="${escapeHtml(tKey)}" ${tKey === selectedType ? 'selected' : ''}>${escapeHtml(RULE_DEFS[tKey].label)}</option>`;
                    }).join('');
                };

                container.innerHTML = currentRules.map(function (rule, idx) {
                    return `
                        <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; padding:10px 12px;">
                            <div style="display:grid; grid-template-columns: 110px 1.3fr 1.4fr 110px 34px; gap:8px; align-items:center;">
                                <input type="text" value="${escapeHtml(rule.clause)}" placeholder="Md. 7.5"
                                    onchange="updateIsoRuleField(${idx}, 'clause', this.value)"
                                    style="padding:5px 8px; border:1px solid #cbd5e1; border-radius:5px; font-size:0.76rem;">
                                <input type="text" value="${escapeHtml(rule.label)}" placeholder="Kontrol başlığı"
                                    onchange="updateIsoRuleField(${idx}, 'label', this.value)"
                                    style="padding:5px 8px; border:1px solid #cbd5e1; border-radius:5px; font-size:0.76rem;">
                                <select onchange="changeIsoRuleType(${idx}, this.value)"
                                    style="padding:5px 8px; border:1px solid #cbd5e1; border-radius:5px; font-size:0.76rem; background:#fff;">
                                    ${typeOptionsHtml(rule.type)}
                                </select>
                                <select onchange="updateIsoRuleField(${idx}, 'severity', this.value)"
                                    style="padding:5px 6px; border:1px solid #cbd5e1; border-radius:5px; font-size:0.76rem; background:#fff;">
                                    <option value="warn" ${rule.severity === 'warn' ? 'selected' : ''}>Öneri (Sarı)</option>
                                    <option value="fail" ${rule.severity === 'fail' ? 'selected' : ''}>Kritik (Kırmızı)</option>
                                </select>
                                <button type="button" onclick="removeIsoRuleRow(${idx})" title="Kuralı Sil"
                                    style="background:#fee2e2; color:#b91c1c; border:1px solid #fecaca; border-radius:5px; height:30px; cursor:pointer; font-weight:700;">&times;</button>
                            </div>
                            ${renderRuleParams(rule, idx)}
                        </div>
                    `;
                }).join('');
            }

            window.addIsoRuleRow = function () {
                const firstType = Object.keys(RULE_DEFS)[0] || 'approval_completed';
                const def = RULE_DEFS[firstType] || {};
                const defaultParams = {};
                if (def.params) {
                    Object.keys(def.params).forEach(function (k) { defaultParams[k] = def.params[k].default; });
                }
                currentRules.push({
                    id: 'rule_' + Math.random().toString(36).slice(2, 8),
                    clause: 'Md. 7.5',
                    label: def.label || 'Yeni Kural',
                    type: firstType,
                    severity: 'warn',
                    params: defaultParams
                });
                renderRulesList();
            };

            window.removeIsoRuleRow = function (idx) {
                currentRules.splice(idx, 1);
                renderRulesList();
            };

            window.updateIsoRuleField = function (idx, field, val) {
                if (currentRules[idx]) currentRules[idx][field] = val;
            };

            window.updateIsoRuleParam = function (idx, pKey, val) {
                if (!currentRules[idx]) return;
                if (!currentRules[idx].params) currentRules[idx].params = {};
                currentRules[idx].params[pKey] = val;
            };

            window.changeIsoRuleType = function (idx, newType) {
                if (!currentRules[idx]) return;
                const def = RULE_DEFS[newType] || {};
                const defaultParams = {};
                if (def.params) {
                    Object.keys(def.params).forEach(function (k) { defaultParams[k] = def.params[k].default; });
                }
                currentRules[idx].type = newType;
                currentRules[idx].params = defaultParams;
                if (!currentRules[idx].label || currentRules[idx].label === 'Yeni Kural') {
                    currentRules[idx].label = def.label || newType;
                }
                renderRulesList();
            };

            window.serializeIsoRulesBeforeSubmit = function () {
                document.getElementById('isoRulesJsonInput').value = JSON.stringify(currentRules);
            };

            window.openIsoStandardModal = function (std) {
                const modal = document.getElementById('isoStandardModal');
                const form = document.getElementById('isoStandardForm');
                const methodInput = document.getElementById('isoFormMethod');
                const titleEl = document.getElementById('isoModalTitle');

                document.getElementById('isoDeptSearchInput').value = '';
                filterIsoDepts('');

                document.querySelectorAll('.iso-dept-cb, .iso-folder-cb, .iso-type-cb, .iso-priv-cb').forEach(function (cb) {
                    cb.checked = false;
                });

                if (std) {
                    titleEl.textContent = 'ISO Standardını Düzenle — ' + std.code;
                    form.action = UPDATE_BASE_URL + '/' + encodeURIComponent(std.id);
                    methodInput.value = 'PUT';
                    document.getElementById('isoFieldCode').value = std.code || '';
                    document.getElementById('isoFieldName').value = std.name || '';
                    document.getElementById('isoFieldDesc').value = std.description || '';
                    document.getElementById('isoFieldColor').value = std.badge_color || '#1d4ed8';
                    document.getElementById('isoFieldActive').checked = !!std.is_active;
                    document.getElementById('isoFieldGlobal').checked = !!std.applies_globally;

                    const dSet = new Set((std.department_ids || []).map(Number));
                    const fSet = new Set((std.folder_ids || []).map(Number));
                    const tSet = new Set((std.document_type_ids || []).map(Number));
                    const pSet = new Set((std.privacy_levels || []).map(String));

                    document.querySelectorAll('.iso-dept-cb').forEach(cb => { cb.checked = dSet.has(Number(cb.value)); });
                    document.querySelectorAll('.iso-folder-cb').forEach(cb => { cb.checked = fSet.has(Number(cb.value)); });
                    document.querySelectorAll('.iso-type-cb').forEach(cb => { cb.checked = tSet.has(Number(cb.value)); });
                    document.querySelectorAll('.iso-priv-cb').forEach(cb => { cb.checked = pSet.has(String(cb.value)); });

                    currentRules = JSON.parse(JSON.stringify(std.rules || []));
                } else {
                    titleEl.textContent = 'Yeni ISO Standardı Ekle';
                    form.action = STORE_URL;
                    methodInput.value = 'POST';
                    document.getElementById('isoFieldCode').value = '';
                    document.getElementById('isoFieldName').value = '';
                    document.getElementById('isoFieldDesc').value = '';
                    document.getElementById('isoFieldColor').value = '#0f766e';
                    document.getElementById('isoFieldActive').checked = true;
                    document.getElementById('isoFieldGlobal').checked = false;
                    currentRules = [];
                }

                renderRulesList();
                modal.style.display = 'flex';
            };
        })();
    </script>
@endsection
