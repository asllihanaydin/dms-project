<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>KÖKSAN DMS - {{ $rootFolder->name }} (Güvenli Klasör Paylaşımı)</title>
    <script src="https://unpkg.com/lucide@latest"></script>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        :root {
            --primary: #ce1126;
            --primary-light: rgba(206, 17, 38, 0.08);
            --text-dark: #0f172a;
            --text-muted: #64748b;
            --border: #e2e8f0;
        }
        body {
            min-height: 100vh;
            font-family: Inter, "Segoe UI", sans-serif;
            color: var(--text-dark);
            background:
                radial-gradient(circle at top left, rgba(206, 17, 38, 0.09), transparent 28%),
                radial-gradient(circle at top right, rgba(37, 99, 235, 0.07), transparent 25%),
                linear-gradient(135deg, #f8fafc, #eef2f7);
            padding: 18px;
        }
        .container { max-width: 1280px; margin: 0 auto; display: flex; flex-direction: column; gap: 16px; }
        .topbar {
            background: rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(16px);
            border: 1px solid rgba(255, 255, 255, 0.65);
            border-radius: 20px;
            padding: 20px 24px;
            box-shadow: 0 14px 36px rgba(15, 23, 42, 0.08);
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 16px;
        }
        .folder-hero { display: flex; align-items: center; gap: 16px; }
        .folder-icon-box {
            width: 54px; height: 54px; border-radius: 16px;
            background: linear-gradient(135deg, var(--primary), #e11d48);
            color: #fff; display: flex; align-items: center; justify-content: center;
            box-shadow: 0 10px 22px rgba(206, 17, 38, 0.24); flex-shrink: 0;
        }
        .badge {
            display: inline-flex; align-items: center; gap: 5px;
            padding: 4px 10px; border-radius: 999px;
            background: var(--primary-light); color: var(--primary);
            font-size: 0.76rem; font-weight: 700;
        }
        .zip-btn {
            display: inline-flex; align-items: center; gap: 8px;
            padding: 11px 18px; border-radius: 12px;
            background: linear-gradient(135deg, var(--primary), #e11d48);
            color: #fff; text-decoration: none; font-weight: 700; font-size: 0.88rem;
            box-shadow: 0 8px 20px rgba(206, 17, 38, 0.25);
            transition: transform 0.15s;
        }
        .zip-btn:hover { transform: translateY(-1px); }
        .panel {
            background: rgba(255, 255, 255, 0.94);
            border: 1px solid var(--border);
            border-radius: 18px;
            padding: 20px 22px;
            box-shadow: 0 10px 28px rgba(15, 23, 42, 0.05);
        }
        .breadcrumb-bar {
            display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px;
            padding-bottom: 14px; margin-bottom: 18px; border-bottom: 1px solid var(--border);
        }
        .crumbs { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; font-size: 0.92rem; }
        .crumbs a { color: #2563eb; text-decoration: none; font-weight: 600; }
        .crumbs a:hover { text-decoration: underline; }
        .subfolder-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(240px, 1fr));
            gap: 12px;
            margin-bottom: 24px;
        }
        .subfolder-card {
            display: flex; align-items: center; gap: 12px;
            padding: 13px 15px; border-radius: 12px;
            background: #f8fafc; border: 1px solid var(--border);
            text-decoration: none; color: var(--text-dark);
            transition: all 0.15s;
        }
        .subfolder-card:hover {
            border-color: #93c5fd; background: #eff6ff; transform: translateY(-1px);
        }
        .doc-row {
            display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px;
            padding: 14px 16px; border-radius: 12px;
            background: #fff; border: 1px solid var(--border);
            transition: border-color 0.15s, box-shadow 0.15s;
        }
        .doc-row:hover { border-color: #cbd5e1; box-shadow: 0 4px 12px rgba(15, 23, 42, 0.05); }
        .btn-action {
            display: inline-flex; align-items: center; gap: 6px;
            padding: 7px 13px; border-radius: 8px;
            font-size: 0.8rem; font-weight: 600; cursor: pointer;
            text-decoration: none; border: 1px solid #cbd5e1; background: #fff; color: #334155;
            transition: all 0.15s;
        }
        .btn-action:hover { background: #f8fafc; border-color: #94a3b8; }
        .btn-preview { background: #eff6ff; border-color: #93c5fd; color: #1d4ed8; }
        .btn-preview:hover { background: #dbeafe; }

        /* Canlı Önizleme Modalı */
        .preview-backdrop {
            display: none; position: fixed; inset: 0;
            background: rgba(15, 23, 42, 0.65); backdrop-filter: blur(4px);
            z-index: 2000; padding: 20px; align-items: center; justify-content: center;
        }
        .preview-dialog {
            background: #fff; border-radius: 18px; width: 100%; max-width: 1120px; height: 88vh;
            display: flex; flex-direction: column; overflow: hidden;
            box-shadow: 0 25px 60px rgba(15, 23, 42, 0.35);
        }
        .excel-tbl { width: 100%; border-collapse: collapse; font-size: 0.82rem; }
        .excel-tbl thead th {
            position: sticky; top: 0; background: #f1f5f9; padding: 8px 11px;
            border-bottom: 2px solid #cbd5e1; border-right: 1px solid #e2e8f0; text-align: left; white-space: nowrap;
        }
        .excel-tbl tbody td {
            padding: 6px 11px; border-bottom: 1px solid #e2e8f0; border-right: 1px solid #f1f5f9;
            max-width: 340px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
        }
        .excel-tbl tbody tr:nth-child(even) { background: #f8fafc; }
    </style>
</head>
<body>
    <div class="container">
        {{-- ÜST BAR --}}
        <div class="topbar">
            <div class="folder-hero">
                <div class="folder-icon-box">
                    <i data-lucide="folder-open" style="width: 28px; height: 28px;"></i>
                </div>
                <div>
                    <div style="font-size: 1.2rem; font-weight: 800; margin-bottom: 6px;">{{ $rootFolder->name }}</div>
                    <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                        <span class="badge">{{ $totalDocumentCount }} Belge</span>
                        @if ($share->include_subfolders && $totalSubfolderCount > 0)
                            <span class="badge" style="background: #eff6ff; color: #1d4ed8;">{{ $totalSubfolderCount }} Alt Klasör</span>
                        @endif
                        <span class="badge" style="background: #f1f5f9; color: #475569;">
                            Alıcı: {{ $share->email }}
                        </span>
                        <span class="badge" style="background: #f1f5f9; color: #475569;">
                            Son Erişim: {{ $share->expires_at ? $share->expires_at->format('d.m.Y H:i') : 'Süresiz' }}
                        </span>
                    </div>
                </div>
            </div>

            <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                @if ($totalDocumentCount > 0)
                    <a href="{{ route('shared.folder.download-zip', $token) }}" class="zip-btn">
                        <i data-lucide="archive" style="width: 18px; height: 18px;"></i>
                        Tüm Klasörü ZIP İndir
                    </a>
                @endif
            </div>
        </div>

        @if (!empty($share->personal_note))
            <div style="background: #fffbeb; border: 1px solid #fde68a; border-left: 4px solid #d97706; border-radius: 12px; padding: 13px 18px; font-size: 0.88rem; color: #92400e;">
                <strong>Göndericinin Notu:</strong> {{ $share->personal_note }}
            </div>
        @endif

        {{-- ANA GEZGİN PANELİ --}}
        <div class="panel">
            <div class="breadcrumb-bar">
                <div class="crumbs">
                    <i data-lucide="folder-tree" style="width: 17px; color: var(--primary);"></i>
                    @foreach ($relativeBreadcrumbs as $crumb)
                        @if (!$loop->first)
                            <i data-lucide="chevron-right" style="width: 15px; color: #94a3b8;"></i>
                        @endif
                        @if ($loop->last && $searchQuery === '')
                            <strong style="color: var(--text-dark);">{{ $crumb->name }}</strong>
                        @else
                            <a href="{{ route('shared.folder.show', array_filter(['token' => $token, 'sub' => (int) $crumb->id === (int) $rootFolder->id ? null : $crumb->id])) }}">
                                {{ $crumb->name }}
                            </a>
                        @endif
                    @endforeach
                </div>

                <form method="GET" action="{{ route('shared.folder.show', $token) }}" style="display: flex; gap: 6px; align-items: center;">
                    <input type="text" name="q" value="{{ $searchQuery }}" placeholder="Klasörde belge ara..."
                        style="padding: 7px 12px; border: 1px solid #cbd5e1; border-radius: 9px; font-size: 0.84rem; width: 220px; outline: none;">
                    <button type="submit" class="btn-action" style="background: #0f172a; color: #fff; border-color: #0f172a;">Ara</button>
                    @if ($searchQuery !== '')
                        <a href="{{ route('shared.folder.show', $token) }}" class="btn-action">Temizle</a>
                    @endif
                </form>
            </div>

            {{-- ALT KLASÖRLER --}}
            @if ($searchQuery === '' && $subfolders->isNotEmpty())
                <div style="font-size: 0.78rem; font-weight: 800; color: #475569; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 10px;">
                    Alt Klasörler ({{ $subfolders->count() }})
                </div>
                <div class="subfolder-grid">
                    @foreach ($subfolders as $sub)
                        <a href="{{ route('shared.folder.show', ['token' => $token, 'sub' => $sub->id]) }}" class="subfolder-card">
                            <div style="background: #e0e7ff; color: #4338ca; padding: 10px; border-radius: 10px; display: flex;">
                                <i data-lucide="folder" style="width: 22px; height: 22px;"></i>
                            </div>
                            <div style="flex: 1; min-width: 0;">
                                <div style="font-weight: 700; font-size: 0.92rem; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">{{ $sub->name }}</div>
                                <div style="font-size: 0.75rem; color: var(--text-muted);">{{ $sub->children_count ?? 0 }} alt klasör</div>
                            </div>
                            <i data-lucide="chevron-right" style="width: 16px; color: #94a3b8;"></i>
                        </a>
                    @endforeach
                </div>
            @endif

            {{-- BELGELER --}}
            <div style="font-size: 0.78rem; font-weight: 800; color: #475569; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 10px;">
                {{ $searchQuery !== '' ? '"' . $searchQuery . '" Arama Sonuçları' : 'Belgeler' }} ({{ $documents->count() }})
            </div>

            @if ($documents->isEmpty())
                <div style="text-align: center; padding: 48px 16px; color: var(--text-muted); background: #f8fafc; border-radius: 12px; border: 1px dashed #cbd5e1;">
                    <i data-lucide="file-question" style="width: 38px; height: 38px; opacity: 0.45; margin-bottom: 8px;"></i>
                    <div style="font-weight: 600;">Bu görünümde listelenecek belge bulunmuyor.</div>
                </div>
            @else
                <div style="display: flex; flex-direction: column; gap: 10px;">
                    @foreach ($documents as $doc)
                        @php
                            $ver = $doc->currentVersion;
                            $mime = (string) ($ver?->mime_type ?? '');
                            $orig = strtolower((string) ($ver?->original_file_name ?? ''));
                            $fp = strtolower((string) ($ver?->file_path ?? ''));
                            $isUdf = $mime === \App\Services\UdfParserService::MIME_TYPE || str_ends_with($orig, '.udf') || str_ends_with($fp, '.udf');
                            $isPdf = !$isUdf && str_contains($mime, 'pdf');
                            $isImage = !$isUdf && str_starts_with($mime, 'image/');
                            $isVideo = !$isUdf && (str_starts_with($mime, 'video/') || preg_match('/\.(mp4|webm|mov|m4v|avi|mkv)$/', $orig) || preg_match('/\.(mp4|webm|mov|m4v|avi|mkv)$/', $fp));
                            $isWord = !$isUdf && (str_contains($mime, 'word') || str_contains($mime, 'officedocument.wordprocessingml') || str_ends_with($orig, '.docx'));
                            $isExcel = !$isUdf && !$isWord && (str_contains($mime, 'spreadsheetml') || str_contains($mime, 'ms-excel') || str_contains($mime, 'excel') || str_ends_with($orig, '.xlsx') || str_ends_with($orig, '.xls'));
                            $previewKind = $isUdf ? 'pdf' : ($isPdf ? 'pdf' : ($isImage ? 'image' : ($isVideo ? 'video' : ($isExcel ? 'excel' : ($isWord ? 'word' : 'none')))));
                            $previewUrl = route('shared.folder.document.stream', ['token' => $token, 'document' => $doc->id, 'preview' => 1]);
                            $downloadUrl = route('shared.folder.document.stream', ['token' => $token, 'document' => $doc->id, 'download' => 1]);
                        @endphp
                        <div class="doc-row">
                            <div style="display: flex; align-items: flex-start; gap: 13px; flex: 1; min-width: 240px;">
                                <div style="background: #eef2ff; color: #3730a3; padding: 10px; border-radius: 10px; display: flex; flex-shrink: 0;">
                                    <i data-lucide="{{ $isVideo ? 'film' : ($isExcel ? 'sheet' : ($isUdf ? 'scale' : 'file-text')) }}" style="width: 22px; height: 22px;"></i>
                                </div>
                                <div style="min-width: 0; flex: 1;">
                                    <div style="font-weight: 700; font-size: 0.96rem; color: #0f172a; margin-bottom: 3px;">{{ $doc->title }}</div>
                                    <div style="font-size: 0.78rem; color: var(--text-muted); display: flex; flex-wrap: wrap; gap: 8px; align-items: center;">
                                        <strong style="color: #334155;">{{ $doc->document_number }}</strong>
                                        <span>• v{{ $ver?->version_number ?? '1.0' }}</span>
                                        @if ($doc->documentType)
                                            <span style="background: #f1f5f9; padding: 1px 7px; border-radius: 5px; font-weight: 600;">{{ $doc->documentType->name }}</span>
                                        @endif
                                        @if ($searchQuery !== '' && $doc->folder)
                                            <span style="color: #2563eb;">📁 {{ $doc->folder->name }}</span>
                                        @endif
                                    </div>

                                    @if ($doc->attachments && $doc->attachments->isNotEmpty())
                                        <div style="margin-top: 8px; display: flex; flex-wrap: wrap; gap: 6px;">
                                            @foreach ($doc->attachments as $att)
                                                <a href="{{ route('shared.folder.attachment.download', ['token' => $token, 'document' => $doc->id, 'attachment' => $att->id]) }}"
                                                    style="display: inline-flex; align-items: center; gap: 4px; font-size: 0.73rem; background: #f8fafc; border: 1px solid #cbd5e1; color: #334155; padding: 3px 8px; border-radius: 6px; text-decoration: none;">
                                                    <i data-lucide="paperclip" style="width: 12px;"></i>
                                                    {{ $att->currentVersion?->original_name ?? $att->title }}
                                                </a>
                                            @endforeach
                                        </div>
                                    @endif
                                </div>
                            </div>

                            <div style="display: flex; align-items: center; gap: 7px; flex-wrap: wrap;">
                                @if ($previewKind !== 'none')
                                    <button type="button" class="btn-action btn-preview js-open-preview"
                                        data-title="{{ $doc->title }}"
                                        data-kind="{{ $previewKind }}"
                                        data-preview-url="{{ $previewUrl }}"
                                        data-download-url="{{ $downloadUrl }}">
                                        <i data-lucide="eye" style="width: 15px;"></i> Önizle
                                    </button>
                                @endif
                                <a href="{{ $downloadUrl }}" class="btn-action">
                                    <i data-lucide="download" style="width: 15px;"></i> İndir
                                </a>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>

    {{-- CANLI ÖNİZLEME MODALI (PDF / Görsel / Excel / Word / UYAP) --}}
    <div id="sharedPreviewModal" class="preview-backdrop">
        <div class="preview-dialog">
            <div style="display: flex; justify-content: space-between; align-items: center; padding: 14px 20px; border-bottom: 1px solid #e2e8f0; background: #f8fafc; gap: 12px;">
                <strong id="sharedPreviewTitle" style="font-size: 1rem; color: #0f172a; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;"></strong>
                <div style="display: flex; align-items: center; gap: 8px; flex-shrink: 0;">
                    <a id="sharedPreviewDownloadBtn" href="#" class="btn-action" style="background: var(--primary); color: #fff; border-color: var(--primary);">
                        <i data-lucide="download" style="width: 15px;"></i> İndir
                    </a>
                    <button type="button" id="sharedPreviewClose" class="btn-action" style="padding: 7px 10px;">
                        <i data-lucide="x" style="width: 16px;"></i>
                    </button>
                </div>
            </div>
            <div id="sharedPreviewBody" style="flex: 1; overflow: auto; position: relative; background: #fff;"></div>
        </div>
    </div>

    <script src="https://cdn.sheetjs.com/xlsx-0.20.2/package/dist/xlsx.full.min.js"></script>
    <script src="https://unpkg.com/jszip/dist/jszip.min.js"></script>
    <script src="https://unpkg.com/docx-preview/dist/docx-preview.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            if (typeof lucide !== 'undefined') lucide.createIcons();

            const modal = document.getElementById('sharedPreviewModal');
            const titleEl = document.getElementById('sharedPreviewTitle');
            const dlBtn = document.getElementById('sharedPreviewDownloadBtn');
            const bodyEl = document.getElementById('sharedPreviewBody');
            const closeBtn = document.getElementById('sharedPreviewClose');

            function closePreview() {
                bodyEl.querySelectorAll('video').forEach(v => {
                    try { v.pause(); v.removeAttribute('src'); v.load(); } catch (_) {}
                });
                modal.style.display = 'none';
                bodyEl.innerHTML = '';
            }
            closeBtn.addEventListener('click', closePreview);
            modal.addEventListener('click', e => { if (e.target === modal) closePreview(); });

            document.querySelectorAll('.js-open-preview').forEach(btn => {
                btn.addEventListener('click', async function() {
                    const kind = this.dataset.kind;
                    const pUrl = this.dataset.previewUrl;
                    const dUrl = this.dataset.downloadUrl;
                    titleEl.textContent = this.dataset.title || 'Belge Önizleme';
                    dlBtn.href = dUrl;
                    bodyEl.innerHTML = '<div style="display:flex;align-items:center;justify-content:center;height:100%;color:#64748b;">Önizleme hazırlanıyor...</div>';
                    modal.style.display = 'flex';

                    if (kind === 'pdf') {
                        bodyEl.innerHTML = '';
                        const iframe = document.createElement('iframe');
                        iframe.src = pUrl + '#toolbar=0';
                        iframe.style.cssText = 'width:100%;height:100%;border:none;';
                        bodyEl.appendChild(iframe);
                    } else if (kind === 'image') {
                        bodyEl.innerHTML = '';
                        const wrap = document.createElement('div');
                        wrap.style.cssText = 'display:flex;align-items:center;justify-content:center;height:100%;background:#f1f5f9;padding:16px;';
                        const img = document.createElement('img');
                        img.src = pUrl;
                        img.style.cssText = 'max-width:100%;max-height:100%;object-fit:contain;';
                        wrap.appendChild(img);
                        bodyEl.appendChild(wrap);
                    } else if (kind === 'video') {
                        bodyEl.innerHTML = '';
                        const wrap = document.createElement('div');
                        wrap.style.cssText = 'display:flex;align-items:center;justify-content:center;height:100%;background:#0f172a;padding:16px;';
                        const vid = document.createElement('video');
                        vid.src = pUrl;
                        vid.controls = true;
                        vid.playsInline = true;
                        vid.preload = 'metadata';
                        vid.style.cssText = 'width:100%;max-height:100%;border-radius:8px;background:#000;';
                        wrap.appendChild(vid);
                        bodyEl.appendChild(wrap);
                    } else if (kind === 'word') {
                        try {
                            const res = await fetch(pUrl);
                            if (!res.ok) throw new Error('Dosya yüklenemedi');
                            const blob = await res.blob();
                            bodyEl.innerHTML = '';
                            const container = document.createElement('div');
                            container.style.cssText = 'padding:20px;';
                            bodyEl.appendChild(container);
                            await docx.renderAsync(blob, container);
                        } catch (e) {
                            bodyEl.innerHTML = '<div style="padding:32px;text-align:center;color:#b91c1c;">Word önizlemesi açılamadı. Üstteki İndir butonunu kullanabilirsiniz.</div>';
                        }
                    } else if (kind === 'excel') {
                        try {
                            const res = await fetch(pUrl);
                            if (!res.ok) throw new Error('Dosya yüklenemedi');
                            const buf = await res.arrayBuffer();
                            const wb = XLSX.read(buf, { type: 'array' });
                            const firstSheet = wb.Sheets[wb.SheetNames[0]];
                            const rows = XLSX.utils.sheet_to_json(firstSheet, { header: 1, defval: '', raw: false });
                            bodyEl.innerHTML = '';

                            const tbl = document.createElement('table');
                            tbl.className = 'excel-tbl';
                            const thead = document.createElement('thead');
                            const tbody = document.createElement('tbody');
                            const maxCols = rows.reduce((m, r) => Math.max(m, Array.isArray(r) ? r.length : 0), 1);

                            const hTr = document.createElement('tr');
                            const headRow = Array.isArray(rows[0]) ? rows[0] : [];
                            for (let c = 0; c < maxCols; c++) {
                                const th = document.createElement('th');
                                th.textContent = String(headRow[c] ?? ('Sütun ' + (c + 1)));
                                hTr.appendChild(th);
                            }
                            thead.appendChild(hTr);

                            const limitRows = rows.slice(1, 501);
                            limitRows.forEach(r => {
                                const tr = document.createElement('tr');
                                for (let c = 0; c < maxCols; c++) {
                                    const td = document.createElement('td');
                                    td.textContent = String((Array.isArray(r) ? r[c] : '') ?? '');
                                    tr.appendChild(td);
                                }
                                tbody.appendChild(tr);
                            });

                            tbl.appendChild(thead);
                            tbl.appendChild(tbody);
                            bodyEl.appendChild(tbl);
                        } catch (e) {
                            bodyEl.innerHTML = '<div style="padding:32px;text-align:center;color:#b91c1c;">Excel önizlemesi açılamadı. Üstteki İndir butonunu kullanabilirsiniz.</div>';
                        }
                    }
                });
            });
        });
    </script>
</body>
</html>
