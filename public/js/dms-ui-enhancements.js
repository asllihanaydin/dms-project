/**
 * KÖKSAN DMS — Global UI/UX Motoru
 * - Koyu Tema & Mobil Çekmece Yan Menü
 * - Global Hızlı Arama & Komut Paleti (Ctrl+K)
 * - Toast Bildirim Yığını & Kurumsal Onay Modalı
 * - Belge Listesi Hızlı Yan Önizleme Çekmecesi
 */
(function () {
    'use strict';

    function escapeHtml(val) {
        return String(val ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    // ------------------------------------------------------------------
    // 0. GLOBAL SÜRÜKLE-BIRAK INDEXEDDB KÖPRÜSÜ (ArrayBuffer + SessionStorage Yedekli)
    // ------------------------------------------------------------------
    window.DmsDropBridge = (function () {
        const DB_NAME = 'dms_global_drop_db';
        const DB_VERSION = 2;
        const STORE_NAME = 'pending_drops';
        const KEY = 'latest';
        const FALLBACK_KEY = 'dms_global_drop_fallback_v1';
        const MAX_AGE_MS = 180000; // 3 dakika

        function openDb() {
            return new Promise((resolve, reject) => {
                if (!window.indexedDB) {
                    reject(new Error('IndexedDB desteklenmiyor'));
                    return;
                }
                const req = indexedDB.open(DB_NAME, DB_VERSION);
                req.onupgradeneeded = function () {
                    const db = req.result;
                    if (!db.objectStoreNames.contains(STORE_NAME)) {
                        db.createObjectStore(STORE_NAME);
                    }
                };
                req.onsuccess = () => resolve(req.result);
                req.onerror = () => reject(req.error || new Error('IndexedDB açılamadı'));
            });
        }

        function arrayBufferToBase64(buffer) {
            const bytes = new Uint8Array(buffer);
            const chunk = 0x8000;
            let binary = '';
            for (let i = 0; i < bytes.length; i += chunk) {
                binary += String.fromCharCode.apply(null, bytes.subarray(i, i + chunk));
            }
            return btoa(binary);
        }

        function base64ToUint8Array(b64) {
            const binary = atob(b64);
            const len = binary.length;
            const bytes = new Uint8Array(len);
            for (let i = 0; i < len; i++) {
                bytes[i] = binary.charCodeAt(i);
            }
            return bytes;
        }

        async function serializeFiles(files) {
            const serialized = [];
            for (const f of files) {
                const buffer = await f.arrayBuffer();
                serialized.push({
                    name: f.name || 'belge',
                    type: f.type || '',
                    lastModified: f.lastModified || Date.now(),
                    buffer: buffer
                });
            }
            return serialized;
        }

        function reconstructFiles(entries) {
            return (entries || []).map(item => {
                if (item instanceof File) return item;
                const dataPart = item.base64 ? base64ToUint8Array(item.base64) : item.buffer;
                return new File([dataPart], item.name || 'belge', {
                    type: item.type || '',
                    lastModified: item.lastModified || Date.now()
                });
            });
        }

        async function save(files, meta) {
            // KRİTİK: Chromium/Edge'de DataTransfer File nesneleri sayfa geçişinde klonlanamayabiliyor;
            // bu yüzden önce raw ArrayBuffer olarak okuyoruz, ardından IndexedDB transaction açıyoruz.
            const serialized = await serializeFiles(files);
            const payload = {
                files: serialized,
                folderId: meta && meta.folderId ? Number(meta.folderId) : null,
                folderName: meta && meta.folderName ? String(meta.folderName) : null,
                createdAt: Date.now()
            };

            try {
                const db = await openDb();
                await new Promise((resolve, reject) => {
                    const tx = db.transaction(STORE_NAME, 'readwrite');
                    const store = tx.objectStore(STORE_NAME);
                    store.put(payload, KEY);
                    tx.oncomplete = () => { db.close(); resolve(true); };
                    tx.onerror = () => { db.close(); reject(tx.error || new Error('IndexedDB yazma hatası')); };
                    tx.onabort = () => { db.close(); reject(tx.error || new Error('IndexedDB iptal edildi')); };
                });
                return true;
            } catch (idbErr) {
                // Yedek kanal: Toplam <= 3.5 MB ise sessionStorage (base64) kullan
                const totalBytes = serialized.reduce((sum, it) => sum + (it.buffer?.byteLength || 0), 0);
                if (totalBytes <= 3.5 * 1024 * 1024) {
                    const fallbackPayload = {
                        files: serialized.map(it => ({
                            name: it.name,
                            type: it.type,
                            lastModified: it.lastModified,
                            base64: arrayBufferToBase64(it.buffer)
                        })),
                        folderId: payload.folderId,
                        folderName: payload.folderName,
                        createdAt: payload.createdAt
                    };
                    sessionStorage.setItem(FALLBACK_KEY, JSON.stringify(fallbackPayload));
                    return true;
                }
                throw idbErr;
            }
        }

        async function consume() {
            // 1. Önce IndexedDB'den oku
            try {
                const db = await openDb();
                const idbData = await new Promise((resolve) => {
                    let resultData = null;
                    const tx = db.transaction(STORE_NAME, 'readwrite');
                    const store = tx.objectStore(STORE_NAME);
                    const getReq = store.get(KEY);
                    getReq.onsuccess = function () {
                        resultData = getReq.result || null;
                        if (resultData) {
                            try { store.delete(KEY); } catch (_) {}
                        }
                    };
                    tx.oncomplete = () => { db.close(); resolve(resultData); };
                    tx.onerror = () => { db.close(); resolve(null); };
                    tx.onabort = () => { db.close(); resolve(null); };
                });

                if (idbData && Array.isArray(idbData.files) && idbData.files.length > 0) {
                    if (!idbData.createdAt || (Date.now() - idbData.createdAt <= MAX_AGE_MS)) {
                        return {
                            files: reconstructFiles(idbData.files),
                            folderId: idbData.folderId || null,
                            folderName: idbData.folderName || null
                        };
                    }
                }
            } catch (_) {}

            // 2. Yedek kanal: sessionStorage
            try {
                const raw = sessionStorage.getItem(FALLBACK_KEY);
                if (raw) {
                    sessionStorage.removeItem(FALLBACK_KEY);
                    const parsed = JSON.parse(raw);
                    if (parsed && Array.isArray(parsed.files) && parsed.files.length > 0) {
                        if (!parsed.createdAt || (Date.now() - parsed.createdAt <= MAX_AGE_MS)) {
                            return {
                                files: reconstructFiles(parsed.files),
                                folderId: parsed.folderId || null,
                                folderName: parsed.folderName || null
                            };
                        }
                    }
                }
            } catch (_) {}

            return null;
        }

        return { save, consume };
    })();

    // ------------------------------------------------------------------
    // 1. TOAST BİLDİRİM SİSTEMİ
    // ------------------------------------------------------------------
    window.DmsToast = function (message, type = 'info', durationMs = 4500) {
        const stack = document.getElementById('dmsToastStack');
        if (!stack || !message) return;

        const icons = {
            success: '✅',
            error: '❌',
            warning: '⚠️',
            info: 'ℹ️'
        };
        const toast = document.createElement('div');
        toast.className = `dms-toast toast-${type}`;
        toast.innerHTML = `
            <span style="flex-shrink:0; font-size:1rem;">${icons[type] || icons.info}</span>
            <div style="flex:1;">${escapeHtml(message)}</div>
            <button type="button" class="dms-toast-close" aria-label="Kapat">&times;</button>
        `;

        const dismiss = () => {
            toast.style.opacity = '0';
            toast.style.transform = 'translateX(20px)';
            toast.style.transition = 'all 0.18s ease';
            setTimeout(() => toast.remove(), 190);
        };

        toast.querySelector('.dms-toast-close').addEventListener('click', dismiss);
        stack.appendChild(toast);
        if (durationMs > 0) {
            setTimeout(dismiss, durationMs);
        }
    };

    // ------------------------------------------------------------------
    // 2. KURUMSAL ONAY MODALI (window.DmsConfirm)
    // ------------------------------------------------------------------
    window.DmsConfirm = function ({ title = 'Onay Gerekiyor', message = 'Bu işlemi gerçekleştirmek istediğinize emin misiniz?', confirmText = 'Evet, Onayla', cancelText = 'Vazgeç', danger = false } = {}) {
        return new Promise(resolve => {
            const overlay = document.getElementById('dmsConfirmOverlay');
            if (!overlay) {
                resolve(window.confirm(message));
                return;
            }
            const titleEl = document.getElementById('dmsConfirmTitle');
            const msgEl = document.getElementById('dmsConfirmMessage');
            const okBtn = document.getElementById('dmsConfirmOkBtn');
            const cancelBtn = document.getElementById('dmsConfirmCancelBtn');

            titleEl.textContent = title;
            msgEl.textContent = message;
            okBtn.textContent = confirmText;
            cancelBtn.textContent = cancelText;
            okBtn.className = danger ? 'btn btn-danger' : 'btn btn-primary';
            okBtn.style.fontWeight = '700';

            const cleanup = (result) => {
                overlay.classList.remove('open');
                okBtn.onclick = null;
                cancelBtn.onclick = null;
                overlay.onclick = null;
                document.removeEventListener('keydown', onKey);
                resolve(result);
            };
            const onKey = (e) => {
                if (e.key === 'Escape') cleanup(false);
            };

            okBtn.onclick = () => cleanup(true);
            cancelBtn.onclick = () => cleanup(false);
            overlay.onclick = (e) => { if (e.target === overlay) cleanup(false); };
            document.addEventListener('keydown', onKey);
            overlay.classList.add('open');
            setTimeout(() => okBtn.focus(), 30);
        });
    };

    // ------------------------------------------------------------------
    // 3. KOYU TEMA & MOBİL YAN MENÜ
    // ------------------------------------------------------------------
    function syncThemeIcons() {
        const isDark = document.documentElement.classList.contains('dark-mode');
        const darkBtn = document.getElementById('dmsDarkModeBtn');
        if (darkBtn) {
            darkBtn.classList.toggle('is-active', isDark);
            darkBtn.innerHTML = isDark
                ? '<i data-lucide="sun" style="width:18px; height:18px;"></i>'
                : '<i data-lucide="moon" style="width:18px; height:18px;"></i>';
            darkBtn.title = isDark ? 'Açık Temaya Geç' : 'Koyu Temaya Geç';
        }
        if (window.lucide) lucide.createIcons();
    }

    // ------------------------------------------------------------------
    // 4. GLOBAL HIZLI ARAMA & KOMUT PALETİ (CTRL+K)
    // ------------------------------------------------------------------
    let cmdSelectedIdx = -1;
    let cmdItems = [];
    let cmdTimer = null;
    let cmdAbort = null;

    function openCommandPalette() {
        const overlay = document.getElementById('dmsCmdOverlay');
        const input = document.getElementById('dmsCmdInput');
        if (!overlay || !input) return;
        overlay.classList.add('open');
        input.value = '';
        input.focus();
        runQuickSearch('');
    }

    function closeCommandPalette() {
        const overlay = document.getElementById('dmsCmdOverlay');
        if (overlay) overlay.classList.remove('open');
    }

    function updateCmdSelection(newIdx) {
        if (!cmdItems.length) return;
        cmdSelectedIdx = (newIdx + cmdItems.length) % cmdItems.length;
        cmdItems.forEach((el, idx) => {
            el.classList.toggle('is-selected', idx === cmdSelectedIdx);
            if (idx === cmdSelectedIdx) {
                el.scrollIntoView({ block: 'nearest' });
            }
        });
    }

    function renderQuickSearchResults(data) {
        const box = document.getElementById('dmsCmdResults');
        if (!box) return;

        let html = '';
        const docs = Array.isArray(data.documents) ? data.documents : [];
        const folders = Array.isArray(data.folders) ? data.folders : [];
        const cmds = Array.isArray(data.commands) ? data.commands : [];

        if (docs.length > 0) {
            html += `<div class="dms-cmd-group-title">${data.query ? 'Belgeler' : 'Son Güncellenen Belgeler'}</div>`;
            docs.forEach(d => {
                const snippetBlock = d.snippet_html
                    ? `<div class="dms-cmd-snippet">📄 ${d.snippet_html}</div>`
                    : '';
                html += `<a href="${escapeHtml(d.url)}" class="dms-cmd-item">
                    <div style="min-width:0; flex:1;">
                        <div style="font-weight:700; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">
                            <span style="color:#4f46e5;">[${escapeHtml(d.document_number)}]</span> ${escapeHtml(d.title)}
                        </div>
                        <div class="dms-cmd-item-sub">📁 ${escapeHtml(d.folder)} ${d.version ? '· ' + escapeHtml(d.version) : ''}</div>
                        ${snippetBlock}
                    </div>
                    <span style="font-size:0.74rem; color:#94a3b8; flex-shrink:0;">Aç ↵</span>
                </a>`;
            });
        }

        if (folders.length > 0) {
            html += '<div class="dms-cmd-group-title">Klasörler</div>';
            folders.forEach(f => {
                html += `<a href="${escapeHtml(f.url)}" class="dms-cmd-item">
                    <div>
                        <div style="font-weight:700;">📁 ${f.prefix ? '[' + escapeHtml(f.prefix) + '] ' : ''}${escapeHtml(f.name)}</div>
                    </div>
                    <span style="font-size:0.74rem; color:#94a3b8;">Klasöre Git ↵</span>
                </a>`;
            });
        }

        if (cmds.length > 0) {
            html += '<div class="dms-cmd-group-title">Hızlı Sayfalar ve Modüller</div>';
            cmds.forEach(c => {
                html += `<a href="${escapeHtml(c.url)}" class="dms-cmd-item">
                    <div>
                        <div style="font-weight:600;">${escapeHtml(c.label)}</div>
                        <div class="dms-cmd-item-sub">${escapeHtml(c.sub)}</div>
                    </div>
                    <span style="font-size:0.74rem; color:#94a3b8;">Git ↵</span>
                </a>`;
            });
        }

        if (!html) {
            html = '<div style="padding:28px; text-align:center; color:#64748b; font-size:0.88rem;">Aramanızla eşleşen yetkili belge, klasör veya sayfa bulunamadı.</div>';
        }

        box.innerHTML = html;
        cmdItems = Array.from(box.querySelectorAll('.dms-cmd-item'));
        cmdSelectedIdx = cmdItems.length > 0 ? 0 : -1;
        if (cmdSelectedIdx === 0) cmdItems[0].classList.add('is-selected');
    }

    function runQuickSearch(query) {
        const box = document.getElementById('dmsCmdResults');
        const url = window.DMS_QUICK_SEARCH_URL;
        if (!box || !url) return;

        if (cmdAbort) cmdAbort.abort();
        cmdAbort = new AbortController();

        box.innerHTML = '<div style="padding:24px; text-align:center; color:#64748b; font-size:0.86rem;">Aranıyor...</div>';

        fetch(url + '?q=' + encodeURIComponent(query), {
            signal: cmdAbort.signal,
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
        })
            .then(r => {
                if (!r.ok) throw new Error('HTTP ' + r.status);
                return r.json();
            })
            .then(renderQuickSearchResults)
            .catch(err => {
                if (err.name === 'AbortError') return;
                box.innerHTML = '<div style="padding:24px; text-align:center; color:#dc2626; font-size:0.86rem;">Arama sırasında bir hata oluştu.</div>';
            });
    }

    // ------------------------------------------------------------------
    // 5. BELGE LİSTESİ HIZLI ÖNİZLEME ÇEKMECESİ
    // ------------------------------------------------------------------
    window.openDocumentQuickPreview = function (docId) {
        const overlay = document.getElementById('dmsQuickPreviewOverlay');
        const drawer = document.getElementById('dmsQuickPreviewDrawer');
        const body = document.getElementById('dmsQpBody');
        const titleEl = document.getElementById('dmsQpTitle');
        const footerEl = document.getElementById('dmsQpFooter');
        const baseUrl = window.DMS_DOCUMENTS_BASE_URL;

        if (!overlay || !drawer || !body || !baseUrl) return;

        overlay.classList.add('open');
        drawer.classList.add('open');
        if (titleEl) titleEl.textContent = 'Belge Önizleniyor...';
        body.innerHTML = '<div style="padding:48px; text-align:center; color:#64748b;">Yükleniyor...</div>';
        if (footerEl) footerEl.innerHTML = '';

        fetch(`${baseUrl}/${encodeURIComponent(docId)}/quick-preview`, {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
        })
            .then(async res => {
                if (res.redirected && res.url.includes('/vault')) {
                    window.location.href = res.url;
                    return null;
                }
                const data = await res.json().catch(() => null);
                if (!res.ok || !data) {
                    throw new Error((data && data.message) || `Belge açılamadı (HTTP ${res.status})`);
                }
                return data;
            })
            .then(d => {
                if (!d) return;
                if (titleEl) {
                    titleEl.innerHTML = `<span style="color:#4f46e5;">[${escapeHtml(d.document_number)}]</span> ${escapeHtml(d.title)}`;
                }

                let previewHtml = '';
                if (d.preview_url && d.is_inline_pdf) {
                    previewHtml = `<iframe src="${escapeHtml(d.preview_url)}#toolbar=1&navpanes=0" style="width:100%; height:400px; border:1px solid var(--border-color); border-radius:8px; background:#f8fafc;"></iframe>`;
                } else if (d.preview_url && d.is_image) {
                    previewHtml = `<div style="text-align:center; background:#f8fafc; padding:12px; border:1px solid var(--border-color); border-radius:8px;">
                        <img src="${escapeHtml(d.preview_url)}" alt="${escapeHtml(d.title)}" style="max-width:100%; max-height:380px; border-radius:6px; object-fit:contain;">
                    </div>`;
                } else if (d.preview_url && d.is_video) {
                    previewHtml = `<div style="text-align:center; background:#0f172a; padding:10px; border:1px solid var(--border-color); border-radius:8px;">
                        <video controls playsinline preload="metadata" style="width:100%; max-height:360px; border-radius:6px; background:#000;">
                            <source src="${escapeHtml(d.preview_url)}" type="${escapeHtml(d.video_mime || 'video/mp4')}">
                        </video>
                    </div>`;
                } else {
                    previewHtml = `<div style="padding:26px; text-align:center; background:#f8fafc; border:1px dashed #cbd5e1; border-radius:8px; color:#475569;">
                        <div style="font-size:1.8rem; margin-bottom:6px;">📄</div>
                        <div style="font-weight:700; margin-bottom:4px;">.${escapeHtml(d.extension)} Dosyası</div>
                        <div style="font-size:0.82rem; color:#64748b;">Bu format için tam önizleme veya antetli A4 PDF çıktısını belge detayından açabilirsiniz.</div>
                    </div>`;
                }

                const tagsHtml = (Array.isArray(d.tags) && d.tags.length > 0)
                    ? `<div style="display:flex; flex-wrap:wrap; gap:5px; margin-top:10px;">` +
                      d.tags.map(t => `<span style="background:#f1f5f9; color:#334155; font-size:0.74rem; font-weight:600; padding:2px 8px; border-radius:999px;">#${escapeHtml(t)}</span>`).join('') +
                      `</div>`
                    : '';

                body.innerHTML = `
                    <div style="display:flex; flex-wrap:wrap; gap:7px; align-items:center; margin-bottom:14px;">
                        <span style="background:${escapeHtml(d.status_bg)}; color:${escapeHtml(d.status_color)}; font-size:0.76rem; font-weight:700; padding:3px 10px; border-radius:999px;">${escapeHtml(d.status_label)}</span>
                        <span style="background:#eff6ff; color:#1d4ed8; font-size:0.76rem; font-weight:700; padding:3px 10px; border-radius:999px;">${escapeHtml(d.version_number)}</span>
                        <span style="background:#f1f5f9; color:#334155; font-size:0.76rem; font-weight:700; padding:3px 10px; border-radius:999px;">${escapeHtml(d.extension)}</span>
                        <span style="background:#fffbeb; color:#92400e; font-size:0.76rem; font-weight:700; padding:3px 10px; border-radius:999px;">🔒 ${escapeHtml(d.privacy_label)}</span>
                    </div>

                    ${previewHtml}

                    <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px; margin-top:16px; font-size:0.82rem; background:rgba(148,163,184,0.08); padding:14px; border-radius:9px; border:1px solid var(--border-color);">
                        <div><span style="color:#64748b;">Klasör:</span> <strong>${escapeHtml(d.folder_name)}</strong></div>
                        <div><span style="color:#64748b;">Belge Türü:</span> <strong>${escapeHtml(d.document_type_name)}</strong></div>
                        <div><span style="color:#64748b;">Departman:</span> <strong>${escapeHtml(d.department_name)}</strong></div>
                        <div><span style="color:#64748b;">Hazırlayan:</span> <strong>${escapeHtml(d.created_by)}</strong></div>
                        <div><span style="color:#64748b;">Geçerlilik:</span> <strong>${escapeHtml(d.expire_at)}</strong></div>
                        <div><span style="color:#64748b;">Gözden Geçirme:</span> <strong>${escapeHtml(d.review_at)}</strong></div>
                        <div style="grid-column:span 2;"><span style="color:#64748b;">Son Güncelleme:</span> <strong>${escapeHtml(d.updated_at)}</strong></div>
                    </div>
                    ${tagsHtml}
                `;

                if (footerEl) {
                    let actions = `<a href="${escapeHtml(d.show_url)}" class="btn btn-primary" style="font-weight:700; text-decoration:none; flex:1; text-align:center;">Tam Sayfada Aç ↗</a>`;
                    if (d.download_url) {
                        actions += `<a href="${escapeHtml(d.download_url)}" class="btn btn-outline-primary" style="font-weight:600; text-decoration:none;">İndir</a>`;
                    }
                    if (d.controlled_pdf_url) {
                        actions += `<a href="${escapeHtml(d.controlled_pdf_url)}" class="btn btn-outline-secondary" style="font-weight:600; text-decoration:none;">Kontrollü PDF</a>`;
                    }
                    footerEl.innerHTML = actions;
                }
            })
            .catch(err => {
                body.innerHTML = `<div style="padding:32px; text-align:center; color:#dc2626; font-weight:600;">⚠️ ${escapeHtml(err.message)}</div>`;
            });
    };

    window.closeDocumentQuickPreview = function () {
        const overlay = document.getElementById('dmsQuickPreviewOverlay');
        const drawer = document.getElementById('dmsQuickPreviewDrawer');
        if (drawer) {
            drawer.querySelectorAll('video').forEach(v => {
                try { v.pause(); } catch (_) {}
            });
            drawer.classList.remove('open');
        }
        if (overlay) overlay.classList.remove('open');
    };

    // ------------------------------------------------------------------
    // 6. BAŞLATMA
    // ------------------------------------------------------------------
    document.addEventListener('DOMContentLoaded', function () {
        syncThemeIcons();

        // Koyu Tema butonu
        const darkBtn = document.getElementById('dmsDarkModeBtn');
        if (darkBtn) {
            darkBtn.addEventListener('click', function () {
                const nowDark = document.documentElement.classList.toggle('dark-mode');
                localStorage.setItem('dmsTheme', nowDark ? 'dark' : 'light');
                syncThemeIcons();
            });
        }

        // Mobil Yan Menü Çekmecesi: kapatma butonu, arka plan tıklaması, link seçimi ve sola kaydırma (swipe)
        const closeMobileSidebar = function () {
            document.documentElement.classList.remove('mobile-sidebar-open');
        };
        const mobileBackdrop = document.getElementById('dmsMobileBackdrop');
        if (mobileBackdrop) {
            mobileBackdrop.addEventListener('click', closeMobileSidebar);
        }
        const mobileCloseBtn = document.getElementById('dmsMobileSidebarCloseBtn');
        if (mobileCloseBtn) {
            mobileCloseBtn.addEventListener('click', closeMobileSidebar);
        }
        const modernSidebar = document.getElementById('dmsModernSidebar');
        if (modernSidebar) {
            // Menü içindeki gerçek bir sayfa linkine tıklanınca çekmeceyi otomatik kapat
            modernSidebar.addEventListener('click', function (e) {
                if (window.innerWidth > 1024) return;
                const link = e.target.closest('a[href]');
                if (!link) return;
                const href = link.getAttribute('href') || '';
                if (href && href !== '#' && !link.classList.contains('nav-group-toggle')) {
                    closeMobileSidebar();
                }
            });

            // Sola kaydırarak (swipe-left) menüyü kapatma desteği
            let touchStartX = null;
            let touchStartY = null;
            modernSidebar.addEventListener('touchstart', function (e) {
                if (e.touches && e.touches.length === 1) {
                    touchStartX = e.touches[0].clientX;
                    touchStartY = e.touches[0].clientY;
                }
            }, { passive: true });
            modernSidebar.addEventListener('touchend', function (e) {
                if (touchStartX === null || !e.changedTouches || !e.changedTouches.length) return;
                const dx = e.changedTouches[0].clientX - touchStartX;
                const dy = Math.abs(e.changedTouches[0].clientY - touchStartY);
                if (dx < -55 && dy < 70) {
                    closeMobileSidebar();
                }
                touchStartX = null;
                touchStartY = null;
            }, { passive: true });
        }
        // Mobil Yan Menü içindeki Hızlı Araçlar butonlarını mevcut araçlara bağla
        const syncMobileThemeBtn = function () {
            const label = document.getElementById('dmsMobileThemeLabel');
            const btn = document.getElementById('dmsMobileThemeBtn');
            if (!btn) return;
            const isDark = document.documentElement.classList.contains('dark-mode');
            if (label) label.textContent = isDark ? 'Açık Tema' : 'Koyu Tema';
            const icon = btn.querySelector('i, svg');
            if (icon && window.lucide) {
                const i = document.createElement('i');
                i.setAttribute('data-lucide', isDark ? 'sun' : 'moon');
                i.style.width = '15px';
                i.style.height = '15px';
                if (isDark) i.style.color = '#fbbf24';
                icon.replaceWith(i);
                window.lucide.createIcons({ nodes: [btn] });
            }
        };
        syncMobileThemeBtn();

        const mobileThemeBtn = document.getElementById('dmsMobileThemeBtn');
        if (mobileThemeBtn) {
            mobileThemeBtn.addEventListener('click', function () {
                const darkToggle = document.getElementById('dmsDarkModeBtn');
                if (darkToggle) darkToggle.click();
                syncMobileThemeBtn();
            });
        }
        const mobileFavBtn = document.getElementById('dmsMobileFavBtn');
        if (mobileFavBtn) {
            mobileFavBtn.addEventListener('click', function () {
                closeMobileSidebar();
                const favBtn = document.getElementById('openFavoritesBtn');
                if (favBtn) favBtn.click();
            });
        }
        const mobileIsoBtn = document.getElementById('dmsMobileIsoBtn');
        if (mobileIsoBtn) {
            mobileIsoBtn.addEventListener('click', function () {
                closeMobileSidebar();
                if (typeof window.openIso10013GuideModal === 'function') {
                    window.openIso10013GuideModal();
                }
            });
        }
        const mobileWhatsNewBtn = document.getElementById('dmsMobileWhatsNewBtn');
        if (mobileWhatsNewBtn) {
            mobileWhatsNewBtn.addEventListener('click', function () {
                closeMobileSidebar();
                if (typeof window.openWhatsNewModal === 'function') {
                    window.openWhatsNewModal();
                }
            });
        }

        window.addEventListener('resize', function () {
            if (window.innerWidth > 1024) {
                closeMobileSidebar();
            }
        });

        // Komut Paleti tetikleyicileri
        const topSearchBtn = document.getElementById('dmsTopbarSearchBtn');
        const cmdOverlay = document.getElementById('dmsCmdOverlay');
        const cmdInput = document.getElementById('dmsCmdInput');
        if (topSearchBtn) topSearchBtn.addEventListener('click', openCommandPalette);
        if (cmdOverlay) {
            cmdOverlay.addEventListener('click', function (e) {
                if (e.target === cmdOverlay) closeCommandPalette();
            });
        }
        if (cmdInput) {
            cmdInput.addEventListener('input', function () {
                clearTimeout(cmdTimer);
                const val = this.value;
                cmdTimer = setTimeout(() => runQuickSearch(val), 180);
            });
            cmdInput.addEventListener('keydown', function (e) {
                if (e.key === 'ArrowDown') {
                    e.preventDefault();
                    updateCmdSelection(cmdSelectedIdx + 1);
                } else if (e.key === 'ArrowUp') {
                    e.preventDefault();
                    updateCmdSelection(cmdSelectedIdx - 1);
                } else if (e.key === 'Enter' && cmdSelectedIdx >= 0 && cmdItems[cmdSelectedIdx]) {
                    e.preventDefault();
                    window.location.href = cmdItems[cmdSelectedIdx].getAttribute('href');
                }
            });
        }

        // Global Ctrl+K / Cmd+K ve ESC dinleyicisi
        document.addEventListener('keydown', function (e) {
            if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
                e.preventDefault();
                const overlay = document.getElementById('dmsCmdOverlay');
                if (overlay && overlay.classList.contains('open')) {
                    closeCommandPalette();
                } else {
                    openCommandPalette();
                }
            } else if (e.key === 'Escape') {
                closeCommandPalette();
                window.closeDocumentQuickPreview();
                if (window.closeWhatsNewModal) window.closeWhatsNewModal(false);
                document.documentElement.classList.remove('mobile-sidebar-open');
            }
        });

        // data-dms-confirm formlarını kurumsal onay modalına bağla
        document.addEventListener('submit', function (e) {
            const form = e.target;
            if (!form || !form.hasAttribute('data-dms-confirm') || form.dataset.dmsConfirmed === '1') return;
            e.preventDefault();
            window.DmsConfirm({
                title: form.getAttribute('data-dms-confirm-title') || 'İşlemi Onaylayın',
                message: form.getAttribute('data-dms-confirm'),
                confirmText: form.getAttribute('data-dms-confirm-ok') || 'Evet, Devam Et',
                danger: form.getAttribute('data-dms-confirm-danger') !== '0'
            }).then(ok => {
                if (ok) {
                    form.dataset.dmsConfirmed = '1';
                    form.submit();
                }
            });
        });

        // "Yeni Belge Yükle" bağlantılarında çift tıklamayı engelle (sayfa iki kez istenmesin)
        (function initCreateDocClickGuard() {
            const LOCK_MS = 5000; // Sayfa geçişi iptal edilirse bağlantı yeniden kullanılabilsin
            let lockedLink = null;
            let lockTimer = null;

            function unlock() {
                clearTimeout(lockTimer);
                if (lockedLink) {
                    lockedLink.style.opacity = '';
                    lockedLink.style.cursor = '';
                    lockedLink.removeAttribute('aria-disabled');
                }
                lockedLink = null;
            }

            document.addEventListener('click', function (e) {
                const link = e.target.closest ? e.target.closest('a[href]') : null;
                if (!link || !/\/documents\/create\/?$/.test(link.pathname)) return;
                // Yeni sekmede açma (Ctrl/Shift/Cmd + tık) normal çalışmaya devam etsin
                if (e.defaultPrevented || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey || link.target === '_blank') return;

                if (lockedLink) {
                    e.preventDefault();
                    return;
                }
                lockedLink = link;
                link.style.opacity = '0.6';
                link.style.cursor = 'not-allowed';
                link.setAttribute('aria-disabled', 'true');
                lockTimer = setTimeout(unlock, LOCK_MS);
            });

            // Tarayıcının "Geri" tuşuyla dönüldüğünde kilit açık gelsin
            window.addEventListener('pageshow', unlock);
        })();

        // Hızlı Önizleme çekmecesi kapatma
        const qpOverlay = document.getElementById('dmsQuickPreviewOverlay');
        if (qpOverlay) qpOverlay.addEventListener('click', window.closeDocumentQuickPreview);

        // Laravel flash mesajlarını sağ üstte Toast olarak da göster
        if (window.DMS_FLASH_TOASTS && Array.isArray(window.DMS_FLASH_TOASTS)) {
            window.DMS_FLASH_TOASTS.forEach(item => {
                if (item && item.message) {
                    window.DmsToast(item.message, item.type || 'info');
                }
            });
        }

        // =========================================================================
        // 6. NELER YENİ? (SÜRÜM DUYURULARI) PENCERESİ & AKILLI BİLDİRİM MANTIĞI
        // =========================================================================
        (function initWhatsNew() {
            const payload = window.DMS_RELEASE_NOTES || { notes: [], latest_id: null, latest_popup_id: null };
            const notes = Array.isArray(payload.notes) ? payload.notes : [];
            const uid = window.DMS_USER_ID || 0;

            const btn = document.getElementById('dmsWhatsNewBtn');
            const dot = document.getElementById('dmsWhatsNewDot');
            const modal = document.getElementById('dmsWhatsNewModal');
            const tabsEl = document.getElementById('dmsWnTabs');
            const bodyEl = document.getElementById('dmsWnBody');
            const muteCb = document.getElementById('dmsWnMuteCheckbox');
            const snoozeBtn = document.getElementById('dmsWnSnoozeBtn');
            const ackBtn = document.getElementById('dmsWnAckBtn');
            const closeX = document.getElementById('dmsWnCloseX');

            if (!modal || !btn) return;

            const SEEN_KEY = 'dms_wn_seen_u' + uid;
            const MUTE_KEY = 'dms_wn_muted_u' + uid;
            const SNOOZE_KEY = 'dms_wn_snoozed_u' + uid;

            const BADGE_LABELS = {
                new: '✨ Yeni',
                improved: '⚡ İyileştirme',
                fix: '🔧 Düzeltme',
                security: '🛡️ Güvenlik'
            };

            let activeNoteId = null;

            function getSeenIds() {
                try {
                    const parsed = JSON.parse(localStorage.getItem(SEEN_KEY) || '[]');
                    return Array.isArray(parsed) ? parsed : [];
                } catch (_) {
                    return [];
                }
            }

            function markSeenIds(ids) {
                const set = new Set(getSeenIds());
                ids.forEach(id => { if (id) set.add(id); });
                try {
                    localStorage.setItem(SEEN_KEY, JSON.stringify(Array.from(set)));
                } catch (_) {}
                syncUnreadDot();
            }

            function isMuted() {
                return localStorage.getItem(MUTE_KEY) === '1';
            }

            function isSnoozed() {
                return sessionStorage.getItem(SNOOZE_KEY) === '1';
            }

            function syncUnreadDot() {
                if (!dot) return;
                const seen = getSeenIds();
                const hasUnread = !!payload.latest_id && !seen.includes(payload.latest_id);
                dot.classList.toggle('visible', hasUnread);
            }

            function renderNote(noteId) {
                const note = notes.find(n => n.id === noteId) || notes[0];
                if (!note || !bodyEl) return;
                activeNoteId = note.id;

                if (tabsEl) {
                    if (notes.length > 1) {
                        tabsEl.style.display = 'flex';
                        tabsEl.innerHTML = notes.map(n => `
                            <button type="button" class="dms-wn-tab ${n.id === note.id ? 'is-active' : ''}" data-note-id="${escapeHtml(n.id)}">
                                <span>${escapeHtml(n.version)}</span>
                                <span style="opacity:0.78; font-weight:500;">· ${escapeHtml(n.published_at || '')}</span>
                            </button>
                        `).join('');
                        tabsEl.querySelectorAll('.dms-wn-tab').forEach(tabBtn => {
                            tabBtn.addEventListener('click', function () {
                                renderNote(this.getAttribute('data-note-id'));
                            });
                        });
                    } else {
                        tabsEl.style.display = 'none';
                        tabsEl.innerHTML = '';
                    }
                }

                const items = Array.isArray(note.items) ? note.items : [];
                const itemsHtml = items.map(it => {
                    const bKey = BADGE_LABELS[it.badge] ? it.badge : 'new';
                    const bLabel = BADGE_LABELS[bKey];
                    const linkHtml = it.action_url
                        ? `<a href="${escapeHtml(it.action_url)}" class="dms-wn-item-link" data-wn-nav="1">
                               <span>${escapeHtml(it.action_label || 'Hemen Dene')}</span>
                               <span>→</span>
                           </a>`
                        : '';

                    return `
                        <div class="dms-wn-item-card">
                            <div class="dms-wn-item-top">
                                <span class="dms-wn-badge badge-${escapeHtml(bKey)}">${escapeHtml(bLabel)}</span>
                                <span class="dms-wn-item-title">${escapeHtml(it.title || '')}</span>
                            </div>
                            ${it.description ? `<div class="dms-wn-item-desc">${escapeHtml(it.description)}</div>` : ''}
                            ${linkHtml}
                        </div>
                    `;
                }).join('');

                bodyEl.innerHTML = `
                    <div class="dms-wn-release-meta">
                        <span class="dms-wn-version-pill">🚀 ${escapeHtml(note.version || '')}</span>
                        <span style="font-size: 0.78rem; color: var(--text-muted); font-weight: 600;">📅 ${escapeHtml(note.published_at || '')}</span>
                    </div>
                    <h4 class="dms-wn-release-title">${escapeHtml(note.title || '')}</h4>
                    ${note.summary ? `<p class="dms-wn-release-summary">${escapeHtml(note.summary)}</p>` : ''}
                    ${itemsHtml}
                `;

                bodyEl.querySelectorAll('a[data-wn-nav="1"]').forEach(a => {
                    a.addEventListener('click', function () {
                        markSeenIds([activeNoteId, payload.latest_id, payload.latest_popup_id]);
                    });
                });
            }

            window.openWhatsNewModal = function (noteId) {
                if (notes.length === 0) {
                    if (window.DmsToast) window.DmsToast('Şu anda yayınlanmış aktif bir sürüm duyurusu bulunmuyor.', 'info');
                    return;
                }
                if (muteCb) muteCb.checked = isMuted();
                renderNote(noteId || payload.latest_id);
                modal.classList.add('open');
                if (window.lucide) window.lucide.createIcons();
            };

            window.closeWhatsNewModal = function (markSeen) {
                if (!modal.classList.contains('open')) return;
                modal.classList.remove('open');
                if (markSeen) {
                    markSeenIds([activeNoteId, payload.latest_id, payload.latest_popup_id]);
                } else {
                    try { sessionStorage.setItem(SNOOZE_KEY, '1'); } catch (_) {}
                }
            };

            if (notes.length > 0) {
                btn.style.display = 'inline-flex';
                syncUnreadDot();
            }

            btn.addEventListener('click', function () {
                window.openWhatsNewModal(payload.latest_id);
            });

            if (ackBtn) {
                ackBtn.addEventListener('click', function () {
                    window.closeWhatsNewModal(true);
                });
            }
            if (snoozeBtn) {
                snoozeBtn.addEventListener('click', function () {
                    window.closeWhatsNewModal(false);
                });
            }
            if (closeX) {
                closeX.addEventListener('click', function () {
                    window.closeWhatsNewModal(false);
                });
            }
            modal.addEventListener('click', function (e) {
                if (e.target === modal) window.closeWhatsNewModal(false);
            });

            if (muteCb) {
                muteCb.checked = isMuted();
                muteCb.addEventListener('change', function () {
                    try {
                        if (this.checked) {
                            localStorage.setItem(MUTE_KEY, '1');
                            window.DmsToast('Otomatik yenilik penceresi kapatıldı. Dilediğiniz zaman üst menüdeki ✨ butonundan açabilirsiniz.', 'info', 3800);
                        } else {
                            localStorage.removeItem(MUTE_KEY);
                            window.DmsToast('Yeni güncellemelerde otomatik duyuru penceresi tekrar açıldı.', 'success', 3000);
                        }
                    } catch (_) {}
                });
            }

            // Akıllı Otomatik Açılış: yalnızca aktif+popup, daha önce görülmemiş, susturulmamış ve bu oturumda ertelenmemişse
            if (payload.latest_popup_id && !getSeenIds().includes(payload.latest_popup_id) && !isMuted() && !isSnoozed()) {
                setTimeout(function () {
                    window.openWhatsNewModal(payload.latest_popup_id);
                }, 550);
            }
        })();

        // =========================================================================
        // 7. GOOGLE DRIVE TARZI GLOBAL SÜRÜKLE-BIRAK YÜKLEME DİNLEYİCİSİ
        // =========================================================================
        (function initGlobalDropToUpload() {
            if (!window.DMS_CAN_GLOBAL_DROP || !window.DMS_CREATE_DOC_URL) return;
            const overlay = document.getElementById('dmsGlobalDropOverlay');
            const titleEl = document.getElementById('dmsGlobalDropTitle');
            const badgeEl = document.getElementById('dmsGlobalDropBadge');
            const subEl = document.getElementById('dmsGlobalDropSub');
            if (!overlay) return;

            let dragDepth = 0;
            let isSavingDrop = false;

            function isExternalFileDrag(e) {
                if (!e || !e.dataTransfer) return false;
                const types = Array.from(e.dataTransfer.types || []);
                return types.includes('Files');
            }

            function syncContextLabels() {
                const ctx = window.DMS_DROP_CONTEXT || null;
                if (ctx && ctx.folderId && ctx.folderName) {
                    if (titleEl) titleEl.textContent = 'Bu Klasöre Yüklemek İçin Dosyaları Bırakın';
                    if (badgeEl) {
                        badgeEl.style.display = 'inline-flex';
                        badgeEl.textContent = '📁 ' + (ctx.breadcrumb || ctx.folderName);
                    }
                    if (subEl) {
                        subEl.textContent = 'Bıraktığınız dosyalar doğrudan "' + ctx.folderName + '" klasörü seçili olarak yükleme merkezinde açılacaktır.';
                    }
                } else {
                    if (titleEl) titleEl.textContent = 'Yeni Belge Yüklemek İçin Dosyaları Bırakın';
                    if (badgeEl) badgeEl.style.display = 'none';
                    if (subEl) {
                        subEl.textContent = 'Tek veya çoklu dosya bırakabilirsiniz; dosyalar toplu yükleme ekranında anında hazır olacaktır.';
                    }
                }
            }

            function showOverlay() {
                syncContextLabels();
                overlay.classList.add('is-visible');
                overlay.setAttribute('aria-hidden', 'false');
                if (window.lucide) window.lucide.createIcons();
            }

            function hideOverlay() {
                dragDepth = 0;
                overlay.classList.remove('is-visible');
                overlay.setAttribute('aria-hidden', 'true');
            }

            function extractDroppedFiles(dataTransfer) {
                const rawFiles = Array.from(dataTransfer?.files || []);
                if (!dataTransfer || !dataTransfer.items || dataTransfer.items.length === 0) {
                    return rawFiles;
                }

                // Klasör bırakılmasını güvenle ayıkla; tarayıcı item.getAsFile() null dönerse rawFiles yedeğini kullan
                const result = [];
                for (let i = 0; i < dataTransfer.items.length; i++) {
                    const item = dataTransfer.items[i];
                    if (item.kind !== 'file') continue;
                    let isDir = false;
                    try {
                        if (typeof item.webkitGetAsEntry === 'function') {
                            const entry = item.webkitGetAsEntry();
                            if (entry && entry.isDirectory) isDir = true;
                        }
                    } catch (_) {}
                    if (isDir) continue;
                    const f = item.getAsFile() || rawFiles[i] || null;
                    if (f) result.push(f);
                }

                return result.length > 0 ? result : rawFiles;
            }

            window.addEventListener('dragenter', function (e) {
                if (isSavingDrop || !isExternalFileDrag(e)) return;
                // Sayfa içinde özel bir yerel dropzone aktifse müdahale etme
                if (e.target && e.target.closest && e.target.closest('.dms-dropzone, [data-local-dropzone="1"]')) return;
                e.preventDefault();
                dragDepth++;
                if (dragDepth === 1) showOverlay();
            });

            window.addEventListener('dragover', function (e) {
                if (!overlay.classList.contains('is-visible') && !isExternalFileDrag(e)) return;
                if (e.target && e.target.closest && e.target.closest('.dms-dropzone, [data-local-dropzone="1"]')) return;
                e.preventDefault();
                if (e.dataTransfer) e.dataTransfer.dropEffect = 'copy';
            });

            window.addEventListener('dragleave', function (e) {
                if (!overlay.classList.contains('is-visible')) return;
                dragDepth--;
                if (dragDepth <= 0 || e.relatedTarget === null) {
                    hideOverlay();
                }
            });

            window.addEventListener('blur', hideOverlay);
            window.addEventListener('dragend', hideOverlay);
            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape' && overlay.classList.contains('is-visible')) {
                    hideOverlay();
                }
            });

            window.addEventListener('drop', async function (e) {
                if (!overlay.classList.contains('is-visible')) return;
                if (e.target && e.target.closest && e.target.closest('.dms-dropzone, [data-local-dropzone="1"]')) return;
                e.preventDefault();
                e.stopPropagation();

                const files = extractDroppedFiles(e.dataTransfer);
                if (files.length === 0) {
                    hideOverlay();
                    if (window.DmsToast) {
                        window.DmsToast('Yalnızca dosya bırakabilirsiniz (boş klasör aktarılamaz).', 'warning');
                    }
                    return;
                }

                isSavingDrop = true;
                if (titleEl) titleEl.textContent = files.length + ' dosya hazırlanıyor...';
                if (subEl) subEl.textContent = 'Yükleme ekranına yönlendiriliyorsunuz...';

                const ctx = window.DMS_DROP_CONTEXT || null;
                const targetUrl = new URL(window.DMS_CREATE_DOC_URL, window.location.origin);
                if (ctx && ctx.folderId) {
                    targetUrl.searchParams.set('folder_id', String(ctx.folderId));
                }
                targetUrl.searchParams.set('from_drop', '1');

                try {
                    await window.DmsDropBridge.save(files, {
                        folderId: ctx && ctx.folderId ? ctx.folderId : null,
                        folderName: ctx && ctx.folderName ? ctx.folderName : null
                    });
                    window.location.href = targetUrl.toString();
                } catch (err) {
                    console.error('[DMS Global Drop] Aktarım hatası:', err);
                    isSavingDrop = false;
                    hideOverlay();
                    if (window.DmsToast) {
                        window.DmsToast('Dosyalar tarayıcı hafızasına aktarılamadı, lütfen yükleme ekranından seçin.', 'warning');
                    }
                    window.location.href = targetUrl.toString();
                }
            });
        })();

        // =========================================================================
        // 8. KİŞİSEL ÇALIŞMA MASASI — KLASÖR SABİTLEME & SON BAKTIKLARIM
        // =========================================================================
        (function initWorkspaceTools() {
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

            // A. Üst Bar "Son Baktıklarım" Açılır Menü
            const recentBtn = document.getElementById('dmsRecentBtn');
            const recentDrop = document.getElementById('dmsRecentDropdown');
            const clearRecentBtn = document.getElementById('dmsClearRecentBtn');
            const recentListBody = document.getElementById('dmsRecentListBody');

            if (recentBtn && recentDrop) {
                recentBtn.addEventListener('click', function (e) {
                    e.stopPropagation();
                    recentDrop.classList.toggle('open');
                });
                document.addEventListener('click', function (e) {
                    if (!recentDrop.contains(e.target) && !recentBtn.contains(e.target)) {
                        recentDrop.classList.remove('open');
                    }
                });
                document.addEventListener('keydown', function (e) {
                    if (e.key === 'Escape') recentDrop.classList.remove('open');
                });
            }

            if (clearRecentBtn && window.DMS_CLEAR_RECENT_URL) {
                clearRecentBtn.addEventListener('click', async function (e) {
                    e.preventDefault();
                    e.stopPropagation();
                    try {
                        const res = await fetch(window.DMS_CLEAR_RECENT_URL, {
                            method: 'DELETE',
                            headers: {
                                'X-CSRF-TOKEN': csrfToken,
                                'Accept': 'application/json',
                                'X-Requested-With': 'XMLHttpRequest'
                            }
                        });
                        if (res.ok) {
                            if (recentListBody) {
                                recentListBody.innerHTML = '<div class="dms-recent-empty">Henüz gezdiğiniz bir belge veya klasör yok.</div>';
                            }
                            clearRecentBtn.remove();
                            const dashRecentRow = document.getElementById('dmsDashboardRecentRow');
                            if (dashRecentRow) dashRecentRow.remove();
                            window.DmsToast('Son baktıklarınız temizlendi.', 'info', 2500);
                        }
                    } catch (_) {}
                });
            }

            // B. Klasör Sabitle / Kaldır (AJAX + Sol Menü Canlı Senkronizasyon)
            function syncSidebarPin(folder, isPinned) {
                const wrap = document.getElementById('dmsSidebarPinnedWrap');
                const list = document.getElementById('dmsSidebarPinnedList');
                if (!wrap || !list || !folder || !folder.id) return;

                const existing = list.querySelector(`.dms-sidebar-pin-item[data-pin-folder-id="${folder.id}"]`);
                if (isPinned) {
                    if (!existing) {
                        const li = document.createElement('li');
                        li.className = 'dms-sidebar-pin-item';
                        li.setAttribute('data-pin-folder-id', String(folder.id));
                        li.innerHTML = `
                            <a href="${escapeHtml(folder.url)}" class="nav-link" style="padding-right: 28px; position: relative;" title="${escapeHtml(folder.name)}">
                                <i data-lucide="pin" class="nav-icon" style="width: 15px; height: 15px; color: #f59e0b;"></i>
                                <span class="nav-text" style="white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">${escapeHtml(folder.name)}</span>
                            </a>
                            <button type="button" class="dms-sidebar-unpin-btn dms-pin-folder-btn"
                                data-folder-id="${escapeHtml(folder.id)}"
                                data-folder-name="${escapeHtml(folder.name)}"
                                title="Sabitlemeyi Kaldır">&times;</button>
                        `;
                        list.appendChild(li);
                        if (window.lucide) window.lucide.createIcons();
                    }
                    wrap.style.display = '';
                } else {
                    if (existing) existing.remove();
                    if (list.querySelectorAll('.dms-sidebar-pin-item').length === 0) {
                        wrap.style.display = 'none';
                    }
                }
            }

            document.addEventListener('click', async function (e) {
                const btn = e.target.closest('.dms-pin-folder-btn');
                if (!btn || !window.DMS_PIN_FOLDER_BASE_URL) return;

                e.preventDefault();
                e.stopPropagation();

                const folderId = btn.getAttribute('data-folder-id');
                if (!folderId || btn.dataset.pinBusy === '1') return;
                btn.dataset.pinBusy = '1';

                try {
                    const res = await fetch(`${window.DMS_PIN_FOLDER_BASE_URL}/${encodeURIComponent(folderId)}/pin`, {
                        method: 'POST',
                        headers: {
                            'X-CSRF-TOKEN': csrfToken,
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest'
                        }
                    });
                    const data = await res.json();
                    if (!res.ok) {
                        window.DmsToast(data.message || 'Sabitleme işlemi yapılamadı.', 'warning', 3800);
                        return;
                    }

                    const isPinned = Boolean(data.pinned);
                    document.querySelectorAll(`.dms-pin-folder-btn[data-folder-id="${folderId}"]`).forEach(el => {
                        if (el.classList.contains('dms-sidebar-unpin-btn')) return;
                        el.classList.toggle('is-pinned', isPinned);
                        el.title = isPinned ? 'Sabitlemeyi Kaldır' : 'Sol Menüye ve Çalışma Masasına Sabitle';
                        const lbl = el.querySelector('.dms-pin-label');
                        if (lbl) lbl.textContent = isPinned ? 'Sabitlendi' : 'Sabitle';
                    });

                    syncSidebarPin(data.folder, isPinned);
                    window.DmsToast(data.message, isPinned ? 'success' : 'info', 3000);
                } catch (_) {
                    window.DmsToast('Bağlantı hatası nedeniyle sabitleme güncellenemedi.', 'error');
                } finally {
                    btn.dataset.pinBusy = '0';
                }
            });
        })();
    });
})();
