@extends('layouts.app')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/dms-batch-upload.css') }}?v={{ filemtime(public_path('css/dms-batch-upload.css')) }}">
@endpush

@section('content')
    {{-- 1. KURUMSAL BAŞLIK VE AÇIKLAMA --}}
    <div class="page-header flex-between"
        style="background: var(--surface-color); padding: 22px 26px; border-radius: 14px; border: 1px solid var(--border-color); box-shadow: var(--card-shadow); margin-bottom: 22px; flex-wrap: wrap; gap: 15px;">
        <div style="display: flex; align-items: center; gap: 16px;">
            <div style="background: #dbeafe; color: #2563eb; padding: 14px; border-radius: 14px; display: flex; align-items: center; justify-content: center;">
                <i data-lucide="upload-cloud" style="width: 30px; height: 30px;"></i>
            </div>
            <div>
                <h1 class="page-title" style="margin: 0 0 4px 0; font-size: 1.45rem; color: var(--primary-color);">
                    {{ __('Yeni Belge / Video Yükle') }}
                </h1>
                <p class="text-muted" style="margin: 0; font-size: 0.9rem;">
                    {{ __('Tekli veya çoklu belgelerinizi ve eğitim/tanıtım videolarınızı sürükleyip bırakın, her karttan belge türünü ve sağ panelden ortak bilgileri seçerek sisteme kaydedin.') }}
                </p>
            </div>
        </div>

        <a href="{{ route('documents.index') }}" class="btn btn-outline-secondary" style="display: inline-flex; align-items: center; gap: 6px;">
            <i data-lucide="arrow-left" style="width: 16px;"></i> {{ __('Tüm Belgelere Dön') }}
        </a>
    </div>

    @include('partials.alerts')

    {{-- 2. MOD SEÇİCİ SEKMELER (Dosya Yükleme vs Akıllı Form PDF Üretimi) --}}
    <div class="dms-batch-mode-tabs">
        <button type="button" class="dms-batch-tab-btn active" id="tabBtnBatchUpload" data-pane="batchUploadWorkspacePane">
            <i data-lucide="upload-cloud" style="width: 19px;"></i>
            <span>{{ __('Dosya Yükle (Tekli / Çoklu)') }}</span>
        </button>
        <button type="button" class="dms-batch-tab-btn" id="tabBtnSmartForm" data-pane="smartFormGeneratorPane">
            <i data-lucide="file-signature" style="width: 19px;"></i>
            <span>{{ __('Form Doldurarak Kurumsal PDF Üret') }}</span>
        </button>
    </div>

    {{-- 3. SEKME A: iLovePDF TARZI TOPLU YÜKLEME VE AKILLI REVİZYON ÇALIŞMA ALANI --}}
    <div id="batchUploadWorkspacePane">
        <div class="dms-batch-layout">
            {{-- Sol Sütun: Dropzone ve Görsel Dosya Kartları (Grid / List) --}}
            @include('documents.partials.batch-dropzone-workspace')

            {{-- Sağ Sütun: Toplu Metadata, Major/Minor ve Onay Akışı Paneli --}}
            @include('documents.partials.batch-global-sidebar')
        </div>
    </div>

    {{-- 4. SEKME B: AKILLI FORM İLE PDF BELGE ÜRETİMİ --}}
    @include('documents.partials.smart-form-generator')

    {{-- 5. SAĞDAN AÇILAN TEKİL KART ÖZELLEŞTİRME ÇEKMECESİ (SLIDE-OVER DRAWER) --}}
    @include('documents.partials.batch-item-drawer')
@endsection

@push('scripts')
    @php
        $uploadSecuritySvc = app(\App\Services\UploadFileSecurityService::class);
        $allowedExtsList = $uploadSecuritySvc->allowedExtensions();
        $videoExtsList = $uploadSecuritySvc->videoExtensions();
        $batchUsersList = $users->map(function ($u) {
            return ['id' => $u->id, 'name' => $u->name];
        })->values();
        $batchDocTypesList = $documentTypes->values();
    @endphp
    <script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/2.16.105/pdf.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/tom-select@2.2.2/dist/js/tom-select.complete.min.js"></script>
    <script src="{{ asset('js/dms-batch-upload.js') }}?v={{ filemtime(public_path('js/dms-batch-upload.js')) }}"></script>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            if (window.lucide) {
                window.lucide.createIcons();
            }

            // 1. iLovePDF Tarzı Toplu Yükleme & Akıllı Revizyon Motorunu Başlat
            const allowedExts = @json($allowedExtsList);

            window.dmsBatchManager = new window.DmsBatchUploadManager({
                analyzeUrl: '{{ route('documents.batch.analyze') }}',
                checkDuplicatesUrl: '{{ route('documents.batch.check-duplicates') }}',
                searchTargetsUrl: '{{ route('documents.batch.search-targets') }}',
                uploadItemUrl: '{{ route('documents.batch.upload-item') }}',
                documentsIndexUrl: '{{ route('documents.index') }}',
                docTypeFieldsBaseUrl: '{{ url('/api/document-types') }}',
                csrfToken: '{{ csrf_token() }}',
                maxSingleFileSizeMB: {{ (int) config('dms.uploads.max_single_file_size', 20) }},
                maxVideoFileSizeMB: {{ (int) config('dms.uploads.max_video_file_size', 200) }},
                videoExtensions: @json($videoExtsList),
                allowedExtensions: allowedExts,
                maxConcurrentUploads: 2,
                maxConcurrentPdfRenders: 2,
                users: @json($batchUsersList),
                docTypes: @json($batchDocTypesList),
                flatFolders: @json($flatFolders),
                privacyLevels: @json($privacyLevels),
                approvalTemplates: @json($approvalTemplates ?? [])
            });

            // 2. Sekme Geçişleri (Toplu Yükleme vs Smart Form)
            const tabButtons = document.querySelectorAll('.dms-batch-tab-btn');
            const batchPane = document.getElementById('batchUploadWorkspacePane');
            const smartFormPane = document.getElementById('smartFormGeneratorPane');

            tabButtons.forEach(btn => {
                btn.addEventListener('click', function () {
                    tabButtons.forEach(b => b.classList.remove('active'));
                    this.classList.add('active');
                    const targetPane = this.getAttribute('data-pane');
                    if (targetPane === 'smartFormGeneratorPane') {
                        batchPane.style.display = 'none';
                        smartFormPane.style.display = 'block';
                    } else {
                        batchPane.style.display = 'block';
                        smartFormPane.style.display = 'none';
                    }
                });
            });

            // 3. Smart Form Sekmesi İçin Dinamik Kart Üretici
            const btnAddSmartCard = document.getElementById('btnAddSmartFormCard');
            const smartCardsContainer = document.getElementById('smartFormCardsContainer');
            const allDocTypes = @json($batchDocTypesList);
            let smartCardIndex = 0;

            if (btnAddSmartCard && smartCardsContainer) {
                btnAddSmartCard.addEventListener('click', function () {
                    const idx = smartCardIndex++;
                    let typeOptions = '<option value="">-- Form Şablonu Seçin --</option>';
                    allDocTypes.forEach(t => {
                        if (t.is_form_based) {
                            typeOptions += `<option value="${t.id}" data-req-exp="${t.requires_expiration_date ? '1' : '0'}">${t.name}</option>`;
                        }
                    });

                    const cardEl = document.createElement('div');
                    cardEl.className = 'card';
                    cardEl.style.cssText = 'border:1px solid var(--border-color); border-left:5px solid #8b5cf6; border-radius:10px; padding:18px; background:#fff; position:relative;';
                    cardEl.innerHTML = `
                        <button type="button" class="btn btn-sm btn-outline-danger btn-remove-smart-card" style="position:absolute; top:14px; right:14px;">&times;</button>
                        <div style="display:grid; grid-template-columns:1fr 1fr; gap:14px; margin-top:8px;">
                            <div>
                                <label style="font-size:0.84rem; font-weight:600; display:block; margin-bottom:5px;">Belge Başlığı *</label>
                                <input type="text" name="documents[${idx}][title]" class="form-control" required value="Form Belgesi ${idx + 1}" style="width:100%; padding:9px; border:1px solid var(--border-color); border-radius:6px;">
                            </div>
                            <div>
                                <label style="font-size:0.84rem; font-weight:600; display:block; margin-bottom:5px;">Form Tipi *</label>
                                <select name="documents[${idx}][document_type_id]" class="form-control smart-type-select" data-idx="${idx}" required style="width:100%; padding:9px; border:1px solid var(--border-color); border-radius:6px;">
                                    ${typeOptions}
                                </select>
                            </div>
                        </div>
                        <div id="smart-custom-fields-${idx}" style="display:none; margin-top:14px; padding:14px; background:#f8fafc; border:1px dashed #cbd5e1; border-radius:8px;"></div>
                        <div style="margin-top:12px; display:flex; align-items:center; gap:14px;">
                            <input type="date" name="documents[${idx}][expire_at]" class="form-control" style="max-width:200px; padding:8px; border:1px solid var(--border-color); border-radius:6px;">
                            <label style="display:flex; align-items:center; gap:6px; font-size:0.84rem; cursor:pointer;">
                                <input type="checkbox" name="documents[${idx}][is_indefinite]" value="1" checked> Süresiz
                            </label>
                        </div>
                    `;

                    cardEl.querySelector('.btn-remove-smart-card').addEventListener('click', () => cardEl.remove());
                    const sel = cardEl.querySelector('.smart-type-select');
                    sel.addEventListener('change', function () {
                        const box = document.getElementById(`smart-custom-fields-${idx}`);
                        if (!this.value) {
                            box.style.display = 'none';
                            box.innerHTML = '';
                            return;
                        }
                        fetch(`{{ url('/api/document-types') }}/${this.value}/fields`, { headers: { 'Accept': 'application/json' } })
                            .then(r => r.json())
                            .then(fields => {
                                if (!fields || !fields.length) {
                                    box.style.display = 'none';
                                    return;
                                }
                                let html = '<div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">';
                                fields.forEach(f => {
                                    const fType = (f.type === 'integer' ? 'number' : (f.type || 'text'));
                                    const stepAttr = fType === 'number' ? ' step="any"' : '';
                                    html += `<div>
                                        <label style="font-size:0.8rem; font-weight:600;">${f.label} ${f.required ? '<span class="text-danger">*</span>' : ''}</label>
                                        <input type="${fType}"${stepAttr} name="documents[${idx}][metadata][${f.name}]" class="form-control" ${f.required ? 'required' : ''} style="width:100%; padding:8px; border:1px solid var(--border-color); border-radius:5px;">
                                    </div>`;
                                });
                                box.innerHTML = html + '</div>';
                                box.style.display = 'block';
                            });
                    });

                    smartCardsContainer.appendChild(cardEl);
                });
            }
        });
    </script>
@endpush
