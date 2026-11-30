<div class="dms-batch-workspace" id="dmsBatchWorkspace">
    {{-- ÜST ARAÇ ÇUBUĞU: İstatistikler, Görünüm Seçici ve Hızlı Aksiyonlar --}}
    <div class="dms-batch-toolbar">
        <div class="dms-batch-stats-pills">
            <span class="dms-stat-pill" id="batchStatTotal">
                <i data-lucide="files" style="width: 14px;"></i> <span id="statTotalCount">0</span> {{ __('Dosya') }} (<span id="statTotalSize">0.00 MB</span>)
            </span>
            <span class="dms-stat-pill pill-new" id="batchStatNew">
                <i data-lucide="sparkles" style="width: 14px;"></i> <span id="statNewCount">0</span> {{ __('Yeni Belge') }}
            </span>
            <span class="dms-stat-pill pill-rev" id="batchStatRev">
                <i data-lucide="refresh-cw" style="width: 14px;"></i> <span id="statRevCount">0</span> {{ __('Revizyon') }}
            </span>
            <span class="dms-stat-pill pill-conflict" id="batchStatConflict" style="display: none;">
                <i data-lucide="alert-triangle" style="width: 14px;"></i> <span id="statConflictCount">0</span> {{ __('Çakışma') }}
            </span>
            <span class="dms-stat-pill pill-error" id="batchStatError" style="display: none;">
                <i data-lucide="x-circle" style="width: 14px;"></i> <span id="statErrorCount">0</span> {{ __('Hatalı') }}
            </span>
        </div>

        <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
            <button type="button" id="btnAddMoreFiles" class="btn btn-sm btn-outline-primary" style="display: none; align-items: center; gap: 5px; font-weight: 600;">
                <i data-lucide="plus" style="width: 15px;"></i> {{ __('Daha Fazla Dosya Ekle') }}
            </button>

            <button type="button" id="btnRetryFailedOnly" class="btn btn-sm btn-danger" style="display: none; align-items: center; gap: 5px; font-weight: 600;">
                <i data-lucide="rotate-ccw" style="width: 15px;"></i> {{ __('Sadece Hatalıları Tekrar Dene') }}
            </button>

            <button type="button" id="btnClearAllFiles" class="btn btn-sm btn-outline-secondary" style="display: none; align-items: center; gap: 5px;">
                <i data-lucide="trash-2" style="width: 15px;"></i> {{ __('Listeyi Temizle') }}
            </button>

            <div class="dms-view-switcher" role="group" aria-label="{{ __('Görünüm Modu') }}">
                <button type="button" class="dms-view-btn active" data-view="grid" id="btnViewGrid" title="{{ __('Kart (Grid) Görünümü') }}">
                    <i data-lucide="layout-grid" style="width: 15px;"></i> {{ __('Grid') }}
                </button>
                <button type="button" class="dms-view-btn" data-view="list" id="btnViewList" title="{{ __('Liste Görünümü') }}">
                    <i data-lucide="list" style="width: 15px;"></i> {{ __('Liste') }}
                </button>
            </div>
        </div>
    </div>

    {{-- GENEL TOPLU YÜKLEME İLERLEME BARI (Yükleme Başladığında Görünür) --}}
    <div id="batchMasterProgressBox" style="display: none; padding: 14px 22px; background: #eff6ff; border-bottom: 1px solid #bfdbfe;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px; font-size: 0.85rem; font-weight: 600; color: #1e3a8a;">
            <span id="batchMasterProgressText">{{ __('Toplu yükleme devam ediyor...') }}</span>
            <span id="batchMasterProgressCounter">0 / 0</span>
        </div>
        <div class="dms-progress-track" style="height: 9px; background: #dbeafe;">
            <div class="dms-progress-bar" id="batchMasterProgressBar" style="width: 0%;"></div>
        </div>
    </div>

    {{-- SÜRÜKLE-BIRAK (DROPZONE) ALANI --}}
    <input type="file" id="batchHiddenFileInput" multiple style="display: none;"
        accept=".pdf,.doc,.docx,.xls,.xlsx,.png,.jpg,.jpeg,.zip,.rar,.html">

    <div class="dms-dropzone" id="batchDropzone">
        <div class="dms-dropzone-icon">
            <i data-lucide="upload-cloud" style="width: 34px; height: 34px;"></i>
        </div>
        <div style="flex: 1;">
            <h3 style="margin: 0 0 6px 0; font-size: 1.18rem; color: var(--primary-color, #1e3a8a); font-weight: 700;">
                {{ __('Dosyaları Buraya Sürükleyip Bırakın veya Bilgisayarınızdan Seçin') }}
            </h3>
            <p style="margin: 0; font-size: 0.86rem; color: #64748b; line-height: 1.45;">
                {{ __('Dosya adındaki doküman kodundan (ör. PR-OPX-001) veya belge başlığından sistemdeki mevcut belgelerle otomatik revizyon eşleştirmesi yapılır.') }}
                <br>
                <span style="font-size: 0.78rem; color: #94a3b8;">
                    {{ __('İzinli Formatlar: PDF, Word, Excel, PNG, JPG, ZIP, RAR, HTML | Dosya Başına Maksimum: :max MB', ['max' => config('dms.uploads.max_single_file_size', 20)]) }}
                </span>
            </p>
        </div>
        <div class="dropzone-action-wrap" style="margin-top: 14px;">
            <span class="btn btn-primary" style="display: inline-flex; align-items: center; gap: 8px; padding: 10px 22px; font-weight: 600; pointer-events: none;">
                <i data-lucide="folder-open" style="width: 18px;"></i> {{ __('Dosyaları Seç') }}
            </span>
        </div>
    </div>

    {{-- DOSYA KARTLARI ALANI (Grid veya List) --}}
    <div id="batchCardsContainer" class="dms-cards-grid" style="display: none;"></div>
</div>
