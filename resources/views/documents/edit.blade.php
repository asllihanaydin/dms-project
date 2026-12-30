@extends('layouts.app')

@section('content')
    <div class="page-header flex-between mb-20"
        style="background: var(--surface-color); padding: 20px; border-radius: var(--border-radius); border: 1px solid var(--border-color); box-shadow: var(--card-shadow);">
        <div style="display: flex; align-items: center; gap: 15px;">
            <div style="background: #e0f2fe; color: #0284c7; padding: 12px; border-radius: 12px;">
                <i data-lucide="edit-3" style="width: 28px; height: 28px;"></i>
            </div>
            <div>
                <h1 class="page-title" style="margin-bottom: 5px; font-size: 1.4rem; color: var(--primary-color);">
                    {{ __('Belge Özelliklerini Düzenle') }}</h1>
                <p class="text-muted" style="margin: 0; font-size: 0.9rem;">
                    <strong>{{ $document->document_number }}</strong>
                    {{ __('kodlu belgenin üst verilerini düzenliyorsunuz.') }}
                </p>
            </div>
        </div>
        <a href="{{ route('documents.show', $document->id) }}" class="btn btn-outline-secondary">
            <i data-lucide="arrow-left" style="width: 18px;"></i> {{ __('Belgeye Dön') }}
        </a>
    </div>

    @include('partials.alerts')

    <form action="{{ route('documents.update', $document->id) }}" method="POST" class="modern-form">
        @csrf
        @method('PUT')

        <div class="card glass-card"
            style="border-radius: var(--border-radius); border: 1px solid var(--border-color); background: var(--surface-color); box-shadow: var(--card-shadow); overflow: hidden; margin-bottom: 30px;">

            <div class="card-header"
                style="padding: 20px 25px; border-bottom: 1px solid var(--border-color); background: #f8fafc; font-weight: 600; font-size: 1.1rem; color: var(--primary-color); display: flex; align-items: center; gap: 8px;">
                <i data-lucide="info" style="color: var(--accent-color);"></i> {{ __('Temel Bilgiler') }}
            </div>

            <div class="card-body" style="padding: 30px;">
                <div class="alert alert-info"
                    style="margin-bottom: 25px; display: flex; gap: 10px; align-items: center; background: #eff6ff; color: #1e40af; border: 1px solid #bfdbfe;">
                    <i data-lucide="alert-circle"></i>
                    <div>
                        <strong>{{ __('Not:') }}</strong>
                        {{ __('Buradan sadece belgenin sistem içi kimlik bilgileri değiştirilir. Fiziksel dosyayı veya onay akışını değiştirmek için belgenin "Revize Et" özelliğini kullanmalısınız.') }}
                    </div>
                </div>

                <div class="form-grid" style="display: grid; grid-template-columns: 1fr; gap: 20px; margin-bottom: 20px;">
                    <div class="form-group iso-focus-wrap" id="iso-target-title">
                        <label class="form-label" style="font-weight: 600;">{{ __('Belge Başlığı') }} <span
                                class="text-danger">*</span> @include('partials.iso10013-tip', ['tip' => 'document_identification'])</label>
                        <input type="text" name="title" class="form-control" required
                            value="{{ old('title', $document->title) }}"
                            style="width: 100%; padding: 12px; border: 1px solid var(--border-color); border-radius: 6px;">
                    </div>
                </div>

                <div class="form-grid"
                    style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 20px;">
                    <div class="form-group iso-focus-wrap" id="iso-target-folder_id">
                        <label class="form-label" style="font-weight: 600;">{{ __('Bulunduğu Klasör') }} <span
                                class="text-danger">*</span> @include('partials.iso10013-tip', ['tip' => 'folder_hierarchy'])</label>
                        <select name="folder_id" class="form-control" required
                            style="width: 100%; padding: 12px; border: 1px solid var(--border-color); border-radius: 6px;">
                            @foreach ($flatFolders as $id => $path)
                                @php
                                    $parts = explode(' > ', $path);
                                    $depth = count($parts) - 1;
                                    $folderName = end($parts);
                                    $indent = $depth > 0 ? str_repeat('&nbsp;&nbsp;&nbsp;&nbsp;', $depth) . '└─ ' : '';
                                @endphp
                                <option value="{{ $id }}"
                                    {{ old('folder_id', $document->folder_id) == $id ? 'selected' : '' }}>
                                    {!! $indent !!}{{ $folderName }}
                                </option>
                            @endforeach
                        </select>
                        <small style="display: block; margin-top: 5px; color: #64748b; font-size: 0.75rem;">
                            <i data-lucide="corner-left-up"
                                style="width:12px; vertical-align:middle; margin-right:3px;"></i>
                            {{ __('Belgenin saklanacağı klasörü seçiniz.') }}
                        </small>
                    </div>

                    <div class="form-group iso-focus-wrap" id="iso-target-privacy_level">
                        <label class="form-label" style="font-weight: 600;">{{ __('Gizlilik Seviyesi') }} <span
                                class="text-danger">*</span> @include('partials.iso10013-tip', ['tip' => 'privacy_access'])</label>
                        <select name="privacy_level" id="privacyLevelSelect" class="form-control" required
                            style="width: 100%; padding: 12px; border: 1px solid var(--border-color); border-radius: 6px;">
                            @foreach ($privacyLevels as $key => $label)
                                <option value="{{ $key }}"
                                    {{ old('privacy_level', $document->privacy_level) == $key ? 'selected' : '' }}>
                                    {{ __($label) }}</option>
                            @endforeach
                        </select>

                        {{-- Dinamik Açıklama Kutusu --}}
                        <div id="privacy-desc-box"
                            style="display: none; margin-top: 8px; padding: 12px; border-radius: 6px; background-color: #f0fdf4; border-left: 4px solid #22c55e; font-size: 0.85rem; color: #166534;">
                            <!-- JS ile dolacak -->
                        </div>
                        <small style="display: block; margin-top: 5px; color: #64748b; font-size: 0.75rem;">
                            <i data-lucide="corner-left-up"
                                style="width:12px; vertical-align:middle; margin-right:3px;"></i>
                            {{ __('Belgenin gizlilik seviyesini seçiniz.') }}
                        </small>
                    </div>
                </div>

                <div class="form-grid" style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 30px;">
                    <div class="form-group iso-focus-wrap" id="iso-target-document_type_id">
                        <label class="form-label" style="font-weight: 600;">{{ __('Doküman Tipi') }} <span
                                class="text-danger">*</span></label>
                        <select name="document_type_id" id="documentTypeSelect" class="form-control" required
                            style="width: 100%; padding: 12px; border: 1px solid var(--border-color); border-radius: 6px;">
                            <option value="">{{ __('-- Lütfen Seçiniz --') }}</option>
                            @foreach ($documentTypes as $type)
                                <option value="{{ $type->id }}"
                                    {{ old('document_type_id', $document->document_type_id) == $type->id ? 'selected' : '' }}>
                                    📄 {{ __($type->name) }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="form-group iso-focus-wrap" id="iso-target-related_department_id">
                        <label class="form-label" style="font-weight: 600;">{{ __('İlgili Departman') }}</label>
                        @if (!empty($canSelectAnyDepartment))
                            <select name="related_department_id" class="form-control"
                                style="width: 100%; padding: 12px; border: 1px solid var(--border-color); border-radius: 6px;">
                                <option value="">{{ __('-- Otomatik (Klasör / Genel) --') }}</option>
                                @foreach ($departments as $dept)
                                    <option value="{{ $dept->id }}"
                                        {{ old('related_department_id', $document->related_department_id) == $dept->id ? 'selected' : '' }}>
                                        {{ $dept->name }}
                                    </option>
                                @endforeach
                            </select>
                            <small style="display: block; margin-top: 5px; color: #64748b; font-size: 0.75rem;">
                                {{ __('Yönetici yetkisiyle belgenin bağlı olduğu departmanı belirleyebilirsiniz (tek departmanlı izole klasörlerde klasör departmanı korunur).') }}
                            </small>
                        @else
                            <div style="width: 100%; padding: 12px; border: 1px solid var(--border-color); border-radius: 6px; background: #f8fafc; color: var(--text-color); font-weight: 500; display: flex; align-items: center; gap: 8px;">
                                <i data-lucide="building-2" style="width: 16px; color: #2563eb; flex-shrink: 0;"></i>
                                <span>{{ $document->relatedDepartment?->name ?? __('Genel (Tüm Şirket)') }}</span>
                            </div>
                            <small style="display: block; margin-top: 5px; color: #64748b; font-size: 0.75rem;">
                                {{ __('Departman bilgisi bilgi güvenliği gereği klasör ve kullanıcı biriminize göre otomatik korunur.') }}
                            </small>
                        @endif
                    </div>
                </div>

                {{-- İLGİLİ PERSONEL / ÖZLÜK SAHİBİ (İK & PERSONEL) --}}
                <div class="form-grid" style="display: grid; grid-template-columns: 1fr; gap: 20px; margin-bottom: 24px;">
                    <div class="form-group iso-focus-wrap" id="iso-target-subject_user_id">
                        <label class="form-label" style="font-weight: 600;">👤 {{ __('İlgili Personel / Özlük Sahibi (Opsiyonel)') }}</label>
                        <select name="subject_user_id" id="subjectUserEditSelect" class="form-control"
                            style="width: 100%; padding: 10px 12px; border: 1px solid var(--border-color); border-radius: 6px;">
                            <option value="">{{ __('-- Personel Bağlı Değil (Genel Kurumsal Belge) --') }}</option>
                            @foreach ($allEmployees ?? [] as $emp)
                                <option value="{{ $emp->id }}"
                                    {{ (string) old('subject_user_id', $document->subject_user_id) === (string) $emp->id ? 'selected' : '' }}>
                                    {{ $emp->display_label }}{{ !$emp->is_active ? ' [Pasif]' : '' }}
                                </option>
                            @endforeach
                        </select>
                        <small style="display: block; margin-top: 5px; color: #64748b; font-size: 0.75rem;">
                            {{ __('Belge belirli bir çalışana aitse (sözleşme, sağlık raporu, zimmet, sertifika, tutanak vb.) ilgili personeli seçerek özlük dosyasıyla ilişkilendirebilirsiniz.') }}
                        </small>
                    </div>
                </div>

                <div id="dynamic-custom-fields-container"
                    style="display: none; padding: 20px; background: #f8fafc; border: 1px dashed #cbd5e1; border-radius: 8px; margin-bottom: 25px;">
                </div>

                {{-- ISO 10013:2021 Md. 4.4.6 — DOKÜMAN KAYNAĞI (İÇ / DIŞ KAYNAKLI) --}}
                @php
                    $existingMeta = is_array($document->metadata) ? $document->metadata : [];
                    $isoOrigin = old('metadata.iso_origin', $existingMeta['iso_origin'] ?? 'internal');
                    $isoExternalSource = old('metadata.iso_external_source', $existingMeta['iso_external_source'] ?? '');
                @endphp
                <div id="iso-target-iso_origin" class="iso-focus-wrap" style="padding: 18px 20px; background: #f8fafc; border: 1px solid #e2e8f0; border-left: 4px solid #2563eb; border-radius: 8px;">
                    <div style="font-weight: 700; font-size: 0.92rem; color: var(--primary-color); margin-bottom: 12px; display: flex; align-items: center; flex-wrap: wrap; gap: 6px;">
                        <i data-lucide="globe-2" style="width: 17px; color: #2563eb;"></i>
                        {{ __('Doküman Kaynağı (İç / Dış Kaynaklı Kontrolü)') }}
                        @include('partials.iso10013-tip', ['tip' => 'external_origin'])
                    </div>
                    <div style="display: grid; grid-template-columns: 1fr 2fr; gap: 16px; align-items: end;">
                        <div class="form-group" style="margin: 0;">
                            <label class="form-label" style="font-weight: 600; font-size: 0.85rem;">{{ __('Kaynak Türü') }}</label>
                            <select name="metadata[iso_origin]" id="isoOriginSelect" class="form-control"
                                onchange="document.getElementById('isoExternalSourceWrap').style.display = this.value === 'external' ? 'block' : 'none';"
                                style="width: 100%; padding: 10px 12px; border: 1px solid var(--border-color); border-radius: 6px;">
                                <option value="internal" {{ $isoOrigin !== 'external' ? 'selected' : '' }}>{{ __('İç Kaynaklı (Kurum İçi Üretilen)') }}</option>
                                <option value="external" {{ $isoOrigin === 'external' ? 'selected' : '' }}>{{ __('Dış Kaynaklı (Standart / Mevzuat / Müşteri / Tedarikçi)') }}</option>
                            </select>
                        </div>
                        <div class="form-group" id="isoExternalSourceWrap" style="margin: 0; display: {{ $isoOrigin === 'external' ? 'block' : 'none' }};">
                            <label class="form-label" style="font-weight: 600; font-size: 0.85rem;">{{ __('Dış Kaynak Kurum / Standart Adı') }}</label>
                            <input type="text" name="metadata[iso_external_source]" value="{{ $isoExternalSource }}" class="form-control"
                                placeholder="{{ __('Örn: TSE, ISO, Resmi Gazete, Müşteri Teknik Şartnamesi...') }}"
                                style="width: 100%; padding: 10px 12px; border: 1px solid var(--border-color); border-radius: 6px;">
                        </div>
                    </div>

                    @if (!empty($isoStandards))
                        @php
                            $manualSelectedIsos = old('metadata.iso_standards', is_array($existingMeta['iso_standards'] ?? null) ? $existingMeta['iso_standards'] : []);
                        @endphp
                        <div style="margin-top: 16px; padding-top: 14px; border-top: 1px dashed #cbd5e1;">
                            <div style="font-size: 0.84rem; font-weight: 700; color: #1e3a8a; margin-bottom: 6px;">
                                {{ __('Belgeye Özel Ek ISO Standartları (Opsiyonel)') }}
                            </div>
                            <div style="font-size: 0.76rem; color: #64748b; margin-bottom: 10px;">
                                {{ __('Departman/klasör/gizlilik kuralıyla otomatik eşleşen standartlar zaten denetlenir; ayrıca bu belgeye özel ek ISO standartları bağlayabilirsiniz.') }}
                            </div>
                            <div style="display: flex; flex-wrap: wrap; gap: 8px;">
                                @foreach ($isoStandards as $isoStd)
                                    @php
                                        $isManual = in_array($isoStd['id'], (array) $manualSelectedIsos, true);
                                        $isAuto = in_array($isoStd['id'], (array) ($autoMatchedIsoIds ?? []), true);
                                        $clr = $isoStd['badge_color'] ?? '#1d4ed8';
                                    @endphp
                                    <label style="display: inline-flex; align-items: center; gap: 6px; background: #fff; border: 1px solid {{ ($isManual || $isAuto) ? $clr : '#cbd5e1' }}; border-radius: 8px; padding: 5px 10px; font-size: 0.78rem; cursor: pointer;">
                                        <input type="checkbox" name="metadata[iso_standards][]" value="{{ $isoStd['id'] }}" {{ $isManual ? 'checked' : '' }}>
                                        <span style="font-weight: 700; color: {{ $clr }};">{{ $isoStd['code'] }}</span>
                                        <span style="color: #475569;">{{ $isoStd['name'] }}</span>
                                        @if ($isAuto && !$isManual)
                                            <span style="font-size: 0.68rem; background: #eff6ff; color: #1d4ed8; padding: 1px 6px; border-radius: 999px; font-weight: 700;">{{ __('Otomatik') }}</span>
                                        @endif
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    @endif
                </div>
            </div>
        </div>

        <div class="card glass-card"
            style="border-radius: var(--border-radius); border: 1px solid var(--border-color); background: var(--surface-color); box-shadow: var(--card-shadow); overflow: hidden; margin-bottom: 30px;">
            <div class="card-header"
                style="padding: 20px 25px; border-bottom: 1px solid var(--border-color); background: #f8fafc; font-weight: 600; font-size: 1.1rem; color: var(--primary-color); display: flex; align-items: center; flex-wrap: wrap; gap: 8px;">
                <i data-lucide="archive" style="color: var(--text-muted);"></i> {{ __('Saklama ve İmha Süreleri') }}
                @include('partials.iso10013-tip', ['tip' => 'retention_preservation'])
            </div>

            <div class="card-body" style="padding: 30px;">
                <div id="iso-target-retention" class="form-grid iso-focus-wrap"
                    style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 20px;">
                    <div class="form-group">
                        <label class="form-label"
                            style="font-weight: 600;">{{ __('Bölümde Saklama Süresi (Yıl)') }}</label>
                        <input type="number" name="department_retention_years" class="form-control"
                            value="{{ old('department_retention_years', $document->department_retention_years) }}"
                            min="0"
                            style="width: 100%; padding: 12px; border: 1px solid var(--border-color); border-radius: 6px;">
                    </div>

                    <div class="form-group">
                        <label class="form-label"
                            style="font-weight: 600;">{{ __('Arşivde Saklama Süresi (Yıl)') }}</label>
                        <input type="number" name="archive_retention_years" class="form-control"
                            value="{{ old('archive_retention_years', $document->archive_retention_years) }}"
                            min="0"
                            style="width: 100%; padding: 12px; border: 1px solid var(--border-color); border-radius: 6px;">
                    </div>
                </div>

                <div class="form-grid" style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px;">
                    <div class="form-group iso-focus-wrap" id="iso-target-expire_at">
                        <label class="form-label" style="font-weight: 600;">{{ __('Geçerlilik Bitiş Tarihi') }}</label>
                        <input type="date" name="expire_at" class="form-control"
                            value="{{ old('expire_at', $document->expire_at ? \Carbon\Carbon::parse($document->expire_at)->format('Y-m-d') : '') }}"
                            style="width: 100%; padding: 12px; border: 1px solid var(--border-color); border-radius: 6px;">
                    </div>
                    <div class="form-group iso-focus-wrap" id="iso-target-review_at">
                        <label class="form-label" style="font-weight: 600;">{{ __('Periyodik Gözden Geçirme Tarihi (ISO 9001)') }} @include('partials.iso10013-tip', ['tip' => 'periodic_review'])</label>
                        <input type="date" name="review_at" class="form-control"
                            value="{{ old('review_at', $document->review_at ? \Carbon\Carbon::parse($document->review_at)->format('Y-m-d') : '') }}"
                            style="width: 100%; padding: 12px; border: 1px solid var(--border-color); border-radius: 6px;">
                    </div>
                    <div class="form-group mt-3">
                        <label class="form-label"
                            style="font-size:0.85rem; font-weight:600; display:flex; align-items:center; gap:5px; margin-bottom:5px;">
                            <i data-lucide="info" style="width:14px; color:var(--text-muted);"></i> Geçerlilik Özel Durum
                            / Açıklama
                            <span style="font-size:0.7rem; color:#94a3b8; font-weight:normal;">(Opsiyonel)</span>
                        </label>
                        <textarea name="validity_description" class="form-control" rows="3"
                            placeholder="Örn: Sözleşme 1 yıllıktır ancak taraflarca feshedilmediği sürece otomatik uzar..."
                            style="width:100%; padding:10px; border:1px solid var(--border-color); border-radius:6px; resize:vertical;">{{ old('validity_description', $document->validity_description) }}</textarea>
                    </div>

                    <div class="form-group">
                        <label class="form-label" style="font-weight: 600;">{{ __('Etiketler (Opsiyonel)') }}</label>
                        @php $selectedTags = $document->tags->pluck('id')->toArray(); @endphp
                        <select name="tags[]" id="visionaryTagsEdit" class="form-control" multiple="multiple"
                            style="width: 100%;">
                            @foreach ($tags as $tag)
                                <option value="{{ $tag->id }}"
                                    {{ in_array($tag->id, old('tags', $selectedTags)) ? 'selected' : '' }}>
                                    {{ $tag->name }}</option>
                            @endforeach
                        </select>
                        <small class="text-muted"
                            style="display: block; margin-top: 8px; font-size: 0.85rem; background: #f8fafc; padding: 10px; border-radius: 6px; border-left: 3px solid #3498db;">
                            💡 {{ __('Etiket eklemek için yazıp Enter\'a basın.') }}
                        </small>
                    </div>
                </div>
            </div>
        </div>

        <div class="form-actions" style="display: flex; gap: 15px; justify-content: flex-end; margin-bottom: 50px;">
            <a href="{{ route('documents.show', $document->id) }}" class="btn btn-outline-secondary"
                style="padding: 12px 25px;">{{ __('İptal Et') }}</a>
            <button type="submit" class="btn btn-primary" style="padding: 12px 35px; font-weight: bold;">
                <i data-lucide="save" style="width: 18px; margin-right: 5px;"></i> {{ __('Değişiklikleri Kaydet') }}
            </button>
        </div>
    </form>

    <script>
        window.existingMetadata = {!! json_encode($document->metadata ?? []) !!};
        window.dmsEmployees = @json($employeesForJs ?? []);
    </script>
@endsection

@push('scripts')
    {{-- Select2 ve jQuery motorlarını buraya da ekliyoruz --}}
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>

    <style>
        .select2-container .select2-selection--multiple {
            border: 1px solid var(--border-color);
            border-radius: 6px;
            padding: 5px;
            min-height: 45px;
        }

        .select2-container--default .select2-selection--multiple .select2-selection__choice {
            background-color: #eef2ff;
            border: 1px solid #c7d2fe;
            color: #4f46e5;
            border-radius: 4px;
            padding: 4px 8px;
        }

        .spin {
            animation: spin 1s linear infinite;
        }

        @keyframes spin {
            from {
                transform: rotate(0deg);
            }

            to {
                transform: rotate(360deg);
            }
        }
    </style>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            lucide.createIcons();

            // Etiketleri ve Personel Seçiciyi Select2 ile güçlendiriyoruz
            $(document).ready(function() {
                $('#visionaryTagsEdit').select2({
                    placeholder: "{{ __('Etiketleri düzenleyin...') }}",
                    allowClear: true,
                    tags: true,
                    tokenSeparators: [',']
                });
                $('#subjectUserEditSelect').select2({
                    placeholder: "{{ __('-- Personel Bağlı Değil --') }}",
                    allowClear: true,
                    width: '100%'
                });
            });

            // GİZLİLİK SEVİYESİ AÇIKLAMA MOTORU (Yeni Eklendi)
            const privacySelect = document.getElementById('privacyLevelSelect');
            const descBox = document.getElementById('privacy-desc-box');

            const privacyDescriptions = {
                'public': 'Şirketteki <strong>herkes</strong> görebilir. Belgenin hangi departman klasöründe olduğu fark etmez.',
                'confidential': 'Sadece <strong>bu klasörün ait olduğu departmanda çalışanlar</strong> görebilir. Diğer departmanlara kapalıdır.',
                'strictly_confidential': 'Kendi departmanınızın klasöründe olsa bile, sadece <strong>özel yetki verilmiş kişiler</strong> görebilir.',
                'board_only': 'Sadece <strong>Yönetim Kurulu</strong> üyeleri görebilir. Şirketteki başka hiç kimse erişemez.'
            };

            if (privacySelect) {
                function updatePrivacyDesc() {
                    const selected = privacySelect.value;
                    if (selected) {
                        descBox.style.display = 'block';
                        const explanation = privacyDescriptions[selected] ||
                            'Bu gizlilik seviyesine atanan özel yetkilere sahip kişiler dışında kimse bu belgeyi göremez.';
                        descBox.innerHTML =
                            `<i data-lucide="shield-check" style="width:16px; vertical-align:middle; margin-right:4px;"></i> ${explanation}`;
                        lucide.createIcons();
                    } else {
                        descBox.style.display = 'none';
                    }
                }

                privacySelect.addEventListener('change', updatePrivacyDesc);
                updatePrivacyDesc(); // Sayfa yüklendiğinde mevcut seçime göre kutuyu aç
            }

            // Dinamik Alanlar Fetch Mekanizması
            const typeSelect = document.getElementById('documentTypeSelect');
            const fieldsContainer = document.getElementById('dynamic-custom-fields-container');
            const existingMetadata = window.existingMetadata || {};

            if (typeSelect && fieldsContainer) {
                if (typeSelect.value) fetchFields(typeSelect.value);
                typeSelect.addEventListener('change', function() {
                    fetchFields(this.value);
                });
            }

            function fetchFields(typeId) {
                fieldsContainer.innerHTML =
                    '<div class="text-center"><i data-lucide="loader" class="spin"></i> {{ __('Yükleniyor...') }}</div>';
                fieldsContainer.style.display = 'block';
                lucide.createIcons();

                fetch(`{{ url('/api/document-types') }}/${typeId}/fields`, {
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest',
                            'Accept': 'application/json'
                        }
                    })
                    .then(response => response.json())
                    .then(fields => {
                        fieldsContainer.innerHTML = '';
                        if (fields && fields.length > 0) {
                            let html =
                                '<h4 style="margin-bottom:15px; font-size:0.95rem;">{{ __('Özel Alanlar') }}</h4><div style="display:grid; grid-template-columns:1fr 1fr; gap:15px;">';
                            fields.forEach(field => {
                                const rawVal = existingMetadata[field.name] ?? '';
                                const safeVal = String(rawVal)
                                    .replace(/&/g, '&amp;')
                                    .replace(/</g, '&lt;')
                                    .replace(/>/g, '&gt;')
                                    .replace(/"/g, '&quot;');
                                const fType = String(field.type || 'text').toLowerCase();
                                const reqAttr = field.required ? 'required' : '';
                                let inputHtml = '';
                                if (fType === 'textarea') {
                                    inputHtml = `<textarea name="metadata[${field.name}]" rows="2" class="form-control" style="width:100%; padding:10px; border:1px solid var(--border-color); border-radius:6px;" ${reqAttr}>${safeVal}</textarea>`;
                                } else if (fType === 'select') {
                                    const opts = Array.isArray(field.options) ? field.options : [];
                                    let optHtml = '<option value="">-- Seçiniz --</option>';
                                    opts.forEach(o => {
                                        const so = String(o).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
                                        const sel = String(o) === String(rawVal) ? ' selected' : '';
                                        optHtml += `<option value="${so}"${sel}>${so}</option>`;
                                    });
                                    inputHtml = `<select name="metadata[${field.name}]" class="form-control" style="width:100%; padding:10px; border:1px solid var(--border-color); border-radius:6px; background:#fff;" ${reqAttr}>${optHtml}</select>`;
                                } else if (fType === 'user') {
                                    let uOptHtml = '<option value="">-- Personel Seçiniz --</option>';
                                    (window.dmsEmployees || []).forEach(emp => {
                                        const elabel = String(emp.label || emp.name).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
                                        const sel = String(emp.id) === String(rawVal) ? ' selected' : '';
                                        uOptHtml += `<option value="${emp.id}"${sel}>${elabel}</option>`;
                                    });
                                    inputHtml = `<select name="metadata[${field.name}]" class="form-control dms-edit-user-meta-select" style="width:100%; padding:10px; border:1px solid var(--border-color); border-radius:6px; background:#fff;" ${reqAttr}>${uOptHtml}</select>`;
                                } else {
                                    const stepAttr = (fType === 'number' || fType === 'integer') ? ' step="any"' : '';
                                    inputHtml = `<input type="${fType === 'integer' ? 'number' : fType}"${stepAttr} name="metadata[${field.name}]" value="${safeVal}" class="form-control" style="width:100%; padding:10px; border:1px solid var(--border-color); border-radius:6px;" ${reqAttr}>`;
                                }
                                html += `<div class="form-group">
                                <label style="display:block; font-size:0.85rem; font-weight:600; margin-bottom:5px;">${field.label}</label>
                                ${inputHtml}
                            </div>`;
                            });
                            html += '</div>';
                            fieldsContainer.innerHTML = html;
                            if (window.jQuery && jQuery.fn.select2) {
                                jQuery('.dms-edit-user-meta-select').select2({
                                    placeholder: '-- Personel Seçiniz --',
                                    allowClear: true,
                                    width: '100%'
                                });
                            }
                        } else {
                            fieldsContainer.style.display = 'none';
                        }
                    });
            }
            // --- ISO UYUMLULUK EKSİK ALAN OTOMATİK KAYDIRMA VE YANAR-DÖNER VURGU ---
            (function initIsoFocusHighlight() {
                const params = new URLSearchParams(window.location.search);
                const focusKey = (params.get('iso_focus') || '').trim();
                const hintText = (params.get('iso_hint') || '').trim();
                if (!focusKey || !/^[a-z0-9_]+$/i.test(focusKey)) return;

                const targetEl = document.getElementById('iso-target-' + focusKey);
                if (!targetEl) return;

                setTimeout(() => {
                    targetEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    targetEl.classList.add('iso-edit-target-pulse');

                    // Alanın üstüne dikkat çekici yönlendirme bandı ekle
                    const badge = document.createElement('div');
                    badge.className = 'iso-edit-focus-banner';
                    const strong = document.createElement('strong');
                    strong.textContent = '🎯 ISO Düzeltme Hedefi: ';
                    badge.appendChild(strong);
                    badge.appendChild(document.createTextNode(
                        (hintText ? (hintText + ' — ') : '') +
                        'Bu alanı güncelleyip sayfanın altından "Değişiklikleri Kaydet" butonuna basın.'
                    ));
                    targetEl.prepend(badge);

                    // İlk input/select elemanına odaklan
                    const firstInput = targetEl.querySelector('input:not([type="hidden"]), select, textarea');
                    if (firstInput) {
                        setTimeout(() => {
                            try { firstInput.focus({ preventScroll: true }); } catch (e) {}
                        }, 350);

                        const stopPulse = () => {
                            targetEl.classList.remove('iso-edit-target-pulse');
                            targetEl.classList.add('iso-edit-target-done');
                        };
                        firstInput.addEventListener('change', stopPulse, { once: true });
                        firstInput.addEventListener('input', stopPulse, { once: true });
                    }
                }, 180);
            })();
        });
    </script>
    <style>
        .iso-focus-wrap {
            transition: box-shadow 0.25s ease, border-color 0.25s ease, background-color 0.25s ease;
            border-radius: 10px;
        }
        @keyframes isoEditTargetPulse {
            0%, 100% {
                background-color: #fffbeb;
                box-shadow: 0 0 0 3px #f59e0b, 0 0 0 0 rgba(245, 158, 11, 0.45);
            }
            50% {
                background-color: #fef3c7;
                box-shadow: 0 0 0 4px #2563eb, 0 0 26px 8px rgba(245, 158, 11, 0.42);
            }
        }
        .iso-edit-target-pulse {
            padding: 14px !important;
            animation: isoEditTargetPulse 1.05s ease-in-out infinite;
        }
        .iso-edit-target-done {
            padding: 14px !important;
            background-color: #f0fdf4 !important;
            box-shadow: 0 0 0 2px #16a34a !important;
        }
        .iso-edit-focus-banner {
            background: linear-gradient(135deg, #fef3c7, #fde68a);
            color: #92400e;
            border: 1px solid #f59e0b;
            border-left: 4px solid #d97706;
            border-radius: 8px;
            padding: 8px 12px;
            font-size: 0.8rem;
            margin-bottom: 10px;
            line-height: 1.45;
            grid-column: 1 / -1;
        }
    </style>
@endpush
