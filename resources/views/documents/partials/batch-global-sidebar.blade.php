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

        {{-- 1. HEDEF KLASÖR --}}
        <div>
            <label style="font-size: 0.82rem; font-weight: 600; color: #334155; display: block; margin-bottom: 5px;">
                {{ __('Hedef Klasör') }} <span class="text-danger">*</span>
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

        {{-- 2. DOKÜMAN TİPİ VE İLGİLİ DEPARTMAN --}}
        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px;">
            <div>
                <label style="font-size: 0.82rem; font-weight: 600; color: #334155; display: block; margin-bottom: 5px;">
                    {{ __('Doküman Tipi') }} <span class="text-danger">*</span>
                </label>
                <select id="bulkDocumentTypeId" class="form-control" style="width: 100%; padding: 9px 8px; font-size: 0.84rem; border: 1px solid #cbd5e1; border-radius: 7px;">
                    <option value="">{{ __('-- Tip Seçin --') }}</option>
                    @foreach ($documentTypes as $dt)
                        @if (!$dt->is_form_based)
                            <option value="{{ $dt->id }}" data-req-exp="{{ $dt->requires_expiration_date ? '1' : '0' }}">
                                {{ $dt->name }}
                            </option>
                        @endif
                    @endforeach
                </select>
            </div>

            <div>
                <label style="font-size: 0.82rem; font-weight: 600; color: #334155; display: block; margin-bottom: 5px;">
                    {{ __('İlgili Departman') }}
                </label>
                <select id="bulkDepartmentId" class="form-control" style="width: 100%; padding: 9px 8px; font-size: 0.84rem; border: 1px solid #cbd5e1; border-radius: 7px;">
                    <option value="">{{ __('-- Klasörden Miras --') }}</option>
                    @foreach ($departments as $dept)
                        <option value="{{ $dept->id }}">{{ $dept->name }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        {{-- DOKÜMAN TİPİNE ÖZEL DİNAMİK ALANLAR --}}
        <div id="bulkCustomFieldsBox" style="display: none; padding: 10px 12px; background: #f8fafc; border: 1px dashed #cbd5e1; border-radius: 8px;"></div>

        {{-- 3. GİZLİLİK SEVİYESİ --}}
        <div>
            <label style="font-size: 0.82rem; font-weight: 600; color: #334155; display: block; margin-bottom: 5px;">
                {{ __('Gizlilik Seviyesi') }} <span class="text-danger">*</span>
            </label>
            <select id="bulkPrivacyLevel" class="form-control" style="width: 100%; padding: 9px 10px; font-size: 0.86rem; border: 1px solid #cbd5e1; border-radius: 7px;">
                @foreach ($privacyLevels as $key => $label)
                    <option value="{{ $key }}" {{ $key === 'confidential' ? 'selected' : '' }}>{{ __($label) }}</option>
                @endforeach
            </select>
        </div>

        {{-- 4. GEÇERLİLİK BİTİŞ TARİHİ, GÖZDEN GEÇİRME TARİHİ & ETİKETLER --}}
        <div style="border-top: 1px dashed #cbd5e1; padding-top: 12px;">
            <label style="font-size: 0.82rem; font-weight: 600; color: #334155; display: block; margin-bottom: 5px;">
                {{ __('Geçerlilik Bitiş Tarihi') }}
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
                {{ __('Periyodik Gözden Geçirme Tarihi (Opsiyonel)') }}
            </label>
            <input type="date" id="bulkReviewAt" class="form-control"
                style="width: 100%; padding: 8px 10px; font-size: 0.84rem; border: 1px solid #cbd5e1; border-radius: 7px;">
        </div>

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

        {{-- 5. ONAY AKIŞI (OPSİYONEL) --}}
        <div style="border-top: 1px dashed #cbd5e1; padding-top: 12px;">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                <label style="font-size: 0.82rem; font-weight: 600; color: #334155; display: flex; align-items: center; gap: 5px; margin: 0;">
                    <i data-lucide="git-merge" style="width: 15px; color: var(--accent-color);"></i> {{ __('Onay Akışı (Opsiyonel)') }}
                </label>
                <button type="button" id="btnAddBulkApprover" class="btn btn-sm btn-outline-primary" style="padding: 3px 8px; font-size: 0.75rem;">
                    + {{ __('Onaycı Ekle') }}
                </button>
            </div>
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
