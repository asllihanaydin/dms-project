<!DOCTYPE html>
<html lang="tr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>KÖKSAN DMS - Güvenli Belge Görüntüleyici</title>
    <script src="https://unpkg.com/lucide@latest"></script>
    <script>
        lucide.createIcons();
    </script>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        :root {
            --primary: #ce1126;
            --primary-light: rgba(206, 17, 38, 0.08);
            --text-dark: #111827;
            --text-muted: #6b7280;
            --border: rgba(255, 255, 255, 0.35);
            --card-bg: rgba(255, 255, 255, 0.72);
            --shadow: 0 20px 50px rgba(15, 23, 42, 0.12);
        }

        html,
        body {
            min-height: 100%;
            font-family: Inter, "Segoe UI", sans-serif;
            overflow-y: auto;
            color: var(--text-dark);
            background:
                radial-gradient(circle at top left,
                    rgba(206, 17, 38, 0.12),
                    transparent 30%),
                radial-gradient(circle at top right,
                    rgba(59, 130, 246, 0.08),
                    transparent 25%),
                linear-gradient(135deg,
                    #f8fafc,
                    #eef2f7);
        }

        body {
            padding: 16px;
        }

        .app-wrapper {
            min-height: calc(100vh - 32px);
            display: flex;
            flex-direction: column;
            gap: 16px;
        }

        .topbar {
            min-height: 88px;

            display: flex;
            align-items: center;
            justify-content: space-between;

            padding: 20px 28px;

            background: var(--card-bg);
            backdrop-filter: blur(18px);
            -webkit-backdrop-filter: blur(18px);

            border: 1px solid var(--border);
            border-radius: 24px;

            box-shadow: var(--shadow);
        }

        .document-section {
            display: flex;
            align-items: center;
            gap: 18px;
        }

        .document-icon {
            width: 56px;
            height: 56px;

            display: flex;
            align-items: center;
            justify-content: center;

            background: linear-gradient(135deg,
                    var(--primary),
                    #e53950);

            color: white;
            border-radius: 18px;
            font-size: 24px;
            font-weight: 700;

            box-shadow: 0 10px 25px rgba(206, 17, 38, .25);
        }

        .document-title {
            font-size: 18px;
            font-weight: 700;
            color: var(--text-dark);
            margin-bottom: 6px;
        }

        .document-meta {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
        }

        .badge {
            padding: 6px 12px;
            border-radius: 999px;

            background: var(--primary-light);
            color: var(--primary);

            font-size: 12px;
            font-weight: 600;
        }

        .license-box {
            text-align: right;
        }

        .license-title {
            font-size: 13px;
            color: var(--text-muted);
            margin-bottom: 6px;
        }

        .license-email {
            font-size: 14px;
            font-weight: 700;
            color: var(--text-dark);
        }

        .expiry {
            margin-top: 6px;
            font-size: 12px;
            color: var(--text-muted);
        }

        .viewer-wrapper {
            flex: 1;
            min-height: 560px;
            height: 70vh;

            background: rgba(255, 255, 255, 0.85);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);

            border-radius: 22px;
            overflow: hidden;

            border: 1px solid rgba(255, 255, 255, .4);

            box-shadow: var(--shadow);
        }

        .shared-excel-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.84rem;
            color: #1e293b;
        }
        .shared-excel-table thead th {
            position: sticky;
            top: 0;
            z-index: 2;
            background: #f1f5f9;
            color: #0f172a;
            font-weight: 700;
            text-align: left;
            padding: 9px 12px;
            border-bottom: 2px solid #cbd5e1;
            border-right: 1px solid #e2e8f0;
            white-space: nowrap;
        }
        .shared-excel-table tbody td {
            padding: 7px 12px;
            border-bottom: 1px solid #e2e8f0;
            border-right: 1px solid #f1f5f9;
            max-width: 360px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .shared-excel-table tbody tr:nth-child(even) {
            background: #f8fafc;
        }
        .shared-excel-table tbody tr:hover {
            background: #eff6ff;
        }
        .shared-excel-row-num {
            background: #f8fafc;
            color: #64748b;
            font-weight: 600;
            text-align: center;
            width: 46px;
            min-width: 46px;
            border-right: 1px solid #cbd5e1;
            user-select: none;
        }
        .shared-sheet-tab {
            padding: 6px 14px;
            border: 1px solid transparent;
            border-bottom: none;
            border-radius: 7px 7px 0 0;
            background: transparent;
            color: #475569;
            font-size: 0.8rem;
            font-weight: 600;
            cursor: pointer;
            white-space: nowrap;
        }
        .shared-sheet-tab:hover {
            background: #e2e8f0;
            color: #0f172a;
        }
        .shared-sheet-tab.active {
            background: #fff;
            color: #166534;
            border-color: #cbd5e1;
            position: relative;
            bottom: -1px;
        }

        iframe {
            width: 100%;
            height: 100%;
            border: none;
            background: white;
        }

        .unsupported-view {
            height: 100%;

            display: flex;
            align-items: center;
            justify-content: center;

            padding: 40px;
        }

        .download-card {
            max-width: 520px;
            text-align: center;

            background: white;
            border-radius: 24px;

            padding: 40px;

            box-shadow: 0 20px 40px rgba(0, 0, 0, .08);
        }

        .download-icon {
            width: 72px;
            height: 72px;

            margin: 0 auto 20px;

            display: flex;
            align-items: center;
            justify-content: center;

            border-radius: 20px;

            background: var(--primary-light);
            color: var(--primary);

            font-size: 30px;
            font-weight: bold;
        }

        .download-card h2 {
            margin-bottom: 12px;
            font-size: 22px;
        }

        .download-card p {
            color: var(--text-muted);
            line-height: 1.7;
            margin-bottom: 24px;
        }

        .download-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;

            text-decoration: none;

            background: linear-gradient(135deg,
                    var(--primary),
                    #e53950);

            color: white;

            padding: 14px 28px;

            border-radius: 14px;

            font-weight: 600;

            transition: .25s ease;

            box-shadow: 0 10px 25px rgba(206, 17, 38, .25);
        }

        .download-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 14px 30px rgba(206, 17, 38, .35);
        }

        @media (max-width: 768px) {
            body {
                padding: 10px;
            }

            .topbar {
                flex-direction: column;
                align-items: flex-start;
                gap: 18px;
            }

            .license-box {
                text-align: left;
            }

            .document-meta {
                gap: 8px;
            }

            .document-title {
                font-size: 16px;
            }

            .viewer-wrapper {
                border-radius: 20px;
            }
        }
    </style>
</head>

<body>

    <div class="app-wrapper">

        <div class="topbar">

            <div class="document-section">

                <div class="document-icon">
                    📄
                </div>

                <div>

                    <div class="document-title">
                        {{ $document->title }}
                    </div>

                    <div class="document-meta">

                        <span class="badge">
                            Evrak No: {{ $document->document_number }}
                        </span>

                        <span class="badge">
                            Versiyon {{ $currentVersion->version_number }}
                        </span>

                    </div>

                </div>

            </div>

            <div class="license-box">

                <div class="license-title">
                    Bu belge aşağıdaki kullanıcı için lisanslanmıştır
                </div>

                <div class="license-email">
                    {{ $share->email }}
                </div>

                <div class="expiry">
                    Son Erişim:
                    {{ $share->expires_at ? $share->expires_at->format('d.m.Y H:i') : 'Süresiz' }}
                </div>

            </div>

        </div>

        <div class="viewer-wrapper">
            @php
                $mimeType = (string) ($currentVersion->mime_type ?? '');
                $origName = (string) ($currentVersion->original_file_name ?? '');
                $storedPath = (string) ($currentVersion->file_path ?? '');
                $lowerOrig = strtolower($origName);
                $lowerPath = strtolower($storedPath);

                $isUdf = $mimeType === \App\Services\UdfParserService::MIME_TYPE
                    || str_ends_with($lowerOrig, '.udf')
                    || str_ends_with($lowerPath, '.udf');
                $isPdf = !$isUdf && str_contains($mimeType, 'pdf');
                $isImage = !$isUdf && str_starts_with($mimeType, 'image/');
                $sharedVideoExts = ['mp4', 'webm', 'mov', 'm4v', 'avi', 'mkv'];
                $sharedVideoExt = '';
                foreach ($sharedVideoExts as $svExt) {
                    if (str_ends_with($lowerOrig, '.' . $svExt) || str_ends_with($lowerPath, '.' . $svExt)) {
                        $sharedVideoExt = $svExt;
                        break;
                    }
                }
                $isVideo = !$isUdf && (str_starts_with($mimeType, 'video/') || $sharedVideoExt !== '');
                $sharedVideoMime = $isVideo
                    ? app(\App\Services\UploadFileSecurityService::class)->resolveCanonicalVideoMime($sharedVideoExt, $mimeType ?: 'video/mp4')
                    : '';
                $isWord = !$isUdf && (
                    str_contains($mimeType, 'word')
                    || str_contains($mimeType, 'officedocument.wordprocessingml')
                    || str_ends_with($lowerOrig, '.docx')
                );
                $isExcel = !$isUdf && !$isWord && (
                    str_contains($mimeType, 'spreadsheetml')
                    || str_contains($mimeType, 'ms-excel')
                    || str_contains($mimeType, 'excel')
                    || str_ends_with($lowerOrig, '.xlsx')
                    || str_ends_with($lowerOrig, '.xls')
                    || str_ends_with($lowerPath, '.xlsx')
                    || str_ends_with($lowerPath, '.xls')
                );
            @endphp

            @if ($isUdf)
                <iframe src="{{ route('shared.document.download', ['token' => $share->token, 'preview' => 1]) }}#toolbar=0"
                    type="application/pdf"></iframe>
            @elseif ($isPdf)
                <iframe src="{{ route('shared.document.download', ['token' => $share->token]) }}#toolbar=0"
                    type="application/pdf"></iframe>
            @elseif ($isImage)
                <div style="height: 100%; display: flex; align-items: center; justify-content: center; overflow: auto;">
                    <img src="{{ route('shared.document.download', ['token' => $share->token]) }}" alt="Önizleme"
                        style="max-width: 90%; max-height: 90%; object-fit: contain;">
                </div>
            @elseif ($isVideo)
                <div style="height: 100%; display: flex; align-items: center; justify-content: center; background: #0f172a; padding: 20px;">
                    <video controls playsinline preload="metadata"
                        style="width: 100%; max-height: 100%; border-radius: 8px; background: #000; outline: none;">
                        <source src="{{ route('shared.document.download', ['token' => $share->token, 'preview' => 1]) }}" type="{{ $sharedVideoMime }}">
                        Tarayıcınız bu video formatını doğrudan oynatamıyor.
                    </video>
                </div>
            @elseif ($isExcel)
                <div id="shared-excel-wrapper" style="display: flex; flex-direction: column; height: 100%; background: #fff;">
                    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; padding: 12px 18px; background: #f8fafc; border-bottom: 1px solid #e2e8f0;">
                        <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                            <span style="display: inline-flex; align-items: center; gap: 6px; background: #dcfce7; color: #166534; border: 1px solid #86efac; padding: 4px 10px; border-radius: 999px; font-weight: 700; font-size: 0.78rem;">
                                <i data-lucide="sheet" style="width: 14px;"></i> Excel Canlı Önizleme
                            </span>
                            <span id="shared-excel-stats" style="font-size: 0.8rem; color: #475569; font-weight: 600;">Yükleniyor...</span>
                        </div>
                        <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                            <input type="text" id="shared-excel-search" placeholder="Tabloda ara..."
                                style="padding: 6px 12px; font-size: 0.82rem; border: 1px solid #cbd5e1; border-radius: 8px; width: 210px; outline: none; background: #fff;">
                            <a href="{{ route('shared.document.download', ['token' => $share->token, 'download' => 1]) }}"
                                style="display: inline-flex; align-items: center; gap: 6px; padding: 7px 14px; background: var(--primary); color: #fff; border-radius: 8px; text-decoration: none; font-size: 0.8rem; font-weight: 600;">
                                <i data-lucide="download" style="width: 14px;"></i> İndir
                            </a>
                        </div>
                    </div>

                    <div id="shared-excel-tabs" style="display: none; gap: 4px; padding: 8px 14px 0; background: #f1f5f9; border-bottom: 1px solid #cbd5e1; overflow-x: auto; flex-shrink: 0;"></div>

                    <div id="shared-excel-limit" style="display: none; padding: 7px 16px; background: #fffbeb; color: #92400e; border-bottom: 1px solid #fde68a; font-size: 0.78rem;"></div>

                    <div id="shared-excel-viewport" style="flex: 1; overflow: auto; background: #fff;">
                        <div style="display: flex; justify-content: center; align-items: center; height: 100%; color: #64748b; gap: 8px; font-size: 0.9rem;">
                            Excel tablosu hazırlanıyor...
                        </div>
                    </div>
                </div>
            @elseif ($isWord)
                <div style="display: flex; flex-direction: column; height: 100%; background: #fff;">
                    <div style="display: flex; justify-content: space-between; align-items: center; padding: 10px 18px; background: #f8fafc; border-bottom: 1px solid #e2e8f0;">
                        <span style="display: inline-flex; align-items: center; gap: 6px; background: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; padding: 4px 10px; border-radius: 999px; font-weight: 700; font-size: 0.78rem;">
                            <i data-lucide="file-text" style="width: 14px;"></i> Word Canlı Önizleme
                        </span>
                        <a href="{{ route('shared.document.download', ['token' => $share->token, 'download' => 1]) }}"
                            style="display: inline-flex; align-items: center; gap: 6px; padding: 7px 14px; background: var(--primary); color: #fff; border-radius: 8px; text-decoration: none; font-size: 0.8rem; font-weight: 600;">
                            <i data-lucide="download" style="width: 14px;"></i> İndir
                        </a>
                    </div>
                    <div id="shared-docx-viewport" style="flex: 1; overflow: auto; padding: 20px; background: #fff;">
                        <div style="display: flex; justify-content: center; align-items: center; height: 100%; color: #64748b; font-size: 0.9rem;">
                            Word belgesi hazırlanıyor...
                        </div>
                    </div>
                </div>
            @else
                {{-- Diğer formatlar için indirme kartı --}}
                <div class="unsupported-view">
                    <div class="download-card">
                        <div class="download-icon">
                            <i data-lucide="file-down" style="width: 34px; height: 34px;"></i>
                        </div>
                        <h2>Önizleme Desteklenmiyor</h2>
                        <p>
                            <strong>{{ $currentVersion->original_file_name ?? $document->title }}</strong> dosyası tarayıcıda
                            önizlenemez.
                            Lütfen güvenli cihazınıza indirerek görüntüleyin.
                        </p>
                        <a href="{{ route('shared.document.download', ['token' => $share->token, 'download' => 1]) }}"
                            class="download-btn">
                            Belgeyi İndir
                        </a>
                    </div>
                </div>
            @endif
        </div>
        {{-- YENİ EKLENEN: REVİZYON GEÇMİŞİ BÖLÜMÜ --}}
        <div class="versions-section"
            style="margin-top: 30px; padding: 20px; background: #f8fafc; border-radius: 8px; border: 1px solid #e2e8f0;">
            <h3 style="font-size: 1.1rem; margin-bottom: 15px; display: flex; align-items: center; gap: 8px;">
                <i data-lucide="history"></i> {{ __('Revizyon Geçmişi (Tüm Versiyonlar)') }}
            </h3>

            <div style="display: flex; flex-direction: column; gap: 15px;">
                @foreach ($versions as $version)
                    <div style="display: flex; justify-content: space-between; align-items: center; padding: 15px; background: #fff; border: 1px solid {{ $version->is_current ? '#10b981' : '#e2e8f0' }}; border-left-width: 4px; border-radius: 8px; transition: all 0.2s;"
                         onmouseover="this.style.boxShadow='0 4px 6px -1px rgba(0,0,0,0.05)';"
                         onmouseout="this.style.boxShadow='none';">
                        
                        <div style="flex: 1;">
                            <div style="display: flex; align-items: center; gap: 10px;">
                                <strong style="font-size: 1.1rem; color: var(--text-dark);">v{{ $version->version_number }}</strong>
                                @if ($version->is_current)
                                    <span style="background: #dcfce7; color: #059669; padding: 4px 8px; border-radius: 999px; font-size: 0.7rem; font-weight: 600;">
                                        <i data-lucide="check-circle" style="width: 12px; vertical-align: middle; margin-right: 2px;"></i> {{ __('Aktif Sürüm') }}
                                    </span>
                                @endif
                            </div>
                            
                            <div style="font-size: 0.8rem; color: var(--text-muted); margin-top: 8px; display: flex; align-items: center; gap: 12px; flex-wrap: wrap;">
                                <span style="display: flex; align-items: center; gap: 4px;">
                                    <i data-lucide="calendar" style="width: 14px;"></i> {{ $version->created_at->format('d.m.Y H:i') }}
                                </span>
                                <span>|</span>
                                <span style="display: flex; align-items: center; gap: 4px;">
                                    <i data-lucide="file-text" style="width: 14px;"></i> {{ $version->original_file_name ?? __('Orijinal isim bulunamadı') }}
                                </span>
                            </div>

                            @if ($version->revision_reason)
                                <div style="margin-top: 10px; font-size: 0.85rem; color: #92400e; background: #fffbeb; padding: 8px 12px; border-radius: 6px; border-left: 3px solid #f59e0b;">
                                    <strong style="display: flex; align-items: center; gap: 5px; margin-bottom: 4px;">
                                        <i data-lucide="info" style="width: 14px;"></i> {{ __('Revizyon Notu:') }}
                                    </strong>
                                    {{ $version->revision_reason }}
                                </div>
                            @endif
                        </div>

                        <div style="margin-left: 20px;">
                            {{-- İndirme URL'sine ?v=15 şeklinde parametre basıyoruz --}}
                            <a href="{{ route('shared.document.download', ['token' => $token, 'v' => $version->id]) }}"
                                style="display: inline-flex; align-items: center; justify-content: center; gap: 6px; padding: 8px 16px; background: transparent; color: var(--primary); border: 1px solid var(--primary); border-radius: 8px; text-decoration: none; font-weight: 600; font-size: 0.85rem; transition: .25s ease;"
                                onmouseover="this.style.background='var(--primary-light)';"
                                onmouseout="this.style.background='transparent';">
                                <i data-lucide="download" style="width: 16px;"></i> {{ __(' Versiyon '. $version->version_number . ' İndir') }}
                            </a>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
        <div class="attachments-section"
            style="margin-top: 30px; padding: 20px; background: #f8fafc; border-radius: 8px; border: 1px solid #e2e8f0;">
            <h3 style="font-size: 1.1rem; margin-bottom: 15px; display: flex; align-items: center; gap: 8px;">
                <i data-lucide="paperclip"></i> {{ __('Bu Dokümana Bağlı Ek Dosyalar') }}
            </h3>

            @if ($attachments->isNotEmpty())
                <div style="display: flex; flex-direction: column; gap: 10px;">
                    @foreach ($attachments as $attachment)
                        <div
                            style="display: flex; justify-content: space-between; align-items: center; padding: 10px; background: #fff; border: 1px solid #e2e8f0; border-radius: 6px;">
                            <span style="font-size: 0.9rem;">
                                <i data-lucide="file" style="width: 16px; margin-right: 5px;"></i>
                                {{ $attachment->currentVersion?->original_name ?? $attachment->title }}
                            </span>
                            <a href="{{ route('shared.document.download-attachment', ['token' => $token, 'attachment' => $attachment->id]) }}"
                                style="display: inline-flex; align-items: center; justify-content: center; gap: 6px; padding: 8px 16px; background: transparent; color: var(--primary); border: 1px solid var(--primary); border-radius: 8px; text-decoration: none; font-weight: 600; font-size: 0.85rem; transition: .25s ease;"
                                onmouseover="this.style.background='var(--primary-light)';"
                                onmouseout="this.style.background='transparent';">
                                <i data-lucide="download" style="width: 16px;"></i> {{ __('Ek Dosyayı İndir') }}
                            </a>
                        </div>
                    @endforeach
                </div>
            @else
                <p style="color: var(--text-muted); font-size: 0.9rem;">
                    {{ __('Bu dokümana bağlı ek dosya bulunmuyor.') }}</p>
            @endif
        </div>
    </div>

    @if ($isExcel)
        <script src="https://cdn.sheetjs.com/xlsx-0.20.2/package/dist/xlsx.full.min.js"></script>
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                const previewUrl = "{{ route('shared.document.download', ['token' => $share->token, 'preview' => 1]) }}";
                const downloadUrl = "{{ route('shared.document.download', ['token' => $share->token, 'download' => 1]) }}";
                const MAX_ROWS = 1000;

                const viewport = document.getElementById('shared-excel-viewport');
                const tabsBar = document.getElementById('shared-excel-tabs');
                const statsEl = document.getElementById('shared-excel-stats');
                const searchInput = document.getElementById('shared-excel-search');
                const limitEl = document.getElementById('shared-excel-limit');

                let workbook = null;
                let activeRows = [];

                function colToLetter(idx) {
                    let letter = '';
                    let n = idx;
                    while (n >= 0) {
                        letter = String.fromCharCode((n % 26) + 65) + letter;
                        n = Math.floor(n / 26) - 1;
                    }
                    return letter;
                }

                function renderTable(query) {
                    const q = (query || '').trim().toLowerCase();
                    viewport.innerHTML = '';

                    if (!activeRows || activeRows.length === 0) {
                        const empty = document.createElement('div');
                        empty.style.cssText = 'display:flex;align-items:center;justify-content:center;height:100%;color:#64748b;';
                        empty.textContent = 'Bu çalışma sayfasında veri bulunmuyor.';
                        viewport.appendChild(empty);
                        statsEl.textContent = '0 satır × 0 sütun';
                        limitEl.style.display = 'none';
                        return;
                    }

                    let maxCols = 0;
                    for (let i = 0; i < activeRows.length; i++) {
                        if (Array.isArray(activeRows[i]) && activeRows[i].length > maxCols) {
                            maxCols = activeRows[i].length;
                        }
                    }
                    if (maxCols === 0) maxCols = 1;

                    const headerRow = Array.isArray(activeRows[0]) ? activeRows[0] : [];
                    const dataRows = activeRows.slice(1);
                    const filtered = q
                        ? dataRows.filter(row => Array.isArray(row) && row.some(cell => String(cell ?? '').toLowerCase().includes(q)))
                        : dataRows;

                    const truncated = filtered.length > MAX_ROWS;
                    const rowsToShow = truncated ? filtered.slice(0, MAX_ROWS) : filtered;

                    if (truncated) {
                        limitEl.textContent = 'Performans için ilk ' + MAX_ROWS.toLocaleString('tr-TR') + ' satır gösteriliyor (Toplam: ' + filtered.length.toLocaleString('tr-TR') + ' satır). Tüm veriler için indirebilirsiniz.';
                        limitEl.style.display = 'block';
                    } else {
                        limitEl.style.display = 'none';
                    }

                    statsEl.textContent = activeRows.length.toLocaleString('tr-TR') + ' satır × ' + maxCols + ' sütun' + (q ? (' (' + filtered.length + ' eşleşme)') : '');

                    const table = document.createElement('table');
                    table.className = 'shared-excel-table';

                    const thead = document.createElement('thead');
                    const headTr = document.createElement('tr');
                    const corner = document.createElement('th');
                    corner.className = 'shared-excel-row-num';
                    corner.textContent = '#';
                    headTr.appendChild(corner);

                    for (let c = 0; c < maxCols; c++) {
                        const th = document.createElement('th');
                        const val = headerRow[c];
                        th.textContent = (val !== undefined && val !== null && String(val).trim() !== '') ? String(val) : colToLetter(c);
                        headTr.appendChild(th);
                    }
                    thead.appendChild(headTr);
                    table.appendChild(thead);

                    const tbody = document.createElement('tbody');
                    const frag = document.createDocumentFragment();

                    if (rowsToShow.length === 0) {
                        const tr = document.createElement('tr');
                        const td = document.createElement('td');
                        td.colSpan = maxCols + 1;
                        td.style.cssText = 'text-align:center;padding:28px;color:#64748b;';
                        td.textContent = q ? 'Arama kriterine uygun satır bulunamadı.' : 'Başlık satırı dışında veri bulunmuyor.';
                        tr.appendChild(td);
                        frag.appendChild(tr);
                    } else {
                        for (let r = 0; r < rowsToShow.length; r++) {
                            const row = Array.isArray(rowsToShow[r]) ? rowsToShow[r] : [];
                            const tr = document.createElement('tr');

                            const numTd = document.createElement('td');
                            numTd.className = 'shared-excel-row-num';
                            numTd.textContent = String(r + 2);
                            tr.appendChild(numTd);

                            for (let c = 0; c < maxCols; c++) {
                                const td = document.createElement('td');
                                const cellVal = row[c] !== undefined && row[c] !== null ? String(row[c]) : '';
                                td.textContent = cellVal;
                                if (cellVal.length > 40) td.title = cellVal;
                                tr.appendChild(td);
                            }
                            frag.appendChild(tr);
                        }
                    }

                    tbody.appendChild(frag);
                    table.appendChild(tbody);
                    viewport.appendChild(table);
                }

                function selectSheet(name) {
                    const sheet = workbook.Sheets[name];
                    activeRows = XLSX.utils.sheet_to_json(sheet, { header: 1, defval: '', raw: false });
                    Array.from(tabsBar.querySelectorAll('.shared-sheet-tab')).forEach(b => {
                        b.classList.toggle('active', b.dataset.sheet === name);
                    });
                    renderTable(searchInput ? searchInput.value : '');
                }

                if (searchInput) {
                    let timer = null;
                    searchInput.addEventListener('input', function() {
                        clearTimeout(timer);
                        const val = this.value;
                        timer = setTimeout(() => renderTable(val), 180);
                    });
                }

                fetch(previewUrl)
                    .then(res => {
                        if (!res.ok) throw new Error('Dosya alınamadı (' + res.status + ')');
                        return res.arrayBuffer();
                    })
                    .then(buf => {
                        if (typeof XLSX === 'undefined') throw new Error('Excel görüntüleyici yüklenemedi.');
                        workbook = XLSX.read(buf, { type: 'array' });
                        const names = workbook.SheetNames || [];
                        if (names.length === 0) throw new Error('Çalışma kitabı boş.');

                        if (names.length > 1) {
                            tabsBar.style.display = 'flex';
                            tabsBar.innerHTML = '';
                            names.forEach(name => {
                                const btn = document.createElement('button');
                                btn.type = 'button';
                                btn.className = 'shared-sheet-tab';
                                btn.dataset.sheet = name;
                                btn.textContent = name;
                                btn.addEventListener('click', () => selectSheet(name));
                                tabsBar.appendChild(btn);
                            });
                        }
                        selectSheet(names[0]);
                    })
                    .catch(err => {
                        viewport.innerHTML = '';
                        const box = document.createElement('div');
                        box.style.cssText = 'display:flex;flex-direction:column;align-items:center;justify-content:center;height:100%;padding:24px;text-align:center;color:#b91c1c;gap:12px;';
                        const p = document.createElement('p');
                        p.textContent = 'Excel dosyası önizlenemedi: ' + (err.message || 'Bilinmeyen hata');
                        const a = document.createElement('a');
                        a.href = downloadUrl;
                        a.className = 'download-btn';
                        a.textContent = 'Belgeyi İndir';
                        box.appendChild(p);
                        box.appendChild(a);
                        viewport.appendChild(box);
                        statsEl.textContent = 'Önizleme başarısız';
                    });
            });
        </script>
    @elseif ($isWord)
        <script src="https://unpkg.com/jszip/dist/jszip.min.js"></script>
        <script src="https://unpkg.com/docx-preview/dist/docx-preview.min.js"></script>
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                const previewUrl = "{{ route('shared.document.download', ['token' => $share->token, 'preview' => 1]) }}";
                const downloadUrl = "{{ route('shared.document.download', ['token' => $share->token, 'download' => 1]) }}";
                const viewport = document.getElementById('shared-docx-viewport');

                fetch(previewUrl)
                    .then(res => {
                        if (!res.ok) throw new Error('Ağ hatası');
                        return res.blob();
                    })
                    .then(blob => {
                        viewport.innerHTML = '';
                        return docx.renderAsync(blob, viewport);
                    })
                    .catch(() => {
                        viewport.innerHTML = '<div style="display:flex;flex-direction:column;align-items:center;justify-content:center;height:100%;gap:12px;color:#b91c1c;"><p>Bu Word belgesi tarayıcıda önizlenemedi.</p><a href="' + downloadUrl + '" class="download-btn">Belgeyi İndir</a></div>';
                    });
            });
        </script>
    @endif

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            if (typeof lucide !== 'undefined') lucide.createIcons();
        });
    </script>

</body>

</html>
