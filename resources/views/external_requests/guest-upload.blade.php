<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>KÖKSAN DMS — Güvenli Belge Yükleme Portalı</title>
    <script src="https://unpkg.com/lucide@latest"></script>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            min-height: 100vh;
            font-family: Inter, "Segoe UI", sans-serif;
            color: #0f172a;
            padding: 28px 16px 48px;
            background:
                radial-gradient(circle at top left, rgba(37, 99, 235, 0.10), transparent 36%),
                radial-gradient(circle at bottom right, rgba(16, 185, 129, 0.10), transparent 34%),
                linear-gradient(135deg, #f8fafc, #e2e8f0);
        }
        .portal-wrap { max-width: 820px; margin: 0 auto; }
        .portal-card {
            background: rgba(255, 255, 255, 0.96);
            border: 1px solid #e2e8f0;
            border-radius: 20px;
            box-shadow: 0 20px 50px rgba(15, 23, 42, 0.10);
            overflow: hidden;
        }
        .portal-head {
            background: linear-gradient(135deg, #0f172a 0%, #1e3a8a 100%);
            color: #fff;
            padding: 26px 28px;
        }
        .portal-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-size: 0.74rem;
            font-weight: 700;
            background: rgba(255, 255, 255, 0.14);
            padding: 4px 10px;
            border-radius: 999px;
            margin-bottom: 10px;
        }
        .portal-head h1 { font-size: 1.4rem; font-weight: 800; line-height: 1.3; margin-bottom: 8px; }
        .portal-meta { display: flex; flex-wrap: wrap; gap: 14px; font-size: 0.82rem; opacity: 0.9; }
        .portal-body { padding: 26px 28px; }
        .alert-success {
            background: #ecfdf5; border: 1px solid #6ee7b7; color: #065f46;
            padding: 13px 16px; border-radius: 12px; font-weight: 600; font-size: 0.88rem; margin-bottom: 18px;
            display: flex; align-items: center; gap: 10px;
        }
        .alert-error {
            background: #fef2f2; border: 1px solid #fecaca; color: #b91c1c;
            padding: 13px 16px; border-radius: 12px; font-weight: 600; font-size: 0.86rem; margin-bottom: 18px;
        }
        .note-box {
            background: #fffbeb; border: 1px solid #fde68a; color: #78350f;
            padding: 12px 15px; border-radius: 12px; font-size: 0.86rem; line-height: 1.5; margin-bottom: 20px;
        }
        .checklist-box {
            background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 14px;
            padding: 16px 18px; margin-bottom: 20px;
        }
        .checklist-title {
            font-size: 0.82rem; font-weight: 800; color: #334155; text-transform: uppercase;
            letter-spacing: 0.4px; margin-bottom: 10px; display: flex; justify-content: space-between; align-items: center;
        }
        .checklist-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 8px; }
        .check-chip {
            display: flex; align-items: center; justify-content: space-between; gap: 8px;
            padding: 9px 12px; border-radius: 10px; border: 1.5px solid #cbd5e1;
            background: #fff; font-size: 0.83rem; font-weight: 600; color: #1e293b;
            cursor: pointer; transition: all 0.15s; text-align: left;
        }
        .check-chip:hover { border-color: #2563eb; background: #eff6ff; }
        .check-chip.selected { border-color: #2563eb; background: #eff6ff; box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.14); }
        .check-chip.done { border-color: #6ee7b7; background: #ecfdf5; color: #065f46; }
        .dropzone {
            border: 2px dashed #93c5fd; border-radius: 14px; padding: 30px 20px;
            text-align: center; background: #f8fafc; cursor: pointer; transition: all 0.18s;
            margin-bottom: 16px;
        }
        .dropzone:hover, .dropzone.dragover { background: #eff6ff; border-color: #2563eb; }
        .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 14px; }
        @media (max-width: 640px) { .form-row { grid-template-columns: 1fr; } }
        .field-label { display: block; font-size: 0.8rem; font-weight: 700; color: #334155; margin-bottom: 5px; }
        .field-input {
            width: 100%; padding: 10px 12px; border: 1.5px solid #cbd5e1; border-radius: 10px;
            font-size: 0.88rem; outline: none; font-family: inherit;
        }
        .field-input:focus { border-color: #2563eb; }
        .submit-btn {
            width: 100%; padding: 13px 20px; border: none; border-radius: 12px;
            background: linear-gradient(135deg, #1d4ed8, #2563eb); color: #fff;
            font-size: 0.96rem; font-weight: 800; cursor: pointer;
            display: inline-flex; align-items: center; justify-content: center; gap: 8px;
            box-shadow: 0 10px 22px rgba(37, 99, 235, 0.24);
        }
        .submit-btn:disabled { opacity: 0.6; cursor: not-allowed; }
        .selected-files-list { display: flex; flex-direction: column; gap: 6px; margin-bottom: 14px; }
        .selected-file-pill {
            display: flex; justify-content: space-between; align-items: center; gap: 8px;
            background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 8px;
            padding: 8px 12px; font-size: 0.83rem; font-weight: 600; color: #1e40af;
        }
        .submissions-box { margin-top: 24px; padding-top: 20px; border-top: 1px solid #e2e8f0; }
        .sub-row {
            display: flex; justify-content: space-between; align-items: center; gap: 10px;
            padding: 10px 12px; border: 1px solid #e2e8f0; border-radius: 10px; background: #fff;
            margin-top: 8px; font-size: 0.84rem;
        }
    </style>
</head>
<body>
    <div class="portal-wrap">
        <div class="portal-card">
            <div class="portal-head">
                <div class="portal-badge">
                    <i data-lucide="shield-check" style="width: 14px; height: 14px;"></i>
                    KÖKSAN DMS · Güvenli Belge Yükleme Portalı
                </div>
                <h1>{{ $docRequest->title }}</h1>
                <div class="portal-meta">
                    <span>👤 Talep Eden: <strong>{{ $docRequest->creator?->name ?? 'KÖKSAN Yetkilisi' }}</strong></span>
                    <span>📧 Muhatap: <strong>{{ $docRequest->recipient_name ? $docRequest->recipient_name . ' (' . $docRequest->recipient_email . ')' : $docRequest->recipient_email }}</strong></span>
                    <span>📅 Geçerlilik: <strong>{{ $docRequest->expires_at ? $docRequest->expires_at->format('d.m.Y H:i') : 'Süresiz' }}</strong></span>
                    <span>📦 Kota: <strong>{{ $docRequest->uploaded_count }} / {{ $docRequest->max_files }} dosya</strong></span>
                </div>
            </div>

            <div class="portal-body">
                @if (session('success'))
                    <div class="alert-success">
                        <i data-lucide="check-circle-2" style="width: 20px; flex-shrink: 0;"></i>
                        <span>{{ session('success') }}</span>
                    </div>
                @endif

                @if (session('error'))
                    <div class="alert-error">{{ session('error') }}</div>
                @endif

                @if ($errors->any())
                    <div class="alert-error">
                        <ul style="padding-left: 18px; margin: 0;">
                            @foreach ($errors->all() as $err)
                                <li>{{ $err }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @if (!empty($docRequest->note))
                    <div class="note-box">
                        <strong>📌 Yetkili Açıklaması:</strong> {{ $docRequest->note }}
                    </div>
                @endif

                @php
                    $requestedList = is_array($docRequest->requested_items) ? $docRequest->requested_items : [];
                @endphp

                @if (!empty($requestedList))
                    <div class="checklist-box">
                        <div class="checklist-title">
                            <span>📋 İstenen Evraklar</span>
                            <span style="color: #059669;">
                                {{ $uploadedByItem->keys()->intersect($requestedList)->count() }} / {{ count($requestedList) }} Yüklendi
                            </span>
                        </div>
                        <p style="font-size: 0.78rem; color: #64748b; margin: -4px 0 10px 0;">
                            Yüklemek istediğiniz belge adına tıklayıp aşağıdan dosyanızı seçin; gönderilen evraklar otomatik ✅ ile işaretlenir.
                        </p>
                        <div class="checklist-grid">
                            @foreach ($requestedList as $itemName)
                                @php $isDone = $uploadedByItem->has($itemName); @endphp
                                <button type="button"
                                    class="check-chip {{ $isDone ? 'done' : '' }}"
                                    data-item-name="{{ $itemName }}"
                                    onclick="selectRequestedItem(this)">
                                    <span>{{ $isDone ? '✅' : '⬜' }} {{ $itemName }}</span>
                                    @if ($isDone)
                                        <span style="font-size: 0.72rem; font-weight: 700;">({{ $uploadedByItem->get($itemName)->count() }})</span>
                                    @endif
                                </button>
                            @endforeach
                        </div>
                    </div>
                @endif

                @if ($docRequest->isFileLimitReached())
                    <div class="alert-error" style="background: #eff6ff; border-color: #93c5fd; color: #1e40af;">
                        Bu talep için belirlenen dosya yükleme limiti ({{ $docRequest->max_files }} dosya) tamamlanmıştır. Ek dosya göndermeniz gerekiyorsa yetkili kişiyle iletişime geçiniz.
                    </div>
                @else
                    <form method="POST" action="{{ route('external-upload.upload', $token) }}" enctype="multipart/form-data" id="guestUploadForm">
                        @csrf

                        @if (!empty($requestedList))
                            <div style="margin-bottom: 14px;">
                                <label class="field-label">Hangi Evrak Kalemini Yüklüyorsunuz? (Opsiyonel)</label>
                                <select name="requested_item_label" id="requestedItemSelect" class="field-input" style="background: #fff;">
                                    <option value="">-- Genel / Çoklu Evrak --</option>
                                    @foreach ($requestedList as $itemName)
                                        <option value="{{ $itemName }}">{{ $itemName }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endif

                        <div class="dropzone" id="guestDropzone" onclick="document.getElementById('guestFileInput').click();">
                            <div style="width: 52px; height: 52px; margin: 0 auto 10px; border-radius: 14px; background: #dbeafe; color: #1d4ed8; display: flex; align-items: center; justify-content: center;">
                                <i data-lucide="upload-cloud" style="width: 28px; height: 28px;"></i>
                            </div>
                            <div style="font-weight: 800; font-size: 0.98rem; color: #0f172a;">
                                Dosyalarınızı buraya sürükleyip bırakın veya tıklayıp seçin
                            </div>
                            <div style="font-size: 0.79rem; color: #64748b; margin-top: 5px;">
                                @if (($maxVideoFileSizeMB ?? 0) > 0)
                                    Maksimum boyut: <strong>Belgeler {{ $maxSingleFileSizeMB }} MB</strong> / <strong>Videolar {{ $maxVideoFileSizeMB }} MB</strong> •
                                @else
                                    Maksimum dosya boyutu: <strong>{{ $maxSingleFileSizeMB }} MB</strong> •
                                @endif
                                Kalan yükleme hakkı: <strong>{{ $docRequest->remainingSlots() }} dosya</strong>
                            </div>
                            <input type="file" name="files[]" id="guestFileInput" multiple accept="{{ $acceptAttr }}" style="display: none;">
                        </div>

                        <div id="selectedFilesList" class="selected-files-list"></div>

                        <div class="form-row">
                            <div>
                                <label class="field-label">Gönderen Ad Soyad / Firma</label>
                                <input type="text" name="uploader_name" value="{{ old('uploader_name', $docRequest->recipient_name) }}"
                                    class="field-input" placeholder="Adınız Soyadınız veya Firma Adı">
                            </div>
                            <div>
                                <label class="field-label">Açıklama / Not (Opsiyonel)</label>
                                <input type="text" name="uploader_note" value="{{ old('uploader_note') }}"
                                    class="field-input" placeholder="Örn: 2026 güncel sağlık raporu ektedir.">
                            </div>
                        </div>

                        @if ($docRequest->require_kvkk_consent)
                            <div style="background: #f5f3ff; border: 1.5px solid #c4b5fd; border-radius: 12px; padding: 14px 16px; margin-bottom: 16px;">
                                <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 8px;">
                                    <span style="font-size: 0.82rem; font-weight: 800; color: #5b21b6; display: inline-flex; align-items: center; gap: 6px;">
                                        🛡️ 6698 Sayılı KVKK Aydınlatma Metni ve Veri İşleme Onayı
                                    </span>
                                    <span style="font-size: 0.7rem; font-weight: 700; color: #6d28d9; background: #ede9fe; padding: 2px 8px; border-radius: 999px;">
                                        {{ $docRequest->kvkk_consent_version_hash }}
                                    </span>
                                </div>
                                <div style="max-height: 135px; overflow-y: auto; background: #fff; border: 1px solid #ddd6fe; border-radius: 8px; padding: 10px 12px; font-size: 0.78rem; color: #334155; line-height: 1.55; white-space: pre-line; margin-bottom: 10px;">{{ $docRequest->effective_kvkk_text }}</div>
                                <label style="display: flex; align-items: flex-start; gap: 9px; font-size: 0.82rem; font-weight: 700; color: #4c1d95; cursor: pointer; line-height: 1.4;">
                                    <input type="checkbox" name="kvkk_accepted" id="guestKvkkAccepted" value="1"
                                        {{ old('kvkk_accepted') ? 'checked' : '' }} required
                                        style="width: 18px; height: 18px; margin-top: 2px; flex-shrink: 0; accent-color: #7c3aed;">
                                    <span>Yukarıdaki 6698 Sayılı KVKK Aydınlatma Metnini okudum, anladım; yüklediğim belgelerde yer alan kişisel verilerimin (ve varsa özel nitelikli kişisel verilerimin) ilgili süreç kapsamında işlenmesini ve arşivlenmesini onaylıyorum.</span>
                                </label>
                            </div>
                        @endif

                        <button type="submit" class="submit-btn" id="guestSubmitBtn">
                            <i data-lucide="send" style="width: 18px; height: 18px;"></i>
                            Belgeleri Güvenle Yükle ve Onaya Gönder
                        </button>
                    </form>
                @endif

                {{-- BU PORTALDAN YÜKLENEN BELGELERİN ALINDI LİSTESİ --}}
                @if ($docRequest->submissions->isNotEmpty())
                    <div class="submissions-box">
                        <div style="font-size: 0.82rem; font-weight: 800; color: #334155; text-transform: uppercase; letter-spacing: 0.4px;">
                            ✅ Tarafınızdan Yüklenen Belgeler ({{ $docRequest->submissions->count() }})
                        </div>
                        @foreach ($docRequest->submissions as $sub)
                            <div class="sub-row">
                                <div>
                                    <div style="font-weight: 700; color: #0f172a;">
                                        📄 {{ $sub->original_file_name }}
                                        @if ($sub->requested_item_label)
                                            <span style="font-size: 0.74rem; background: #eff6ff; color: #1d4ed8; padding: 2px 7px; border-radius: 999px; margin-left: 6px;">
                                                {{ $sub->requested_item_label }}
                                            </span>
                                        @endif
                                    </div>
                                    <div style="font-size: 0.74rem; color: #64748b; margin-top: 2px;">
                                        {{ $sub->created_at?->format('d.m.Y H:i') }}
                                        @if ($sub->uploader_name)
                                            • {{ $sub->uploader_name }}
                                        @endif
                                        @if ($sub->kvkk_consented_at)
                                            • <span style="color: #6d28d9; font-weight: 700;">🛡️ KVKK Onaylı ({{ $sub->kvkk_consent_version }})</span>
                                        @endif
                                    </div>
                                </div>
                                <span style="font-size: 0.74rem; font-weight: 700; padding: 3px 9px; border-radius: 999px; background: #ecfdf5; color: #047857; white-space: nowrap;">
                                    ✓ Alındı (Onayda)
                                </span>
                            </div>
                        @endforeach
                    </div>
                @endif

                <div style="margin-top: 22px; text-align: center; font-size: 0.75rem; color: #64748b;">
                    🔒 Bu bağlantı yalnızca güvenli dosya iletimi içindir; sistemdeki diğer kurumsal belgelere erişim sağlanamaz.
                </div>
            </div>
        </div>
    </div>

    <script>
        if (typeof lucide !== 'undefined') lucide.createIcons();

        function selectRequestedItem(btn) {
            const name = btn.getAttribute('data-item-name') || '';
            document.querySelectorAll('.check-chip').forEach(b => b.classList.remove('selected'));
            btn.classList.add('selected');
            const sel = document.getElementById('requestedItemSelect');
            if (sel) sel.value = name;
        }

        const dropzone = document.getElementById('guestDropzone');
        const fileInput = document.getElementById('guestFileInput');
        const listEl = document.getElementById('selectedFilesList');
        const form = document.getElementById('guestUploadForm');
        const submitBtn = document.getElementById('guestSubmitBtn');

        function renderSelectedFiles() {
            if (!listEl || !fileInput) return;
            listEl.innerHTML = '';
            const files = Array.from(fileInput.files || []);
            files.forEach(f => {
                const mb = (f.size / (1024 * 1024)).toFixed(2);
                const div = document.createElement('div');
                div.className = 'selected-file-pill';
                div.innerHTML = `<span>📎 ${f.name.replace(/</g, '&lt;')}</span><span style="font-size:0.76rem; opacity:0.8;">${mb} MB</span>`;
                listEl.appendChild(div);
            });
        }

        if (fileInput) {
            fileInput.addEventListener('change', renderSelectedFiles);
        }

        if (dropzone && fileInput) {
            ['dragenter', 'dragover'].forEach(evt => {
                dropzone.addEventListener(evt, e => {
                    e.preventDefault();
                    dropzone.classList.add('dragover');
                });
            });
            ['dragleave', 'drop'].forEach(evt => {
                dropzone.addEventListener(evt, e => {
                    e.preventDefault();
                    dropzone.classList.remove('dragover');
                });
            });
            dropzone.addEventListener('drop', e => {
                if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length > 0) {
                    fileInput.files = e.dataTransfer.files;
                    renderSelectedFiles();
                }
            });
        }

        if (form && submitBtn) {
            form.addEventListener('submit', function (e) {
                if (!fileInput || !fileInput.files || fileInput.files.length === 0) {
                    e.preventDefault();
                    alert('Lütfen yüklemek için en az bir dosya seçiniz.');
                    return;
                }
                const kvkkCb = document.getElementById('guestKvkkAccepted');
                if (kvkkCb && !kvkkCb.checked) {
                    e.preventDefault();
                    alert('Belge yükleyebilmek için lütfen 6698 Sayılı KVKK Aydınlatma Metnini onaylayınız.');
                    kvkkCb.focus();
                    return;
                }
                submitBtn.disabled = true;
                submitBtn.textContent = '⏳ Dosyalar güvenle yükleniyor...';
            });
        }
    </script>
</body>
</html>
