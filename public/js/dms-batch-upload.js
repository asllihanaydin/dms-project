/**
 * KÖKSAN DMS - Faz 2: iLovePDF Tarzı Toplu Yükleme ve Akıllı Revizyon Orkestratörü
 * Modüler ES6 İstemci Motoru (Lazy PDF.js Thumbnail + Akıllı Eşleştirme + XHR Concurrency=2)
 */
(function () {
    'use strict';

    class DmsBatchUploadManager {
        constructor(config) {
            this.config = Object.assign({
                analyzeUrl: '/documents/batch/analyze',
                checkDuplicatesUrl: '/documents/batch/check-duplicates',
                searchTargetsUrl: '/documents/batch/search-targets',
                uploadItemUrl: '/documents/batch/upload-item',
                documentsIndexUrl: '/documents',
                docTypeFieldsBaseUrl: '/api/document-types',
                csrfToken: document.querySelector('meta[name="csrf-token"]')?.content || '',
                maxSingleFileSizeMB: 20,
                maxVideoFileSizeMB: 200,
                videoExtensions: ['mp4', 'webm', 'mov', 'm4v', 'avi', 'mkv'],
                allowedExtensions: ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'png', 'jpg', 'jpeg', 'zip', 'rar', 'html', 'xml', 'eml', 'msg', 'mp4', 'webm', 'mov', 'm4v', 'avi', 'mkv'],
                maxConcurrentUploads: 2,
                maxConcurrentPdfRenders: 2,
                users: [],
                employees: [],
                docTypes: [],
                flatFolders: {},
                privacyLevels: {}
            }, config || {});

            this.items = []; // Kuyruktaki dosya nesneleri
            this.viewMode = 'grid'; // 'grid' | 'list'
            this.isUploading = false;
            this.activeUploads = 0;
            this.activePdfRenders = 0;
            this.pdfRenderQueue = [];
            this.customFieldsCache = {};
            this.drawerTomSelect = null;
            this.bulkTagsTomSelect = null;
            this.bulkSubjectUserTomSelect = null;
            this.bulkApprovers = [];

            this.init();
        }

        init() {
            if (window.pdfjsLib) {
                window.pdfjsLib.GlobalWorkerOptions.workerSrc =
                    'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/2.16.105/pdf.worker.min.js';
            }

            this.cacheDom();
            this.preloadDocTypeCustomFields();
            this.initTomSelects();
            this.bindEvents();
            this.updateStatsAndToolbar();
            this.consumeGlobalDroppedFiles();
        }

        async consumeGlobalDroppedFiles() {
            if (!window.DmsDropBridge || typeof window.DmsDropBridge.consume !== 'function') {
                return;
            }
            try {
                const payload = await window.DmsDropBridge.consume();
                if (!payload || !Array.isArray(payload.files) || payload.files.length === 0) {
                    return;
                }

                // Hedef klasör bilgisi geldiyse yan panelde seçili olduğundan emin ol
                if (payload.folderId && this.bulkFolderId) {
                    const targetVal = String(payload.folderId);
                    if (this.bulkFolderId.value !== targetVal) {
                        this.bulkFolderId.value = targetVal;
                        this.bulkFolderId.dispatchEvent(new Event('change', { bubbles: true }));
                    }
                }

                // URL'deki ?from_drop=1 parametresini temizle (sayfa yenilenirse temiz kalsın)
                try {
                    const cleanUrl = new URL(window.location.href);
                    if (cleanUrl.searchParams.has('from_drop')) {
                        cleanUrl.searchParams.delete('from_drop');
                        window.history.replaceState({}, '', cleanUrl.toString());
                    }
                } catch (_) {}

                // Bırakılan dosyaları doğrudan toplu yükleme motoruna aktar
                this.handleFilesAdded(payload.files);
                if (window.lucide) {
                    window.lucide.createIcons();
                }

                if (window.DmsToast) {
                    const msg = payload.folderName
                        ? `${payload.files.length} dosya "${payload.folderName}" klasörü için hazırlandı!`
                        : `${payload.files.length} dosya yüklenecek şekilde hazırlandı. Sağ panelden hedef klasörü seçebilirsiniz.`;
                    window.DmsToast(msg, 'success', 4800);
                }
            } catch (err) {
                console.error('[DMS Drop Bridge] Bırakılan dosyalar yüklenemedi:', err);
            }
        }

        preloadDocTypeCustomFields() {
            (this.config.docTypes || []).forEach(dt => {
                if (!dt || !dt.id) return;
                let fields = dt.custom_fields;
                if (typeof fields === 'string' && fields.trim() !== '') {
                    try {
                        fields = JSON.parse(fields);
                    } catch (e) {
                        fields = [];
                    }
                }
                this.customFieldsCache[String(dt.id)] = Array.isArray(fields) ? fields : [];
            });
        }

        getCustomFieldsForDocType(docTypeId) {
            if (!docTypeId) return [];
            const key = String(docTypeId);
            if (Array.isArray(this.customFieldsCache[key])) {
                return this.customFieldsCache[key];
            }
            const dt = (this.config.docTypes || []).find(d => String(d.id) === key);
            if (!dt || !dt.custom_fields) return [];
            if (Array.isArray(dt.custom_fields)) {
                this.customFieldsCache[key] = dt.custom_fields;
                return dt.custom_fields;
            }
            if (typeof dt.custom_fields === 'string') {
                try {
                    const parsed = JSON.parse(dt.custom_fields);
                    this.customFieldsCache[key] = Array.isArray(parsed) ? parsed : [];
                    return this.customFieldsCache[key];
                } catch (e) {
                    return [];
                }
            }
            return [];
        }

        cacheDom() {
            this.dropzone = document.getElementById('batchDropzone');
            this.fileInput = document.getElementById('batchHiddenFileInput');
            this.cardsContainer = document.getElementById('batchCardsContainer');

            // Toolbar
            this.btnAddMore = document.getElementById('btnAddMoreFiles');
            this.btnRetryFailed = document.getElementById('btnRetryFailedOnly');
            this.btnClearAll = document.getElementById('btnClearAllFiles');
            this.btnViewGrid = document.getElementById('btnViewGrid');
            this.btnViewList = document.getElementById('btnViewList');

            // Stats
            this.statTotalCount = document.getElementById('statTotalCount');
            this.statTotalSize = document.getElementById('statTotalSize');
            this.statNewCount = document.getElementById('statNewCount');
            this.statRevCount = document.getElementById('statRevCount');
            this.statConflictCount = document.getElementById('statConflictCount');
            this.statErrorCount = document.getElementById('statErrorCount');
            this.batchStatConflict = document.getElementById('batchStatConflict');
            this.batchStatError = document.getElementById('batchStatError');

            // Master Progress
            this.masterProgressBox = document.getElementById('batchMasterProgressBox');
            this.masterProgressText = document.getElementById('batchMasterProgressText');
            this.masterProgressCounter = document.getElementById('batchMasterProgressCounter');
            this.masterProgressBar = document.getElementById('batchMasterProgressBar');

            // Sidebar Bulk Controls
            this.bulkApplyScope = document.getElementById('bulkApplyScope');
            this.bulkFolderId = document.getElementById('bulkFolderId');
            this.bulkDocumentTypeId = document.getElementById('bulkDocumentTypeId');
            this.bulkDepartmentId = document.getElementById('bulkDepartmentId');
            this.bulkCustomFieldsBox = document.getElementById('bulkCustomFieldsBox');
            this.bulkPrivacyLevel = document.getElementById('bulkPrivacyLevel');
            this.bulkSubjectUserId = document.getElementById('bulkSubjectUserId');
            this.bulkRevisionReason = document.getElementById('bulkRevisionReason');
            this.bulkExpireAt = document.getElementById('bulkExpireAt');
            this.bulkIsIndefinite = document.getElementById('bulkIsIndefinite');
            this.bulkReviewAt = document.getElementById('bulkReviewAt');
            this.bulkDeptRetention = document.getElementById('bulkDeptRetention');
            this.bulkArchRetention = document.getElementById('bulkArchRetention');
            this.bulkIsoOrigin = document.getElementById('bulkIsoOrigin');
            this.bulkIsoExternalSource = document.getElementById('bulkIsoExternalSource');
            this.btnApplyBulk = document.getElementById('btnApplyBulkToCards');
            this.btnStartUpload = document.getElementById('btnStartBatchUpload');
            this.btnStartText = document.getElementById('btnStartBatchText');
            this.bulkAppliedFeedback = document.getElementById('bulkAppliedFeedback');
            this.btnAddBulkApprover = document.getElementById('btnAddBulkApprover');
            this.bulkApproversList = document.getElementById('bulkApproversList');
            this.bulkWorkflowTemplateSelect = document.getElementById('bulkWorkflowTemplateSelect');
            this.bulkWorkflowTemplateNote = document.getElementById('bulkWorkflowTemplateNote');

            // Slide-over Drawer
            this.drawerOverlay = document.getElementById('batchItemDrawerOverlay');
            this.drawerClientId = document.getElementById('drawerItemClientId');
            this.drawerSubtitle = document.getElementById('drawerFilenameSubtitle');
            this.drawerModeBtnNew = document.getElementById('drawerModeBtnNew');
            this.drawerModeBtnRev = document.getElementById('drawerModeBtnRev');
            this.drawerRevisionSection = document.getElementById('drawerRevisionSection');
            this.drawerTargetSelectEl = document.getElementById('drawerTargetDocSelect');
            this.drawerConflictWarning = document.getElementById('drawerConflictWarning');
            this.drawerTitleInput = document.getElementById('drawerTitleInput');
            this.drawerNewDocFields = document.getElementById('drawerNewDocFields');
            this.drawerFolderId = document.getElementById('drawerFolderId');
            this.drawerDocumentTypeId = document.getElementById('drawerDocumentTypeId');
            this.drawerDepartmentId = document.getElementById('drawerDepartmentId');
            this.drawerPrivacyLevel = document.getElementById('drawerPrivacyLevel');
            this.drawerSubjectUserId = document.getElementById('drawerSubjectUserId');
            this.drawerCustomFieldsBox = document.getElementById('drawerCustomFieldsBox');
            this.drawerExpireAt = document.getElementById('drawerExpireAt');
            this.drawerIsIndefinite = document.getElementById('drawerIsIndefinite');
            this.drawerReviewAt = document.getElementById('drawerReviewAt');
            this.drawerDeptRetention = document.getElementById('drawerDeptRetention');
            this.drawerArchRetention = document.getElementById('drawerArchRetention');
            this.drawerIsoOrigin = document.getElementById('drawerIsoOrigin');
            this.drawerIsoExternalSource = document.getElementById('drawerIsoExternalSource');
            this.drawerRevisionReason = document.getElementById('drawerRevisionReason');
            this.drawerMinorLabel = document.getElementById('drawerMinorLabel');
            this.drawerMajorLabel = document.getElementById('drawerMajorLabel');
        }

        initTomSelects() {
            if (typeof TomSelect === 'undefined') return;

            const tagsEl = document.getElementById('bulkTagsSelect');
            if (tagsEl) {
                this.bulkTagsTomSelect = new TomSelect(tagsEl, {
                    plugins: ['remove_button'],
                    create: true,
                    placeholder: 'Etiket seçin veya yeni yazın...'
                });
            }

            if (this.bulkSubjectUserId) {
                const self = this;
                this.bulkSubjectUserTomSelect = new TomSelect(this.bulkSubjectUserId, {
                    allowEmptyOption: true,
                    placeholder: 'Personel adı veya sicil no ara...',
                    onChange: function () {
                        self.applyBulkSettingsToCards(false);
                    }
                });
            }

            if (this.drawerTargetSelectEl) {
                const self = this;
                this.drawerTomSelect = new TomSelect(this.drawerTargetSelectEl, {
                    valueField: 'id',
                    labelField: 'title',
                    searchField: ['document_number', 'title'],
                    placeholder: 'Doküman kodu (PR-OPX-001) veya başlık ile arayın...',
                    loadThrottle: 300,
                    load: function (query, callback) {
                        fetch(`${self.config.searchTargetsUrl}?q=${encodeURIComponent(query)}`, {
                            headers: { 'Accept': 'application/json' }
                        })
                            .then(r => r.json())
                            .then(res => {
                                callback(res.items || []);
                            })
                            .catch(() => callback());
                    },
                    render: {
                        option: function (item, escape) {
                            const conflictBadge = item.has_conflict
                                ? `<span style="color:#b45309; font-size:0.74rem; display:block;">${escape(item.conflict_message)}</span>`
                                : `<span style="color:#059669; font-size:0.74rem;">Aktif: v${escape(item.current_version)} → Yeni: v${escape(item.next_minor_version)}</span>`;
                            return `<div style="padding: 6px 4px;">
                                <div style="font-weight: 700; color: #1e293b;">[${escape(item.document_number)}] ${escape(item.title)}</div>
                                <div style="display:flex; justify-content:space-between; font-size:0.75rem; color:#64748b;">
                                    <span>Klasör: ${escape(item.folder_name)}</span>
                                    ${conflictBadge}
                                </div>
                            </div>`;
                        },
                        item: function (item, escape) {
                            return `<div><strong>[${escape(item.document_number)}]</strong> ${escape(item.title)} (v${escape(item.current_version)})</div>`;
                        }
                    },
                    onChange: function (val) {
                        self.onDrawerTargetChanged(val);
                    }
                });
            }
        }

        bindEvents() {
            // Dropzone tıklama ve sürükle-bırak
            if (this.dropzone) {
                this.dropzone.addEventListener('click', () => {
                    if (!this.isUploading) this.fileInput.click();
                });

                ['dragenter', 'dragover'].forEach(evt => {
                    this.dropzone.addEventListener(evt, e => {
                        e.preventDefault();
                        e.stopPropagation();
                        this.dropzone.classList.add('drag-active');
                    });
                });

                ['dragleave', 'drop'].forEach(evt => {
                    this.dropzone.addEventListener(evt, e => {
                        e.preventDefault();
                        e.stopPropagation();
                        this.dropzone.classList.remove('drag-active');
                    });
                });

                this.dropzone.addEventListener('drop', e => {
                    if (this.isUploading) return;
                    if (e.dataTransfer?.files?.length) {
                        this.handleFilesAdded(Array.from(e.dataTransfer.files));
                    }
                });

                // /documents/create sayfasında dropzone dışına bırakılan dosyaları da güvenle yakala
                window.addEventListener('dragover', e => {
                    if (e.dataTransfer && Array.from(e.dataTransfer.types || []).includes('Files')) {
                        e.preventDefault();
                    }
                });
                window.addEventListener('drop', e => {
                    if (this.isUploading) return;
                    if (e.target && e.target.closest && e.target.closest('#batchDropzone')) return;
                    if (e.dataTransfer?.files?.length) {
                        e.preventDefault();
                        this.handleFilesAdded(Array.from(e.dataTransfer.files));
                    }
                });
            }

            if (this.fileInput) {
                this.fileInput.addEventListener('change', e => {
                    if (e.target.files?.length) {
                        this.handleFilesAdded(Array.from(e.target.files));
                        this.fileInput.value = ''; // Aynı dosyayı tekrar seçebilmek için sıfırla
                    }
                });
            }

            if (this.btnAddMore) {
                this.btnAddMore.addEventListener('click', () => {
                    if (!this.isUploading) this.fileInput.click();
                });
            }

            if (this.btnClearAll) {
                this.btnClearAll.addEventListener('click', () => {
                    if (this.isUploading) return;
                    if (this.items.length > 0 && confirm('Listedeki tüm dosyaları kaldırmak istediğinize emin misiniz?')) {
                        this.items = [];
                        this.cardsContainer.innerHTML = '';
                        this.updateStatsAndToolbar();
                    }
                });
            }

            if (this.btnRetryFailed) {
                this.btnRetryFailed.addEventListener('click', () => {
                    this.retryFailedItems();
                });
            }

            // Grid / List Görünüm Geçişi
            if (this.btnViewGrid && this.btnViewList) {
                this.btnViewGrid.addEventListener('click', () => this.setViewMode('grid'));
                this.btnViewList.addEventListener('click', () => this.setViewMode('list'));
            }

            // Sağ Panel: Süresiz Checkbox
            if (this.bulkIsIndefinite && this.bulkExpireAt) {
                this.bulkIsIndefinite.addEventListener('change', e => {
                    this.bulkExpireAt.disabled = e.target.checked;
                    this.bulkExpireAt.style.background = e.target.checked ? '#f1f5f9' : '#ffffff';
                    if (e.target.checked) this.bulkExpireAt.value = '';
                    this.applyBulkSettingsToCards(false);
                });
            }

            // Sağ Panel: Ortak Onaycı Ekle & Hazır Şablon Uygula
            if (this.btnAddBulkApprover) {
                this.btnAddBulkApprover.addEventListener('click', () => this.addBulkApproverRow());
            }
            if (this.bulkWorkflowTemplateSelect) {
                this.bulkWorkflowTemplateSelect.addEventListener('change', (e) => {
                    const tplId = e.target.value;
                    if (!tplId) return;
                    this.applyBulkWorkflowTemplate(tplId);
                });
            }

            // Sağ Panel: Seçili Ayarları Kartlara Uygula (Buton varsa veya alanlar değiştiğinde canlı uygula)
            if (this.btnApplyBulk) {
                this.btnApplyBulk.addEventListener('click', () => this.applyBulkSettingsToCards(true));
            }

            [
                this.bulkFolderId,
                this.bulkDepartmentId,
                this.bulkPrivacyLevel,
                this.bulkSubjectUserId,
                this.bulkExpireAt,
                this.bulkReviewAt,
                this.bulkDeptRetention,
                this.bulkArchRetention,
                this.bulkIsoOrigin,
                this.bulkIsoExternalSource
            ].forEach(el => {
                if (el) {
                    el.addEventListener('change', () => this.applyBulkSettingsToCards(false));
                }
            });
            document.querySelectorAll('.bulk-iso-std-cb').forEach(cb => {
                cb.addEventListener('change', () => this.applyBulkSettingsToCards(false));
            });

            // Sağ Panel: Doküman Tipi değiştiğinde dinamik özel alanları göster ve kartlara uygula
            if (this.bulkDocumentTypeId) {
                this.bulkDocumentTypeId.addEventListener('change', e => {
                    this.loadBulkCustomFields(e.target.value);
                    this.applyBulkSettingsToCards(false);
                });
            }

            // Sağ Panel: Major/Minor değiştiğinde revizyon kartlarının önizleme versiyonunu canlı güncelle
            document.querySelectorAll('input[name="bulk_revision_type"]').forEach(radio => {
                radio.addEventListener('change', e => {
                    const newType = e.target.value;
                    this.items.forEach(item => {
                        if (!item.customizedRevisionType) {
                            item.revisionType = newType;
                            this.renderCardElement(item);
                        }
                    });
                });
            });

            // Toplu Yüklemeyi Başlat
            if (this.btnStartUpload) {
                this.btnStartUpload.addEventListener('click', () => this.startBatchUpload());
            }

            // Kart İçi Event Delegation (Sil, Sırala, Mod Değiştir, Özelleştir, Tekrar Dene, Belge Türü Seçimi)
            if (this.cardsContainer) {
                this.cardsContainer.addEventListener('click', e => this.onCardContainerClick(e));
                this.cardsContainer.addEventListener('input', e => this.onCardContainerInput(e));
                this.cardsContainer.addEventListener('change', e => this.onCardContainerChange(e));
            }

            // Drawer Kontrolleri
            document.getElementById('btnCloseItemDrawer')?.addEventListener('click', () => this.closeItemDrawer());
            document.getElementById('btnCancelItemDrawer')?.addEventListener('click', () => this.closeItemDrawer());
            document.getElementById('btnSaveItemDrawer')?.addEventListener('click', () => this.saveItemDrawer());

            this.drawerOverlay?.addEventListener('click', e => {
                if (e.target === this.drawerOverlay) this.closeItemDrawer();
            });

            this.drawerModeBtnNew?.addEventListener('click', () => this.setDrawerMode('new'));
            this.drawerModeBtnRev?.addEventListener('click', () => this.setDrawerMode('revision'));

            this.drawerIsIndefinite?.addEventListener('change', e => {
                this.drawerExpireAt.disabled = e.target.checked;
                if (e.target.checked) this.drawerExpireAt.value = '';
            });

            this.drawerDocumentTypeId?.addEventListener('change', e => {
                const item = this.getItemById(this.drawerClientId.value);
                this.loadDrawerCustomFields(e.target.value, item ? item.metadata : {});
            });

            // Yükleme esnasında yanlışlıkla sekme kapatmayı önle
            window.addEventListener('beforeunload', e => {
                if (this.isUploading) {
                    e.preventDefault();
                    e.returnValue = 'Dosya yükleme işlemi devam ediyor. Sayfadan ayrılırsanız kalan yüklemeler iptal edilecektir.';
                    return e.returnValue;
                }
            });
        }

        getBulkDefaults() {
            const revTypeRadio = document.querySelector('input[name="bulk_revision_type"]:checked');
            const bulkMeta = {};
            if (this.bulkCustomFieldsBox) {
                this.bulkCustomFieldsBox.querySelectorAll('.bulk-custom-meta-input').forEach(inp => {
                    const key = inp.getAttribute('data-meta-name');
                    if (key && inp.value.trim() !== '') {
                        bulkMeta[key] = inp.value.trim();
                    }
                });
            }
            return {
                folderId: this.bulkFolderId?.value || '',
                documentTypeId: this.bulkDocumentTypeId?.value || '',
                departmentId: this.bulkDepartmentId?.value || '',
                privacyLevel: this.bulkPrivacyLevel?.value || 'confidential',
                subjectUserId: this.bulkSubjectUserTomSelect
                    ? String(this.bulkSubjectUserTomSelect.getValue() || '')
                    : (this.bulkSubjectUserId?.value || ''),
                revisionType: revTypeRadio ? revTypeRadio.value : 'minor',
                revisionReason: this.bulkRevisionReason?.value.trim() || '',
                isIndefinite: this.bulkIsIndefinite ? this.bulkIsIndefinite.checked : true,
                expireAt: this.bulkExpireAt?.value || '',
                reviewAt: this.bulkReviewAt?.value || '',
                deptRetention: this.bulkDeptRetention?.value ?? '',
                archRetention: this.bulkArchRetention?.value ?? '',
                isoOrigin: this.bulkIsoOrigin?.value || 'internal',
                isoExternalSource: this.bulkIsoExternalSource?.value?.trim() || '',
                isoStandards: Array.from(document.querySelectorAll('.bulk-iso-std-cb:checked')).map(cb => cb.value),
                metadata: bulkMeta
            };
        }

        async loadBulkCustomFields(docTypeId) {
            if (!this.bulkCustomFieldsBox) return;
            if (!docTypeId) {
                this.bulkCustomFieldsBox.style.display = 'none';
                this.bulkCustomFieldsBox.innerHTML = '';
                return;
            }
            if (!this.customFieldsCache[docTypeId]) {
                try {
                    const res = await fetch(`${this.config.docTypeFieldsBaseUrl}/${docTypeId}/fields`, {
                        headers: { 'Accept': 'application/json' }
                    });
                    this.customFieldsCache[docTypeId] = await res.json();
                } catch (e) {
                    this.customFieldsCache[docTypeId] = [];
                }
            }
            const fields = this.customFieldsCache[docTypeId] || [];
            if (!fields.length) {
                this.bulkCustomFieldsBox.style.display = 'none';
                this.bulkCustomFieldsBox.innerHTML = '';
                return;
            }
            let html = '<div style="font-size:0.75rem; font-weight:700; color:#475569; margin-bottom:6px;">Doküman Tipine Özel Ortak Alanlar (Opsiyonel)</div>';
            fields.forEach(f => {
                const fType = String(f.type || 'text').toLowerCase();
                let controlHtml = '';
                if (fType === 'select') {
                    let opts = '<option value="">-- Seçiniz --</option>';
                    (Array.isArray(f.options) ? f.options : []).forEach(o => {
                        opts += `<option value="${this.escapeHtml(o)}">${this.escapeHtml(o)}</option>`;
                    });
                    controlHtml = `<select class="form-control bulk-custom-meta-input" data-meta-name="${this.escapeHtml(f.name)}" style="width:100%; padding:6px 8px; font-size:0.8rem; border:1px solid #cbd5e1; border-radius:6px; background:#fff;">${opts}</select>`;
                } else if (fType === 'user') {
                    let uOpts = '<option value="">-- Personel Seçiniz --</option>';
                    (this.config.employees || []).forEach(emp => {
                        uOpts += `<option value="${this.escapeHtml(emp.id)}">${this.escapeHtml(emp.label || emp.name)}</option>`;
                    });
                    controlHtml = `<select class="form-control bulk-custom-meta-input" data-meta-name="${this.escapeHtml(f.name)}" style="width:100%; padding:6px 8px; font-size:0.8rem; border:1px solid #cbd5e1; border-radius:6px; background:#fff;">${uOpts}</select>`;
                } else {
                    const bulkType = (fType === 'textarea' ? 'text' : (fType === 'integer' ? 'number' : fType));
                    const stepAttr = bulkType === 'number' ? ' step="any"' : '';
                    controlHtml = `<input type="${this.escapeHtml(bulkType)}"${stepAttr}
                        class="form-control bulk-custom-meta-input"
                        data-meta-name="${this.escapeHtml(f.name)}"
                        placeholder="${this.escapeHtml(f.placeholder || '')}"
                        style="width:100%; padding:6px 8px; font-size:0.8rem; border:1px solid #cbd5e1; border-radius:6px;">`;
                }
                html += `<div style="margin-bottom:6px;">
                    <label style="font-size:0.75rem; font-weight:600; display:block; margin-bottom:2px;">${this.escapeHtml(f.label)}</label>
                    ${controlHtml}
                </div>`;
            });
            this.bulkCustomFieldsBox.innerHTML = html;
            this.bulkCustomFieldsBox.style.display = 'block';
        }

        handleFilesAdded(fileList) {
            const defaults = this.getBulkDefaults();
            const newlyAddedForAnalysis = [];

            fileList.forEach(file => {
                // Mükerrer dosya kontrolü
                const duplicate = this.items.some(
                    it => it.file.name === file.name && it.file.size === file.size && it.file.lastModified === file.lastModified
                );
                if (duplicate) return;

                const clientId = 'item_' + Date.now() + '_' + Math.random().toString(36).substring(2, 8);
                const ext = (file.name.split('.').pop() || '').toLowerCase();
                const sizeMB = file.size / (1024 * 1024);
                const baseTitle = file.name.replace(/\.[^/.]+$/, '');

                // İstemci Ön Doğrulaması (Format ve Boyut)
                const isVideoExt = Array.isArray(this.config.videoExtensions) && this.config.videoExtensions.includes(ext);
                const maxAllowedMB = isVideoExt
                    ? (this.config.maxVideoFileSizeMB || 200)
                    : (this.config.maxSingleFileSizeMB || 20);
                let validationError = null;
                if (!this.config.allowedExtensions.includes(ext)) {
                    validationError = `Geçersiz dosya uzantısı (.${ext}). İzin verilenler: ${this.config.allowedExtensions.join(', ')}`;
                } else if (sizeMB > maxAllowedMB) {
                    validationError = isVideoExt
                        ? `Video boyutu (${sizeMB.toFixed(2)} MB) maksimum ${maxAllowedMB} MB sınırını aşıyor.`
                        : `Dosya boyutu (${sizeMB.toFixed(2)} MB) maksimum ${maxAllowedMB} MB sınırını aşıyor.`;
                } else if (file.size === 0) {
                    validationError = 'Dosya boş (0 Byte) olduğu için yüklenemez.';
                }

                const singleDocTypeId = (this.config.docTypes && this.config.docTypes.length === 1)
                    ? String(this.config.docTypes[0].id)
                    : '';

                const item = {
                    clientId,
                    file,
                    ext,
                    sizeMB,
                    title: baseTitle,
                    mode: 'new',
                    targetDocument: null,
                    folderId: defaults.folderId,
                    documentTypeId: defaults.documentTypeId || singleDocTypeId,
                    departmentId: defaults.departmentId,
                    privacyLevel: defaults.privacyLevel,
                    subjectUserId: defaults.subjectUserId,
                    customizedFolder: false,
                    customizedDocumentType: false,
                    customizedDepartment: false,
                    customizedPrivacy: false,
                    customizedSubjectUser: false,
                    revisionType: 'minor',
                    customizedRevisionType: false,
                    revisionReason: '',
                    isIndefinite: defaults.isIndefinite,
                    expireAt: defaults.expireAt,
                    reviewAt: defaults.reviewAt,
                    deptRetention: defaults.deptRetention,
                    archRetention: defaults.archRetention,
                    isoOrigin: defaults.isoOrigin,
                    isoExternalSource: defaults.isoExternalSource,
                    isoStandards: Array.isArray(defaults.isoStandards) ? [...defaults.isoStandards] : [],
                    metadata: {},
                    thumbDataUrl: null,
                    duplicateMatch: null,
                    allowDuplicate: false,
                    status: validationError ? 'error' : 'pending',
                    progress: 0,
                    errorMessage: validationError,
                    invalidClientSide: Boolean(validationError),
                    resultData: null
                };

                this.items.push(item);
                if (!validationError) {
                    newlyAddedForAnalysis.push(item);
                }
                this.renderCardElement(item);

                // PDF veya Görsel önizlemesini lazy kuyruğa ekle
                if (ext === 'pdf') {
                    this.enqueuePdfThumbnail(item);
                } else if (['png', 'jpg', 'jpeg'].includes(ext)) {
                    this.generateImageThumbnail(item);
                }
            });

            this.updateStatsAndToolbar();

            if (newlyAddedForAnalysis.length > 0 && this.config.checkDuplicatesUrl) {
                this.checkDuplicatesOnServer(newlyAddedForAnalysis);
            }
        }

        async computeSha256Hex(file) {
            if (!window.crypto || !window.crypto.subtle || !file || typeof file.arrayBuffer !== 'function') {
                return null;
            }
            // Büyük video/medya dosyalarında (>50 MB) tarayıcı RAM pikini önlemek için istemci tarafı ön-hash atlanır;
            // sunucu yükleme sırasında akış (streaming hash_file) ile mükerrer kontrolünü yine yapar.
            if (file.size > 50 * 1024 * 1024) {
                return null;
            }
            try {
                const buffer = await file.arrayBuffer();
                const hashBuffer = await window.crypto.subtle.digest('SHA-256', buffer);
                const hashArray = Array.from(new Uint8Array(hashBuffer));
                return hashArray.map(b => b.toString(16).padStart(2, '0')).join('');
            } catch (e) {
                return null;
            }
        }

        async checkDuplicatesOnServer(items) {
            try {
                const payload = [];
                for (const item of items) {
                    const hash = await this.computeSha256Hex(item.file);
                    if (hash) {
                        item.fileHash = hash;
                        payload.push({ client_id: item.clientId, file_hash: hash });
                    }
                }
                if (payload.length === 0) return;

                const response = await fetch(this.config.checkDuplicatesUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': this.config.csrfToken
                    },
                    body: JSON.stringify({ files: payload })
                });

                const data = await response.json();
                if (!response.ok || !data || !data.duplicates) return;

                Object.entries(data.duplicates).forEach(([clientId, dupInfo]) => {
                    const item = this.getItemById(clientId);
                    if (!item || item.invalidClientSide) return;
                    item.duplicateMatch = dupInfo;
                    this.renderCardElement(item);
                });
            } catch (err) {
                console.warn('Mükerrer dosya kontrolü uyarısı:', err);
            }
        }

        async analyzeFilesOnServer(filesPayload) {
            try {
                const response = await fetch(this.config.analyzeUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': this.config.csrfToken
                    },
                    body: JSON.stringify({ files: filesPayload })
                });

                const data = await response.json();
                if (!response.ok || !data.matches) {
                    throw new Error(data.message || 'Analiz yapılamadı.');
                }

                Object.values(data.matches).forEach(match => {
                    const item = this.getItemById(match.client_id);
                    if (!item || item.invalidClientSide) return;

                    item.status = 'pending';
                    if (match.matched && match.target_document) {
                        item.targetDocument = match.target_document;
                        item.title = match.target_document.title;
                        item.mode = match.target_document.has_conflict ? 'conflict' : 'revision';
                    } else {
                        item.mode = 'new';
                        item.title = match.suggested_title || item.title;
                    }
                    this.renderCardElement(item);
                });
            } catch (err) {
                console.warn('Akıllı revizyon analizi uyarısı:', err);
                filesPayload.forEach(f => {
                    const item = this.getItemById(f.client_id);
                    if (item && item.status === 'analyzing') {
                        item.status = 'pending';
                        this.renderCardElement(item);
                    }
                });
            } finally {
                this.updateStatsAndToolbar();
            }
        }

        enqueuePdfThumbnail(item) {
            this.pdfRenderQueue.push(item);
            this.processPdfThumbnailQueue();
        }

        async processPdfThumbnailQueue() {
            if (!window.pdfjsLib) return;
            if (this.activePdfRenders >= this.config.maxConcurrentPdfRenders) return;
            const nextItem = this.pdfRenderQueue.shift();
            if (!nextItem) return;

            this.activePdfRenders++;
            try {
                const arrayBuffer = await nextItem.file.arrayBuffer();
                const loadingTask = window.pdfjsLib.getDocument({ data: arrayBuffer });
                const pdfDoc = await loadingTask.promise;
                const page = await pdfDoc.getPage(1);

                const baseViewport = page.getViewport({ scale: 1 });
                const desiredWidth = 260;
                const scale = desiredWidth / baseViewport.width;
                const viewport = page.getViewport({ scale });

                const canvas = document.createElement('canvas');
                const ctx = canvas.getContext('2d');
                canvas.width = viewport.width;
                canvas.height = viewport.height;

                await page.render({ canvasContext: ctx, viewport }).promise;
                nextItem.thumbDataUrl = canvas.toDataURL('image/jpeg', 0.78);

                // Bellek temizliği
                canvas.width = 0;
                canvas.height = 0;
                if (typeof pdfDoc.destroy === 'function') {
                    await pdfDoc.destroy();
                }

                this.updateCardPreviewOnly(nextItem);
            } catch (err) {
                console.warn('PDF ilk sayfa önizlemesi üretilemedi:', nextItem.file.name, err);
            } finally {
                this.activePdfRenders--;
                this.processPdfThumbnailQueue();
            }
        }

        generateImageThumbnail(item) {
            const reader = new FileReader();
            reader.onload = e => {
                item.thumbDataUrl = e.target.result;
                this.updateCardPreviewOnly(item);
            };
            reader.readAsDataURL(item.file);
        }

        updateCardPreviewOnly(item) {
            const cardEl = document.getElementById(`batch-card-${item.clientId}`);
            if (!cardEl || !item.thumbDataUrl) return;
            const previewHolder = cardEl.querySelector('.dms-card-preview-inner');
            if (previewHolder) {
                previewHolder.innerHTML = `<img src="${item.thumbDataUrl}" class="pdf-thumb-img" alt="Önizleme">`;
            }
        }

        getFileIconHtml(ext) {
            const map = {
                pdf: { icon: 'file-text', color: '#dc2626', bg: '#fee2e2' },
                doc: { icon: 'file-type-2', color: '#2563eb', bg: '#dbeafe' },
                docx: { icon: 'file-type-2', color: '#2563eb', bg: '#dbeafe' },
                xls: { icon: 'sheet', color: '#16a34a', bg: '#dcfce7' },
                xlsx: { icon: 'sheet', color: '#16a34a', bg: '#dcfce7' },
                png: { icon: 'image', color: '#7c3aed', bg: '#ede9fe' },
                jpg: { icon: 'image', color: '#7c3aed', bg: '#ede9fe' },
                jpeg: { icon: 'image', color: '#7c3aed', bg: '#ede9fe' },
                zip: { icon: 'archive', color: '#d97706', bg: '#fef3c7' },
                rar: { icon: 'archive', color: '#d97706', bg: '#fef3c7' },
                udf: { icon: 'scale', color: '#0f766e', bg: '#ccfbf1' },
                html: { icon: 'code', color: '#0284c7', bg: '#e0f2fe' },
                xml: { icon: 'file-code', color: '#0369a1', bg: '#e0f2fe' },
                eml: { icon: 'mail', color: '#7c3aed', bg: '#ede9fe' },
                msg: { icon: 'mail-open', color: '#6d28d9', bg: '#ede9fe' },
                mp4: { icon: 'film', color: '#e11d48', bg: '#ffe4e6' },
                webm: { icon: 'film', color: '#e11d48', bg: '#ffe4e6' },
                mov: { icon: 'film', color: '#e11d48', bg: '#ffe4e6' },
                m4v: { icon: 'film', color: '#e11d48', bg: '#ffe4e6' },
                avi: { icon: 'film', color: '#e11d48', bg: '#ffe4e6' },
                mkv: { icon: 'film', color: '#e11d48', bg: '#ffe4e6' }
            };
            const cfg = map[ext] || { icon: 'file', color: '#475569', bg: '#e2e8f0' };
            return `<div style="width:56px; height:56px; border-radius:14px; background:${cfg.bg}; color:${cfg.color}; display:flex; align-items:center; justify-content:center;">
                <i data-lucide="${cfg.icon}" style="width:28px; height:28px;"></i>
            </div>`;
        }

        renderCardElement(item) {
            if (!this.cardsContainer) return;

            const index = this.items.findIndex(i => i.clientId === item.clientId);
            const orderNum = index >= 0 ? index + 1 : 1;

            const modeClass = item.mode === 'revision'
                ? 'mode-revision'
                : (item.mode === 'conflict' ? 'mode-conflict' : 'mode-new');
            const statusClass = item.status === 'error'
                ? 'status-error'
                : (item.status === 'completed' ? 'status-completed' : '');

            const previewInner = item.thumbDataUrl
                ? `<img src="${item.thumbDataUrl}" class="pdf-thumb-img" alt="Önizleme">`
                : this.getFileIconHtml(item.ext);

            // Dosyaya Özel Belge Türü Seçici ve Dinamik Özel Form Alanları HTML
            const buildDocTypeSelectHtml = (it) => {
                const isDisabled = it.status === 'completed' || it.status === 'uploading' || it.status === 'processing';
                let opts = '<option value="">-- Belge Türü Seçin --</option>';
                (this.config.docTypes || []).forEach(dt => {
                    const selected = String(dt.id) === String(it.documentTypeId) ? 'selected' : '';
                    opts += `<option value="${this.escapeHtml(dt.id)}" ${selected}>${this.escapeHtml(dt.name)}</option>`;
                });
                const borderColor = it.documentTypeId ? '#93c5fd' : '#fca5a5';

                let customFieldsHtml = '';
                const fields = this.getCustomFieldsForDocType(it.documentTypeId);
                if (fields.length > 0) {
                    const meta = it.metadata || {};
                    let inputsHtml = '';
                    fields.forEach(f => {
                        if (!f || !f.name) return;
                        const fieldVal = meta[f.name] ?? '';
                        const isReq = Boolean(f.required);
                        const labelSuffix = isReq
                            ? ' <span style="color:#dc2626;">*</span>'
                            : ' <span style="color:#64748b; font-weight:500;">(Opsiyonel)</span>';
                        const fieldBorder = (isReq && String(fieldVal).trim() === '') ? '#fca5a5' : '#cbd5e1';
                        const fieldType = (f.type || 'text').toLowerCase();

                        let controlHtml = '';
                        if (fieldType === 'textarea') {
                            controlHtml = `<textarea class="dms-card-custom-field-input"
                                data-id="${it.clientId}"
                                data-meta-name="${this.escapeHtml(f.name)}"
                                data-required="${isReq ? '1' : '0'}"
                                rows="2"
                                placeholder="${this.escapeHtml(f.placeholder || '')}"
                                ${isDisabled ? 'disabled' : ''}
                                style="width:100%; padding:5px 7px; font-size:0.76rem; color:#0f172a; background:#fff; border:1px solid ${fieldBorder}; border-radius:5px; font-family:inherit; resize:vertical;">${this.escapeHtml(String(fieldVal))}</textarea>`;
                        } else if (fieldType === 'select') {
                            let sOpts = '<option value="">-- Seçiniz --</option>';
                            (Array.isArray(f.options) ? f.options : []).forEach(o => {
                                const sel = String(o) === String(fieldVal) ? ' selected' : '';
                                sOpts += `<option value="${this.escapeHtml(o)}"${sel}>${this.escapeHtml(o)}</option>`;
                            });
                            controlHtml = `<select class="dms-card-custom-field-input"
                                data-id="${it.clientId}"
                                data-meta-name="${this.escapeHtml(f.name)}"
                                data-required="${isReq ? '1' : '0'}"
                                ${isDisabled ? 'disabled' : ''}
                                style="width:100%; padding:5px 7px; font-size:0.76rem; color:#0f172a; background:#fff; border:1px solid ${fieldBorder}; border-radius:5px;">${sOpts}</select>`;
                        } else if (fieldType === 'user') {
                            let uOpts = '<option value="">-- Personel Seçiniz --</option>';
                            (this.config.employees || []).forEach(emp => {
                                const sel = String(emp.id) === String(fieldVal) ? ' selected' : '';
                                uOpts += `<option value="${this.escapeHtml(emp.id)}"${sel}>${this.escapeHtml(emp.label || emp.name)}</option>`;
                            });
                            controlHtml = `<select class="dms-card-custom-field-input"
                                data-id="${it.clientId}"
                                data-meta-name="${this.escapeHtml(f.name)}"
                                data-required="${isReq ? '1' : '0'}"
                                ${isDisabled ? 'disabled' : ''}
                                style="width:100%; padding:5px 7px; font-size:0.76rem; color:#0f172a; background:#fff; border:1px solid ${fieldBorder}; border-radius:5px;">${uOpts}</select>`;
                        } else {
                            const inputType = ['number', 'date', 'email', 'tel'].includes(fieldType)
                                ? fieldType
                                : (fieldType === 'integer' ? 'number' : 'text');
                            const stepAttr = inputType === 'number' ? ' step="any"' : '';
                            controlHtml = `<input type="${inputType}"${stepAttr} class="dms-card-custom-field-input"
                                data-id="${it.clientId}"
                                data-meta-name="${this.escapeHtml(f.name)}"
                                data-required="${isReq ? '1' : '0'}"
                                value="${this.escapeHtml(String(fieldVal))}"
                                placeholder="${this.escapeHtml(f.placeholder || '')}"
                                ${isDisabled ? 'disabled' : ''}
                                style="width:100%; padding:5px 7px; font-size:0.76rem; color:#0f172a; background:#fff; border:1px solid ${fieldBorder}; border-radius:5px; outline:none;">`;
                        }

                        inputsHtml += `<div style="margin-top:5px;">
                            <label style="display:block; font-size:0.69rem; font-weight:700; color:#334155; margin-bottom:2px;">
                                ${this.escapeHtml(f.label || f.name)}${labelSuffix}
                            </label>
                            ${controlHtml}
                        </div>`;
                    });

                    if (inputsHtml) {
                        customFieldsHtml = `<div class="dms-card-custom-fields"
                            style="margin-top:7px; padding:7px 8px; background:#f8fafc; border:1px dashed #cbd5e1; border-radius:6px;">
                            <div style="font-size:0.68rem; font-weight:700; color:#475569; text-transform:uppercase; letter-spacing:0.3px;">
                                Belge Türüne Özel Alanlar
                            </div>
                            ${inputsHtml}
                        </div>`;
                    }
                }

                return `<div style="margin-top:6px;">
                    <label style="display:block; font-size:0.72rem; font-weight:700; color:#334155; margin-bottom:3px;">
                        Belge Türü <span style="color:#dc2626;">*</span>
                    </label>
                    <select class="dms-card-doctype-select" data-id="${it.clientId}" ${isDisabled ? 'disabled' : ''}
                        style="width:100%; padding:6px 8px; font-size:0.79rem; font-weight:600; color:#0f172a; background:#fff; border:1px solid ${borderColor}; border-radius:6px; outline:none;">
                        ${opts}
                    </select>
                    ${customFieldsHtml}
                </div>`;
            };

            // Mod Banner İçeriği
            let modeBannerHtml = '';
            if (item.status === 'analyzing') {
                modeBannerHtml = `<div class="dms-mode-banner banner-new">
                    <span>⏳ <strong>Analiz Ediliyor...</strong> Sistemdeki belgelerle eşleştiriliyor.</span>
                </div>`;
            } else if (item.mode === 'revision' && item.targetDocument) {
                const td = item.targetDocument;
                const nextVer = item.revisionType === 'major' ? td.next_major_version : td.next_minor_version;
                const prevExtRaw = String(td.current_extension || '').trim().toLowerCase();
                const newExtRaw = (item.file && item.file.name && item.file.name.includes('.'))
                    ? item.file.name.split('.').pop().trim().toLowerCase()
                    : '';
                const normPrev = prevExtRaw === 'jpeg' ? 'jpg' : prevExtRaw;
                const normNew = newExtRaw === 'jpeg' ? 'jpg' : newExtRaw;
                const formatDiffHtml = (normPrev && normNew && normPrev !== normNew)
                    ? `<div style="margin-top:4px; padding:4px 7px; border-radius:5px; background:#fffbeb; border:1px solid #fcd34d; color:#92400e; font-size:0.71rem; line-height:1.35;">
                           ⚠️ <strong>Format değişiyor:</strong> Mevcut <strong>.${this.escapeHtml(prevExtRaw.toUpperCase())}</strong> → Yeni <strong>.${this.escapeHtml(newExtRaw.toUpperCase())}</strong> (yanlış belge olmadığından emin olun)
                       </div>`
                    : '';
                modeBannerHtml = `<div class="dms-mode-banner banner-revision">
                    <div style="display:flex; justify-content:space-between; align-items:center; gap:4px;">
                        <strong>🔄 Mevcut Belgeye Yeni Revizyon</strong>
                        <span class="dms-version-transition">v${this.escapeHtml(td.current_version)} → v${this.escapeHtml(nextVer)}</span>
                    </div>
                    <div style="font-size:0.75rem; color:#047857; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;" title="[${this.escapeHtml(td.document_number)}] ${this.escapeHtml(td.title)}">
                        <strong>[${this.escapeHtml(td.document_number)}]</strong> ${this.escapeHtml(td.title)}
                    </div>
                    ${formatDiffHtml}
                    ${buildDocTypeSelectHtml(item)}
                    <div style="display:flex; gap:6px; margin-top:5px;">
                        <button type="button" class="btn-card-action" data-action="customize" data-id="${item.clientId}" style="font-size:0.72rem; background:#fff; border:1px solid #6ee7b7; color:#065f46; border-radius:5px; padding:2px 7px; cursor:pointer; font-weight:600;">
                            Değiştir / Özelleştir
                        </button>
                        <button type="button" class="btn-card-action" data-action="switch-to-new" data-id="${item.clientId}" style="font-size:0.72rem; background:transparent; border:1px solid #a7f3d0; color:#047857; border-radius:5px; padding:2px 7px; cursor:pointer;">
                            Yeni Belgeye Çevir
                        </button>
                    </div>
                </div>`;
            } else if (item.mode === 'conflict' && item.targetDocument) {
                const td = item.targetDocument;
                modeBannerHtml = `<div class="dms-mode-banner banner-conflict">
                    <div><strong>${this.escapeHtml(td.conflict_message || '⚠️ Revizyon Çakışması')}</strong></div>
                    <div style="font-size:0.74rem;">Eşleşen: <strong>[${this.escapeHtml(td.document_number)}]</strong> ${this.escapeHtml(td.title)}</div>
                    <div style="display:flex; gap:6px; margin-top:4px;">
                        <button type="button" class="btn-card-action" data-action="switch-to-new" data-id="${item.clientId}" style="font-size:0.72rem; background:#2563eb; border:none; color:#fff; border-radius:5px; padding:3px 8px; cursor:pointer; font-weight:600;">
                            ✨ Yeni Belge Olarak Oluştur
                        </button>
                        <button type="button" class="btn-card-action" data-action="remove" data-id="${item.clientId}" style="font-size:0.72rem; background:#fff; border:1px solid #fcd34d; color:#b45309; border-radius:5px; padding:3px 8px; cursor:pointer;">
                            Listeden Çıkar
                        </button>
                    </div>
                </div>`;
            } else {
                const folderLabel = this.config.flatFolders[item.folderId]
                    ? this.config.flatFolders[item.folderId].split(' > ').pop()
                    : 'Klasör Seçilmedi';

                const isDisabledDup = item.status === 'completed' || item.status === 'uploading' || item.status === 'processing';
                const duplicateBannerHtml = item.duplicateMatch
                    ? `<div style="margin-top:6px; padding:7px 9px; border-radius:7px; background:#fffbeb; border:1px solid #f59e0b; color:#92400e; font-size:0.73rem; line-height:1.4;">
                           <div style="font-weight:800; display:flex; align-items:center; justify-content:space-between; gap:6px;">
                               <span>⚠️ Mükerrer Belge Kalkanı</span>
                               <a href="${this.escapeHtml(item.duplicateMatch.url)}" target="_blank" rel="noopener" style="color:#b45309; text-decoration:underline; font-weight:700;">Belgeyi Aç ↗</a>
                           </div>
                           <div style="margin-top:2px;">
                               ${this.escapeHtml(item.duplicateMatch.reason_label || 'Aynı dosya sistemde mevcut')}:
                               <strong>[${this.escapeHtml(item.duplicateMatch.document_number)}]</strong> ${this.escapeHtml(item.duplicateMatch.title)}
                               <span style="opacity:0.85;">(v${this.escapeHtml(item.duplicateMatch.version_number)} · ${this.escapeHtml(item.duplicateMatch.uploaded_at)} · ${this.escapeHtml(item.duplicateMatch.uploaded_by)})</span>
                           </div>
                           <label style="display:flex; align-items:center; gap:6px; margin-top:5px; font-weight:700; color:#78350f; cursor:pointer;">
                               <input type="checkbox" class="dms-card-allow-duplicate" data-id="${item.clientId}" ${item.allowDuplicate ? 'checked' : ''} ${isDisabledDup ? 'disabled' : ''} style="accent-color:#d97706;">
                               <span>Mükerrer olduğunu biliyorum, yine de yükle</span>
                           </label>
                       </div>`
                    : '';

                const subjectEmp = item.subjectUserId
                    ? (this.config.employees || []).find(e => String(e.id) === String(item.subjectUserId))
                    : null;
                const subjectEmpHtml = subjectEmp
                    ? `<div style="font-size:0.72rem; color:#6d28d9; font-weight:700; margin-top:3px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;" title="${this.escapeHtml(subjectEmp.label || subjectEmp.name)}">
                           👤 ${this.escapeHtml(subjectEmp.label || subjectEmp.name)}
                       </div>`
                    : '';

                modeBannerHtml = `<div class="dms-mode-banner banner-new">
                    <div style="font-size:0.74rem; color:#1e40af; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">
                        📁 ${this.escapeHtml(folderLabel)}
                    </div>
                    ${subjectEmpHtml}
                    ${duplicateBannerHtml}
                    ${buildDocTypeSelectHtml(item)}
                    <div style="display:flex; gap:6px; margin-top:6px;">
                        <button type="button" class="btn-card-action" data-action="customize" data-id="${item.clientId}" style="font-size:0.72rem; background:#fff; border:1px solid #93c5fd; color:#1e40af; border-radius:5px; padding:2px 8px; cursor:pointer; font-weight:600;">
                            Detay / Özel Ayar
                        </button>
                    </div>
                </div>`;
            }

            // Durum ve İlerleme Çubuğu
            let statusLineHtml = '';
            let barClass = '';
            if (item.status === 'pending' || item.status === 'analyzing') {
                statusLineHtml = `<span style="color:#64748b;">Bekliyor</span><span>Hazır</span>`;
            } else if (item.status === 'uploading') {
                statusLineHtml = `<span style="color:#2563eb;">Yükleniyor...</span><span>%${item.progress}</span>`;
            } else if (item.status === 'processing') {
                statusLineHtml = `<span style="color:#0284c7;">Sunucuda İşleniyor...</span><span>%100</span>`;
            } else if (item.status === 'completed' && item.resultData) {
                barClass = 'bar-success';
                const savedTypeSuffix = item.resultData.document_type_name ? ` · ${this.escapeHtml(item.resultData.document_type_name)}` : '';
                statusLineHtml = `<span style="color:#15803d;">✅ Tamamlandı (${this.escapeHtml(item.resultData.document_number)} v${this.escapeHtml(item.resultData.version_number)}${savedTypeSuffix})</span>
                    <a href="${item.resultData.url}" target="_blank" style="color:#15803d; text-decoration:underline;">Görüntüle ↗</a>`;
            } else if (item.status === 'error') {
                barClass = 'bar-error';
                const retryBtn = !item.invalidClientSide
                    ? `<button type="button" class="btn-card-action" data-action="retry-single" data-id="${item.clientId}" style="background:#dc2626; color:#fff; border:none; border-radius:5px; padding:2px 8px; font-size:0.72rem; cursor:pointer; font-weight:600;">🔄 Tekrar Dene</button>`
                    : '';
                statusLineHtml = `<span style="color:#dc2626;" title="${this.escapeHtml(item.errorMessage)}">❌ ${this.escapeHtml(item.errorMessage || 'Hata oluştu')}</span>${retryBtn}`;
            }

            const cardHtml = `
                <div class="dms-card-preview">
                    <span class="dms-card-order-badge">${orderNum}</span>
                    <div class="dms-card-top-actions">
                        <button type="button" class="dms-card-icon-btn btn-card-action" data-action="move-up" data-id="${item.clientId}" title="Yukarı Taşı">
                            <i data-lucide="chevron-up" style="width:14px;"></i>
                        </button>
                        <button type="button" class="dms-card-icon-btn btn-card-action" data-action="move-down" data-id="${item.clientId}" title="Aşağı Taşı">
                            <i data-lucide="chevron-down" style="width:14px;"></i>
                        </button>
                        <button type="button" class="dms-card-icon-btn btn-card-action" data-action="customize" data-id="${item.clientId}" title="Kartı Özelleştir">
                            <i data-lucide="sliders" style="width:14px;"></i>
                        </button>
                        <button type="button" class="dms-card-icon-btn btn-remove btn-card-action" data-action="remove" data-id="${item.clientId}" title="Listeden Kaldır">
                            <i data-lucide="x" style="width:14px;"></i>
                        </button>
                    </div>
                    <div class="dms-card-preview-inner" style="display:flex; align-items:center; justify-content:center; width:100%; height:100%;">
                        ${previewInner}
                    </div>
                    <span class="dms-file-ext-badge">${this.escapeHtml(item.ext)}</span>
                </div>

                <div class="dms-card-body">
                    <div>
                        <div class="dms-card-filename">
                            <span class="name-truncate" title="${this.escapeHtml(item.file.name)}">${this.escapeHtml(item.file.name)}</span>
                            <span style="flex-shrink:0; font-weight:600;">${item.sizeMB.toFixed(2)} MB</span>
                        </div>
                        <input type="text" class="dms-card-title-input" data-id="${item.clientId}"
                            value="${this.escapeHtml(item.title)}"
                            placeholder="Belge Başlığı..."
                            ${item.status === 'completed' ? 'disabled' : ''}>
                    </div>

                    ${modeBannerHtml}

                    <div class="dms-progress-wrap">
                        <div class="dms-progress-track">
                            <div class="dms-progress-bar ${barClass}" style="width: ${item.status === 'error' ? 100 : item.progress}%;"></div>
                        </div>
                        <div class="dms-status-line">
                            ${statusLineHtml}
                        </div>
                    </div>
                </div>
            `;

            let cardEl = document.getElementById(`batch-card-${item.clientId}`);
            if (!cardEl) {
                cardEl = document.createElement('div');
                cardEl.id = `batch-card-${item.clientId}`;
                this.cardsContainer.appendChild(cardEl);
            }
            cardEl.className = `dms-file-card ${modeClass} ${statusClass}`;
            cardEl.innerHTML = cardHtml;

            if (window.lucide) {
                window.lucide.createIcons({ attrs: { 'stroke-width': 2 } });
            }
        }

        renderAllCards() {
            this.cardsContainer.innerHTML = '';
            this.items.forEach(item => this.renderCardElement(item));
            this.updateStatsAndToolbar();
        }

        onCardContainerInput(e) {
            if (e.target.classList.contains('dms-card-title-input')) {
                const clientId = e.target.getAttribute('data-id');
                const item = this.getItemById(clientId);
                if (item) {
                    item.title = e.target.value;
                }
                return;
            }

            if (e.target.classList.contains('dms-card-allow-duplicate')) {
                const clientId = e.target.getAttribute('data-id');
                const item = this.getItemById(clientId);
                if (!item) return;
                item.allowDuplicate = Boolean(e.target.checked);
                if (item.allowDuplicate && item.status === 'error' && !item.invalidClientSide) {
                    item.status = 'pending';
                    item.errorMessage = null;
                    item.progress = 0;
                    this.renderCardElement(item);
                    this.updateStatsAndToolbar();
                }
                return;
            }

            if (e.target.classList.contains('dms-card-custom-field-input')) {
                const clientId = e.target.getAttribute('data-id');
                const metaName = e.target.getAttribute('data-meta-name');
                const isReq = e.target.getAttribute('data-required') === '1';
                const item = this.getItemById(clientId);
                if (item && metaName) {
                    if (!item.metadata || typeof item.metadata !== 'object') {
                        item.metadata = {};
                    }
                    item.metadata[metaName] = e.target.value;
                    if (isReq) {
                        e.target.style.borderColor = e.target.value.trim() === '' ? '#fca5a5' : '#cbd5e1';
                    }
                }
            }
        }

        onCardContainerChange(e) {
            if (e.target.classList.contains('dms-card-custom-field-input')) {
                const clientId = e.target.getAttribute('data-id');
                const metaName = e.target.getAttribute('data-meta-name');
                const isReq = e.target.getAttribute('data-required') === '1';
                const item = this.getItemById(clientId);
                if (item && metaName) {
                    if (!item.metadata || typeof item.metadata !== 'object') {
                        item.metadata = {};
                    }
                    item.metadata[metaName] = e.target.value;
                    if (isReq) {
                        e.target.style.borderColor = String(e.target.value || '').trim() === '' ? '#fca5a5' : '#cbd5e1';
                    }
                }
                return;
            }

            if (e.target.classList.contains('dms-card-doctype-select')) {
                const clientId = e.target.getAttribute('data-id');
                const item = this.getItemById(clientId);
                if (!item) return;
                item.documentTypeId = e.target.value;
                item.customizedDocumentType = Boolean(e.target.value);
                if (item.status === 'error' && !item.invalidClientSide) {
                    item.status = 'pending';
                    item.errorMessage = null;
                    item.progress = 0;
                }
                this.renderCardElement(item);
                this.updateStatsAndToolbar();

                // Eğer özel alanlar önbellekte yoksa API'den tamamla ve kartı güncelle
                if (item.documentTypeId && !Array.isArray(this.customFieldsCache[String(item.documentTypeId)])) {
                    fetch(`${this.config.docTypeFieldsBaseUrl}/${item.documentTypeId}/fields`, {
                        headers: { 'Accept': 'application/json' }
                    })
                        .then(r => r.json())
                        .then(fields => {
                            this.customFieldsCache[String(item.documentTypeId)] = Array.isArray(fields) ? fields : [];
                            this.renderCardElement(item);
                        })
                        .catch(() => {});
                }
                return;
            }

            if (e.target.classList.contains('dms-card-allow-duplicate')) {
                const clientId = e.target.getAttribute('data-id');
                const item = this.getItemById(clientId);
                if (!item) return;
                item.allowDuplicate = Boolean(e.target.checked);
                if (item.allowDuplicate && item.status === 'error' && !item.invalidClientSide) {
                    item.status = 'pending';
                    item.errorMessage = null;
                    item.progress = 0;
                    this.renderCardElement(item);
                    this.updateStatsAndToolbar();
                }
                return;
            }

            if (e.target.classList.contains('dms-card-custom-field-input')) {
                const clientId = e.target.getAttribute('data-id');
                const metaName = e.target.getAttribute('data-meta-name');
                const isReq = e.target.getAttribute('data-required') === '1';
                const item = this.getItemById(clientId);
                if (item && metaName) {
                    if (!item.metadata || typeof item.metadata !== 'object') {
                        item.metadata = {};
                    }
                    item.metadata[metaName] = e.target.value;
                    if (isReq) {
                        e.target.style.borderColor = e.target.value.trim() === '' ? '#fca5a5' : '#cbd5e1';
                    }
                }
            }
        }

        onCardContainerClick(e) {
            const btn = e.target.closest('.btn-card-action');
            if (!btn) return;

            const action = btn.getAttribute('data-action');
            const clientId = btn.getAttribute('data-id');
            const item = this.getItemById(clientId);
            if (!item) return;

            if (this.isUploading && action !== 'customize') return;

            if (action === 'remove') {
                this.items = this.items.filter(i => i.clientId !== clientId);
                document.getElementById(`batch-card-${clientId}`)?.remove();
                this.renderAllCards();
            } else if (action === 'move-up') {
                const idx = this.items.findIndex(i => i.clientId === clientId);
                if (idx > 0) {
                    [this.items[idx - 1], this.items[idx]] = [this.items[idx], this.items[idx - 1]];
                    this.renderAllCards();
                }
            } else if (action === 'move-down') {
                const idx = this.items.findIndex(i => i.clientId === clientId);
                if (idx >= 0 && idx < this.items.length - 1) {
                    [this.items[idx + 1], this.items[idx]] = [this.items[idx], this.items[idx + 1]];
                    this.renderAllCards();
                }
            } else if (action === 'switch-to-new') {
                item.mode = 'new';
                if (item.status === 'error' && !item.invalidClientSide) {
                    item.status = 'pending';
                    item.errorMessage = null;
                    item.progress = 0;
                }
                this.renderCardElement(item);
                this.updateStatsAndToolbar();
            } else if (action === 'switch-to-rev') {
                this.openItemDrawer(item, 'revision');
            } else if (action === 'customize') {
                this.openItemDrawer(item);
            } else if (action === 'retry-single') {
                this.retrySingleItem(item);
            }
        }

        setViewMode(mode) {
            this.viewMode = mode;
            if (mode === 'list') {
                this.cardsContainer.classList.remove('dms-cards-grid');
                this.cardsContainer.classList.add('dms-cards-list');
                this.btnViewList?.classList.add('active');
                this.btnViewGrid?.classList.remove('active');
            } else {
                this.cardsContainer.classList.remove('dms-cards-list');
                this.cardsContainer.classList.add('dms-cards-grid');
                this.btnViewGrid?.classList.add('active');
                this.btnViewList?.classList.remove('active');
            }
        }

        applyBulkSettingsToCards(showFeedback = false) {
            const scope = this.bulkApplyScope?.value || 'all';
            const defaults = this.getBulkDefaults();

            this.items.forEach(item => {
                if (item.status === 'completed') return;
                if (scope === 'new_only' && item.mode !== 'new') return;
                if (scope === 'revision_only' && item.mode !== 'revision') return;

                // Dosyaya özel özelleştirilmiş alanları sağ paneldeki genel değişikliklerle EZME
                if (defaults.folderId && !item.customizedFolder) {
                    item.folderId = defaults.folderId;
                }
                if (defaults.documentTypeId && !item.customizedDocumentType) {
                    item.documentTypeId = defaults.documentTypeId;
                }
                if (defaults.departmentId !== '' && !item.customizedDepartment) {
                    item.departmentId = defaults.departmentId;
                }
                if (defaults.privacyLevel && !item.customizedPrivacy) {
                    item.privacyLevel = defaults.privacyLevel;
                }
                if (!item.customizedSubjectUser) {
                    item.subjectUserId = defaults.subjectUserId || '';
                }
                if (!item.customizedRevisionType) {
                    item.revisionType = defaults.revisionType;
                }
                if (defaults.revisionReason !== '' && !item.revisionReason) {
                    item.revisionReason = defaults.revisionReason;
                }
                item.isIndefinite = defaults.isIndefinite;
                item.expireAt = defaults.expireAt;
                if (defaults.reviewAt) item.reviewAt = defaults.reviewAt;
                if (defaults.deptRetention !== '') item.deptRetention = defaults.deptRetention;
                if (defaults.archRetention !== '') item.archRetention = defaults.archRetention;
                if (defaults.isoOrigin) item.isoOrigin = defaults.isoOrigin;
                if (defaults.isoExternalSource !== '') item.isoExternalSource = defaults.isoExternalSource;
                if (Array.isArray(defaults.isoStandards)) item.isoStandards = [...defaults.isoStandards];
                if (defaults.metadata && Object.keys(defaults.metadata).length > 0) {
                    item.metadata = Object.assign({}, defaults.metadata, item.metadata || {});
                }

                this.renderCardElement(item);
            });

            if (showFeedback && this.bulkAppliedFeedback) {
                this.bulkAppliedFeedback.style.display = 'inline-block';
                setTimeout(() => {
                    this.bulkAppliedFeedback.style.display = 'none';
                }, 2000);
            }
            this.updateStatsAndToolbar();
        }

        applyBulkWorkflowTemplate(templateId) {
            const templates = Array.isArray(this.config.approvalTemplates) ? this.config.approvalTemplates : [];
            const tpl = templates.find(t => String(t.id) === String(templateId));
            if (!tpl || !Array.isArray(tpl.steps) || !this.bulkApproversList) return;

            this.bulkApproversList.innerHTML = '';
            tpl.steps.forEach(st => {
                this.addBulkApproverRow({
                    user_id: st.user_id,
                    role_type: st.role_type,
                    step_order: st.step_order
                });
            });

            if (this.bulkWorkflowTemplateNote) {
                let msg = `✓ "${tpl.name}" şablonu uygulandı (${tpl.steps.length} kişi).`;
                if (tpl.skipped_self) {
                    msg += ' (Kendi adınız otomatik hariç tutuldu.)';
                }
                this.bulkWorkflowTemplateNote.textContent = msg;
                this.bulkWorkflowTemplateNote.style.display = 'block';
            }
        }

        addBulkApproverRow(preset = null) {
            const stepOrder = preset && preset.step_order ? Math.max(1, Number(preset.step_order)) : (this.bulkApproversList.children.length + 1);
            const selectedUserId = preset && preset.user_id ? Number(preset.user_id) : 0;
            const selectedRole = preset && preset.role_type === 'reviewer' ? 'reviewer' : 'approver';
            const row = document.createElement('div');
            row.className = 'bulk-approver-row';
            row.style.cssText = 'display:flex; gap:6px; align-items:center; background:#f8fafc; padding:6px; border:1px solid #e2e8f0; border-radius:6px;';

            let userOpts = '<option value="">-- Onaycı Seçin --</option>';
            this.config.users.forEach(u => {
                const sel = Number(u.id) === selectedUserId ? ' selected' : '';
                userOpts += `<option value="${u.id}"${sel}>${this.escapeHtml(u.name)}</option>`;
            });

            row.innerHTML = `
                <select class="form-control bulk-approver-user" style="flex:1.4; padding:6px; font-size:0.78rem; border:1px solid #cbd5e1; border-radius:5px;">
                    ${userOpts}
                </select>
                <select class="form-control bulk-approver-role" style="flex:1; padding:6px; font-size:0.78rem; border:1px solid #cbd5e1; border-radius:5px;">
                    <option value="reviewer"${selectedRole === 'reviewer' ? ' selected' : ''}>Kontrol Eden</option>
                    <option value="approver"${selectedRole !== 'reviewer' ? ' selected' : ''}>Onaylayan</option>
                </select>
                <input type="number" class="form-control bulk-approver-step" value="${stepOrder}" min="1" style="width:48px; padding:6px; font-size:0.78rem; text-align:center; border:1px solid #cbd5e1; border-radius:5px;" title="Adım Sırası">
                <button type="button" class="btn btn-sm btn-outline-danger btn-remove-approver" style="padding:4px 8px;">&times;</button>
            `;

            row.querySelector('.btn-remove-approver').addEventListener('click', () => row.remove());
            this.bulkApproversList.appendChild(row);
        }

        collectBulkApprovers() {
            const list = [];
            this.bulkApproversList?.querySelectorAll('.bulk-approver-row').forEach(row => {
                const userId = row.querySelector('.bulk-approver-user')?.value;
                const roleType = row.querySelector('.bulk-approver-role')?.value || 'approver';
                const stepOrder = parseInt(row.querySelector('.bulk-approver-step')?.value || '1', 10);
                if (userId) {
                    list.push({
                        user_id: parseInt(userId, 10),
                        role_type: roleType,
                        step_order: Math.max(1, stepOrder)
                    });
                }
            });
            return list;
        }

        openItemDrawer(item, forceMode = null) {
            this.drawerClientId.value = item.clientId;
            this.drawerSubtitle.textContent = `${item.file.name} (${item.sizeMB.toFixed(2)} MB)`;
            this.drawerTitleInput.value = item.title;
            this.drawerFolderId.value = item.folderId || this.bulkFolderId?.value || '';
            this.drawerDocumentTypeId.value = item.documentTypeId || this.bulkDocumentTypeId?.value || '';
            if (this.drawerDepartmentId && this.drawerDepartmentId.tagName === 'SELECT') {
                this.drawerDepartmentId.value = item.departmentId || this.bulkDepartmentId?.value || '';
            }
            this.drawerPrivacyLevel.value = item.privacyLevel || this.bulkPrivacyLevel?.value || 'confidential';
            if (this.drawerSubjectUserId) {
                const bulkSubVal = this.bulkSubjectUserTomSelect
                    ? String(this.bulkSubjectUserTomSelect.getValue() || '')
                    : (this.bulkSubjectUserId?.value || '');
                this.drawerSubjectUserId.value = item.subjectUserId || bulkSubVal || '';
            }
            this.drawerIsIndefinite.checked = Boolean(item.isIndefinite);
            this.drawerExpireAt.disabled = Boolean(item.isIndefinite);
            this.drawerExpireAt.value = item.isIndefinite ? '' : (item.expireAt || '');
            if (this.drawerReviewAt) this.drawerReviewAt.value = item.reviewAt || this.bulkReviewAt?.value || '';
            if (this.drawerDeptRetention) this.drawerDeptRetention.value = item.deptRetention ?? this.bulkDeptRetention?.value ?? '';
            if (this.drawerArchRetention) this.drawerArchRetention.value = item.archRetention ?? this.bulkArchRetention?.value ?? '';
            if (this.drawerIsoOrigin) {
                const originVal = item.isoOrigin || this.bulkIsoOrigin?.value || 'internal';
                this.drawerIsoOrigin.value = originVal;
                const wrap = document.getElementById('drawerIsoExternalSourceWrap');
                if (wrap) wrap.style.display = originVal === 'external' ? 'block' : 'none';
            }
            if (this.drawerIsoExternalSource) {
                this.drawerIsoExternalSource.value = item.isoExternalSource || this.bulkIsoExternalSource?.value || '';
            }
            const itemIsoSet = new Set(Array.isArray(item.isoStandards) ? item.isoStandards : []);
            document.querySelectorAll('.drawer-iso-std-cb').forEach(cb => {
                cb.checked = itemIsoSet.has(cb.value);
            });
            this.drawerRevisionReason.value = item.revisionReason || '';

            const revRadios = document.querySelectorAll('input[name="drawer_revision_type"]');
            revRadios.forEach(r => {
                r.checked = (r.value === (item.revisionType || 'minor'));
            });

            if (this.drawerTomSelect) {
                this.drawerTomSelect.clear(true);
                if (item.targetDocument) {
                    this.drawerTomSelect.addOption(item.targetDocument);
                    this.drawerTomSelect.setValue(item.targetDocument.id, true);
                }
            }

            this.updateDrawerVersionLabels(item.targetDocument);
            const activeMode = forceMode || (item.mode === 'revision' || item.mode === 'conflict' ? 'revision' : 'new');
            this.setDrawerMode(activeMode);
            this.loadDrawerCustomFields(this.drawerDocumentTypeId.value, item.metadata || {});

            this.drawerOverlay.classList.add('open');
        }

        setDrawerMode(mode) {
            this.currentDrawerMode = mode;
            if (mode === 'revision') {
                if (this.drawerModeBtnRev) this.drawerModeBtnRev.className = 'btn btn-sm btn-primary';
                if (this.drawerModeBtnNew) this.drawerModeBtnNew.className = 'btn btn-sm btn-outline-secondary';
                if (this.drawerRevisionSection) this.drawerRevisionSection.style.display = 'flex';
                if (this.drawerNewDocFields) this.drawerNewDocFields.style.display = 'none';
            } else {
                if (this.drawerModeBtnNew) this.drawerModeBtnNew.className = 'btn btn-sm btn-primary';
                if (this.drawerModeBtnRev) this.drawerModeBtnRev.className = 'btn btn-sm btn-outline-secondary';
                if (this.drawerRevisionSection) this.drawerRevisionSection.style.display = 'none';
                if (this.drawerNewDocFields) this.drawerNewDocFields.style.display = 'flex';
            }
        }

        onDrawerTargetChanged(val) {
            if (!this.drawerTomSelect || !val) {
                if (this.drawerConflictWarning) this.drawerConflictWarning.style.display = 'none';
                return;
            }
            const opt = this.drawerTomSelect.options[val];
            if (!opt) return;

            if (this.drawerTitleInput) this.drawerTitleInput.value = opt.title;
            this.updateDrawerVersionLabels(opt);

            if (this.drawerConflictWarning) {
                if (opt.has_conflict) {
                    this.drawerConflictWarning.style.display = 'block';
                    this.drawerConflictWarning.textContent = opt.conflict_message;
                } else {
                    this.drawerConflictWarning.style.display = 'none';
                }
            }
        }

        updateDrawerVersionLabels(targetDoc) {
            if (!this.drawerMinorLabel || !this.drawerMajorLabel) return;
            if (targetDoc) {
                this.drawerMinorLabel.textContent = `Minor (v${targetDoc.current_version} → v${targetDoc.next_minor_version})`;
                this.drawerMajorLabel.textContent = `Major (v${targetDoc.current_version} → v${targetDoc.next_major_version})`;
            } else {
                this.drawerMinorLabel.textContent = 'Minor (+0.1)';
                this.drawerMajorLabel.textContent = 'Major (+1.0)';
            }
        }

        async loadDrawerCustomFields(docTypeId, existingMetadata = {}) {
            if (!docTypeId) {
                this.drawerCustomFieldsBox.style.display = 'none';
                this.drawerCustomFieldsBox.innerHTML = '';
                return;
            }

            if (!this.customFieldsCache[docTypeId]) {
                try {
                    const res = await fetch(`${this.config.docTypeFieldsBaseUrl}/${docTypeId}/fields`, {
                        headers: { 'Accept': 'application/json' }
                    });
                    this.customFieldsCache[docTypeId] = await res.json();
                } catch (e) {
                    this.customFieldsCache[docTypeId] = [];
                }
            }

            const fields = this.customFieldsCache[docTypeId] || [];
            if (!fields.length) {
                this.drawerCustomFieldsBox.style.display = 'none';
                this.drawerCustomFieldsBox.innerHTML = '';
                return;
            }

            let html = '<div style="font-size:0.78rem; font-weight:700; color:#475569; margin-bottom:8px;">Belge Türüne Özel Form Alanları</div>';
            html += '<div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">';
            fields.forEach(f => {
                const val = existingMetadata[f.name] ?? '';
                const isReq = Boolean(f.required);
                const labelSuffix = isReq
                    ? '<span class="text-danger">*</span>'
                    : '<span style="color:#64748b; font-weight:500;">(Opsiyonel)</span>';
                const fieldType = (f.type || 'text').toLowerCase();
                let controlHtml = '';
                if (fieldType === 'textarea') {
                    controlHtml = `<textarea class="form-control drawer-custom-meta-input"
                        data-meta-name="${this.escapeHtml(f.name)}"
                        rows="2"
                        placeholder="${this.escapeHtml(f.placeholder || '')}"
                        style="width:100%; padding:7px 9px; font-size:0.82rem; border:1px solid #cbd5e1; border-radius:6px; font-family:inherit;">${this.escapeHtml(String(val))}</textarea>`;
                } else if (fieldType === 'select') {
                    let sOpts = '<option value="">-- Seçiniz --</option>';
                    (Array.isArray(f.options) ? f.options : []).forEach(o => {
                        const sel = String(o) === String(val) ? ' selected' : '';
                        sOpts += `<option value="${this.escapeHtml(o)}"${sel}>${this.escapeHtml(o)}</option>`;
                    });
                    controlHtml = `<select class="form-control drawer-custom-meta-input"
                        data-meta-name="${this.escapeHtml(f.name)}"
                        style="width:100%; padding:7px 9px; font-size:0.82rem; border:1px solid #cbd5e1; border-radius:6px; background:#fff;">${sOpts}</select>`;
                } else if (fieldType === 'user') {
                    let uOpts = '<option value="">-- Personel Seçiniz --</option>';
                    (this.config.employees || []).forEach(emp => {
                        const sel = String(emp.id) === String(val) ? ' selected' : '';
                        uOpts += `<option value="${this.escapeHtml(emp.id)}"${sel}>${this.escapeHtml(emp.label || emp.name)}</option>`;
                    });
                    controlHtml = `<select class="form-control drawer-custom-meta-input"
                        data-meta-name="${this.escapeHtml(f.name)}"
                        style="width:100%; padding:7px 9px; font-size:0.82rem; border:1px solid #cbd5e1; border-radius:6px; background:#fff;">${uOpts}</select>`;
                } else {
                    const inputType = ['number', 'date', 'email', 'tel'].includes(fieldType)
                        ? fieldType
                        : (fieldType === 'integer' ? 'number' : 'text');
                    const stepAttr = inputType === 'number' ? ' step="any"' : '';
                    controlHtml = `<input type="${inputType}"${stepAttr}
                        class="form-control drawer-custom-meta-input"
                        data-meta-name="${this.escapeHtml(f.name)}"
                        value="${this.escapeHtml(String(val))}"
                        placeholder="${this.escapeHtml(f.placeholder || '')}"
                        style="width:100%; padding:7px 9px; font-size:0.82rem; border:1px solid #cbd5e1; border-radius:6px;">`;
                }
                html += `<div>
                    <label style="font-size:0.76rem; font-weight:600; display:block; margin-bottom:3px;">
                        ${this.escapeHtml(f.label)} ${labelSuffix}
                    </label>
                    ${controlHtml}
                </div>`;
            });
            html += '</div>';
            this.drawerCustomFieldsBox.innerHTML = html;
            this.drawerCustomFieldsBox.style.display = 'block';
        }

        saveItemDrawer() {
            const item = this.getItemById(this.drawerClientId.value);
            if (!item) return;

            item.title = this.drawerTitleInput.value.trim() || item.title;
            item.revisionReason = this.drawerRevisionReason.value.trim();
            item.isIndefinite = this.drawerIsIndefinite.checked;
            item.expireAt = item.isIndefinite ? '' : this.drawerExpireAt.value;
            if (this.drawerReviewAt) item.reviewAt = this.drawerReviewAt.value;
            if (this.drawerDeptRetention) item.deptRetention = this.drawerDeptRetention.value;
            if (this.drawerArchRetention) item.archRetention = this.drawerArchRetention.value;
            if (this.drawerIsoOrigin) item.isoOrigin = this.drawerIsoOrigin.value || 'internal';
            if (this.drawerIsoExternalSource) item.isoExternalSource = this.drawerIsoExternalSource.value.trim();
            item.isoStandards = Array.from(document.querySelectorAll('.drawer-iso-std-cb:checked')).map(cb => cb.value);

            const selectedRevType = document.querySelector('input[name="drawer_revision_type"]:checked')?.value || 'minor';
            item.revisionType = selectedRevType;
            item.customizedRevisionType = true;

            if (this.currentDrawerMode === 'revision') {
                const selectedId = this.drawerTomSelect?.getValue();
                const targetObj = selectedId ? this.drawerTomSelect.options[selectedId] : item.targetDocument;
                if (!targetObj) {
                    alert('Lütfen revizyon yapılacak hedef belgeyi seçin veya "Yeni Belge Oluştur" moduna geçin.');
                    return;
                }
                item.targetDocument = targetObj;
                item.mode = targetObj.has_conflict ? 'conflict' : 'revision';
            } else {
                item.mode = 'new';
                if (this.drawerFolderId.value !== (this.bulkFolderId?.value || '')) {
                    item.customizedFolder = true;
                }
                if (this.drawerDocumentTypeId.value) {
                    item.customizedDocumentType = true;
                }
                if (this.drawerDepartmentId.value !== (this.bulkDepartmentId?.value || '')) {
                    item.customizedDepartment = true;
                }
                if (this.drawerPrivacyLevel.value !== (this.bulkPrivacyLevel?.value || 'confidential')) {
                    item.customizedPrivacy = true;
                }
                if (this.drawerSubjectUserId) {
                    const bulkSubVal = this.bulkSubjectUserTomSelect
                        ? String(this.bulkSubjectUserTomSelect.getValue() || '')
                        : (this.bulkSubjectUserId?.value || '');
                    if (this.drawerSubjectUserId.value !== bulkSubVal) {
                        item.customizedSubjectUser = true;
                    }
                    item.subjectUserId = this.drawerSubjectUserId.value;
                }
                item.folderId = this.drawerFolderId.value;
                item.documentTypeId = this.drawerDocumentTypeId.value;
                item.departmentId = this.drawerDepartmentId.value;
                item.privacyLevel = this.drawerPrivacyLevel.value;

                const meta = {};
                this.drawerCustomFieldsBox.querySelectorAll('.drawer-custom-meta-input').forEach(inp => {
                    const key = inp.getAttribute('data-meta-name');
                    if (key) meta[key] = inp.value;
                });
                item.metadata = meta;
            }

            if (item.status === 'error' && !item.invalidClientSide) {
                item.status = 'pending';
                item.errorMessage = null;
                item.progress = 0;
            }

            this.renderCardElement(item);
            this.updateStatsAndToolbar();
            this.closeItemDrawer();
        }

        closeItemDrawer() {
            this.drawerOverlay?.classList.remove('open');
        }

        updateStatsAndToolbar() {
            const total = this.items.length;
            let totalMB = 0;
            let newCount = 0;
            let revCount = 0;
            let conflictCount = 0;
            let errorCount = 0;
            let pendingOrReadyCount = 0;

            this.items.forEach(it => {
                totalMB += it.sizeMB;
                if (it.mode === 'revision') revCount++;
                else if (it.mode === 'conflict') conflictCount++;
                else newCount++;

                if (it.status === 'error') errorCount++;
                if (it.status === 'pending') pendingOrReadyCount++;
            });

            if (this.statTotalCount) this.statTotalCount.textContent = total;
            if (this.statTotalSize) this.statTotalSize.textContent = `${totalMB.toFixed(2)} MB`;
            if (this.statNewCount) this.statNewCount.textContent = newCount;
            if (this.statRevCount) this.statRevCount.textContent = revCount;

            if (this.batchStatConflict) {
                this.batchStatConflict.style.display = conflictCount > 0 ? 'inline-flex' : 'none';
                this.statConflictCount.textContent = conflictCount;
            }

            if (this.batchStatError) {
                this.batchStatError.style.display = errorCount > 0 ? 'inline-flex' : 'none';
                this.statErrorCount.textContent = errorCount;
            }

            // Dropzone & Kart Konteyneri Görünürlüğü
            if (total > 0) {
                this.dropzone?.classList.add('compact');
                this.cardsContainer.style.display = this.viewMode === 'list' ? 'flex' : 'grid';
                if (this.btnAddMore) this.btnAddMore.style.display = 'inline-flex';
                if (this.btnClearAll) this.btnClearAll.style.display = 'inline-flex';
            } else {
                this.dropzone?.classList.remove('compact');
                this.cardsContainer.style.display = 'none';
                if (this.btnAddMore) this.btnAddMore.style.display = 'none';
                if (this.btnClearAll) this.btnClearAll.style.display = 'none';
            }

            const retryableErrors = this.items.filter(i => i.status === 'error' && !i.invalidClientSide).length;
            if (this.btnRetryFailed) {
                this.btnRetryFailed.style.display = (!this.isUploading && retryableErrors > 0) ? 'inline-flex' : 'none';
            }

            if (this.btnStartUpload) {
                this.btnStartUpload.disabled = this.isUploading || pendingOrReadyCount === 0;
                if (!this.isUploading) {
                    this.btnStartText.textContent = pendingOrReadyCount > 0
                        ? `Belgeleri Sisteme Yükle (${pendingOrReadyCount} Dosya)`
                        : 'Belgeleri Sisteme Yükle';
                }
            }
        }

        validateBeforeUploadQueue(queueItems) {
            const defaults = this.getBulkDefaults();

            // Kartlarda eksik kalan klasör/tip/gizlilik ayarlarını sağ panelden otomatik tamamla
            queueItems.forEach(item => {
                if (item.mode === 'new') {
                    if (!item.folderId && defaults.folderId) item.folderId = defaults.folderId;
                    if (!item.documentTypeId && defaults.documentTypeId) item.documentTypeId = defaults.documentTypeId;
                    if (!item.privacyLevel && defaults.privacyLevel) item.privacyLevel = defaults.privacyLevel;
                    if (!item.departmentId && defaults.departmentId) item.departmentId = defaults.departmentId;
                }
                if (!item.revisionReason && defaults.revisionReason) {
                    item.revisionReason = defaults.revisionReason;
                }
                if (defaults.metadata && Object.keys(defaults.metadata).length > 0) {
                    item.metadata = Object.assign({}, defaults.metadata, item.metadata || {});
                }
            });

            // 1. Çakışma (Conflict) kontrolü
            const conflicted = queueItems.filter(i => i.mode === 'conflict');
            if (conflicted.length > 0) {
                alert(`Listede çakışma uyarısı olan ${conflicted.length} adet belge bulunuyor (kilitli veya onay sürecinde). Lütfen bu kartları "Yeni Belge Olarak Oluştur" moduna çevirin veya listeden çıkarın.`);
                return false;
            }

            // 2. Yeni belgeler için zorunlu Klasör ve Doküman Tipi kontrolü
            const missingFolder = queueItems.filter(i => i.mode === 'new' && !i.folderId);
            if (missingFolder.length > 0) {
                alert('Yeni oluşturulacak belgeler için sağ panelden (veya kart detayından) "Hedef Klasör" seçmelisiniz.');
                this.bulkFolderId?.focus();
                return false;
            }

            const missingDocType = queueItems.filter(i => i.mode === 'new' && !i.documentTypeId);
            if (missingDocType.length > 0) {
                const names = missingDocType.slice(0, 3).map(i => `"${i.title}"`).join(', ');
                alert(`Aşağıdaki belge(ler) için kart üzerindeki "Belge Türü" alanını seçmelisiniz: ${names}`);
                const firstMissingSelect = document.querySelector(`.dms-card-doctype-select[data-id="${missingDocType[0].clientId}"]`);
                firstMissingSelect?.focus();
                return false;
            }

            const missingPrivacy = queueItems.filter(i => i.mode === 'new' && !i.privacyLevel);
            if (missingPrivacy.length > 0) {
                alert('Yeni oluşturulacak belgeler için "Gizlilik Seviyesi" seçmelisiniz.');
                this.bulkPrivacyLevel?.focus();
                return false;
            }

            // 2.5 Seçilen Belge Türünün zorunlu dinamik özel alanlarını (custom_fields) kart bazında doğrula
            for (const item of queueItems) {
                if (item.mode !== 'new' || !item.documentTypeId) continue;
                const fields = this.getCustomFieldsForDocType(item.documentTypeId);
                for (const f of fields) {
                    if (!f || !f.name || !f.required) continue;
                    const val = String(item.metadata?.[f.name] ?? '').trim();
                    if (val === '') {
                        alert(`"${item.title}" belgesi için zorunlu "${f.label || f.name}" alanını doldurmalısınız.`);
                        const targetInput = document.querySelector(`.dms-card-custom-field-input[data-id="${item.clientId}"][data-meta-name="${f.name}"]`);
                        if (targetInput) {
                            targetInput.style.borderColor = '#dc2626';
                            targetInput.scrollIntoView({ behavior: 'smooth', block: 'center' });
                            targetInput.focus();
                        }
                        return false;
                    }
                }
            }

            // 3. Revizyon kartları için zorunlu Revizyon Açıklaması (ISO 9001 - min 5 karakter) kontrolü
            const missingRevReason = queueItems.filter(i => i.mode === 'revision' && (!i.revisionReason || i.revisionReason.trim().length < 5));
            if (missingRevReason.length > 0) {
                alert('ISO 9001 kuralları gereği revizyon yüklenen belgeler için "Ortak Revizyon Açıklaması" (veya kart detayından özel revizyon notu) en az 5 karakter olarak girilmelidir.');
                this.bulkRevisionReason?.focus();
                return false;
            }

            return true;
        }

        startBatchUpload() {
            if (this.isUploading) return;
            const pendingItems = this.items.filter(i => i.status === 'pending' && !i.invalidClientSide);
            if (pendingItems.length === 0) return;

            if (!this.validateBeforeUploadQueue(pendingItems)) {
                this.items.forEach(i => this.renderCardElement(i));
                return;
            }

            this.runUploadQueue(pendingItems);
        }

        retryFailedItems() {
            if (this.isUploading) return;
            const failedItems = this.items.filter(i => i.status === 'error' && !i.invalidClientSide);
            if (failedItems.length === 0) return;

            failedItems.forEach(it => {
                it.status = 'pending';
                it.progress = 0;
                it.errorMessage = null;
                this.renderCardElement(it);
            });

            if (!this.validateBeforeUploadQueue(failedItems)) return;
            this.runUploadQueue(failedItems);
        }

        retrySingleItem(item) {
            if (this.isUploading || item.invalidClientSide) return;
            item.status = 'pending';
            item.progress = 0;
            item.errorMessage = null;
            this.renderCardElement(item);

            if (!this.validateBeforeUploadQueue([item])) return;
            this.runUploadQueue([item]);
        }

        runUploadQueue(itemsToUpload) {
            this.isUploading = true;
            this.uploadQueue = [...itemsToUpload];
            this.totalInCurrentBatch = itemsToUpload.length;
            this.finishedInCurrentBatch = 0;
            this.activeUploads = 0;

            if (this.masterProgressBox) {
                this.masterProgressBox.style.display = 'block';
                this.updateMasterProgress();
            }

            this.updateStatsAndToolbar();

            for (let i = 0; i < this.config.maxConcurrentUploads; i++) {
                this.processNextUploadItem();
            }
        }

        processNextUploadItem() {
            if (!this.uploadQueue || this.uploadQueue.length === 0) {
                if (this.activeUploads === 0) {
                    this.onBatchUploadFinished();
                }
                return;
            }

            if (this.activeUploads >= this.config.maxConcurrentUploads) return;

            const item = this.uploadQueue.shift();
            if (!item) return;

            this.activeUploads++;
            item.status = 'uploading';
            item.progress = 1;
            this.renderCardElement(item);

            const formData = new FormData();
            formData.append('mode', item.mode === 'revision' ? 'revision' : 'new');
            formData.append('file', item.file);
            formData.append('title', item.title);
            formData.append('revision_type', item.revisionType || 'minor');
            formData.append('revision_reason', item.revisionReason || '');
            formData.append('is_indefinite', item.isIndefinite ? '1' : '0');
            if (item.allowDuplicate) {
                formData.append('allow_duplicate', '1');
            }
            if (!item.isIndefinite && item.expireAt) {
                formData.append('expire_at', item.expireAt);
            }
            if (item.reviewAt) {
                formData.append('review_at', item.reviewAt);
            }
            if (item.deptRetention !== undefined && item.deptRetention !== null && String(item.deptRetention).trim() !== '') {
                formData.append('department_retention_years', String(item.deptRetention).trim());
            }
            if (item.archRetention !== undefined && item.archRetention !== null && String(item.archRetention).trim() !== '') {
                formData.append('archive_retention_years', String(item.archRetention).trim());
            }

            if (item.mode === 'revision' && item.targetDocument) {
                formData.append('target_document_id', item.targetDocument.id);
                if (item.documentTypeId) {
                    formData.append('document_type_id', item.documentTypeId);
                }
            } else {
                formData.append('folder_id', item.folderId);
                formData.append('document_type_id', item.documentTypeId);
                formData.append('privacy_level', item.privacyLevel || 'confidential');
                if (item.departmentId) {
                    formData.append('related_department_id', item.departmentId);
                }
                if (item.subjectUserId) {
                    formData.append('subject_user_id', item.subjectUserId);
                }
            }

            const finalMetadata = Object.assign({}, item.metadata || {});
            if (item.mode !== 'revision') {
                finalMetadata.iso_origin = item.isoOrigin === 'external' ? 'external' : 'internal';
                if (finalMetadata.iso_origin === 'external' && item.isoExternalSource) {
                    finalMetadata.iso_external_source = item.isoExternalSource;
                } else {
                    delete finalMetadata.iso_external_source;
                }
                if (Array.isArray(item.isoStandards) && item.isoStandards.length > 0) {
                    finalMetadata.iso_standards = item.isoStandards;
                } else {
                    delete finalMetadata.iso_standards;
                }
            }
            if (Object.keys(finalMetadata).length > 0) {
                formData.append('metadata', JSON.stringify(finalMetadata));
            }

            const tags = this.bulkTagsTomSelect ? this.bulkTagsTomSelect.getValue() : [];
            if (tags && tags.length > 0) {
                formData.append('tags', JSON.stringify(tags));
            }

            const approvers = this.collectBulkApprovers();
            if (approvers.length > 0) {
                formData.append('approvers', JSON.stringify(approvers));
            }

            const xhr = new XMLHttpRequest();
            xhr.open('POST', this.config.uploadItemUrl, true);
            xhr.setRequestHeader('X-CSRF-TOKEN', this.config.csrfToken);
            xhr.setRequestHeader('Accept', 'application/json');
            xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');

            xhr.upload.onprogress = e => {
                if (e.lengthComputable) {
                    const pct = Math.min(99, Math.round((e.loaded / e.total) * 100));
                    item.progress = pct;
                    if (pct >= 99) {
                        item.status = 'processing';
                    }
                    this.updateCardProgressFast(item);
                }
            };

            xhr.onload = () => {
                let responseJson = null;
                try {
                    responseJson = JSON.parse(xhr.responseText);
                } catch (err) {
                    responseJson = null;
                }

                if (xhr.status >= 200 && xhr.status < 300 && responseJson?.success) {
                    item.status = 'completed';
                    item.progress = 100;
                    item.resultData = responseJson.data;
                    item.errorMessage = null;
                } else {
                    item.status = 'error';
                    let errMsg = responseJson?.message || `Sunucu hatası (HTTP ${xhr.status})`;
                    if (xhr.status === 409 && responseJson?.code === 'duplicate_detected' && responseJson?.duplicate_match) {
                        item.duplicateMatch = responseJson.duplicate_match;
                    }
                    if (xhr.status === 422 && responseJson?.errors) {
                        const firstErrGroup = Object.values(responseJson.errors)[0];
                        if (Array.isArray(firstErrGroup) && firstErrGroup[0]) {
                            errMsg = firstErrGroup[0];
                        }
                    }
                    item.errorMessage = errMsg;
                }

                this.renderCardElement(item);
                this.activeUploads--;
                this.finishedInCurrentBatch++;
                this.updateMasterProgress();
                this.updateStatsAndToolbar();
                this.processNextUploadItem();
            };

            xhr.onerror = () => {
                item.status = 'error';
                item.errorMessage = 'Ağ bağlantısı kesildi veya sunucuya ulaşılamadı.';
                this.renderCardElement(item);
                this.activeUploads--;
                this.finishedInCurrentBatch++;
                this.updateMasterProgress();
                this.updateStatsAndToolbar();
                this.processNextUploadItem();
            };

            xhr.send(formData);
        }

        updateCardProgressFast(item) {
            const cardEl = document.getElementById(`batch-card-${item.clientId}`);
            if (!cardEl) return;
            const bar = cardEl.querySelector('.dms-progress-bar');
            const statusLine = cardEl.querySelector('.dms-status-line');
            if (bar) bar.style.width = `${item.progress}%`;
            if (statusLine) {
                statusLine.innerHTML = item.status === 'processing'
                    ? `<span style="color:#0284c7;">Sunucuda İşleniyor...</span><span>%100</span>`
                    : `<span style="color:#2563eb;">Yükleniyor...</span><span>%${item.progress}</span>`;
            }
        }

        updateMasterProgress() {
            if (!this.masterProgressBar) return;
            const total = Math.max(1, this.totalInCurrentBatch || 1);
            const done = this.finishedInCurrentBatch || 0;
            const pct = Math.round((done / total) * 100);

            this.masterProgressBar.style.width = `${pct}%`;
            this.masterProgressCounter.textContent = `${done} / ${this.totalInCurrentBatch}`;
            this.masterProgressText.textContent = done < this.totalInCurrentBatch
                ? 'Belgeler sırayla güvenli olarak yükleniyor ve numaralandırılıyor...'
                : 'Toplu yükleme kuyruğu tamamlandı.';
        }

        onBatchUploadFinished() {
            this.isUploading = false;
            this.updateStatsAndToolbar();

            const completedItems = this.items.filter(i => i.status === 'completed');
            const completedCount = completedItems.length;
            const errorCount = this.items.filter(i => i.status === 'error').length;

            // Eğer tek bir belge hatasız yüklendiyse kullanıcıyı doğrudan o belgenin detay (show) sayfasına yönlendir
            if (errorCount === 0 && completedCount === 1 && completedItems[0].resultData?.url) {
                if (this.masterProgressText) {
                    this.masterProgressBar?.classList.add('bar-success');
                    this.masterProgressText.innerHTML = '🎉 <strong>Belge başarıyla yüklendi! Belge detay sayfasına yönlendiriliyorsunuz...</strong>';
                }
                setTimeout(() => {
                    window.location.href = completedItems[0].resultData.url;
                }, 450);
                return;
            }

            // Eğer birden fazla belge hatasız yüklendiyse kullanıcıyı doğrudan Tüm Belgeler (/documents) listesine yönlendir
            if (errorCount === 0 && completedCount > 1) {
                if (this.masterProgressText) {
                    this.masterProgressBar?.classList.add('bar-success');
                    this.masterProgressText.innerHTML = `🎉 <strong>Tüm belgeler (${completedCount} adet) başarıyla yüklendi! Belge listesine yönlendiriliyorsunuz...</strong>`;
                }
                setTimeout(() => {
                    window.location.href = this.config.documentsIndexUrl || '/documents';
                }, 600);
                return;
            }

            if (this.masterProgressText) {
                if (errorCount === 0) {
                    this.masterProgressBar.classList.add('bar-success');
                    this.masterProgressText.innerHTML = `🎉 <strong>Tüm belgeler (${completedCount} adet) başarıyla yüklendi!</strong>`;
                } else {
                    this.masterProgressText.innerHTML = `⚠️ <strong>${completedCount} belge tamamlandı, ${errorCount} belgede hata oluştu.</strong> Hatalı kartları düzelterek tekrar deneyebilirsiniz.`;
                }
            }
        }

        getItemById(clientId) {
            return this.items.find(i => i.clientId === clientId) || null;
        }

        escapeHtml(str) {
            return String(str ?? '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');
        }
    }

    window.DmsBatchUploadManager = DmsBatchUploadManager;
})();
