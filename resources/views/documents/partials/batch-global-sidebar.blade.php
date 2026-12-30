<aside class="dms-batch-sidebar">
    <div class="dms-sidebar-header">
        <div style="display: flex; align-items: center; gap: 8px; font-weight: 700; color: var(--primary-color, #1e3a8a); font-size: 1rem;">
            <i data-lucide="file-text" style="width: 18px; color: var(--accent-color, #2563eb);"></i>
            {{ __('Belge Bilgileri') }}
        </div>
        <span id="bulkAppliedFeedback" class="badge badge-success" style="display: none; background: #dcfce7; color: #15803d; font-size: 0.72rem; padding: 4px 8px; border-radius: 6px;">
            {{ __('Güncellendi') }}
        </span>
    </div>

    <div class="dms-sidebar-body">
        <input type="hidden" id="bulkApplyScope" value="all">

        {{-- 1. HEDEF KLASÖR (Zorunlu) --}}
        <div>
            <label style="font-size: 0.82rem; font-weight: 600; color: #334155; display: block; margin-bottom: 5px;">
                {{ __('Hedef Klasör') }} <span class="text-danger">*</span> @include('partials.iso10013-tip', ['tip' => 'folder_hierarchy'])
            </label>
            <select id="bulkFolderId" class="form-control" style="width: 100%; padding: 9px 10px; font-size: 0.86rem; border: 1px solid #cbd5e1; border-radius: 7px;">
                <option value="">{{ __('-- Klasör Seçiniz --') }}</option>
                @foreach ($flatFolders as $id => $path)
                    @php
                        $parts = explode(' > ', $path);
                        $depth = count($parts) - 1;
                        $folderName = end($parts);
                        $indent = $depth > 0 ? str_repeat('&nbsp;&nbsp;&nbsp;', $depth) . '└─ ' : '';
                    @endphp
                    <option value="{{ $id }}" {{ old('folder_id', request('folder_id')) == $id ? 'selected' : '' }}>
                        {!! $indent !!}{{ $folderName }}
                    </option>
                @endforeach
            </select>
        </div>

        {{-- 2. GİZLİLİK SEVİYESİ (Zorunlu) --}}
        <div>
            <label style="font-size: 0.82rem; font-weight: 600; color: #334155; display: block; margin-bottom: 5px;">
                {{ __('Gizlilik Seviyesi') }} <span class="text-danger">*</span> @include('partials.iso10013-tip', ['tip' => 'privacy_access'])
            </label>
            <select id="bulkPrivacyLevel" class="form-control" style="width: 100%; padding: 9px 10px; font-size: 0.86rem; border: 1px solid #cbd5e1; border-radius: 7px;">
                @foreach ($privacyLevels as $key => $label)
                    <option value="{{ $key }}" {{ $key === 'confidential' ? 'selected' : '' }}>{{ __($label) }}</option>
                @endforeach
            </select>
        </div>

        {{-- 2.5 İLGİLİ PERSONEL / ÖZLÜK SAHİBİ (Opsiyonel — İK & Personel) --}}
        <div>
            <label style="font-size: 0.82rem; font-weight: 600; color: #334155; display: block; margin-bottom: 5px;">
                👤 {{ __('İlgili Personel / Özlük (Opsiyonel)') }}
            </label>
            <select id="bulkSubjectUserId" placeholder="{{ __('Personel adı veya sicil no ara...') }}">
                <option value="">{{ __('-- Personel Bağlama (Kurumsal Belge) --') }}</option>
                @foreach ($allEmployees ?? [] as $emp)
                    <option value="{{ $emp->id }}">{{ $emp->display_label }}</option>
                @endforeach
            </select>
        </div>

        {{-- 3. GEÇERLİLİK BİTİŞ TARİHİ & GÖZDEN GEÇİRME TARİHİ (Opsiyonel) --}}
        <div style="border-top: 1px dashed #cbd5e1; padding-top: 12px;">
            <label style="font-size: 0.82rem; font-weight: 600; color: #334155; display: block; margin-bottom: 5px;">
                {{ __('Geçerlilik Bitiş Tarihi (Opsiyonel)') }}
            </label>
            <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 10px;">
                <input type="date" id="bulkExpireAt" class="form-control" disabled
                    style="flex: 1; padding: 8px 10px; font-size: 0.84rem; border: 1px solid #cbd5e1; border-radius: 7px; background: #f1f5f9;">
                <label style="display: flex; align-items: center; gap: 5px; font-size: 0.8rem; font-weight: 600; color: #475569; cursor: pointer; white-space: nowrap;">
                    <input type="checkbox" id="bulkIsIndefinite" checked style="width: 15px; height: 15px;">
                    {{ __('Süresiz') }}
                </label>
            </div>
            <label style="font-size: 0.82rem; font-weight: 600; color: #334155; display: block; margin-bottom: 5px;">
                {{ __('Periyodik Gözden Geçirme Tarihi (Opsiyonel)') }} @include('partials.iso10013-tip', ['tip' => 'periodic_review'])
            </label>
            <input type="date" id="bulkReviewAt" class="form-control"
                style="width: 100%; padding: 8px 10px; font-size: 0.84rem; border: 1px solid #cbd5e1; border-radius: 7px;">

            {{-- ISO 10013: SAKLAMA SÜRESİ & KAYNAK (Açılır/Kapanır Kompakt Alan) --}}
            <details style="margin-top: 10px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 8px 10px;">
                <summary style="font-size: 0.78rem; font-weight: 700; color: #1e40af; cursor: pointer; list-style: none; display: flex; align-items: center; justify-content: space-between;">
                    <span>📋 {{ __('ISO 10013: Saklama & Kaynak (Opsiyonel)') }}</span>
                    <span style="font-size: 0.72rem; color: #64748b;">▾</span>
                </summary>
                <div style="margin-top: 10px; display: flex; flex-direction: column; gap: 8px;">
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 8px;">
                        <div>
                            <label style="font-size: 0.74rem; font-weight: 600; color: #475569; display: block; margin-bottom: 3px;">
                                {{ __('Bölüm Saklama (Yıl)') }}
                            </label>
                            <input type="number" id="bulkDeptRetention" min="0" max="100" placeholder="Örn: 3"
                                class="form-control" style="width: 100%; padding: 6px 8px; font-size: 0.82rem; border: 1px solid #cbd5e1; border-radius: 6px;">
                        </div>
                        <div>
                            <label style="font-size: 0.74rem; font-weight: 600; color: #475569; display: block; margin-bottom: 3px;">
                                {{ __('Arşiv Saklama (Yıl)') }}
                            </label>
                            <input type="number" id="bulkArchRetention" min="0" max="100" placeholder="Örn: 5"
                                class="form-control" style="width: 100%; padding: 6px 8px; font-size: 0.82rem; border: 1px solid #cbd5e1; border-radius: 6px;">
                        </div>
                    </div>
                    <div>
                        <label style="font-size: 0.74rem; font-weight: 600; color: #475569; display: block; margin-bottom: 3px;">
                            {{ __('Doküman Kaynağı') }} @include('partials.iso10013-tip', ['tip' => 'external_origin'])
                        </label>
                        <select id="bulkIsoOrigin" class="form-control"
                            onchange="document.getElementById('bulkIsoExternalSourceWrap').style.display = this.value === 'external' ? 'block' : 'none';"
                            style="width: 100%; padding: 6px 8px; font-size: 0.82rem; border: 1px solid #cbd5e1; border-radius: 6px;">
                            <option value="internal">{{ __('İç Kaynaklı') }}</option>
                            <option value="external">{{ __('Dış Kaynaklı (Mevzuat/Standart/Müşteri)') }}</option>
                        </select>
                    </div>
                    <div id="bulkIsoExternalSourceWrap" style="display: none;">
                        <input type="text" id="bulkIsoExternalSource" placeholder="{{ __('Dış kaynak kurum/standart adı...') }}"
                            class="form-control" style="width: 100%; padding: 6px 8px; font-size: 0.82rem; border: 1px solid #cbd5e1; border-radius: 6px;">
                    </div>
                    @if (!empty($isoStandards))
                        <div style="border-top: 1px dashed #cbd5e1; padding-top: 8px;">
                            <label style="font-size: 0.74rem; font-weight: 700; color: #1e40af; display: block; margin-bottom: 5px;">
                                {{ __('Belgeye Özel Ek ISO Standartları (Opsiyonel)') }}
                            </label>
                            <div style="display: flex; flex-wrap: wrap; gap: 5px;">
                                @foreach ($isoStandards as $isoStd)
                                    @php $clr = $isoStd['badge_color'] ?? '#1d4ed8'; @endphp
                                    <label style="display: inline-flex; align-items: center; gap: 4px; background: #fff; border: 1px solid #cbd5e1; border-radius: 6px; padding: 3px 7px; font-size: 0.72rem; cursor: pointer;"
                                        title="{{ $isoStd['name'] }}">
                                        <input type="checkbox" class="bulk-iso-std-cb" value="{{ $isoStd['id'] }}">
                                        <span style="font-weight: 700; color: {{ $clr }};">{{ $isoStd['code'] }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    @endif
                </div>
            </details>
        </div>

        {{-- 4. ETİKETLER (Opsiyonel) --}}
        <div>
            <label style="font-size: 0.82rem; font-weight: 600; color: #334155; display: block; margin-bottom: 5px;">
                {{ __('Etiketler (Opsiyonel)') }}
            </label>
            <select id="bulkTagsSelect" multiple placeholder="{{ __('Etiket seçin veya yeni yazın...') }}">
                @foreach ($tags as $tag)
                    <option value="{{ $tag->id }}">{{ $tag->name }}</option>
                @endforeach
            </select>
        </div>

        {{-- 5. ONAY AKIŞI (Opsiyonel) --}}
        <div style="border-top: 1px dashed #cbd5e1; padding-top: 12px;">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                <label style="font-size: 0.82rem; font-weight: 600; color: #334155; display: flex; align-items: center; gap: 5px; margin: 0; flex-wrap: wrap;">
                    <i data-lucide="git-merge" style="width: 15px; color: var(--accent-color);"></i> {{ __('Onay Akışı (Opsiyonel)') }}
                    @include('partials.iso10013-tip', ['tip' => 'approval_workflow'])
                </label>
                <button type="button" id="btnAddBulkApprover" class="btn btn-sm btn-outline-primary" style="padding: 3px 8px; font-size: 0.75rem;">
                    + {{ __('Onaycı Ekle') }}
                </button>
            </div>
            @if (!empty($approvalTemplates))
                <div style="margin-bottom: 8px;">
                    <select id="bulkWorkflowTemplateSelect" class="form-control"
                        style="width: 100%; padding: 6px 8px; font-size: 0.78rem; border: 1px solid #93c5fd; background: #eff6ff; color: #1e3a8a; font-weight: 600; border-radius: 6px;">
                        <option value="">⚡ {{ __('Hazır Onay Şablonu Uygula...') }}</option>
                        @foreach ($approvalTemplates as $wfTpl)
                            <option value="{{ $wfTpl['id'] }}">
                                {{ !empty($wfTpl['is_recommended']) ? '⭐ ' : '' }}{{ $wfTpl['name'] }} ({{ count($wfTpl['steps']) }} {{ __('kişi') }})
                            </option>
                        @endforeach
                    </select>
                    <div id="bulkWorkflowTemplateNote" style="display: none; font-size: 0.72rem; color: #15803d; margin-top: 4px; font-weight: 600;"></div>
                </div>
            @elseif (auth()->user()->can('menu.approval_templates'))
                <div style="margin-bottom: 8px; font-size: 0.73rem;">
                    <a href="{{ route('admin.approval-templates.index') }}" style="color: #2563eb; text-decoration: none; font-weight: 600;">
                        ⚡ {{ __('Hazır Onay Şablonu Tanımla →') }}
                    </a>
                </div>
            @endif
            <div id="bulkApproversList" style="display: flex; flex-direction: column; gap: 8px;"></div>
            <small class="text-muted" id="bulkApproversHint" style="font-size: 0.74rem; display: block;">
                {{ __('Onaycı eklenmezse yüklenen belgeler doğrudan yayınlanır.') }}
            </small>
        </div>

        {{-- YÜKLEMEYİ BAŞLAT BUTONU --}}
        <button type="button" id="btnStartBatchUpload" class="btn btn-primary" disabled
            style="width: 100%; padding: 13px; font-size: 1rem; font-weight: 700; display: flex; align-items: center; justify-content: center; gap: 9px; border-radius: 9px; box-shadow: 0 8px 18px -4px rgba(37, 99, 235, 0.35); margin-top: 4px;">
            <i data-lucide="upload-cloud" style="width: 19px;"></i>
            <span id="btnStartBatchText">{{ __('Belgeleri Sisteme Yükle') }}</span>
        </button>
    </div>
</aside>
