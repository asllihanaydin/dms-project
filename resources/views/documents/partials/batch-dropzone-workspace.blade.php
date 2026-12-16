<div class="dms-batch-workspace" id="dmsBatchWorkspace">
    {{-- ÜST ARAÇ ÇUBUĞU: Dosya Sayısı, Görünüm Seçici ve Hızlı Aksiyonlar --}}
    <div class="dms-batch-toolbar">
        <div class="dms-batch-stats-pills">
            <span class="dms-stat-pill" id="batchStatTotal">
                <i data-lucide="files" style="width: 14px;"></i> <span id="statTotalCount">0</span> {{ __('Dosya') }} (<span id="statTotalSize">0.00 MB</span>)
            </span>
            {{-- Gizli tutulan eski sayaçlar (JS referans uyumluluğu için) --}}
            <span id="batchStatNew" style="display: none;"><span id="statNewCount">0</span></span>
            <span id="batchStatRev" style="display: none;"><span id="statRevCount">0</span></span>
            <span id="batchStatConflict" style="display: none;"><span id="statConflictCount">0</span></span>
            <span class="dms-stat-pill pill-error" id="batchStatError" style="display: none;">
                <i data-lucide="x-circle" style="width: 14px;"></i> <span id="statErrorCount">0</span> {{ __('Hatalı') }}
            </span>
        </div>

        <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
            <button type="button" id="btnAddMoreFiles" class="btn btn-sm btn-outline-primary" style="display: none; align-items: center; gap: 5px; font-weight: 600;">
                <i data-lucide="plus" style="width: 15px;"></i> {{ __('Dosya Ekle') }}
            </button>

            <button type="button" id="btnRetryFailedOnly" class="btn btn-sm btn-danger" style="display: none; align-items: center; gap: 5px; font-weight: 600;">
                <i data-lucide="rotate-ccw" style="width: 15px;"></i> {{ __('Hatalıları Tekrar Dene') }}
            </button>

            <button type="button" id="btnClearAllFiles" class="btn btn-sm btn-outline-secondary" style="display: none; align-items: center; gap: 5px;">
                <i data-lucide="trash-2" style="width: 15px;"></i> {{ __('Temizle') }}
            </button>

            <div class="dms-view-switcher" role="group" aria-label="{{ __('Görünüm Modu') }}">
                <button type="button" class="dms-view-btn active" data-view="grid" id="btnViewGrid" title="{{ __('Kart Görünümü') }}">
                    <i data-lucide="layout-grid" style="width: 15px;"></i> {{ __('Kart') }}
                </button>
                <button type="button" class="dms-view-btn" data-view="list" id="btnViewList" title="{{ __('Liste Görünümü') }}">
                    <i data-lucide="list" style="width: 15px;"></i> {{ __('Liste') }}
                </button>
            </div>
        </div>
    </div>

    {{-- GENEL YÜKLEME İLERLEME BARI (Yükleme Başladığında Görünür) --}}
    <div id="batchMasterProgressBox" style="display: none; padding: 14px 22px; background: #eff6ff; border-bottom: 1px solid #bfdbfe;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px; font-size: 0.85rem; font-weight: 600; color: #1e3a8a;">
            <span id="batchMasterProgressText">{{ __('Belgeler yükleniyor...') }}</span>
            <span id="batchMasterProgressCounter">0 / 0</span>
        </div>
        <div class="dms-progress-track" style="height: 9px; background: #dbeafe;">
            <div class="dms-progress-bar" id="batchMasterProgressBar" style="width: 0%;"></div>
        </div>
    </div>

    {{-- SÜRÜKLE-BIRAK (DROPZONE) ALANI --}}
    <input type="file" id="batchHiddenFileInput" multiple style="display: none;"
        accept="{{ app(\App\Services\UploadFileSecurityService::class)->acceptAttribute() }}">

    <div class="dms-dropzone" id="batchDropzone">
        <div class="dms-dropzone-icon">
            <i data-lucide="upload-cloud" style="width: 34px; height: 34px;"></i>
        </div>
        <div style="flex: 1;">
            <h3 style="margin: 0 0 6px 0; font-size: 1.18rem; color: var(--primary-color, #1e3a8a); font-weight: 700;">
                {{ __('Dosyaları Buraya Sürükleyip Bırakın veya Bilgisayarınızdan Seçin') }}
            </h3>
            <p style="margin: 0; font-size: 0.86rem; color: #64748b; line-height: 1.45;">
                {{ __('Tek bir dosya veya birden fazla dosyayı aynı anda seçip yükleyebilirsiniz.') }}
                <br>
                <span style="font-size: 0.78rem; color: #94a3b8;">
                    {{ __('İzinli Formatlar: PDF, Word (.doc/.docx/.docm/.rtf/.odt), Excel, PowerPoint, UYAP (.udf), PNG, JPG, ZIP/RAR/7Z, TXT, HTML | Dosya Başına Maksimum: :max MB', ['max' => config('dms.uploads.max_single_file_size', 20)]) }}
                </span>
            </p>
        </div>
        <div class="dropzone-action-wrap" style="margin-top: 14px;">
            <span class="btn btn-primary" style="display: inline-flex; align-items: center; gap: 8px; padding: 10px 22px; font-weight: 600; pointer-events: none;">
                <i data-lucide="folder-open" style="width: 18px;"></i> {{ __('Dosya Seç') }}
            </span>
        </div>
    </div>

    {{-- DOSYA KARTLARI ALANI (Grid veya List) --}}
    <div id="batchCardsContainer" class="dms-cards-grid" style="display: none;"></div>
</div>
